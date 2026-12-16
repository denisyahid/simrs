<?php

namespace App\Services;

use RuntimeException;

/**
 * Converts local report images to compact grayscale data URIs without making
 * HTTP requests during PDF generation.
 */
class MonochromeReportImage
{
    /**
     * Convert a local image path or data URI to grayscale and downsample large
     * images to a resolution appropriate for a printed report.
     *
     * Same-application URLs are resolved to files under public/ or
     * storage/app/public/. URLs to other hosts are rejected instead of fetched.
     *
     * @param mixed $source
     * @param int $maxDimension
     * @return string|null
     */
    public static function asDataUri($source, $maxDimension = 1600)
    {
        if (!is_string($source) || trim($source) === '') {
            return null;
        }

        $source = trim($source);
        if (preg_match('/^https?:\/\//i', $source)) {
            $localPath = self::resolveLocalUrlPath($source);
            if ($localPath === null) {
                throw new RuntimeException('External image URLs are not allowed while rendering a combined report.');
            }
            $source = $localPath;
        }

        $imageBytes = self::readImageBytes($source);
        if ($imageBytes === null) {
            throw new RuntimeException('A report image could not be read from a local file or embedded image data.');
        }

        if (self::isSvg($imageBytes)) {
            return 'data:image/svg+xml;base64,' . base64_encode(self::grayscaleSvg($imageBytes));
        }

        if (!function_exists('imagecreatefromstring') || !function_exists('getimagesizefromstring') || !function_exists('imagefilter')) {
            throw new RuntimeException('The GD extension is required to render report images in monochrome.');
        }

        $imageInfo = @getimagesizefromstring($imageBytes);
        if (!is_array($imageInfo) || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw new RuntimeException('A report image uses an unsupported or invalid image format.');
        }

        $image = @imagecreatefromstring($imageBytes);
        if (!$image) {
            throw new RuntimeException('The GD extension could not decode a report image for monochrome rendering.');
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        $maxDimension = max(1, (int) $maxDimension);
        $scale = min(1, $maxDimension / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $hasTransparency = self::hasTransparency($image, $width, $height);

        if ($targetWidth !== $width || $targetHeight !== $height) {
            if (!function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')) {
                imagedestroy($image);
                throw new RuntimeException('The GD extension cannot resize a report image for monochrome rendering.');
            }

            $resizedImage = imagecreatetruecolor($targetWidth, $targetHeight);
            if (!$resizedImage) {
                imagedestroy($image);
                throw new RuntimeException('Unable to resize a report image for monochrome rendering.');
            }

            imagealphablending($resizedImage, false);
            imagesavealpha($resizedImage, true);
            $transparent = imagecolorallocatealpha($resizedImage, 255, 255, 255, 127);
            imagefilledrectangle($resizedImage, 0, 0, $targetWidth, $targetHeight, $transparent);
            imagecopyresampled(
                $resizedImage,
                $image,
                0,
                0,
                0,
                0,
                $targetWidth,
                $targetHeight,
                $width,
                $height
            );
            imagedestroy($image);
            $image = $resizedImage;
        }

        if (!@imagefilter($image, IMG_FILTER_GRAYSCALE)) {
            imagedestroy($image);
            throw new RuntimeException('Unable to convert a report image to grayscale.');
        }

        ob_start();
        if ($hasTransparency) {
            imagesavealpha($image, true);
            $encoded = @imagepng($image, null, 8);
            $mimeType = 'image/png';
        } else {
            $encoded = @imagejpeg($image, null, 82);
            $mimeType = 'image/jpeg';
        }
        $processedBytes = ob_get_clean();
        imagedestroy($image);

        if (!$encoded || !is_string($processedBytes) || $processedBytes === '') {
            throw new RuntimeException('Unable to encode a monochrome report image.');
        }

        return 'data:' . $mimeType . ';base64,' . base64_encode($processedBytes);
    }

    /** Read image bytes without following a remote URL. */
    private static function readImageBytes($source)
    {
        if (preg_match('/^data:image\/[^,]*,(.*)$/is', $source, $matches)) {
            $commaPosition = strpos($source, ',');
            $metadata = $commaPosition === false ? '' : substr($source, 0, $commaPosition);
            $payload = $matches[1];
            if (preg_match('/;base64(?:;|$)/i', $metadata)) {
                $payload = preg_replace('/\s+/', '', $payload);
                $decoded = base64_decode($payload, true);
            } else {
                $decoded = rawurldecode($payload);
            }
            return is_string($decoded) ? $decoded : null;
        }

        if (preg_match('/<svg(?:\s|>)/i', $source)) {
            return $source;
        }

        if (is_file($source) && is_readable($source)) {
            $contents = @file_get_contents($source);
            return is_string($contents) ? $contents : null;
        }

        // EMR image fields may store only a base64 payload without its MIME prefix.
        $base64Source = preg_replace('/\s+/', '', $source);
        $decoded = base64_decode($base64Source, true);
        if (is_string($decoded)
            && (preg_match('/<svg(?:\s|>)/i', $decoded) === 1
                || (function_exists('getimagesizefromstring') && @getimagesizefromstring($decoded)))) {
            return $decoded;
        }

        return null;
    }

    /** Recognize SVG markup before attempting GD decoding. */
    private static function isSvg($imageBytes)
    {
        return is_string($imageBytes) && preg_match('/<svg(?:\s|>)/i', $imageBytes) === 1;
    }

    /** Convert SVG paint colors to gray and reject nested/external image loads. */
    private static function grayscaleSvg($svg)
    {
        if (preg_match('~<image\b~i', $svg)
            || preg_match('~(?:href|xlink:href)\s*=\s*["\x27]\s*https?://~i', $svg)
            || preg_match('~url\(\s*["\x27]?\s*https?://~i', $svg)) {
            throw new RuntimeException('SVG report images cannot contain external or nested image resources.');
        }

        $svg = preg_replace_callback(
            '~(\b(?:fill|stroke|stop-color|flood-color|lighting-color|color)\s*=\s*)(["\x27])(.*?)\2~is',
            function ($matches) {
                return $matches[1] . $matches[2] . self::grayscaleSvgColor($matches[3]) . $matches[2];
            },
            $svg
        );
        $svg = preg_replace_callback(
            '~(\\b(?:fill|stroke|stop-color|flood-color|lighting-color|color)\\s*:\\s*)([^;}"\\x27]*)~i',
            function ($matches) {
                return $matches[1] . self::grayscaleSvgColor(trim($matches[2]));
            },
            $svg
        );

        return $svg;
    }

    /** Convert common SVG color forms to grayscale while preserving alpha. */
    private static function grayscaleSvgColor($color)
    {
        $color = trim($color);
        $lowerColor = strtolower($color);
        if (in_array($lowerColor, ['none', 'transparent', 'currentcolor', 'inherit', 'initial', 'unset', 'context-fill', 'context-stroke'], true)
            || strpos($lowerColor, 'url(') === 0
            || strpos($lowerColor, 'var(') === 0) {
            return $color;
        }

        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color, $matches)) {
            $hex = $matches[1];
            $alpha = null;
            if (strlen($hex) === 3 || strlen($hex) === 4) {
                $red = hexdec(str_repeat($hex[0], 2));
                $green = hexdec(str_repeat($hex[1], 2));
                $blue = hexdec(str_repeat($hex[2], 2));
                if (strlen($hex) === 4) {
                    $alpha = round(hexdec(str_repeat($hex[3], 2)) / 255, 3);
                }
            } else {
                $red = hexdec(substr($hex, 0, 2));
                $green = hexdec(substr($hex, 2, 2));
                $blue = hexdec(substr($hex, 4, 2));
                if (strlen($hex) === 8) {
                    $alpha = round(hexdec(substr($hex, 6, 2)) / 255, 3);
                }
            }

            $gray = (int) round(0.299 * $red + 0.587 * $green + 0.114 * $blue);
            return $alpha === null
                ? sprintf('#%02x%02x%02x', $gray, $gray, $gray)
                : sprintf('rgba(%d, %d, %d, %s)', $gray, $gray, $gray, $alpha);
        }

        if (preg_match('~^rgba?\\((.*)\\)$~i', $color, $matches)) {
            $components = preg_split('~\\s*,\\s*|\\s*/\\s*~', trim($matches[1]));
            if (is_array($components) && count($components) >= 3) {
                $channels = [];
                for ($index = 0; $index < 3; $index++) {
                    $component = trim($components[$index]);
                    $channels[] = strpos($component, '%') !== false
                        ? max(0, min(255, (float) $component * 2.55))
                        : max(0, min(255, (float) $component));
                }
                $gray = (int) round(0.299 * $channels[0] + 0.587 * $channels[1] + 0.114 * $channels[2]);
                if (isset($components[3])) {
                    $alpha = trim($components[3]);
                    return 'rgba(' . $gray . ', ' . $gray . ', ' . $gray . ', ' . $alpha . ')';
                }
                return 'rgb(' . $gray . ', ' . $gray . ', ' . $gray . ')';
            }
        }

        $namedColors = [
            'black' => 0,
            'white' => 255,
            'red' => 76,
            'green' => 75,
            'blue' => 29,
            'yellow' => 226,
            'orange' => 173,
            'purple' => 105,
            'pink' => 192,
            'brown' => 86,
            'cyan' => 179,
            'aqua' => 179,
            'magenta' => 105,
            'fuchsia' => 105,
            'lime' => 220,
            'navy' => 15,
            'teal' => 91,
            'olive' => 127,
            'maroon' => 38,
            'silver' => 192,
            'gray' => 128,
            'grey' => 128,
            'lightgray' => 211,
            'lightgrey' => 211,
            'darkgray' => 169,
            'darkgrey' => 169,
        ];
        $gray = isset($namedColors[$lowerColor]) ? $namedColors[$lowerColor] : 0;
        return sprintf('#%02x%02x%02x', $gray, $gray, $gray);
    }

    /** Resolve an application-hosted URL locally; never request it over HTTP. */
    private static function resolveLocalUrlPath($url)
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['path'])) {
            return null;
        }

        $allowedHosts = [];
        if (function_exists('config')) {
            try {
                $appUrl = config('app.url');
                $appHost = is_string($appUrl) ? parse_url($appUrl, PHP_URL_HOST) : null;
                if (is_string($appHost) && $appHost !== '') {
                    $allowedHosts[] = strtolower($appHost);
                }
            } catch (\Throwable $exception) {
                // The helper can be unit-tested without bootstrapping Laravel.
            }
        }
        if (function_exists('request')) {
            try {
                $requestHost = request()->getHost();
                if (is_string($requestHost) && $requestHost !== '') {
                    $allowedHosts[] = strtolower($requestHost);
                }
            } catch (\Throwable $exception) {
                // The image helper can also be used outside an HTTP request.
            }
        }

        if (!in_array(strtolower($parts['host']), array_unique($allowedHosts), true)) {
            return null;
        }

        $urlPath = rawurldecode($parts['path']);
        if (function_exists('config')) {
            $appUrl = config('app.url');
            $appPath = is_string($appUrl) ? parse_url($appUrl, PHP_URL_PATH) : null;
            $appPath = is_string($appPath) ? rtrim($appPath, '/') : '';
            if ($appPath !== '' && strpos($urlPath, $appPath . '/') === 0) {
                $urlPath = substr($urlPath, strlen($appPath));
            }
        }

        $storageUrl = function_exists('config') ? config('filesystems.disks.public.url') : null;
        $storagePrefix = is_string($storageUrl) ? parse_url($storageUrl, PHP_URL_PATH) : null;
        $storagePrefix = is_string($storagePrefix) ? rtrim($storagePrefix, '/') : '/storage';

        if ($storagePrefix !== '' && strpos($urlPath, $storagePrefix . '/') === 0) {
            $root = function_exists('storage_path') ? storage_path('app/public') : null;
            $relativePath = substr($urlPath, strlen($storagePrefix) + 1);
        } else {
            $root = function_exists('public_path') ? public_path() : null;
            $relativePath = ltrim($urlPath, '/');
        }

        if (!is_string($root) || $root === '' || $relativePath === '' || strpos($relativePath, "\0") !== false) {
            return null;
        }

        $rootPath = realpath($root);
        $candidatePath = realpath($root . DIRECTORY_SEPARATOR . $relativePath);
        if ($rootPath === false || $candidatePath === false || !is_file($candidatePath) || !is_readable($candidatePath)) {
            return null;
        }

        $rootPrefix = rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($candidatePath !== $rootPath && strpos($candidatePath, $rootPrefix) !== 0) {
            return null;
        }

        return $candidatePath;
    }

    /** Detect transparency while keeping the scan bounded for large images. */
    private static function hasTransparency($image, $width, $height)
    {
        if (imagecolortransparent($image) >= 0) {
            return true;
        }

        if (!imageistruecolor($image)) {
            return false;
        }

        $stepX = max(1, (int) floor($width / 100));
        $stepY = max(1, (int) floor($height / 100));
        for ($y = 0; $y < $height; $y += $stepY) {
            for ($x = 0; $x < $width; $x += $stepX) {
                $rgba = imagecolorat($image, $x, $y);
                if ((($rgba >> 24) & 0x7f) > 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
