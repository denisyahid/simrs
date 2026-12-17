<?php

namespace App\Services;

/** Resolves one fixed-size stamp scan; report controllers add rotation only. */
class ReportStampImage
{
    private const STAMPS = [
        'laboratory' => [
            'fallback' => 'img/laboratory-stamp.png',
        ],
        'radiology' => [
            'fallback' => 'img/radiology-stamp.png',
            'monochrome_fallback' => 'img/radiology-stamp-report-bw.png',
        ],
    ];

    /** Return the deterministic stamp source used at the report's fixed CSS size. */
    public static function forType($type, $monochrome = false)
    {
        if (!is_string($type)) {
            return null;
        }

        $type = strtolower(trim($type));
        if (!isset(self::STAMPS[$type])) {
            return null;
        }

        $stamp = self::STAMPS[$type];
        $fallback = $monochrome && isset($stamp['monochrome_fallback'])
            ? $stamp['monochrome_fallback']
            : $stamp['fallback'];
        $fallbackPath = public_path($fallback);

        return is_file($fallbackPath) && is_readable($fallbackPath) ? $fallbackPath : null;
    }
}
