<?php

namespace App\Services;

/** Resolves a random supplied stamp scan for report rendering. */
class ReportStampImage
{
    private const VARIANT_COUNT = 50;

    private const STAMPS = [
        'laboratory' => [
            'directory' => 'Cap_RSUD_Laboratorium_50',
            'prefix' => 'cap_rsud_malangbong_laboratorium',
            'fallback' => 'img/laboratory-stamp.png',
        ],
        'radiology' => [
            'directory' => 'Cap_RSUD_Radiologi_50',
            'prefix' => 'cap_rsud_malangbong_radiologi',
            'fallback' => 'img/radiology-stamp.png',
            'monochrome_fallback' => 'img/radiology-stamp-report-bw.png',
        ],
    ];

    /** Return a random stamp variant, falling back to the existing report stamp. */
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
        $variantPath = public_path(
            'img/report-stamps/variants/' . $stamp['directory'] . '/'
                . $stamp['prefix'] . '_' . random_int(1, self::VARIANT_COUNT) . '.png'
        );
        if (is_file($variantPath) && is_readable($variantPath)) {
            return $variantPath;
        }

        $fallback = $monochrome && isset($stamp['monochrome_fallback'])
            ? $stamp['monochrome_fallback']
            : $stamp['fallback'];
        $fallbackPath = public_path($fallback);

        return is_file($fallbackPath) && is_readable($fallbackPath) ? $fallbackPath : null;
    }
}
