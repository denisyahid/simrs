<?php

namespace App\Services;

/**
 * Resolves one of the supplied signature scans using a name token from the EMR.
 */
class DoctorSignatureImage
{
    private const VARIANT_COUNT = 50;

    private const SIGNATURES = [
        'adrina' => [
            'fallback' => 'adrina.png',
            'directory' => 'Adrina_50',
            'prefix' => 'adrina',
        ],
        'azri' => [
            'fallback' => 'adrina.png',
            'directory' => 'Adrina_50',
            'prefix' => 'adrina',
        ],
        'asih' => [
            'fallback' => 'dr-asih.png',
            'directory' => 'dr_Asih_50',
            'prefix' => 'dr.asih',
        ],
        'deden' => [
            'fallback' => 'dr-deden.png',
            'directory' => 'dr_Deden_50',
            'prefix' => 'dr.deden',
        ],
        'atep' => [
            'fallback' => 'atep.png',
            'directory' => 'Atep_50',
            'prefix' => 'atep',
        ],
        'ferry' => [
            'fallback' => 'dr-ferry.png',
            'directory' => 'dr_Ferry_50',
            'prefix' => 'dr.ferry',
        ],
        'hendi' => [
            'fallback' => 'dr-hendi.png',
            'directory' => 'dr_Hendi_50',
            'prefix' => 'dr.hendi',
        ],
        'kevin' => [
            'fallback' => 'dr-kevin.png',
            'directory' => 'dr_Kevin_50',
            'prefix' => 'dr.kevin',
        ],
        'neng' => [
            'fallback' => 'dr-neng.png',
            'directory' => 'dr_Neng_50',
            'prefix' => 'dr.neng',
        ],
        'sandi' => [
            'fallback' => 'dr-sandi.png',
            'directory' => 'dr_Sandi_50',
            'prefix' => 'dr.sandi',
        ],
        'sylvana' => [
            'fallback' => 'dr-sandi.png',
            'directory' => 'dr_Sandi_50',
            'prefix' => 'dr.sandi',
        ],
        'yayu' => [
            'fallback' => 'dr-yayu.png',
            'directory' => 'dr_Yayu_100',
            'prefix' => 'dr.yayu',
        ],
        'dicky' => [
            'fallback' => 'dr-dicky-radiologi.png',
            'directory' => 'dr_Dicky_Radiologi_50',
            'prefix' => 'dr.dicky_radiologi',
        ],
        'firdaus' => [
            'fallback' => 'firdaus.png',
            'directory' => 'Firdaus_50',
            'prefix' => 'firdaus',
        ],
        'nanda' => [
            'fallback' => 'nanda.png',
            'directory' => 'Nanda_50',
            'prefix' => 'nanda',
        ],
        'pandi' => [
            'fallback' => 'pandi.png',
            'directory' => 'Pandi_50',
            'prefix' => 'pandi',
        ],
        'panji' => [
            'fallback' => 'panji.png',
            'directory' => 'Panji_50',
            'prefix' => 'panji',
        ],
        'reja' => [
            'fallback' => 'reja.png',
            'directory' => 'Reja_50',
            'prefix' => 'reja',
        ],
        'rizki' => [
            'fallback' => 'rizki.png',
            'directory' => 'Rizki_50',
            'prefix' => 'rizki',
        ],
        'richard' => [
            'fallback' => 'dr-richard-laboratorium.png',
            'directory' => 'dr_Richard_Laboratorium_50',
            'prefix' => 'dr.richard_laboratorium',
        ],
    ];

    /** Return a random signature variant, falling back to the original image if needed. */
    public static function forName($doctorName)
    {
        if (!is_string($doctorName) && !is_numeric($doctorName)) {
            return null;
        }

        $normalizedName = function_exists('mb_strtolower')
            ? mb_strtolower(trim((string) $doctorName), 'UTF-8')
            : strtolower(trim((string) $doctorName));
        $nameTokens = preg_split('/[^\p{L}\p{N}]+/u', $normalizedName, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($nameTokens) || empty($nameTokens)) {
            return null;
        }

        foreach (self::SIGNATURES as $nameToken => $signature) {
            if (!in_array($nameToken, $nameTokens, true)) {
                continue;
            }

            $variantPath = public_path(
                'img/doctor-signatures/variants/' . $signature['directory'] . '/'
                    . $signature['prefix'] . '_' . random_int(1, self::VARIANT_COUNT) . '.png'
            );
            if (is_file($variantPath) && is_readable($variantPath)) {
                return $variantPath;
            }

            $fallbackPath = public_path('img/doctor-signatures/' . $signature['fallback']);
            if (is_file($fallbackPath) && is_readable($fallbackPath)) {
                return $fallbackPath;
            }
        }

        return null;
    }
}
