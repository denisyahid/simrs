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
}
