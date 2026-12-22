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

    /**
     * Mapping token nama ke folder koleksi 100 variasi tanda tangan dari Google Drive
     * ("tanda tangan asli.zip" / 0378.pdf) yang disimpan di resources/ttd-salinan/.
     */
    private const SALINAN_POOL_BY_TOKEN = [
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

    /** Nonaktif secara bawaan agar Rekam Medis asli selalu memakai ttd standar. */
    private static $salinanPoolEnabled = false;

    /** Return the default signature image when the doctor's name matches. */
    public static function forName($doctorName)
    {
        if (self::$salinanPoolEnabled) {
            $salinanSignature = self::randomSalinanPathForName($doctorName);
            if ($salinanSignature !== null) {
                return $salinanSignature;
            }
        }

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

    /** Aktifkan pengambilan ttd acak khusus proses Salinan Rekam Medis. */
    public static function enableSalinanRandomPool()
    {
        self::$salinanPoolEnabled = true;
    }

    /** Nonaktifkan kembali agar tidak mempengaruhi render Rekam Medis lainnya. */
    public static function disableSalinanRandomPool()
    {
        self::$salinanPoolEnabled = false;
    }

    /** Apakah mode ttd acak untuk Salinan Rekam Medis sedang aktif. */
    public static function isSalinanRandomPoolEnabled()
    {
        return self::$salinanPoolEnabled;
    }

    /** Direktori lokal berisi 18 folder koleksi tanda tangan (100 variasi per orang). */
    public static function salinanPoolDirectory()
    {
        if (function_exists('app')) {
            try {
                $app = app();
                if (is_object($app) && method_exists($app, 'resourcePath')) {
                    return rtrim((string) $app->resourcePath('ttd-salinan'), DIRECTORY_SEPARATOR);
                }
            } catch (\Throwable $exception) {
                // Fallback ke path relatif file ini saat dijalankan di unit test tanpa aplikasi Laravel.
            }
        }

        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'ttd-salinan';
    }

    /** Cari slug folder tanda tangan milik orang pada nama yang diberikan, atau null bila tidak tersedia di link. */
    public static function salinanPoolFolderForName($name)
    {
        $nameTokens = self::nameTokens($name);
        if (empty($nameTokens)) {
            return null;
        }

        foreach (self::SALINAN_POOL_BY_TOKEN as $token => $folderSlug) {
            if (in_array($token, $nameTokens, true)) {
                return $folderSlug;
            }
        }

        return null;
    }

    /**
     * Ambil satu file PNG tanda tangan secara acak milik orang yang sesuai nama.
     * Mengembalikan path file lokal absolut, atau null bila orangnya tidak ada dalam 18 folder link.
     */
    public static function randomSalinanPathForName($name)
    {
        $folderSlug = self::salinanPoolFolderForName($name);
        if ($folderSlug === null || !preg_match('/^[A-Za-z0-9_]+$/', $folderSlug)) {
            return null;
        }

        $folderPath = self::salinanPoolDirectory() . DIRECTORY_SEPARATOR . $folderSlug;
        if (!is_dir($folderPath) || !is_readable($folderPath)) {
            return null;
        }

        $files = glob($folderPath . DIRECTORY_SEPARATOR . '*.png');
        if (!is_array($files) || empty($files)) {
            return null;
        }

        $candidates = [];
        foreach ($files as $filePath) {
            $baseName = basename($filePath);
            if (preg_match('/^[A-Za-z0-9_]+_\d{3}_r\d{2}c\d{2}\.png$/', $baseName)
                && is_file($filePath)
                && is_readable($filePath)) {
                $candidates[] = $filePath;
            }
        }

        if (empty($candidates)) {
            return null;
        }

        $picked = $candidates[random_int(0, count($candidates) - 1)];
        $resolved = realpath($picked);

        return $resolved !== false ? $resolved : $picked;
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
