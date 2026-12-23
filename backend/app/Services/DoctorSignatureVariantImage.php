<?php

namespace App\Services;

/**
 * Selects one of the bundled demo signature scans from the matching signer folder.
 * The legacy DoctorSignatureImage resolver is intentionally left unchanged.
 */
class DoctorSignatureVariantImage
{
    private const SIGNER_FOLDERS = [
        'dicky' => '01_dr_Dicky_Radiologi',
        'richard' => '02_dr_Richard_Laboratorium',
        'yayu' => '03_dr_Yayu',
        'yanuar' => '03_dr_Yayu',
        'deden' => '04_dr_Deden',
        'sandi' => '05_dr_Sandi',
        'asih' => '06_dr_Asih',
        'ferry' => '07_dr_Ferry',
        'hendi' => '08_dr_Hendi',
        'peri' => '08_dr_Hendi',
        'neng' => '09_dr_Neng',
        'kevin' => '10_dr_Kevin',
        'nailah' => '11_Nailah',
        'reja' => '12_Reja',
        'sylvana' => '13_Sylvana',
        'nanda' => '14_Nanda',
        'ananda' => '14_Nanda',
        'atep' => '15_Atep',
        'rizki' => '16_Rizki',
        'pandi' => '17_Pandi',
        'panji' => '18_Panji',
    ];

    /** Return signer-specific linear display scales for the demo Resume overlay. */
    public static function displayScaleForName($signerName)
    {
        $folderName = self::matchingFolderForName($signerName);
        if ($folderName === '13_Sylvana') {
            return 0.7;
        }
        if ($folderName === '12_Reja') {
            return 0.8;
        }

        return 1.0;
    }

    /** Return a random image from the matching owner's complete 100-image pool. */
    public static function forName($signerName)
    {
        $folderName = self::matchingFolderForName($signerName);
        if ($folderName === null) {
            return null;
        }
        $directory = public_path('img/doctor-signatures-v2/' . $folderName);
        $signaturePaths = glob($directory . '/*.png');
        if (!is_array($signaturePaths) || count($signaturePaths) !== 100) {
            return null;
        }

        sort($signaturePaths, SORT_NATURAL | SORT_FLAG_CASE);
        $signaturePath = $signaturePaths[random_int(0, count($signaturePaths) - 1)];
        if (!is_file($signaturePath) || !is_readable($signaturePath)) {
            return null;
        }

        return ReportImageDataUri::fromPath($signaturePath);
    }

    /** Return one matching pool folder, or null when the signer is unknown or ambiguous. */
    private static function matchingFolderForName($signerName)
    {
        $nameTokens = self::nameTokens($signerName);
        if (empty($nameTokens)) {
            return null;
        }

        $matchedFolders = [];
        foreach (self::SIGNER_FOLDERS as $nameToken => $folderName) {
            if (in_array($nameToken, $nameTokens, true)) {
                $matchedFolders[$folderName] = true;
            }
        }

        // Do not guess if a supplied name matches more than one signer.
        return count($matchedFolders) === 1 ? key($matchedFolders) : null;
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
