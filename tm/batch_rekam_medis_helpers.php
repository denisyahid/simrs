<?php
/**
 * Helpers for the TM page's sequential current-page Rekam Medis ZIP export.
 * Job state and PDF archives are kept outside the document root.
 */
function tmBatchJsonResponse($payload, $status = 200)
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

function tmBatchStartSession()
{
    if (session_status() !== PHP_SESSION_ACTIVE && !@session_start()) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Sesi ekspor tidak dapat dibuat. Muat ulang halaman dan coba kembali.'), 500);
    }
}

function tmBatchRootDirectory()
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'tm-rekam-medis-batch';
}

function tmBatchJobIdIsValid($jobId)
{
    return is_string($jobId) && preg_match('/^[a-f0-9]{32}$/', $jobId) === 1;
}

function tmBatchJobDirectory($jobId)
{
    if (!tmBatchJobIdIsValid($jobId)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'ID proses ekspor tidak valid.'), 400);
    }
    return tmBatchRootDirectory() . DIRECTORY_SEPARATOR . $jobId;
}

function tmBatchDeleteJobDirectory($jobDirectory)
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

function tmBatchCleanupExpiredJobs()
{
    $root = tmBatchRootDirectory();
    if (!is_dir($root)) {
        return;
    }
    $expireBefore = time() - (24 * 60 * 60);
    foreach (glob($root . DIRECTORY_SEPARATOR . '*') ?: array() as $directory) {
        if (!is_dir($directory) || is_link($directory)) {
            continue;
        }
        if (preg_match('/^[a-f0-9]{32}$/', basename($directory)) !== 1) {
            continue;
        }
        $modifiedAt = @filemtime($directory);
        if ($modifiedAt !== false && $modifiedAt < $expireBefore) {
            tmBatchDeleteJobDirectory($directory);
        }
    }
}

function tmBatchAuthorizedJob($jobId)
{
    if (!tmBatchJobIdIsValid($jobId)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'ID proses ekspor tidak valid.'), 400);
    }
    tmBatchStartSession();
    if (empty($_SESSION['tm_rekam_medis_jobs'][$jobId])) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Proses ekspor tidak ditemukan atau sesi sudah berakhir.'), 404);
    }

    $directory = tmBatchJobDirectory($jobId);
    $statePath = $directory . DIRECTORY_SEPARATOR . 'job.json';
    if (!is_dir($directory) || !is_file($statePath)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Data proses ekspor sudah tidak tersedia.'), 404);
    }
    $state = json_decode((string) @file_get_contents($statePath), true);
    if (!is_array($state)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Data proses ekspor tidak dapat dibaca.'), 500);
    }
    return array($directory, $state);
}

function tmBatchSaveState($directory, $state)
{
    $statePath = $directory . DIRECTORY_SEPARATOR . 'job.json';
    $temporaryPath = $statePath . '.tmp';
    $encoded = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if (!is_string($encoded) || file_put_contents($temporaryPath, $encoded, LOCK_EX) !== strlen($encoded)) {
        @unlink($temporaryPath);
        throw new RuntimeException('Status proses ekspor tidak dapat disimpan.');
    }
    @chmod($temporaryPath, 0600);
    if (!@rename($temporaryPath, $statePath)) {
        @unlink($temporaryPath);
        throw new RuntimeException('Status proses ekspor tidak dapat diperbarui.');
    }
    @chmod($statePath, 0600);
    @touch($directory);
}

function tmBatchValidDate($value)
{
    if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
        return false;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

function tmBatchDateFolder($dischargeDate, $dateStart, $dateEnd, $filterType)
{
    if (tmBatchValidDate($dischargeDate)) {
        return $dischargeDate;
    }
    if ($filterType === 'pulang' && tmBatchValidDate($dateStart) && tmBatchValidDate($dateEnd)) {
        return $dateStart === $dateEnd ? $dateStart : $dateStart . '_sampai_' . $dateEnd;
    }
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
}

function tmBatchSafeFilenameBase($value, $fallback)
{
    $base = pathinfo(basename(str_replace('\\', '/', (string) $value)), PATHINFO_FILENAME);
    $base = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $base);
    if ($base === '') {
        $base = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $fallback);
    }
    return $base !== '' ? $base : 'rekam-medis';
}

function tmBatchFetchReportPdf($patient, $token, $userCetak, $kdProfile, &$contentDisposition, &$errorMessage)
{
    if (!function_exists('curl_init')) {
        $errorMessage = 'Ekstensi cURL tidak tersedia pada server TM.';
        return false;
    }
    if (!is_string($token) || trim($token) === '' || preg_match('/[\r\n]/', $token)) {
        $errorMessage = 'Token cetak tidak tersedia atau tidak valid.';
        return false;
    }

    $apiBase = getenv('SIMRS_EMR_API_BASE');
    if (!is_string($apiBase) || trim($apiBase) === '') {
        $apiBase = 'http://192.168.22.251:8002/service';
    }
    $apiBase = rtrim(trim($apiBase), '/');
    if (!preg_match('~^https?://~i', $apiBase)) {
        $errorMessage = 'Konfigurasi alamat backend EMR tidak valid.';
        return false;
    }
    if (!preg_match('~/service$~i', $apiBase)) {
        $apiBase .= '/service';
    }

    $query = http_build_query(array(
        'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
        'norec_pd' => (string) ($patient['norec_pd'] ?? ''),
        'user' => (string) $userCetak,
        'kdprofile' => (int) $kdProfile,
        'bangsa' => (string) ($patient['bangsa'] ?? 'WNI'),
    ));
    $url = $apiBase . '/emr/cetak-all-rekam-medis?' . $query;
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
        $errorMessage = 'Backend EMR gagal membuat PDF (HTTP ' . $httpCode . ').';
        return false;
    }
    if (strncmp($pdfContents, '%PDF-', 5) !== 0) {
        $errorMessage = 'Respons backend EMR bukan file PDF yang valid.';
        return false;
    }

    $errorMessage = '';
    return $pdfContents;
}

function tmBatchPdfFilename($contentDisposition, $patient)
{
    $headerFilename = '';
    if (is_string($contentDisposition)
        && preg_match('/filename\s*=\s*(?:"([^"]+)"|([^;]+))/i', $contentDisposition, $matches)) {
        $headerFilename = trim(isset($matches[1]) && $matches[1] !== '' ? $matches[1] : ($matches[2] ?? ''));
    }
    $fallback = !empty($patient['nosep'])
        ? (string) $patient['nosep']
        : 'rekam-medis-' . (string) ($patient['noregistrasi'] ?? '');
    $base = tmBatchSafeFilenameBase($headerFilename, $fallback);
    return $base . '.pdf';
}

function tmBatchRecordFailure($directory, &$state, $index, $message)
{
    $patient = $state['patients'][$index] ?? array();
    $state['failures'][] = array(
        'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
        'nama_pasien' => (string) ($patient['nama_pasien'] ?? 'Pasien'),
        'message' => substr(trim((string) $message), 0, 500),
    );
    $state['next_index'] = $index + 1;
    tmBatchSaveState($directory, $state);
}

function tmBatchCreateJob($patients, $dateFolder)
{
    if (!class_exists('ZipArchive')) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Ekstensi ZIP tidak tersedia pada server TM.'), 501);
    }
    if (empty($patients)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Tidak ada pasien yang memenuhi filter dan syarat tombol Rekam Medis.'), 422);
    }

    $root = tmBatchRootDirectory();
    if (is_link($root)
        || (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root))
        || !is_dir($root)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Folder sementara ekspor tidak dapat dibuat dengan aman.'), 500);
    }
    @chmod($root, 0700);
    $rootPermissions = @fileperms($root);
    if ($rootPermissions === false || ($rootPermissions & 0077) !== 0) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Folder sementara ekspor tidak memiliki izin aman.'), 500);
    }
    tmBatchCleanupExpiredJobs();
    tmBatchStartSession();

    try {
        $jobId = bin2hex(random_bytes(16));
    } catch (Throwable $exception) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'ID proses ekspor tidak dapat dibuat.'), 500);
    }
    $directory = $root . DIRECTORY_SEPARATOR . $jobId;
    if (!@mkdir($directory, 0700)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Folder proses ekspor tidak dapat dibuat.'), 500);
    }
    @chmod($directory, 0700);

    $zipFilename = 'Rekam_Medis_' . $dateFolder . '.zip';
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
        tmBatchDeleteJobDirectory($directory);
        tmBatchJsonResponse(array('success' => false, 'message' => 'File ZIP tidak dapat disiapkan.'), 500);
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
        tmBatchSaveState($directory, $state);
    } catch (Throwable $exception) {
        tmBatchDeleteJobDirectory($directory);
        tmBatchJsonResponse(array('success' => false, 'message' => 'Data proses ekspor tidak dapat disimpan.'), 500);
    }

    if (!isset($_SESSION['tm_rekam_medis_jobs']) || !is_array($_SESSION['tm_rekam_medis_jobs'])) {
        $_SESSION['tm_rekam_medis_jobs'] = array();
    }
    $_SESSION['tm_rekam_medis_jobs'][$jobId] = time();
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

function tmBatchHandleAction($action, $input, $userCetak, $kdProfile)
{
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($action === 'batch_rm_download') {
        if ($method !== 'GET') {
            tmBatchJsonResponse(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
        }
        $jobId = isset($_GET['job_id']) ? (string) $_GET['job_id'] : '';
        list($directory, $state) = tmBatchAuthorizedJob($jobId);
        if (empty($state['completed'])) {
            tmBatchJsonResponse(array('success' => false, 'message' => 'ZIP belum selesai dibuat.'), 409);
        }
        $zipPath = $directory . DIRECTORY_SEPARATOR . 'archive.zip';
        if (!is_file($zipPath) || filesize($zipPath) <= 0) {
            tmBatchJsonResponse(array('success' => false, 'message' => 'File ZIP tidak ditemukan.'), 404);
        }
        $filename = basename((string) ($state['zip_filename'] ?? 'Rekam_Medis.zip'));
        unset($_SESSION['tm_rekam_medis_jobs'][$jobId]);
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
        tmBatchDeleteJobDirectory($directory);
        exit;
    }

    if ($method !== 'POST') {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
    }
    $jobId = isset($input['job_id']) ? (string) $input['job_id'] : '';
    list($directory, $state) = tmBatchAuthorizedJob($jobId);
    if (!empty($state['completed'])) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Proses ekspor sudah selesai.'), 409);
    }

    if ($action === 'batch_rm_add_pdf' || $action === 'batch_rm_skip') {
        $index = isset($input['index']) ? filter_var($input['index'], FILTER_VALIDATE_INT) : false;
        $index = $index === false ? -1 : (int) $index;
        if ($index < 0 || $index !== (int) ($state['next_index'] ?? 0) || !isset($state['patients'][$index])) {
            tmBatchJsonResponse(array('success' => false, 'message' => 'Urutan pasien pada proses ekspor tidak sesuai.'), 409);
        }
        $patient = $state['patients'][$index];

        if ($action === 'batch_rm_skip') {
            $message = isset($input['message']) ? (string) $input['message'] : 'Persiapan data pasien gagal.';
            tmBatchRecordFailure($directory, $state, $index, $message);
            tmBatchJsonResponse(array('success' => true, 'skipped' => true, 'index' => $index));
        }

        set_time_limit(0);
        ignore_user_abort(true);
        $token = isset($input['token']) && is_scalar($input['token']) ? trim((string) $input['token']) : '';
        $contentDisposition = '';
        $errorMessage = '';
        $pdfContents = tmBatchFetchReportPdf($patient, $token, $userCetak, $kdProfile, $contentDisposition, $errorMessage);
        if (!is_string($pdfContents)) {
            tmBatchRecordFailure($directory, $state, $index, $errorMessage !== '' ? $errorMessage : 'PDF tidak dapat dibuat.');
            tmBatchJsonResponse(array('success' => false, 'recorded' => true, 'message' => $errorMessage, 'index' => $index));
        }

        $filename = tmBatchPdfFilename($contentDisposition, $patient);
        $zipPath = $directory . DIRECTORY_SEPARATOR . 'archive.zip';
        $zip = new ZipArchive();
        $openResult = $zip->open($zipPath, ZipArchive::CREATE);
        if ($openResult !== true) {
            tmBatchRecordFailure($directory, $state, $index, 'ZIP tidak dapat dibuka untuk menambahkan PDF.');
            tmBatchJsonResponse(array('success' => false, 'recorded' => true, 'message' => 'ZIP tidak dapat dibuka untuk menambahkan PDF.', 'index' => $index));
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
            tmBatchRecordFailure($directory, $state, $index, 'PDF tidak dapat dimasukkan ke ZIP.');
            tmBatchJsonResponse(array('success' => false, 'recorded' => true, 'message' => 'PDF tidak dapat dimasukkan ke ZIP.', 'index' => $index));
        }

        $state['successes'][] = array(
            'noregistrasi' => (string) ($patient['noregistrasi'] ?? ''),
            'nama_pasien' => (string) ($patient['nama_pasien'] ?? 'Pasien'),
            'filename' => basename($entryName),
        );
        $state['next_index'] = $index + 1;
        tmBatchSaveState($directory, $state);
        tmBatchJsonResponse(array(
            'success' => true,
            'index' => $index,
            'filename' => basename($entryName),
            'date_folder' => $state['date_folder'],
        ));
    }

    if ($action === 'batch_rm_finish') {
        if ((int) ($state['next_index'] ?? 0) !== count($state['patients'] ?? array())) {
            tmBatchJsonResponse(array('success' => false, 'message' => 'Masih ada pasien yang belum diproses.'), 409);
        }
        $successCount = count($state['successes'] ?? array());
        $failureCount = count($state['failures'] ?? array());
        if ($successCount < 1) {
            unset($_SESSION['tm_rekam_medis_jobs'][$jobId]);
            session_write_close();
            tmBatchDeleteJobDirectory($directory);
            tmBatchJsonResponse(array('success' => false, 'message' => 'Tidak ada PDF yang berhasil dibuat; ZIP tidak diunduh.'), 422);
        }

        $state['completed'] = true;
        $state['completed_at'] = time();
        tmBatchSaveState($directory, $state);
        session_write_close();
        $scriptPath = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : 'index.php';
        $downloadUrl = $scriptPath . '?' . http_build_query(array('action' => 'batch_rm_download', 'job_id' => $jobId));
        tmBatchJsonResponse(array(
            'success' => true,
            'download_url' => $downloadUrl,
            'filename' => (string) $state['zip_filename'],
            'date_folder' => (string) $state['date_folder'],
            'success_count' => $successCount,
            'failure_count' => $failureCount,
            'failures' => array_values($state['failures'] ?? array()),
        ));
    }

    tmBatchJsonResponse(array('success' => false, 'message' => 'Aksi ekspor rekam medis tidak dikenal.'), 404);
}

function tmBatchStartExport($rows, $token, $dischargeDate, $dateStart, $dateEnd, $filterType)
{
    if (!is_string($token) || trim($token) === '' || preg_match('/[\r\n]/', $token)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Token cetak tidak tersedia. Muat ulang halaman dan coba kembali.'), 401);
    }
    if (!function_exists('curl_init')) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Ekstensi cURL tidak tersedia pada server TM.'), 501);
    }

    $patientsByRegistration = array();
    foreach ($rows as $row) {
        $registrationId = trim((string) ($row['norec_pd'] ?? $row['id_registrasi'] ?? ''));
        $registrationNumber = trim((string) ($row['noregistrasi'] ?? ''));
        $guarantor = trim((string) ($row['penjamin'] ?? ''));
        $sepNumber = trim((string) ($row['nosep'] ?? ''));
        $hasSep = !in_array(strtoupper($sepNumber), array('', '-', 'NULL', 'N/A'), true);
        $isLapadPatient = stripos($guarantor, 'LAPAD') !== false;
        $canPrint = $isLapadPatient || (stripos($guarantor, 'BPJS') !== false && $hasSep);
        if (!$canPrint || $registrationId === '' || $registrationNumber === '') {
            continue;
        }

        if (!isset($patientsByRegistration[$registrationId]) || (empty($patientsByRegistration[$registrationId]['nosep']) && $hasSep)) {
            $patientsByRegistration[$registrationId] = array(
                'norec_pd' => $registrationId,
                'noregistrasi' => $registrationNumber,
                'nama_pasien' => trim((string) ($row['namapasien'] ?? 'Pasien')),
                'nosep' => $hasSep ? $sepNumber : '',
                'bangsa' => trim((string) ($row['bangsa'] ?? 'WNI')) ?: 'WNI',
            );
        }
    }

    if (empty($patientsByRegistration)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Tidak ada pasien yang dapat dicetak pada filter saat ini.'), 422);
    }

    $dateFolder = tmBatchDateFolder($dischargeDate, $dateStart, $dateEnd, $filterType);
    $job = tmBatchCreateJob(array_values($patientsByRegistration), $dateFolder);
    tmBatchJsonResponse($job);
}
