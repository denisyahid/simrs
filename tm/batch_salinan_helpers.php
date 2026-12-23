<?php
/**
 * Helpers for the TM page's sequential current-page Rekam Medis Salinan ZIP export.
 * This mirrors the Rekam Medis batch flow (batch_rekam_medis_helpers.php), but
 * every PDF is fetched from the salinan endpoint emr/cetak-salinan-rekam-medis
 * (SALINAN watermark + random signature pool, filename SALINAN-<nosep>.pdf
 * from the backend) instead of emr/cetak-all-rekam-medis.
 * Job state and PDF archives are kept outside the document root, in their own
 * root directory and session namespace so they never collide with the
 * Rekam Medis / Resume batches.
 *
 * Patient eligibility follows the per-row "Rekam Medis Salinan" button: every
 * patient on the current filtered page that has a registration number and a
 * pendaftaran record (norec_pd). There is no penjamin/SEP gate, exactly like
 * the single salinan button.
 *
 * This file only defines functions and is safe to include from tests.
 */
require_once __DIR__ . '/batch_rekam_medis_helpers.php';

function tmSalinanJsonResponse($payload, $status = 200)
{
    if (!headers_sent()) {
        http_response_code((int) $status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('X-Content-Type-Options: nosniff');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function tmSalinanApiBaseUrl()
{
    $apiBase = getenv('SIMRS_EMR_API_BASE');
    if (!is_string($apiBase) || trim($apiBase) === '') {
        $apiBase = 'http://192.168.22.251:8002/service';
    }
    $apiBase = rtrim(trim($apiBase), '/');
    if (!preg_match('~^https?://~i', $apiBase)) {
        return false;
    }
    if (!preg_match('~/service$~i', $apiBase)) {
        $apiBase .= '/service';
    }
    return $apiBase;
}

function tmSalinanNormalizeSep($value)
{
    $sep = trim((string) ($value ?? ''));
    if (in_array(strtoupper($sep), array('', '-', 'NULL', 'N/A'), true)) {
        return '';
    }
    return $sep;
}

/**
 * Extract unique salinan patients from the current page rows.
 * Mirrors the per-row Rekam Medis Salinan button: a patient is printable when
 * both noregistrasi and norec_pd are present (token is checked separately).
 * Duplicate rows of the same pendaftaran are merged, preferring a real SEP.
 */
function tmSalinanExtractPatients($rows)
{
    $byRegistration = array();
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $registrationId = trim((string) ($row['norec_pd'] ?? $row['id_registrasi'] ?? ''));
        $registrationNumber = trim((string) ($row['noregistrasi'] ?? ''));
        if ($registrationId === '' || $registrationNumber === '') {
            continue;
        }

        $sepNumber = tmSalinanNormalizeSep($row['nosep'] ?? '');
        $bangsa = trim((string) ($row['bangsa'] ?? 'WNI'));
        $namaPasien = trim((string) ($row['namapasien'] ?? $row['nama_pasien'] ?? 'Pasien'));
        if ($namaPasien === '') {
            $namaPasien = 'Pasien';
        }

        if (!isset($byRegistration[$registrationId])) {
            $byRegistration[$registrationId] = array(
                'norec_pd' => $registrationId,
                'noregistrasi' => $registrationNumber,
                'nama_pasien' => $namaPasien,
                'nosep' => $sepNumber,
                'bangsa' => $bangsa !== '' ? $bangsa : 'WNI',
            );
        } elseif ($byRegistration[$registrationId]['nosep'] === '' && $sepNumber !== '') {
            $byRegistration[$registrationId]['nosep'] = $sepNumber;
        }
    }

    return array_values($byRegistration);
}

/** Query parameters for the Rekam Medis Salinan PDF on port 8002 (token goes in the header). */
function tmSalinanBuildPdfParams($patient, $userCetak, $kdProfile)
{
    return array(
        'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
        'norec_pd' => (string) ($patient['norec_pd'] ?? ''),
        'user' => (string) $userCetak,
        'kdprofile' => (int) $kdProfile,
        'bangsa' => !empty($patient['bangsa']) ? (string) $patient['bangsa'] : 'WNI',
    );
}

function tmSalinanBuildPdfUrl($apiBase, $patient, $userCetak, $kdProfile)
{
    $params = tmSalinanBuildPdfParams($patient, $userCetak, $kdProfile);
    return rtrim((string) $apiBase, '/') . '/emr/cetak-salinan-rekam-medis?' . http_build_query($params);
}

/** Fetch one Rekam Medis Salinan PDF from port 8002 for one patient. */
function tmSalinanFetchPdf($patient, $token, $userCetak, $kdProfile, &$contentDisposition, &$errorMessage)
{
    if (!function_exists('curl_init')) {
        $errorMessage = 'Ekstensi cURL tidak tersedia pada server TM.';
        return false;
    }
    if (!is_string($token) || trim($token) === '' || preg_match('/[\r\n]/', $token)) {
        $errorMessage = 'Token cetak tidak tersedia atau tidak valid.';
        return false;
    }

    $apiBase = tmSalinanApiBaseUrl();
    if ($apiBase === false) {
        $errorMessage = 'Konfigurasi alamat backend EMR tidak valid.';
        return false;
    }

    $url = tmSalinanBuildPdfUrl($apiBase, $patient, $userCetak, $kdProfile);
    $contentDisposition = '';
    $ch = curl_init($url);
    if ($ch === false) {
        $errorMessage = 'Koneksi ke backend EMR tidak dapat disiapkan.';
        return false;
    }
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 600,
        CURLOPT_HTTPHEADER => array(
            'Accept: application/pdf',
            'token: ' . trim($token),
            'skip_encrypt: true',
        ),
        CURLOPT_HEADERFUNCTION => function ($curl, $headerLine) use (&$contentDisposition) {
            if (stripos($headerLine, 'Content-Disposition:') === 0) {
                $contentDisposition = trim(substr($headerLine, strlen('Content-Disposition:')));
            }
            return strlen($headerLine);
        },
    ));

    $pdfContents = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if (!is_string($pdfContents)) {
        $errorMessage = $curlError !== '' ? 'Backend EMR tidak dapat dihubungi.' : 'Backend EMR tidak mengembalikan file PDF.';
        return false;
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        $errorMessage = 'Backend EMR gagal membuat PDF Salinan (HTTP ' . $httpCode . ').';
        return false;
    }
    if (strncmp($pdfContents, '%PDF-', 5) !== 0) {
        $errorMessage = 'Respons backend EMR bukan file PDF yang valid.';
        return false;
    }

    $errorMessage = '';
    return $pdfContents;
}

/**
 * Filename inside the ZIP. The salinan endpoint sends
 * Content-Disposition: inline; filename="SALINAN-<nosep>.pdf" (or
 * SALINAN-rekam-medis-<noregistrasi>.pdf without a SEP), so that header wins —
 * except the "SALINAN-" prefix is dropped for the batch ZIP entries
 * (e.g. SALINAN-0121R0101226V000693.pdf becomes 0121R0101226V000693.pdf).
 * The single salinan download outside this batch keeps its SALINAN- name.
 * Fallbacks mirror the backend naming (without the prefix) when no header
 * filename is available.
 */
function tmSalinanPdfFilename($contentDisposition, $patient)
{
    $headerFilename = '';
    if (is_string($contentDisposition)
        && preg_match('/filename\s*=\s*(?:"([^"]+)"|([^;]+))/i', $contentDisposition, $matches)) {
        $headerFilename = trim(isset($matches[1]) && $matches[1] !== '' ? $matches[1] : ($matches[2] ?? ''));
    }
    $headerFilename = preg_replace('/^SALINAN-/i', '', $headerFilename, 1);

    $sepNumber = tmSalinanNormalizeSep($patient['nosep'] ?? '');
    if ($sepNumber !== '') {
        $fallback = $sepNumber;
    } else {
        $fallback = 'rekam-medis-' . (string) ($patient['noregistrasi'] ?? '');
    }

    $base = tmBatchSafeFilenameBase($headerFilename, $fallback);
    return $base . '.pdf';
}

/* ==========================================================================
 * Batch job state & ZIP storage (job data lives outside the document root).
 * ========================================================================== */

function tmSalinanRootDirectory()
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'tm-rekam-medis-salinan-batch';
}

function tmSalinanJobDirectory($jobId)
{
    if (!tmBatchJobIdIsValid($jobId)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'ID proses ekspor salinan tidak valid.'), 400);
    }
    return tmSalinanRootDirectory() . DIRECTORY_SEPARATOR . $jobId;
}

function tmSalinanDeleteJobDirectory($jobDirectory)
{
    if (!is_dir($jobDirectory) || is_link($jobDirectory)) {
        return;
    }
    foreach (glob($jobDirectory . DIRECTORY_SEPARATOR . '*') ?: array() as $file) {
        if (is_file($file) || is_link($file)) {
            @unlink($file);
        }
    }
    @rmdir($jobDirectory);
}

function tmSalinanCleanupExpiredJobs()
{
    $root = tmSalinanRootDirectory();
    if (!is_dir($root)) {
        return;
    }
    $expireBefore = time() - (24 * 60 * 60);
    foreach (glob($root . DIRECTORY_SEPARATOR . '*') ?: array() as $directory) {
        if (!is_dir($directory) || is_link($directory)) {
            continue;
        }
        if (!tmBatchJobIdIsValid(basename($directory))) {
            continue;
        }
        $modifiedAt = @filemtime($directory);
        if ($modifiedAt !== false && $modifiedAt < $expireBefore) {
            tmSalinanDeleteJobDirectory($directory);
        }
    }
}

function tmSalinanStartSession()
{
    if (session_status() !== PHP_SESSION_ACTIVE && !@session_start()) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Sesi ekspor salinan tidak dapat dibuat. Muat ulang halaman dan coba kembali.'), 500);
    }
}

function tmSalinanAuthorizedJob($jobId)
{
    if (!tmBatchJobIdIsValid($jobId)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'ID proses ekspor salinan tidak valid.'), 400);
    }
    tmSalinanStartSession();
    if (empty($_SESSION['tm_rekam_medis_salinan_jobs'][$jobId])) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Proses ekspor salinan tidak ditemukan atau sesi sudah berakhir.'), 404);
    }

    $directory = tmSalinanJobDirectory($jobId);
    $statePath = $directory . DIRECTORY_SEPARATOR . 'job.json';
    if (!is_dir($directory) || !is_file($statePath)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Data proses ekspor salinan sudah tidak tersedia.'), 404);
    }
    $state = json_decode((string) @file_get_contents($statePath), true);
    if (!is_array($state)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Data proses ekspor salinan tidak dapat dibaca.'), 500);
    }
    return array($directory, $state);
}

function tmSalinanSaveState($directory, $state)
{
    $statePath = $directory . DIRECTORY_SEPARATOR . 'job.json';
    $temporaryPath = $statePath . '.tmp';
    $encoded = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if (!is_string($encoded) || file_put_contents($temporaryPath, $encoded, LOCK_EX) !== strlen($encoded)) {
        @unlink($temporaryPath);
        throw new RuntimeException('Status proses ekspor salinan tidak dapat disimpan.');
    }
    @chmod($temporaryPath, 0600);
    if (!@rename($temporaryPath, $statePath)) {
        @unlink($temporaryPath);
        throw new RuntimeException('Status proses ekspor salinan tidak dapat diperbarui.');
    }
    @chmod($statePath, 0600);
    @touch($directory);
}

function tmSalinanRecordFailure($directory, &$state, $index, $message)
{
    $patient = $state['patients'][$index] ?? array();
    $state['failures'][] = array(
        'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
        'nama_pasien' => (string) ($patient['nama_pasien'] ?? 'Pasien'),
        'message' => substr(trim((string) $message), 0, 500),
    );
    $state['next_index'] = $index + 1;
    tmSalinanSaveState($directory, $state);
}

function tmSalinanCreateJob($patients, $dateFolder)
{
    if (!class_exists('ZipArchive')) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Ekstensi ZIP tidak tersedia pada server TM.'), 501);
    }
    if (empty($patients)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Tidak ada pasien yang memenuhi syarat tombol Rekam Medis Salinan pada halaman ini.'), 422);
    }

    $root = tmSalinanRootDirectory();
    if (is_link($root)
        || (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root))
        || !is_dir($root)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Folder sementara ekspor salinan tidak dapat dibuat dengan aman.'), 500);
    }
    @chmod($root, 0700);
    $rootPermissions = @fileperms($root);
    if ($rootPermissions === false || ($rootPermissions & 0077) !== 0) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Folder sementara ekspor salinan tidak memiliki izin aman.'), 500);
    }
    tmSalinanCleanupExpiredJobs();
    tmSalinanStartSession();

    try {
        $jobId = bin2hex(random_bytes(16));
    } catch (Throwable $exception) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'ID proses ekspor salinan tidak dapat dibuat.'), 500);
    }
    $directory = $root . DIRECTORY_SEPARATOR . $jobId;
    if (!@mkdir($directory, 0700)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Folder proses ekspor salinan tidak dapat dibuat.'), 500);
    }
    @chmod($directory, 0700);

    $zipFilename = 'Rekam_Medis_Salinan_' . $dateFolder . '.zip';
    $zipPath = $directory . DIRECTORY_SEPARATOR . 'archive.zip';
    $zip = new ZipArchive();
    $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zipPrepared = $openResult === true;
    if ($zipPrepared) {
        $directoryAdded = $zip->addEmptyDir($dateFolder);
        $zipClosed = $zip->close();
        $zipPrepared = $directoryAdded && $zipClosed;
    }
    if (!$zipPrepared) {
        tmSalinanDeleteJobDirectory($directory);
        tmSalinanJsonResponse(array('success' => false, 'message' => 'File ZIP Salinan tidak dapat disiapkan.'), 500);
    }
    @chmod($zipPath, 0600);

    $state = array(
        'created_at' => time(),
        'date_folder' => $dateFolder,
        'zip_filename' => $zipFilename,
        'patients' => array_values($patients),
        'next_index' => 0,
        'successes' => array(),
        'failures' => array(),
        'completed' => false,
    );
    try {
        tmSalinanSaveState($directory, $state);
    } catch (Throwable $exception) {
        tmSalinanDeleteJobDirectory($directory);
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Data proses ekspor salinan tidak dapat disimpan.'), 500);
    }

    if (!isset($_SESSION['tm_rekam_medis_salinan_jobs']) || !is_array($_SESSION['tm_rekam_medis_salinan_jobs'])) {
        $_SESSION['tm_rekam_medis_salinan_jobs'] = array();
    }
    $_SESSION['tm_rekam_medis_salinan_jobs'][$jobId] = time();
    session_write_close();

    return array(
        'success' => true,
        'job_id' => $jobId,
        'total' => count($patients),
        'date_folder' => $dateFolder,
        'zip_filename' => $zipFilename,
        'patients' => array_values($patients),
    );
}

function tmSalinanHandleAction($action, $input, $userCetak, $kdProfile)
{
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($action === 'batch_salinan_download') {
        if ($method !== 'GET') {
            tmSalinanJsonResponse(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
        }
        $jobId = isset($_GET['job_id']) ? (string) $_GET['job_id'] : '';
        list($directory, $state) = tmSalinanAuthorizedJob($jobId);
        if (empty($state['completed'])) {
            tmSalinanJsonResponse(array('success' => false, 'message' => 'ZIP Salinan belum selesai dibuat.'), 409);
        }
        $zipPath = $directory . DIRECTORY_SEPARATOR . 'archive.zip';
        if (!is_file($zipPath) || filesize($zipPath) <= 0) {
            tmSalinanJsonResponse(array('success' => false, 'message' => 'File ZIP Salinan tidak ditemukan.'), 404);
        }
        $filename = basename((string) ($state['zip_filename'] ?? 'Rekam_Medis_Salinan.zip'));
        unset($_SESSION['tm_rekam_medis_salinan_jobs'][$jobId]);
        session_write_close();
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        ignore_user_abort(true);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($zipPath));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        readfile($zipPath);
        tmSalinanDeleteJobDirectory($directory);
        exit;
    }

    if ($method !== 'POST') {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
    }
    $jobId = isset($input['job_id']) ? (string) $input['job_id'] : '';
    list($directory, $state) = tmSalinanAuthorizedJob($jobId);
    if (!empty($state['completed'])) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Proses ekspor salinan sudah selesai.'), 409);
    }

    if ($action === 'batch_salinan_add_pdf' || $action === 'batch_salinan_skip') {
        $index = isset($input['index']) ? filter_var($input['index'], FILTER_VALIDATE_INT) : false;
        $index = $index === false ? -1 : (int) $index;
        if ($index < 0 || $index !== (int) ($state['next_index'] ?? 0) || !isset($state['patients'][$index])) {
            tmSalinanJsonResponse(array('success' => false, 'message' => 'Urutan pasien pada proses ekspor salinan tidak sesuai.'), 409);
        }
        $patient = $state['patients'][$index];

        if ($action === 'batch_salinan_skip') {
            $message = isset($input['message']) ? (string) $input['message'] : 'Persiapan data pasien gagal.';
            tmSalinanRecordFailure($directory, $state, $index, $message);
            tmSalinanJsonResponse(array('success' => true, 'skipped' => true, 'index' => $index));
        }

        set_time_limit(0);
        ignore_user_abort(true);
        $token = isset($input['token']) && is_scalar($input['token']) ? trim((string) $input['token']) : '';
        $contentDisposition = '';
        $errorMessage = '';
        $pdfContents = tmSalinanFetchPdf($patient, $token, $userCetak, $kdProfile, $contentDisposition, $errorMessage);
        if (!is_string($pdfContents)) {
            tmSalinanRecordFailure($directory, $state, $index, $errorMessage !== '' ? $errorMessage : 'PDF Salinan tidak dapat dibuat.');
            tmSalinanJsonResponse(array('success' => false, 'recorded' => true, 'message' => $errorMessage, 'index' => $index));
        }

        $filename = tmSalinanPdfFilename($contentDisposition, $patient);
        $zipPath = $directory . DIRECTORY_SEPARATOR . 'archive.zip';
        $zip = new ZipArchive();
        $openResult = $zip->open($zipPath, ZipArchive::CREATE);
        if ($openResult !== true) {
            tmSalinanRecordFailure($directory, $state, $index, 'ZIP tidak dapat dibuka untuk menambahkan PDF Salinan.');
            tmSalinanJsonResponse(array('success' => false, 'recorded' => true, 'message' => 'ZIP tidak dapat dibuka untuk menambahkan PDF Salinan.', 'index' => $index));
        }
        $entryName = $state['date_folder'] . '/' . $filename;
        $baseName = pathinfo($filename, PATHINFO_FILENAME);
        $suffix = 2;
        while ($zip->locateName($entryName) !== false) {
            $entryName = $state['date_folder'] . '/' . $baseName . '-' . $suffix . '.pdf';
            $suffix++;
        }
        $added = $zip->addFromString($entryName, $pdfContents);
        $closed = $zip->close();
        unset($pdfContents);
        if (!$added || !$closed) {
            tmSalinanRecordFailure($directory, $state, $index, 'PDF Salinan tidak dapat dimasukkan ke ZIP.');
            tmSalinanJsonResponse(array('success' => false, 'recorded' => true, 'message' => 'PDF Salinan tidak dapat dimasukkan ke ZIP.', 'index' => $index));
        }

        $state['successes'][] = array(
            'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
            'nama_pasien' => (string) ($patient['nama_pasien'] ?? 'Pasien'),
            'filename' => basename($entryName),
        );
        $state['next_index'] = $index + 1;
        tmSalinanSaveState($directory, $state);
        tmSalinanJsonResponse(array(
            'success' => true,
            'index' => $index,
            'filename' => basename($entryName),
            'date_folder' => $state['date_folder'],
        ));
    }

    if ($action === 'batch_salinan_finish') {
        if ((int) ($state['next_index'] ?? 0) !== count($state['patients'] ?? array())) {
            tmSalinanJsonResponse(array('success' => false, 'message' => 'Masih ada pasien yang belum diproses.'), 409);
        }
        $successCount = count($state['successes'] ?? array());
        $failureCount = count($state['failures'] ?? array());
        if ($successCount < 1) {
            unset($_SESSION['tm_rekam_medis_salinan_jobs'][$jobId]);
            session_write_close();
            tmSalinanDeleteJobDirectory($directory);
            tmSalinanJsonResponse(array('success' => false, 'message' => 'Tidak ada PDF Salinan yang berhasil dibuat; ZIP tidak diunduh.'), 422);
        }

        $state['completed'] = true;
        $state['completed_at'] = time();
        tmSalinanSaveState($directory, $state);
        session_write_close();
        $scriptPath = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : 'index.php';
        $downloadUrl = $scriptPath . '?' . http_build_query(array('action' => 'batch_salinan_download', 'job_id' => $jobId));
        tmSalinanJsonResponse(array(
            'success' => true,
            'download_url' => $downloadUrl,
            'filename' => (string) $state['zip_filename'],
            'date_folder' => (string) $state['date_folder'],
            'success_count' => $successCount,
            'failure_count' => $failureCount,
            'failures' => array_values($state['failures'] ?? array()),
        ));
    }

    tmSalinanJsonResponse(array('success' => false, 'message' => 'Aksi ekspor rekam medis salinan tidak dikenal.'), 404);
}

function tmSalinanStartExport($rows, $token, $dischargeDate, $dateStart, $dateEnd, $filterType)
{
    if (!is_string($token) || trim($token) === '' || preg_match('/[\r\n]/', $token)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Token cetak tidak tersedia. Muat ulang halaman dan coba kembali.'), 401);
    }
    if (!function_exists('curl_init')) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Ekstensi cURL tidak tersedia pada server TM.'), 501);
    }

    $patients = tmSalinanExtractPatients($rows);
    if (empty($patients)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Tidak ada pasien yang dapat dicetak salinannya pada filter saat ini.'), 422);
    }

    $dateFolder = tmBatchDateFolder($dischargeDate, $dateStart, $dateEnd, $filterType);
    $job = tmSalinanCreateJob($patients, $dateFolder);
    tmSalinanJsonResponse($job);
}
