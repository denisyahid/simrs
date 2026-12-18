<?php

namespace App\Services;

/**
 * Resolves the supplied default signature scan using a name token from the EMR.
 */
class DoctorSignatureImage
{
    private const SIGNATURES = [
        'adrina' => 'adrina.png',
        'azri' => 'adrina.png',
        'asih' => 'dr-asih.png',
        'deden' => 'dr-deden.png',
        'atep' => 'atep.png',
        'ferry' => 'dr-ferry.png',
        'hendi' => 'dr-hendi.png',
        'peri' => 'dr-hendi.png',
        'kevin' => 'dr-kevin.png',
        'neng' => 'dr-neng.png',
        'sandi' => 'dr-sandi.png',
        'sylvana' => 'dr-sandi.png',
        'yayu' => 'dr-yayu.png',
        'yanuar' => 'dr-yayu.png',
        'dicky' => 'dr-dicky-radiologi.png',
        'firdaus' => 'firdaus.png',
        'nailah' => 'nailah.png',
        'ananda' => 'nanda.png',
        'nanda' => 'nanda.png',
        'pandi' => 'pandi.png',
        'panji' => 'panji.png',
        'reja' => 'reja.png',
        'rizki' => 'rizki.png',
        'richard' => 'dr-richard-laboratorium.png',
    ];

    /** Return the default signature image when the doctor's name matches. */
    public static function forName($doctorName)
    {
        $nameTokens = self::nameTokens($doctorName);
        if (empty($nameTokens)) {
            return null;
        }

        foreach (self::SIGNATURES as $nameToken => $filename) {
            if (!in_array($nameToken, $nameTokens, true)) {
                continue;
            }

            $path = public_path('img/doctor-signatures/' . $filename);
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /** Return the bundled-signature owner for referral-specific doctor aliases. */
    public static function referralAliasFor($doctorName)
    {
        $nameTokens = self::nameTokens($doctorName);
        if (in_array('yanuar', $nameTokens, true)) {
            return 'Yayu';
        }
        if (in_array('peri', $nameTokens, true)) {
            return 'Hendi';
        }

        return null;
    }

    /** Resolve the laboratory signature using the shared doctor-name mapping. */
    public static function forLaboratoryName($name)
    {
        return self::forName($name);
    }

    /** Split a supplied name into case-insensitive Unicode alphanumeric tokens. */
    private static function nameTokens($name)
    {
        if (!is_string($name) && !is_numeric($name)) {
            return [];
        }

        $normalizedName = function_exists('mb_strtolower')
            ? mb_strtolower(trim((string) $name), 'UTF-8')
            : strtolower(trim((string) $name));
        $nameTokens = preg_split('/[^\p{L}\p{N}]+/u', $normalizedName, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($nameTokens) ? $nameTokens : [];
    }
}
