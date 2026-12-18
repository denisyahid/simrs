<?php

namespace App\Services;

/**
 * Embeds trusted local report images directly into rendered HTML so Dompdf
 * does not need to resolve filesystem or asset URLs while building a PDF.
 */
class ReportImageDataUri
{
    /** Return a data URI for a supported local image, or null if it is unavailable. */
    public static function fromPath($path)
    {
        if (!is_string($path) || trim($path) === '') {
            return null;
        }

        $path = realpath($path);
        if ($path === false || !is_file($path) || !is_readable($path)) {
            return null;
        }

        $mimeTypes = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
        ];
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!isset($mimeTypes[$extension])) {
            return null;
        }

        $contents = @file_get_contents($path);
        if (!is_string($contents) || $contents === '') {
            return null;
        }

        return 'data:' . $mimeTypes[$extension] . ';base64,' . base64_encode($contents);
    }

    /**
     * Downsample and re-encode a trusted local PNG/JPEG or image data URI.
     * Transparency is preserved for PNG signatures; JPEG scans stay in color.
     */
    public static function optimize($source, $maxDimension = 1200, $quality = 84)
    {
        if (!is_string($source) || trim($source) === '') {
            return null;
        }

        $source = trim($source);
        $imageBytes = null;
        if (preg_match('~^data:(image/(?:png|jpe?g));base64,([A-Za-z0-9+/=\s]+)$~i', $source, $matches)) {
            $imageBytes = base64_decode(preg_replace('/\s+/', '', $matches[2]), true);
        } elseif (is_file($source) && is_readable($source)) {
            $imageBytes = @file_get_contents($source);
        } else {
            return $source;
        }

        if (!is_string($imageBytes)
            || $imageBytes === ''
            || !function_exists('getimagesizefromstring')
            || !function_exists('imagecreatefromstring')
            || !function_exists('imagepng')
            || !function_exists('imagejpeg')) {
            return $source;
        }

        $imageInfo = @getimagesizefromstring($imageBytes);
        if (!is_array($imageInfo)
            || empty($imageInfo[0])
            || empty($imageInfo[1])
            || !in_array($imageInfo['mime'] ?? '', ['image/png', 'image/jpeg'], true)) {
            return $source;
        }

        $image = @imagecreatefromstring($imageBytes);
        if (!$image) {
            return $source;
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        $maxDimension = max(1, (int) $maxDimension);
        $scale = min(1, $maxDimension / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        if ($targetWidth !== $width || $targetHeight !== $height) {
            if (!function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')) {
                imagedestroy($image);
                return $source;
            }

            $resizedImage = imagecreatetruecolor($targetWidth, $targetHeight);
            if (!$resizedImage) {
                imagedestroy($image);
                return $source;
            }

            imagealphablending($resizedImage, false);
            imagesavealpha($resizedImage, true);
            $transparent = imagecolorallocatealpha($resizedImage, 0, 0, 0, 127);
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

        ob_start();
        if ($imageInfo['mime'] === 'image/png') {
            imagesavealpha($image, true);
            $encoded = @imagepng($image, null, 8);
        } else {
            $quality = max(40, min(95, (int) $quality));
            $encoded = @imagejpeg($image, null, $quality);
        }
        $optimizedBytes = ob_get_clean();
        imagedestroy($image);

        if (!$encoded
            || !is_string($optimizedBytes)
            || $optimizedBytes === ''
            || strlen($optimizedBytes) >= strlen($imageBytes)) {
            return $source;
        }

        return 'data:' . $imageInfo['mime'] . ';base64,' . base64_encode($optimizedBytes);
    }
}
