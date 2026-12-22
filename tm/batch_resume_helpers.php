<?php
/**
 * Helpers for the TM page's current-page Resume Medis Rawat Inap ZIP export.
 * PDFs are fetched from the port 8002 endpoint emr/cetak/resumeMedis (pdf=true),
 * which already flattens every page into an image via RasterizedPdf so its text
 * cannot be copied and it cannot be edited as text by external PDF applications.
 * Patients without an active Resume Medis Rawat Inap are skipped.
 *
 * This file only defines functions and is safe to include from tests.
 */
require_once __DIR__ . '/batch_rekam_medis_helpers.php';

function tmResumeJsonResponse($payload, $status = 200)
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

function tmResumeApiBaseUrl()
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

function tmResumeNormalizeSep($value)
{
    $sep = trim((string) ($value ?? ''));
    if (in_array(strtoupper($sep), array('', '-', 'NULL', 'N/A'), true)) {
        return '';
    }
    return $sep;
}

/** Extract unique registration candidates from the current page rows. */
function tmResumeExtractCandidates($rows)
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

        $sepNumber = tmResumeNormalizeSep($row['nosep'] ?? '');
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

/**
 * Keep only patients that have an active Resume Medis Rawat Inap reference.
 * Patients missing from $resumeMap do not have resume rawat inap and are skipped.
 */
function tmResumeFilterPatientsWithResume($candidates, $resumeMap)
{
    $patients = array();
    $map = is_array($resumeMap) ? $resumeMap : array();
    foreach ((is_array($candidates) ? $candidates : array()) as $candidate) {
        if (!is_array($candidate)) {
            continue;
        }
        $noreg = trim((string) ($candidate['noregistrasi'] ?? ''));
        if ($noreg === '' || !isset($map[$noreg]) || !is_array($map[$noreg])) {
            continue;
        }
        $emrid = trim((string) ($map[$noreg]['emrid'] ?? ''));
        if ($emrid === '') {
            continue;
        }
        $patient = $candidate;
        $patient['emrid'] = $emrid;
        $patient['emrpasienfk'] = trim((string) ($map[$noreg]['emrpasienfk'] ?? ''));
        $patients[] = $patient;
    }
    return $patients;
}

function tmResumePdfFilename($patient)
{
    $sepNumber = tmResumeNormalizeSep($patient['nosep'] ?? '');
    if ($sepNumber !== '') {
        return tmBatchSafeFilenameBase($sepNumber, 'resume') . '.pdf';
    }
    $rawNoreg = str_replace(array('/', '\\'), '-', (string) ($patient['noregistrasi'] ?? ''));
    return tmBatchSafeFilenameBase('resume-' . $rawNoreg, 'resume') . '.pdf';
}

/** Query parameters for the image-only Resume Medis Rawat Inap PDF on port 8002. */
function tmResumeBuildPdfParams($patient, $userCetak, $kdProfile)
{
    $params = array(
        'pdf' => 'true',
        'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
        'norec_pd' => (string) ($patient['norec_pd'] ?? ''),
        'user' => (string) $userCetak,
        'kdprofile' => (int) $kdProfile,
        'bangsa' => !empty($patient['bangsa']) ? (string) $patient['bangsa'] : 'WNI',
    );
    if (!empty($patient['emrid'])) {
        $params['emrid'] = (string) $patient['emrid'];
    }
    if (!empty($patient['emrpasienfk'])) {
        $params['emrpasienfk'] = (string) $patient['emrpasienfk'];
    }
    return $params;
}

function tmResumeBuildPdfUrl($apiBase, $patient, $userCetak, $kdProfile, $token)
{
    $params = tmResumeBuildPdfParams($patient, $userCetak, $kdProfile);
    $params['token'] = (string) $token;
    return rtrim((string) $apiBase, '/') . '/emr/cetak/resumeMedis?' . http_build_query($params);
}

/**
 * Classify a port 8002 response:
 * - "ok": valid PDF binary (already rasterized into images by ResumeMedis report).
 * - "no_resume": patient has no resume rawat inap (skip, not a failure).
 * - "error": real backend/network failure.
 */
function tmResumeClassifyPdfResponse($transportFailed, $httpCode, $body)
{
    if ($transportFailed) {
        return 'error';
    }
    $httpCode = (int) $httpCode;
    $bodyString = is_string($body) ? $body : '';
    if ($httpCode >= 200 && $httpCode < 300 && strncmp($bodyString, '%PDF-', 5) === 0) {
        return 'ok';
    }

    $noDataMessage = stripos($bodyString, 'Tidak ada data') !== false
        || stripos($bodyString, 'Data EMR tidak ditemukan') !== false
        || stripos($bodyString, 'Data pendaftaran pasien tidak ditemukan') !== false;
    if ($httpCode === 404 || $noDataMessage) {
        return 'no_resume';
    }

    return 'error';
}

/**
 * Ask port 8002 which of $pairs have an active Resume Medis Rawat Inap.
 * Returns an array keyed by noregistrasi on success (empty array = none have it),
 * or false when the check could not be performed ($errorMessage explains why).
 */
function tmResumeLookupAvailability($pairs, $token, $kdProfile, &$errorMessage, $timeoutSeconds = 20, $connectTimeoutSeconds = 5)
{
    $errorMessage = '';
    if (!function_exists('curl_init')) {
        $errorMessage = 'Ekstensi cURL tidak tersedia pada server TM.';
        return false;
    }
    if (!is_string($token) || trim($token) === '' || preg_match('/[\r\n]/', $token)) {
        $errorMessage = 'Token cetak tidak tersedia atau tidak valid.';
        return false;
    }

    $apiBase = tmResumeApiBaseUrl();
    if ($apiBase === false) {
        $errorMessage = 'Konfigurasi alamat backend EMR port 8002 tidak valid.';
        return false;
    }

    $uniqueNoreg = array();
    foreach ((is_array($pairs) ? $pairs : array()) as $pair) {
        $value = '';
        if (is_array($pair) && isset($pair['noregistrasi']) && is_scalar($pair['noregistrasi'])) {
            $value = trim((string) $pair['noregistrasi']);
        } elseif (is_scalar($pair)) {
            $value = trim((string) $pair);
        }
        if ($value !== '' && strlen($value) <= 64) {
            $uniqueNoreg[$value] = $value;
        }
    }

    if (empty($uniqueNoreg)) {
        return array();
    }

    $items = array();
    foreach (array_slice(array_values($uniqueNoreg), 0, 500) as $noreg) {
        $items[] = array('noregistrasi' => $noreg);
    }

    $url = $apiBase . '/emr/resume-medis-ranap/lookup?' . http_build_query(array('token' => trim($token)));
    $ch = curl_init($url);
    if ($ch === false) {
        $errorMessage = 'Koneksi ke backend EMR port 8002 tidak dapat disiapkan.';
        return false;
    }
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(array('items' => $items)),
        CURLOPT_CONNECTTIMEOUT => (int) $connectTimeoutSeconds,
        CURLOPT_TIMEOUT => (int) $timeoutSeconds,
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Accept: application/json',
            'token: ' . trim($token),
            'skip_encrypt: true',
        ),
    ));

    $responseBody = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if (!is_string($responseBody)) {
        $errorMessage = $curlError !== '' ? 'Backend EMR port 8002 tidak dapat dihubungi.' : 'Backend EMR tidak mengembalikan respons pengecekan.';
        return false;
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        $errorMessage = 'Pengecekan resume rawat inap gagal (HTTP ' . $httpCode . ').';
        return false;
    }

    $decoded = json_decode($responseBody, true);
    if (!is_array($decoded)) {
        $errorMessage = 'Respons pengecekan resume rawat inap bukan JSON yang valid.';
        return false;
    }
    if (isset($decoded['metaData']['code'])) {
        $metaCode = (int) $decoded['metaData']['code'];
        if ($metaCode < 200 || $metaCode >= 300) {
            $errorMessage = isset($decoded['metaData']['message'])
                ? (string) $decoded['metaData']['message']
                : 'Pengecekan resume rawat inap ditolak oleh backend.';
            return false;
        }
    }

    $rawResumes = isset($decoded['response']['resumes']) && is_array($decoded['response']['resumes'])
        ? $decoded['response']['resumes']
        : array();
    $result = array();
    foreach ($rawResumes as $noreg => $info) {
        $noregKey = trim((string) $noreg);
        if ($noregKey === '' || !is_array($info)) {
            continue;
        }
        $emrid = isset($info['emrid']) && is_scalar($info['emrid']) ? trim((string) $info['emrid']) : '';
        if ($emrid === '') {
            continue;
        }
        $result[$noregKey] = array(
            'emrid' => $emrid,
            'emrpasienfk' => isset($info['emrpasienfk']) && is_scalar($info['emrpasienfk']) ? (string) $info['emrpasienfk'] : '',
        );
    }

    return $result;
}

/** Fetch an image-only Resume Medis Rawat Inap PDF from port 8002 for one patient. */
function tmResumeFetchImagePdf($patient, $token, $userCetak, $kdProfile)
{
    if (!function_exists('curl_init')) {
        return array('status' => 'error', 'pdf' => null, 'message' => 'Ekstensi cURL tidak tersedia pada server TM.');
    }
    if (!is_string($token) || trim($token) === '' || preg_match('/[\r\n]/', $token)) {
        return array('status' => 'error', 'pdf' => null, 'message' => 'Token cetak tidak tersedia atau tidak valid.');
    }

    $apiBase = tmResumeApiBaseUrl();
    if ($apiBase === false) {
        return array('status' => 'error', 'pdf' => null, 'message' => 'Konfigurasi alamat backend EMR port 8002 tidak valid.');
    }

    $url = tmResumeBuildPdfUrl($apiBase, $patient, $userCetak, $kdProfile, trim($token));
    $ch = curl_init($url);
    if ($ch === false) {
        return array('status' => 'error', 'pdf' => null, 'message' => 'Koneksi ke backend EMR port 8002 tidak dapat disiapkan.');
    }
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 300,
        CURLOPT_HTTPHEADER => array(
            'Accept: application/pdf',
            'token: ' . trim($token),
            'skip_encrypt: true',
        ),
    ));

    $pdfContents = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $status = tmResumeClassifyPdfResponse(!is_string($pdfContents), $httpCode, $pdfContents);
    if ($status === 'ok') {
        return array('status' => 'ok', 'pdf' => $pdfContents, 'message' => '');
    }
    if ($status === 'no_resume') {
        return array('status' => 'no_resume', 'pdf' => null, 'message' => 'Pasien tidak memiliki resume rawat inap.');
    }

    $message = '';
    if (is_string($pdfContents) && $pdfContents !== '') {
        $decoded = json_decode($pdfContents, true);
        if (is_array($decoded)) {
            if (isset($decoded['metaData']['message']) && is_string($decoded['metaData']['message'])) {
                $message = $decoded['metaData']['message'];
            } elseif (isset($decoded['message']) && is_string($decoded['message'])) {
                $message = $decoded['message'];
            }
        }
    }
    if ($message === '') {
        if ($httpCode > 0) {
            $message = 'Backend EMR port 8002 gagal membuat Resume Medis Rawat Inap (HTTP ' . $httpCode . ').';
        } else {
            $message = $curlError !== '' ? 'Backend EMR port 8002 tidak dapat dihubungi.' : 'PDF Resume Medis Rawat Inap tidak dapat dibuat.';
        }
    }

    return array('status' => 'error', 'pdf' => null, 'message' => substr(trim($message), 0, 300));
}

/* ==========================================================================
 * Batch job state & ZIP storage (job data lives outside the document root).
 * ========================================================================== */

function tmResumeRootDirectory()
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'tm-resume-medis-batch';
}

function tmResumeJobDirectory($jobId)
{
    if (!tmBatchJobIdIsValid($jobId)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'ID proses generate resume tidak valid.'), 400);
    }
    return tmResumeRootDirectory() . DIRECTORY_SEPARATOR . $jobId;
}

function tmResumeDeleteJobDirectory($jobDirectory)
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

function tmResumeCleanupExpiredJobs()
{
    $root = tmResumeRootDirectory();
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
            tmResumeDeleteJobDirectory($directory);
        }
    }
}

function tmResumeStartSession()
{
    if (session_status() !== PHP_SESSION_ACTIVE && !@session_start()) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Sesi generate resume tidak dapat dibuat. Muat ulang halaman dan coba kembali.'), 500);
    }
}

function tmResumeAuthorizedJob($jobId)
{
    if (!tmBatchJobIdIsValid($jobId)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'ID proses generate resume tidak valid.'), 400);
    }
    tmResumeStartSession();
    if (empty($_SESSION['tm_resume_medis_jobs'][$jobId])) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Proses generate resume tidak ditemukan atau sesi sudah berakhir.'), 404);
    }

    $directory = tmResumeJobDirectory($jobId);
    $statePath = $directory . DIRECTORY_SEPARATOR . 'job.json';
    if (!is_dir($directory) || !is_file($statePath)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Data proses generate resume sudah tidak tersedia.'), 404);
    }
    $state = json_decode((string) @file_get_contents($statePath), true);
    if (!is_array($state)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Data proses generate resume tidak dapat dibaca.'), 500);
    }
    return array($directory, $state);
}

function tmResumeSaveState($directory, $state)
{
    $statePath = $directory . DIRECTORY_SEPARATOR . 'job.json';
    $temporaryPath = $statePath . '.tmp';
    $encoded = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if (!is_string($encoded) || file_put_contents($temporaryPath, $encoded, LOCK_EX) !== strlen($encoded)) {
        @unlink($temporaryPath);
        throw new RuntimeException('Status proses generate resume tidak dapat disimpan.');
    }
    @chmod($temporaryPath, 0600);
    if (!@rename($temporaryPath, $statePath)) {
        @unlink($temporaryPath);
        throw new RuntimeException('Status proses generate resume tidak dapat diperbarui.');
    }
    @chmod($statePath, 0600);
    @touch($directory);
}

function tmResumeCreateJob($patients, $dateFolder, $initialSkipped)
{
    if (!class_exists('ZipArchive')) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Ekstensi ZIP tidak tersedia pada server TM.'), 501);
    }
    if (empty($patients)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Tidak ada pasien yang memiliki resume rawat inap pada halaman ini.'), 422);
    }

    $root = tmResumeRootDirectory();
    if (is_link($root)
        || (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root))
        || !is_dir($root)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Folder sementara generate resume tidak dapat dibuat dengan aman.'), 500);
    }
    @chmod($root, 0700);
    $rootPermissions = @fileperms($root);
    if ($rootPermissions === false || ($rootPermissions & 0077) !== 0) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Folder sementara generate resume tidak memiliki izin aman.'), 500);
    }
    tmResumeCleanupExpiredJobs();
    tmResumeStartSession();

    try {
        $jobId = bin2hex(random_bytes(16));
    } catch (Throwable $exception) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'ID proses generate resume tidak dapat dibuat.'), 500);
    }
    $directory = $root . DIRECTORY_SEPARATOR . $jobId;
    if (!@mkdir($directory, 0700)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Folder proses generate resume tidak dapat dibuat.'), 500);
    }
    @chmod($directory, 0700);

    $zipFilename = 'Resume_Medis_' . $dateFolder . '.zip';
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
        tmResumeDeleteJobDirectory($directory);
        tmResumeJsonResponse(array('success' => false, 'message' => 'File ZIP Resume tidak dapat disiapkan.'), 500);
    }
    @chmod($zipPath, 0600);

    $state = array(
        'created_at' => time(),
        'date_folder' => $dateFolder,
        'zip_filename' => $zipFilename,
        'patients' => array_values($patients),
        'initial_skipped' => (int) $initialSkipped,
        'next_index' => 0,
        'successes' => array(),
        'skipped' => array(),
        'failures' => array(),
        'completed' => false,
    );
    try {
        tmResumeSaveState($directory, $state);
    } catch (Throwable $exception) {
        tmResumeDeleteJobDirectory($directory);
        tmResumeJsonResponse(array('success' => false, 'message' => 'Data proses generate resume tidak dapat disimpan.'), 500);
    }

    if (!isset($_SESSION['tm_resume_medis_jobs']) || !is_array($_SESSION['tm_resume_medis_jobs'])) {
        $_SESSION['tm_resume_medis_jobs'] = array();
    }
    $_SESSION['tm_resume_medis_jobs'][$jobId] = time();
    session_write_close();

    return array(
        'success' => true,
        'job_id' => $jobId,
        'total' => count($patients),
        'date_folder' => $dateFolder,
        'zip_filename' => $zipFilename,
        'skipped_no_resume' => (int) $initialSkipped,
        'patients' => array_values($patients),
    );
}

function tmResumeHandleAction($action, $input, $userCetak, $kdProfile)
{
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($action === 'batch_resume_download') {
        if ($method !== 'GET') {
            tmResumeJsonResponse(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
        }
        $jobId = isset($_GET['job_id']) ? (string) $_GET['job_id'] : '';
        list($directory, $state) = tmResumeAuthorizedJob($jobId);
        if (empty($state['completed'])) {
            tmResumeJsonResponse(array('success' => false, 'message' => 'ZIP Resume belum selesai dibuat.'), 409);
        }
        $zipPath = $directory . DIRECTORY_SEPARATOR . 'archive.zip';
        if (!is_file($zipPath) || filesize($zipPath) <= 0) {
            tmResumeJsonResponse(array('success' => false, 'message' => 'File ZIP Resume tidak ditemukan.'), 404);
        }
        $filename = basename((string) ($state['zip_filename'] ?? 'Resume_Medis.zip'));
        unset($_SESSION['tm_resume_medis_jobs'][$jobId]);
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
        tmResumeDeleteJobDirectory($directory);
        exit;
    }

    if ($method !== 'POST') {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
    }
    $jobId = isset($input['job_id']) ? (string) $input['job_id'] : '';
    list($directory, $state) = tmResumeAuthorizedJob($jobId);
    if (!empty($state['completed'])) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Proses generate resume sudah selesai.'), 409);
    }

    if ($action === 'batch_resume_add_pdf') {
        $index = isset($input['index']) ? filter_var($input['index'], FILTER_VALIDATE_INT) : false;
        $index = $index === false ? -1 : (int) $index;
        if ($index < 0 || $index !== (int) ($state['next_index'] ?? 0) || !isset($state['patients'][$index])) {
            tmResumeJsonResponse(array('success' => false, 'message' => 'Urutan pasien pada proses generate resume tidak sesuai.'), 409);
        }

        set_time_limit(0);
        ignore_user_abort(true);
        $patient = $state['patients'][$index];
        $token = isset($input['token']) && is_scalar($input['token']) ? trim((string) $input['token']) : '';

        $fetch = tmResumeFetchImagePdf($patient, $token, $userCetak, $kdProfile);
        $status = isset($fetch['status']) ? (string) $fetch['status'] : 'error';

        if ($status === 'no_resume') {
            // Pasien tidak punya resume rawat inap -> lewati tanpa dianggap gagal.
            $state['skipped'][] = array(
                'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
                'nama_pasien' => (string) ($patient['nama_pasien'] ?? 'Pasien'),
                'message' => (string) ($fetch['message'] ?? 'Pasien tidak memiliki resume rawat inap.'),
            );
            $state['next_index'] = $index + 1;
            tmResumeSaveState($directory, $state);
            tmResumeJsonResponse(array(
                'success' => true,
                'index' => $index,
                'outcome' => 'skipped',
                'message' => 'Pasien tidak memiliki resume rawat inap.',
            ));
        }

        if ($status === 'ok' && isset($fetch['pdf']) && is_string($fetch['pdf'])) {
            $pdfContents = $fetch['pdf'];
            $filename = tmResumePdfFilename($patient);
            $zipPath = $directory . DIRECTORY_SEPARATOR . 'archive.zip';
            $zip = new ZipArchive();
            $openResult = $zip->open($zipPath, ZipArchive::CREATE);
            if ($openResult === true) {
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
                if ($added && $closed) {
                    $state['successes'][] = array(
                        'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
                        'nama_pasien' => (string) ($patient['nama_pasien'] ?? 'Pasien'),
                        'filename' => basename($entryName),
                    );
                    $state['next_index'] = $index + 1;
                    tmResumeSaveState($directory, $state);
                    tmResumeJsonResponse(array(
                        'success' => true,
                        'index' => $index,
                        'outcome' => 'added',
                        'filename' => basename($entryName),
                        'date_folder' => $state['date_folder'],
                    ));
                }
            }
        }

        $failMessage = isset($fetch['message']) && trim((string) $fetch['message']) !== ''
            ? (string) $fetch['message']
            : 'PDF Resume Medis Rawat Inap tidak dapat dibuat.';
        $state['failures'][] = array(
            'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
            'nama_pasien' => (string) ($patient['nama_pasien'] ?? 'Pasien'),
            'message' => substr(trim($failMessage), 0, 500),
        );
        $state['next_index'] = $index + 1;
        tmResumeSaveState($directory, $state);
        tmResumeJsonResponse(array(
            'success' => true,
            'index' => $index,
            'outcome' => 'failed',
            'message' => substr(trim($failMessage), 0, 500),
        ));
    }

    if ($action === 'batch_resume_finish') {
        if ((int) ($state['next_index'] ?? 0) !== count($state['patients'] ?? array())) {
            tmResumeJsonResponse(array('success' => false, 'message' => 'Masih ada pasien yang belum diproses.'), 409);
        }
        $successCount = count($state['successes'] ?? array());
        $failureCount = count($state['failures'] ?? array());
        $skippedCount = (int) ($state['initial_skipped'] ?? 0) + count($state['skipped'] ?? array());
        if ($successCount < 1) {
            unset($_SESSION['tm_resume_medis_jobs'][$jobId]);
            session_write_close();
            tmResumeDeleteJobDirectory($directory);
            $message = 'Tidak ada Resume Medis Rawat Inap yang berhasil dibuat; ZIP tidak diunduh.';
            if ($skippedCount > 0 && $failureCount === 0) {
                $message = 'Tidak ada pasien yang memiliki resume rawat inap (' . $skippedCount . ' pasien dilewati); ZIP tidak diunduh.';
            }
            tmResumeJsonResponse(array('success' => false, 'message' => $message), 422);
        }

        $state['completed'] = true;
        $state['completed_at'] = time();
        tmResumeSaveState($directory, $state);
        session_write_close();
        $scriptPath = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : 'index.php';
        $downloadUrl = $scriptPath . '?' . http_build_query(array('action' => 'batch_resume_download', 'job_id' => $jobId));
        tmResumeJsonResponse(array(
            'success' => true,
            'download_url' => $downloadUrl,
            'filename' => (string) $state['zip_filename'],
            'date_folder' => (string) $state['date_folder'],
            'success_count' => $successCount,
            'skipped_count' => $skippedCount,
            'failure_count' => $failureCount,
            'failures' => array_values($state['failures'] ?? array()),
        ));
    }

    tmResumeJsonResponse(array('success' => false, 'message' => 'Aksi generate resume tidak dikenal.'), 404);
}

function tmResumeStartExport($rows, $token, $dischargeDate, $dateStart, $dateEnd, $filterType, $kdProfile)
{
    if (!is_string($token) || trim($token) === '' || preg_match('/[\r\n]/', $token)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Token cetak tidak tersedia. Muat ulang halaman dan coba kembali.'), 401);
    }
    if (!function_exists('curl_init')) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Ekstensi cURL tidak tersedia pada server TM.'), 501);
    }

    $candidates = tmResumeExtractCandidates($rows);
    if (empty($candidates)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Tidak ada pasien dengan nomor registrasi pada halaman/filter saat ini.'), 422);
    }

    // Only patients with an active Resume Medis Rawat Inap (collection "resumeMedis") are included.
    $lookupError = '';
    $resumeMap = tmResumeLookupAvailability($candidates, $token, (int) $kdProfile, $lookupError, 45, 8);
    if (is_array($resumeMap)) {
        $patients = tmResumeFilterPatientsWithResume($candidates, $resumeMap);
        $initialSkipped = count($candidates) - count($patients);
    } else {
        // Fallback: fetch one by one from port 8002 and skip patients without a resume PDF.
        $patients = $candidates;
        $initialSkipped = 0;
    }

    if (empty($patients)) {
        tmResumeJsonResponse(array(
            'success' => false,
            'message' => 'Tidak ada pasien yang memiliki resume rawat inap pada halaman/filter ini (' . $initialSkipped . ' pasien dilewati).',
        ), 422);
    }

    $dateFolder = tmBatchDateFolder($dischargeDate, $dateStart, $dateEnd, $filterType);
    $job = tmResumeCreateJob($patients, $dateFolder, $initialSkipped);
    tmResumeJsonResponse($job);
}
