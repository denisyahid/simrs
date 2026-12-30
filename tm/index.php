<?php
// ============================================================
// KONEKSI DATABASE
// ============================================================
$host = "192.168.22.81";
$port = "5792";
$dbname = "rsud_malangbong";
$user = "postgres";
$password = "Tr4nsm3d!c MaRe#T3aM";

try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$dbname", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Koneksi gagal: " . $e->getMessage());
}

// ============================================================
// TOKEN & USER UNTUK LINK CETAK
// ============================================================
$token = '';
$userCetak = 'Pasa Pirdaos, A.Md.A.K';
$kdProfile = 1;

// Format tanggal berbahasa Indonesia tanpa tahun, misalnya "20 desember".
function tmFormatTanggalId($value)
{
    if (empty($value)) {
        return '-';
    }
    $timestamp = strtotime((string) $value);
    if ($timestamp === false) {
        return '-';
    }
    $bulanId = array(
        1 => 'januari', 2 => 'februari', 3 => 'maret', 4 => 'april',
        5 => 'mei', 6 => 'juni', 7 => 'juli', 8 => 'agustus',
        9 => 'september', 10 => 'oktober', 11 => 'november', 12 => 'desember',
    );
    $bulan = $bulanId[(int) date('n', $timestamp)] ?? '';
    return trim(date('j', $timestamp) . ' ' . $bulan);
}

// Kelas rawat berdasarkan ruangan akhir: Tulip = kls 1, Dahlia = kls 2, selainnya kls 3.
function tmPatientClassLabel($ruanganAkhir)
{
    $ruangan = trim((string) ($ruanganAkhir ?? ''));
    if (stripos($ruangan, 'tulip') !== false) {
        return 'kls 1';
    }
    if (stripos($ruangan, 'dahlia') !== false) {
        return 'kls 2';
    }
    return 'kls 3';
}

// Rekam Medis 2 is limited to an explicit allow-list of synthetic demo registrations.
$readTmDemoSetting = function ($settingName) {
    $settingValue = getenv($settingName);
    if ($settingValue === false && isset($_ENV[$settingName])) {
        $settingValue = $_ENV[$settingName];
    }
    if ($settingValue === false && isset($_SERVER[$settingName])) {
        $settingValue = $_SERVER[$settingName];
    }
    if ($settingValue !== false) {
        return trim((string) $settingValue);
    }

    $envCandidates = array(
        __DIR__ . '/../backend/.env',
        dirname(__DIR__, 2) . '/backend/.env',
        '/var/www/html/simrs/backend/.env',
        '/var/www/simrs/backend/.env',
    );
    $envFromServer = getenv('SIMRS_BACKEND_ENV');
    if ($envFromServer) {
        array_unshift($envCandidates, $envFromServer);
    }
    $settingPattern = '/^[[:space:]]*' . preg_quote($settingName, '/') . '[[:space:]]*=[[:space:]]*(.*?)[[:space:]]*$/i';
    foreach ($envCandidates as $envPath) {
        if (!is_readable($envPath)) {
            continue;
        }
        $envLines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($envLines)) {
            continue;
        }
        foreach ($envLines as $envLine) {
            if (!preg_match($settingPattern, $envLine, $settingMatch)) {
                continue;
            }
            $settingValue = trim($settingMatch[1]);
            $settingLength = strlen($settingValue);
            if ($settingLength >= 2
                && (($settingValue[0] === '"' && $settingValue[$settingLength - 1] === '"')
                    || ($settingValue[0] === "'" && $settingValue[$settingLength - 1] === "'"))) {
                $settingValue = substr($settingValue, 1, $settingLength - 2);
            }
            return $settingValue;
        }
    }

    return '';
};
$rekamMedis2DemoSetting = $readTmDemoSetting('REKAM_MEDIS_2_DEMO_ENABLED');
$rekamMedis2DemoRegistrations = array_values(array_unique(array_filter(
    array_map('trim', explode(',', $readTmDemoSetting('REKAM_MEDIS_2_DEMO_NOREGISTRATIONS'))),
    function ($registration) {
        return $registration !== '';
    }
)));
$rekamMedis2DemoAppEnv = strtolower($readTmDemoSetting('APP_ENV'));
$rekamMedis2DemoEnabled = filter_var($rekamMedis2DemoSetting, FILTER_VALIDATE_BOOLEAN)
    && $rekamMedis2DemoAppEnv !== ''
    && !in_array($rekamMedis2DemoAppEnv, array('production', 'prod'), true)
    && !empty($rekamMedis2DemoRegistrations);

// Token dari URL tetap didahulukan. Jika tidak ada, mintakan token singkat
// memakai JWT_KEY dan akun aktif dari backend/.env, sama seperti modal EMR.
$tokenFromUrl = '';
if (!empty($_GET['token'])) {
    // tanda "+" pada token base64 bisa berubah jadi spasi saat lewat URL
    $tokenFromUrl = str_replace(' ', '+', trim($_GET['token']));
    $token = $tokenFromUrl;
}

if ($token === '') {
    $backendEnv = array();
    $envCandidates = array(
        __DIR__ . '/../backend/.env',
        dirname(__DIR__, 2) . '/backend/.env',
        '/var/www/html/simrs/backend/.env',
        '/var/www/simrs/backend/.env',
    );
    $envFromServer = getenv('SIMRS_BACKEND_ENV');
    if ($envFromServer) {
        array_unshift($envCandidates, $envFromServer);
    }
    foreach ($envCandidates as $envPath) {
        if (!is_readable($envPath)) {
            continue;
        }
        $envLines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($envLines)) {
            continue;
        }
        foreach ($envLines as $envLine) {
            $envLine = trim($envLine);
            if ($envLine === '' || $envLine[0] === '#' || strpos($envLine, '=') === false) {
                continue;
            }
            list($envKey, $envValue) = explode('=', $envLine, 2);
            $envKey = trim($envKey);
            $envValue = trim($envValue);
            $envLength = strlen($envValue);
            if ($envLength >= 2 && (($envValue[0] === '"' && $envValue[$envLength - 1] === '"') || ($envValue[0] === "'" && $envValue[$envLength - 1] === "'"))) {
                $envValue = substr($envValue, 1, $envLength - 2);
            }
            $backendEnv[$envKey] = $envValue;
        }
        if (!empty($backendEnv)) {
            break;
        }
    }

    $jwtKey = !empty($backendEnv['JWT_KEY']) ? $backendEnv['JWT_KEY'] : 'TRANSINDO';
    $jwtAlg = isset($backendEnv['JWT_ALG']) ? strtoupper(trim($backendEnv['JWT_ALG'])) : 'HS512';
    $hashAlgorithms = array('HS256' => 'sha256', 'HS384' => 'sha384', 'HS512' => 'sha512');
    if (!isset($hashAlgorithms[$jwtAlg])) {
        $jwtAlg = 'HS512';
    }
    $jwtPrintUsername = !empty($backendEnv['TM_JWT_USERNAME']) ? trim($backendEnv['TM_JWT_USERNAME']) : 'pasa';

    try {
        $jwtUserStmt = $pdo->prepare("SELECT namauser FROM loginuser_s
                                      WHERE kdprofile = :kd
                                        AND LOWER(namauser) = LOWER(:namauser)
                                        AND statusenabled::text IN ('1','t','true')
                                      LIMIT 1");
        $jwtUserStmt->execute(array(':kd' => $kdProfile, ':namauser' => $jwtPrintUsername));
        $jwtPrintUser = $jwtUserStmt->fetchColumn();
        if ($jwtPrintUser !== false && trim((string) $jwtPrintUser) !== '') {
            $encodeJwtPart = function ($value) {
                return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
            };
            $jwtHeader = array('typ' => 'JWT', 'alg' => $jwtAlg);
            $jwtPayload = array('sub' => (string) $jwtPrintUser, 'sessionId' => '', 'exp' => time() + 7200);
            $jwtBody = $encodeJwtPart(json_encode($jwtHeader)) . '.' . $encodeJwtPart(json_encode($jwtPayload));
            $jwtSignature = $encodeJwtPart(hash_hmac($hashAlgorithms[$jwtAlg], $jwtBody, $jwtKey, true));
            $token = $jwtBody . '.' . $jwtSignature . '.' . base64_encode((string) $kdProfile);
        }
    } catch (Exception $e) {
        $token = '';
    }
}

require_once __DIR__ . '/batch_rekam_medis_helpers.php';
$tmBatchAction = isset($_GET['action']) && is_scalar($_GET['action']) ? (string) $_GET['action'] : '';
$tmBatchStartRequest = false;
$tmBatchInput = array();
if (strpos($tmBatchAction, 'batch_rm_') === 0) {
    if (!in_array($tmBatchAction, array('batch_rm_start', 'batch_rm_add_pdf', 'batch_rm_skip', 'batch_rm_finish', 'batch_rm_download'), true)) {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Aksi ekspor rekam medis tidak dikenal.'), 404);
    }

    $requestMethod = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($tmBatchAction === 'batch_rm_download') {
        tmBatchHandleAction($tmBatchAction, array(), $userCetak, $kdProfile);
    }
    if ($requestMethod !== 'POST') {
        tmBatchJsonResponse(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
    }

    $batchRequestBody = json_decode((string) file_get_contents('php://input'), true);
    $tmBatchInput = is_array($batchRequestBody) ? $batchRequestBody : $_POST;
    if ($tmBatchAction === 'batch_rm_start') {
        $tmBatchStartToken = isset($tmBatchInput['token']) && is_scalar($tmBatchInput['token'])
            ? trim((string) $tmBatchInput['token'])
            : trim((string) $token);
        if ($tmBatchStartToken === '' || preg_match('/[\r\n]/', $tmBatchStartToken)) {
            tmBatchJsonResponse(array('success' => false, 'message' => 'Token cetak tidak tersedia. Muat ulang halaman dan coba kembali.'), 401);
        }
        if (!class_exists('ZipArchive')) {
            tmBatchJsonResponse(array('success' => false, 'message' => 'Ekstensi ZIP tidak tersedia pada server TM.'), 501);
        }
        $tmBatchStartRequest = true;
    } else {
        tmBatchHandleAction($tmBatchAction, $tmBatchInput, $userCetak, $kdProfile);
    }
}

// ============================================================
// GENERATE SEMUA RESUME MEDIS RAWAT INAP (ZIP via port 8002)
// ============================================================
require_once __DIR__ . '/batch_resume_helpers.php';
$tmResumeBatchAction = isset($_GET['action']) && is_scalar($_GET['action']) ? (string) $_GET['action'] : '';
$tmResumeBatchStartRequest = false;
$tmResumeBatchInput = array();
if (strpos($tmResumeBatchAction, 'batch_resume_') === 0) {
    if (!in_array($tmResumeBatchAction, array('batch_resume_start', 'batch_resume_add_pdf', 'batch_resume_finish', 'batch_resume_download'), true)) {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Aksi generate resume tidak dikenal.'), 404);
    }

    $resumeRequestMethod = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($tmResumeBatchAction === 'batch_resume_download') {
        tmResumeHandleAction($tmResumeBatchAction, array(), $userCetak, $kdProfile);
    }
    if ($resumeRequestMethod !== 'POST') {
        tmResumeJsonResponse(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
    }

    $resumeRequestBody = json_decode((string) file_get_contents('php://input'), true);
    $tmResumeBatchInput = is_array($resumeRequestBody) ? $resumeRequestBody : $_POST;
    if ($tmResumeBatchAction === 'batch_resume_start') {
        $tmResumeStartToken = isset($tmResumeBatchInput['token']) && is_scalar($tmResumeBatchInput['token'])
            ? trim((string) $tmResumeBatchInput['token'])
            : trim((string) $token);
        if ($tmResumeStartToken === '' || preg_match('/[\r\n]/', $tmResumeStartToken)) {
            tmResumeJsonResponse(array('success' => false, 'message' => 'Token cetak tidak tersedia. Muat ulang halaman dan coba kembali.'), 401);
        }
        if (!class_exists('ZipArchive')) {
            tmResumeJsonResponse(array('success' => false, 'message' => 'Ekstensi ZIP tidak tersedia pada server TM.'), 501);
        }
        $tmResumeBatchStartRequest = true;
    } else {
        tmResumeHandleAction($tmResumeBatchAction, $tmResumeBatchInput, $userCetak, $kdProfile);
    }
}

// ============================================================
// GENERATE SEMUA REKAM MEDIS SALINAN (ZIP via port 8002)
// ============================================================
require_once __DIR__ . '/batch_salinan_helpers.php';
$tmSalinanBatchAction = isset($_GET['action']) && is_scalar($_GET['action']) ? (string) $_GET['action'] : '';
$tmSalinanBatchStartRequest = false;
$tmSalinanBatchInput = array();
if (strpos($tmSalinanBatchAction, 'batch_salinan_') === 0) {
    if (!in_array($tmSalinanBatchAction, array('batch_salinan_start', 'batch_salinan_add_pdf', 'batch_salinan_skip', 'batch_salinan_finish', 'batch_salinan_download'), true)) {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Aksi ekspor rekam medis salinan tidak dikenal.'), 404);
    }

    $salinanRequestMethod = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($tmSalinanBatchAction === 'batch_salinan_download') {
        tmSalinanHandleAction($tmSalinanBatchAction, array(), $userCetak, $kdProfile);
    }
    if ($salinanRequestMethod !== 'POST') {
        tmSalinanJsonResponse(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
    }

    $salinanRequestBody = json_decode((string) file_get_contents('php://input'), true);
    $tmSalinanBatchInput = is_array($salinanRequestBody) ? $salinanRequestBody : $_POST;
    if ($tmSalinanBatchAction === 'batch_salinan_start') {
        $tmSalinanBatchStartToken = isset($tmSalinanBatchInput['token']) && is_scalar($tmSalinanBatchInput['token'])
            ? trim((string) $tmSalinanBatchInput['token'])
            : trim((string) $token);
        if ($tmSalinanBatchStartToken === '' || preg_match('/[\r\n]/', $tmSalinanBatchStartToken)) {
            tmSalinanJsonResponse(array('success' => false, 'message' => 'Token cetak tidak tersedia. Muat ulang halaman dan coba kembali.'), 401);
        }
        if (!class_exists('ZipArchive')) {
            tmSalinanJsonResponse(array('success' => false, 'message' => 'Ekstensi ZIP tidak tersedia pada server TM.'), 501);
        }
        $tmSalinanBatchStartRequest = true;
    } else {
        tmSalinanHandleAction($tmSalinanBatchAction, $tmSalinanBatchInput, $userCetak, $kdProfile);
    }
}

// ============================================================
// COLLECT KLAIM (Generate PDF via Bridging)
// ============================================================
if (isset($_GET['action']) && $_GET['action'] === 'collect_klaim' && !empty($_GET['noregistrasi'])) {
    $noregistrasi = $_GET['noregistrasi'];

    // Ambil No SEP
    $sqlSep = "SELECT pa.nosep FROM pasiendaftar_t pd 
               JOIN pemakaianasuransi_t pa ON pa.noregistrasifk = pd.norec 
               WHERE pd.noregistrasi = :noregistrasi AND pd.statusenabled = true";
    $stmtSep = $pdo->prepare($sqlSep);
    $stmtSep->execute([':noregistrasi' => $noregistrasi]);
    $sepRow = $stmtSep->fetch();

    if (!$sepRow || empty($sepRow['nosep'])) {
        die('No SEP tidak ditemukan untuk pasien ini.');
    }
    $nosep = $sepRow['nosep'];

    // Panggil bridging untuk claim_print
    $payload = [
        'data' => [
            [
                'metadata' => ['method' => 'claim_print'],
                'data' => ['nomor_sep' => $nosep]
            ]
        ]
    ];
    $jsonPayload = json_encode($payload);

    $url = 'http://192.168.22.81/inacbgs/save';

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($httpCode == 200 && !empty($response)) {
        $data = json_decode($response, true);
        if (isset($data['dataresponse'][0]['dataresponse']->data)) {
            $pdfBase64 = $data['dataresponse'][0]['dataresponse']->data;
            $pdfContent = base64_decode($pdfBase64);
            if ($pdfContent) {
                // Simpan ke bundleklaim_t
                $filename = 'klaim_' . $noregistrasi . '.pdf';
                $encrypt = base64_encode($pdfContent);
                $norec = uniqid('bundle_', true);

                $checkSql = "SELECT norec FROM bundleklaim_t WHERE noregistrasi = :noregistrasi AND filename = :filename";
                $checkStmt = $pdo->prepare($checkSql);
                $checkStmt->execute([':noregistrasi' => $noregistrasi, ':filename' => $filename]);
                $existing = $checkStmt->fetch();

                if ($existing) {
                    $updateSql = "UPDATE bundleklaim_t SET data = :data, urut = urut + 1 WHERE norec = :norec";
                    $updateStmt = $pdo->prepare($updateSql);
                    $updateStmt->execute([':data' => $encrypt, ':norec' => $existing['norec']]);
                } else {
                    $insertSql = "INSERT INTO bundleklaim_t (norec, noregistrasi, filename, data, urut) VALUES (:norec, :noregistrasi, :filename, :data, 1)";
                    $insertStmt = $pdo->prepare($insertSql);
                    $insertStmt->execute([
                        ':norec' => $norec,
                        ':noregistrasi' => $noregistrasi,
                        ':filename' => $filename,
                        ':data' => $encrypt
                    ]);
                }

                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo $pdfContent;
                exit;
            }
        }
    }

    echo '<script>alert("Gagal mencetak klaim. HTTP: ' . $httpCode . ' - Error: ' . $curlError . '"); window.history.back();</script>';
    exit;
}

// ============================================================
// ENDPOINT DOWNLOAD BUNDLE
// ============================================================
if (isset($_GET['action']) && $_GET['action'] === 'download_bundle' && !empty($_GET['norec'])) {
    $norec = $_GET['norec'];

    $sql = "SELECT filename, data FROM bundleklaim_t WHERE norec = :norec";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':norec' => $norec]);
    $bundle = $stmt->fetch();

    if ($bundle && !empty($bundle['data'])) {
        $pdfContent = base64_decode($bundle['data']);
        if ($pdfContent) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $bundle['filename'] . '"');
            echo $pdfContent;
            exit;
        }
    }
    die('File tidak ditemukan.');
}

// ============================================================
// ENDPOINT DETAIL EMR (AJAX)
// ============================================================
if (isset($_GET['action']) && $_GET['action'] === 'get_emr' && !empty($_GET['noregistrasi'])) {
    $noregistrasi = $_GET['noregistrasi'];

    $sqlDetail = "
        SELECT
            bg.name AS kebangsaan,
            apd.norec AS norec_apd,
            pd.nocmfk,
            pd.nostruklastfk,
            ag.id AS agid,
            ag.agama,
            pas.tgllahir,
            kp.id AS kpid,
            kp.kelompokpasien AS jenisPasien,
            pas.objectstatusperkawinanfk,
            pas.namaayah,
            pas.namasuamiistri,
            pas.id AS pasid,
            pas.nobpjs,
            pas.noidentitas,
            pas.notelepon,
            pas.alamatrmh AS alamatlengkap,
            pas.nocm AS noCm,
            jkel.id AS jkelid,
            jkel.jeniskelamin,
            jkel.reportdisplay AS jenisKelamin,
            pd.noregistrasi AS noRegistrasi,
            pas.namapasien AS namaPasien,
            pd.tglregistrasi AS tglMasuk,
            pd.norec AS norec_pd,
            pd.tglpulang AS tglPulang,
            pas.notelepon,
            pas.nohp,
            pd.objectrekananfk AS rekananid,
            pas.noidentitas,
            kls2.id AS klsid2,
            kls2.namakelas AS kelasRawat,
            pg.id AS pgid,
            pg.namalengkap AS namadokter,
            rk.namarekanan AS namaPenjamin,
            rk.id AS objectrekananfk,
            klp.namaexternal AS kelompokpasien,
            pd.objectkelompokpasienlastfk,
            ru2.namaruangan AS lastRuangan,
            sp.nostruk,
            sp.norec AS strukfk,
            pd.statuspasien AS StatusPasien
        FROM pasiendaftar_t pd
        JOIN antrianpasiendiperiksa_t apd ON apd.noregistrasifk = pd.norec
        LEFT JOIN pelayananpasien_t pp ON pp.noregistrasifk = pd.norec
        LEFT JOIN strukpelayanan_t sp ON sp.norec = pp.strukfk
        JOIN pasien_m pas ON pas.id = pd.nocmfk
        LEFT JOIN agama_m ag ON ag.id = pas.objectagamafk
        LEFT JOIN jeniskelamin_m jkel ON jkel.id = pas.objectjeniskelaminfk
        LEFT JOIN kelompokpasien_m kp ON kp.id = pd.objectkelompokpasienlastfk
        LEFT JOIN kelas_m kls2 ON kls2.id = pd.objectkelasfk
        JOIN ruangan_m ru2 ON ru2.id = pd.objectruanganlastfk
        LEFT JOIN rekanan_m rk ON rk.id = pd.objectrekananfk
        LEFT JOIN kelompokpasien_m klp ON klp.id = pd.objectkelompokpasienlastfk
        LEFT JOIN kamar_m kamar ON kamar.id = apd.objectkamarfk
        LEFT JOIN pegawai_m pg ON pg.id = apd.objectpegawaifk
        LEFT JOIN kebangsaan_m bg ON bg.id = pas.objectkebangsaanfk
        WHERE pd.statusenabled = true
          AND apd.statusenabled = true
          AND pd.noregistrasi = :noregistrasi
    ";

    try {
        $stmtDetail = $pdo->prepare($sqlDetail);
        $stmtDetail->execute([':noregistrasi' => $noregistrasi]);
        $detail = $stmtDetail->fetch();

        header('Content-Type: application/json');
        if ($detail) {
            echo json_encode(['success' => true, 'data' => $detail]);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit;
}

// ============================================================
// FILTER PARAMETERS
// ============================================================
$search         = isset($_GET['search']) && is_scalar($_GET['search']) ? trim((string) $_GET['search']) : '';
$searchAllPeriods = $search !== '';
$filter_tipe    = $_GET['filter_tipe'] ?? 'pulang';
$tgl_awal       = $_GET['tgl_awal'] ?? '';
$tgl_akhir      = $_GET['tgl_akhir'] ?? '';
$tgl_pulang_filter = isset($_GET['tgl_pulang_filter']) && is_scalar($_GET['tgl_pulang_filter'])
    ? trim((string) $_GET['tgl_pulang_filter'])
    : '';

if ($searchAllPeriods) {
    // A patient search spans the full history and temporarily clears date filters.
    $tgl_awal = '';
    $tgl_akhir = '';
    $tgl_pulang_filter = '';
} else {
    if ($tgl_pulang_filter !== '') {
        $parsedDischargeDate = DateTime::createFromFormat('Y-m-d', $tgl_pulang_filter);
        if ($parsedDischargeDate && $parsedDischargeDate->format('Y-m-d') === $tgl_pulang_filter) {
            $filter_tipe = 'pulang';
            $tgl_awal = $tgl_pulang_filter;
            $tgl_akhir = $tgl_pulang_filter;
        } else {
            $tgl_pulang_filter = '';
        }
    }

    if (empty($tgl_awal) && empty($tgl_akhir)) {
        $tgl_awal = date('Y-m-d', strtotime('-1 day'));
        $tgl_akhir = date('Y-m-d', strtotime('-1 day'));
    }

    if ($tgl_pulang_filter === '' && $filter_tipe === 'pulang' && $tgl_awal !== '' && $tgl_awal === $tgl_akhir) {
        $tgl_pulang_filter = $tgl_awal;
    }
}

$filter_departemen = $_GET['filter_departemen'] ?? '16';
$filter_ruangan = $_GET['filter_ruangan'] ?? '';
$filter_penjamin = $_GET['filter_penjamin'] ?? '';
$filter_carabayar = $_GET['filter_carabayar'] ?? '';
$page           = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit          = 200;
$offset         = ($page - 1) * $limit;
$export_excel   = $_GET['export_excel'] ?? '';

// ============================================================
// AMBIL DATA UNTUK FILTER DROPDOWN
// ============================================================
$departemenList = $pdo->query("SELECT id, namadepartemen FROM departemen_m WHERE statusenabled = true ORDER BY namadepartemen")->fetchAll();
$ruanganList = $pdo->query("SELECT id, namaruangan FROM ruangan_m WHERE statusenabled = true ORDER BY namaruangan")->fetchAll();
$penjaminList = $pdo->query("SELECT id, namarekanan FROM rekanan_m WHERE statusenabled = true AND (namarekanan ILIKE '%BPJS%' OR namarekanan ILIKE '%UMUM%' OR namarekanan ILIKE '%LAPAD RUHAMA%') ORDER BY namarekanan")->fetchAll();
if (empty($penjaminList)) {
    $penjaminList = [['id' => 0, 'namarekanan' => 'BPJS'], ['id' => 0, 'namarekanan' => 'UMUM'], ['id' => 0, 'namarekanan' => 'LAPAD RUHAMA']];
}
$carabayarList = $pdo->query("SELECT id, carabayar FROM carabayar_m WHERE statusenabled = true ORDER BY carabayar")->fetchAll();

// ============================================================
// STATISTIK BOR/LOS/TOI
// ============================================================
$statistik = [];
$rumus_detail = [];
if (!empty($tgl_awal) && !empty($tgl_akhir)) {
    $start_date = new DateTime($tgl_awal);
    $end_date   = new DateTime($tgl_akhir);
    $interval   = $start_date->diff($end_date);
    $jumlah_hari = $interval->days + 1;
    $total_tt = 52;
    
    $sqlKeluar = "SELECT 
                        COUNT(*) AS total_pasien_keluar,
                        SUM(CASE WHEN pd.tglmeninggal IS NOT NULL THEN 1 ELSE 0 END) AS total_meninggal,
                        SUM(CASE WHEN pd.tglmeninggal IS NOT NULL 
                                 AND EXTRACT(EPOCH FROM (pd.tglmeninggal - pd.tglregistrasi)) / 3600 < 48 THEN 1 ELSE 0 END) AS meninggal_48,
                        SUM(CASE WHEN pd.tglmeninggal IS NOT NULL 
                                 AND EXTRACT(EPOCH FROM (pd.tglmeninggal - pd.tglregistrasi)) / 3600 >= 48 THEN 1 ELSE 0 END) AS meninggal_48plus,
                        SUM( FLOOR(EXTRACT(EPOCH FROM (pd.tglpulang - pd.tglregistrasi)) / 86400) + 1 ) AS total_hari_rawat,
                        SUM( FLOOR(EXTRACT(EPOCH FROM (pd.tglpulang - pd.tglregistrasi)) / 86400) ) AS total_lama_rawat
                    FROM pasiendaftar_t pd
                    JOIN ruangan_m ru ON ru.id = pd.objectruanganlastfk
                    WHERE pd.statusenabled = true
                      AND ru.objectdepartemenfk = 16
                      AND pd.tglpulang IS NOT NULL
                      AND DATE(pd.tglpulang) BETWEEN :tgl_awal AND :tgl_akhir";
    $stmtKeluar = $pdo->prepare($sqlKeluar);
    $stmtKeluar->execute([':tgl_awal' => $tgl_awal, ':tgl_akhir' => $tgl_akhir]);
    $keluarData = $stmtKeluar->fetch();
    
    $total_pasien_keluar = $keluarData['total_pasien_keluar'] ?: 0;
    $total_meninggal     = $keluarData['total_meninggal'] ?: 0;
    $meninggal_48        = $keluarData['meninggal_48'] ?: 0;
    $meninggal_48plus    = $keluarData['meninggal_48plus'] ?: 0;
    $total_hari_rawat    = $keluarData['total_hari_rawat'] ?: 0;
    $total_lama_rawat    = $keluarData['total_lama_rawat'] ?: 0;
    
    $avg_los = $total_pasien_keluar > 0 ? $total_hari_rawat / $total_pasien_keluar : 0;
    $bor = ($total_hari_rawat / ($total_tt * $jumlah_hari)) * 100;
    $gdr = $total_pasien_keluar > 0 ? ($total_meninggal / $total_pasien_keluar) * 100 : 0;
    $ndr = $total_pasien_keluar > 0 ? ($meninggal_48plus / $total_pasien_keluar) * 100 : 0;
    $toi = $total_pasien_keluar > 0 ? (($total_tt * $jumlah_hari) - $total_hari_rawat) / $total_pasien_keluar : 0;
    $toi = round($toi, 2);
    
    $statistik = [
        'bor' => round($bor, 2),
        'los' => round($avg_los, 2),
        'toi' => $toi,
        'ndr' => round($ndr, 2),
        'gdr' => round($gdr, 2),
        'total_lamadirawat' => round($total_lama_rawat, 2) . ' hari',
        'total_hariperawatan' => round($total_hari_rawat, 2) . ' hari',
        'total_kamar' => $total_tt,
        'periode_hari' => $jumlah_hari,
        'jumlah_pasien_keluar' => $total_pasien_keluar,
        'jumlah_pasien_meninggal' => $total_meninggal,
        'jumlah_meninggal_48' => $meninggal_48,
        'jumlah_meninggal_48plus' => $meninggal_48plus,
        'total_hari_rawat_numeric' => round($total_hari_rawat, 2),
        'avg_los_numeric' => round($avg_los, 2),
    ];
    
    $rumus_detail = [
        'bor' => "BOR = (Total Hari Rawat (dengan +1 per pasien) / (Jumlah Tempat Tidur × Periode Hari)) × 100% = ({$statistik['total_hari_rawat_numeric']} / ({$total_tt} × {$jumlah_hari})) × 100% = {$statistik['bor']}%",
        'los' => "LOS = Rata-rata lama rawat (dengan +1 per pasien) = {$statistik['los']} hari",
        'toi' => "TOI = (Total Hari Rawat - (LOS × Jumlah Pasien Keluar)) / Jumlah Tempat Tidur = ({$statistik['total_hari_rawat_numeric']} - ({$statistik['los']} × {$total_pasien_keluar})) / 52 = {$statistik['toi']} hari",
        'ndr' => "NDR = (Jumlah Pasien Meninggal ≥ 48 Jam / Jumlah Pasien Keluar) × 100% = ({$meninggal_48plus} / {$total_pasien_keluar}) × 100% = {$statistik['ndr']}%",
        'gdr' => "GDR = (Jumlah Pasien Meninggal / Jumlah Pasien Keluar) × 100% = ({$total_meninggal} / {$total_pasien_keluar}) × 100% = {$statistik['gdr']}%"
    ];
}

// ============================================================
// SUBQUERY DIAGNOSA & ANTRIAN
// ============================================================
$subDiagnosa = "
    SELECT DISTINCT ON (apd.noregistrasifk) 
        apd.noregistrasifk,
        dg.kddiagnosa || ' - ' || dg.namadiagnosa AS diagnosa
    FROM antrianpasiendiperiksa_t apd
    JOIN detaildiagnosapasien_t ddp ON ddp.noregistrasifk = apd.norec
    JOIN diagnosapasien_t dp ON dp.norec = ddp.objectdiagnosapasienfk
    JOIN diagnosa_m dg ON dg.id = ddp.objectdiagnosafk
    WHERE ddp.objectjenisdiagnosafk = 1
      AND apd.statusenabled = true
    ORDER BY apd.noregistrasifk, apd.tglregistrasi
";

$subAntrianPertama = "
    SELECT DISTINCT ON (apd.noregistrasifk)
        apd.noregistrasifk,
        apd.norec AS norec_apd,
        apd.noantrian,
        apd.objectpegawaifk AS dokter_id,
        apd.objectruanganfk AS ruangan_awal_id,
        apd.tglregistrasi AS tgl_periksa_awal
    FROM antrianpasiendiperiksa_t apd
    WHERE apd.statusenabled = true
    ORDER BY apd.noregistrasifk, apd.tglregistrasi ASC
";

// ============================================================
// QUERY UTAMA (ditambahkan subquery Rujukan Pasien)
// ============================================================
$sql = "
WITH diagnosa_cte AS ({$subDiagnosa}),
     antrian_cte AS ({$subAntrianPertama})
SELECT 
    pd.norec AS id_registrasi,
    pd.noregistrasi,
    pd.tglregistrasi AS tgl_masuk,
    pd.tglpulang,
    ps.namapasien,
    ps.noidentitas AS nik,
    ps.nocm,
    CASE WHEN ps.isbayi = true THEN 1 ELSE 0 END AS is_bayi,
    ps.tgllahir,
    ps.nohp,
    jk.jeniskelamin,
    kb.name AS bangsa,
    TRIM(
        COALESCE(alm.alamatlengkap, '') ||
        CASE WHEN dsk.namadesakelurahan IS NOT NULL AND dsk.namadesakelurahan != '' THEN ', ' || dsk.namadesakelurahan ELSE '' END ||
        CASE WHEN alm.kecamatan IS NOT NULL AND alm.kecamatan != '' THEN ', ' || alm.kecamatan ELSE '' END ||
        CASE WHEN kkb.namakotakabupaten IS NOT NULL AND kkb.namakotakabupaten != '' THEN ', ' || kkb.namakotakabupaten ELSE '' END
    ) AS alamat_lengkap,
    kkb.namakotakabupaten,
    alm.kecamatan,
    dsk.namadesakelurahan,
    ru_akhir.namaruangan AS ruangan_akhir,
    dep_akhir.namadepartemen AS departemen_akhir,
    antrian.noantrian,
    antrian.dokter_id,
    dokter.namalengkap AS nama_dokter,
    ru_awal.namaruangan AS ruangan_awal,
    dep_awal.namadepartemen AS departemen_awal,
    COALESCE(rk.namarekanan, 'UMUM') AS penjamin,
    pa.nosep,
    pd.totalbiaya AS total_tagihan,
    CASE WHEN EXISTS (
        SELECT 1 FROM pasiendaftar_t pd2 
        WHERE pd2.nocmfk = ps.id 
          AND pd2.tglregistrasi < pd.tglregistrasi 
          AND pd2.statusenabled = true
    ) THEN 'LAMA' ELSE 'BARU' END AS status_kunjungan,
    cb.carabayar AS cara_bayar,
    ps.id AS nocmfk,
    pd.norec AS norec_pd,
    antrian.norec_apd AS norec_apd,
    (SELECT norec FROM emrpasien_t 
     WHERE noregistrasifk = pd.norec 
       AND jenisemr = 'SuratPermintaanDirawat' 
       AND statusenabled = true 
     ORDER BY tglemr DESC LIMIT 1) AS emrpasienfk_surat,
    (SELECT norec FROM emrpasien_t 
     WHERE noregistrasifk = pd.norec 
      
       AND statusenabled = true 
     ORDER BY tglemr DESC LIMIT 1) AS emrpasienfk_rujukan,
    CASE WHEN ps.isbayi = true
              AND ps.namapasien ILIKE '%By Ny%'
              AND EXISTS (
                  SELECT 1
                  FROM pemakaianasuransi_t self_sep
                  WHERE self_sep.noregistrasifk = pd.norec
                    AND self_sep.kdprofile = pd.kdprofile
                    AND self_sep.statusenabled = true
                    AND NULLIF(BTRIM(self_sep.nosep), '') IS NOT NULL
                    AND BTRIM(self_sep.nosep) <> '-'
              )
         THEN 1 ELSE 0 END AS has_shk_self,
    CASE WHEN EXISTS (
        SELECT 1
        FROM pasiendaftar_t baby_pd
        JOIN pasien_m baby ON baby.id = baby_pd.nocmfk
        WHERE baby_pd.statusenabled = true
          AND baby_pd.kdprofile = pd.kdprofile
          AND baby.statusenabled = true
          AND baby.kdprofile = ps.kdprofile
          AND baby.isbayi = true
          AND baby.namapasien ILIKE '%By Ny%'
          AND baby.nocmfkibu = ps.nocm
          AND baby_pd.tglpulang IS NOT NULL
          AND pd.tglpulang IS NOT NULL
          AND DATE(baby_pd.tglpulang) = DATE(pd.tglpulang)
          AND EXISTS (
              SELECT 1
              FROM pemakaianasuransi_t baby_sep
              WHERE baby_sep.noregistrasifk = baby_pd.norec
                AND baby_sep.kdprofile = baby_pd.kdprofile
                AND baby_sep.statusenabled = true
                AND NULLIF(BTRIM(baby_sep.nosep), '') IS NOT NULL
                AND BTRIM(baby_sep.nosep) <> '-'
          )
    ) THEN 1 ELSE 0 END AS has_shk_baby_sep,
    CASE WHEN EXISTS (
        SELECT 1
        FROM pasiendaftar_t baby_pd
        JOIN pasien_m baby ON baby.id = baby_pd.nocmfk
        WHERE baby_pd.statusenabled = true
          AND baby_pd.kdprofile = pd.kdprofile
          AND baby.statusenabled = true
          AND baby.kdprofile = ps.kdprofile
          AND baby.isbayi = true
          AND baby.namapasien ILIKE '%By Ny%'
          AND baby.nocmfkibu = ps.nocm
          AND baby_pd.tglpulang IS NOT NULL
          AND pd.tglpulang IS NOT NULL
          AND DATE(baby_pd.tglpulang) = DATE(pd.tglpulang)
          AND NOT EXISTS (
              SELECT 1
              FROM pemakaianasuransi_t baby_sep
              WHERE baby_sep.noregistrasifk = baby_pd.norec
                AND baby_sep.kdprofile = baby_pd.kdprofile
                AND baby_sep.statusenabled = true
                AND NULLIF(BTRIM(baby_sep.nosep), '') IS NOT NULL
                AND BTRIM(baby_sep.nosep) <> '-'
          )
    ) THEN 1 ELSE 0 END AS has_shk_baby_no_sep,
    CASE WHEN EXISTS (
        SELECT 1 FROM strukorder_t so2 
        WHERE so2.noregistrasifk = pd.norec 
          AND so2.keteranganorder = 'Order Laboratorium' 
          AND so2.statusenabled = true
    ) THEN 1 ELSE 0 END AS has_laboratorium,
    CASE WHEN EXISTS (
        SELECT 1 FROM strukorder_t so2 
        WHERE so2.noregistrasifk = pd.norec 
          AND so2.keteranganorder = 'Order Radiologi' 
          AND so2.statusenabled = true
    ) THEN 1 ELSE 0 END AS has_radiologi
FROM pasiendaftar_t pd
JOIN pasien_m ps ON ps.id = pd.nocmfk
JOIN jeniskelamin_m jk ON jk.id = ps.objectjeniskelaminfk
LEFT JOIN kebangsaan_m kb ON kb.id = ps.objectkebangsaanfk
LEFT JOIN alamat_m alm ON alm.nocmfk = ps.id
LEFT JOIN desakelurahan_m dsk ON dsk.id = alm.objectdesakelurahanfk
LEFT JOIN kotakabupaten_m kkb ON kkb.id = alm.objectkotakabupatenfk
LEFT JOIN ruangan_m ru_akhir ON ru_akhir.id = pd.objectruanganlastfk
LEFT JOIN departemen_m dep_akhir ON dep_akhir.id = ru_akhir.objectdepartemenfk
LEFT JOIN antrian_cte antrian ON antrian.noregistrasifk = pd.norec
LEFT JOIN pegawai_m dokter ON dokter.id = antrian.dokter_id
LEFT JOIN ruangan_m ru_awal ON ru_awal.id = antrian.ruangan_awal_id
LEFT JOIN departemen_m dep_awal ON dep_awal.id = ru_awal.objectdepartemenfk
LEFT JOIN pemakaianasuransi_t pa ON pa.noregistrasifk = pd.norec AND pa.statusenabled = true
LEFT JOIN rekanan_m rk ON rk.id = pd.objectrekananfk
LEFT JOIN (
    SELECT DISTINCT ON (sb.nosbmfk) 
        sb.nosbmfk,
        cb.carabayar
    FROM strukbuktipenerimaancarabayar_t sb
    LEFT JOIN carabayar_m cb ON cb.id = sb.objectcarabayarfk
    WHERE sb.statusenabled = true
) cb ON cb.nosbmfk = pd.nostruklastfk
LEFT JOIN diagnosa_cte diag ON diag.noregistrasifk = pd.norec
WHERE pd.statusenabled = true
  AND NOT (
      ps.isbayi IS TRUE
      AND COALESCE(ps.namapasien, '') ILIKE '%By Ny%'
      AND NOT EXISTS (
          SELECT 1
          FROM pemakaianasuransi_t baby_sep
          WHERE baby_sep.noregistrasifk = pd.norec
            AND baby_sep.kdprofile = pd.kdprofile
            AND baby_sep.statusenabled = true
            AND NULLIF(BTRIM(baby_sep.nosep), '') IS NOT NULL
            AND UPPER(BTRIM(baby_sep.nosep)) NOT IN ('-', 'NULL', 'N/A')
      )
  )
";

$params = [];

// Patient searches ignore the date range and look across all periods.
if (!$searchAllPeriods) {
    if (!empty($tgl_awal) && !empty($tgl_akhir)) {
        if ($filter_tipe == 'masuk') {
            $sql .= " AND DATE(pd.tglregistrasi) BETWEEN :tgl_awal AND :tgl_akhir";
        } else {
            $sql .= " AND DATE(pd.tglpulang) BETWEEN :tgl_awal AND :tgl_akhir";
        }
        $params[':tgl_awal'] = $tgl_awal;
        $params[':tgl_akhir'] = $tgl_akhir;
    } elseif (!empty($tgl_awal)) {
        if ($filter_tipe == 'masuk') {
            $sql .= " AND DATE(pd.tglregistrasi) >= :tgl_awal";
        } else {
            $sql .= " AND DATE(pd.tglpulang) >= :tgl_awal";
        }
        $params[':tgl_awal'] = $tgl_awal;
    } elseif (!empty($tgl_akhir)) {
        if ($filter_tipe == 'masuk') {
            $sql .= " AND DATE(pd.tglregistrasi) <= :tgl_akhir";
        } else {
            $sql .= " AND DATE(pd.tglpulang) <= :tgl_akhir";
        }
        $params[':tgl_akhir'] = $tgl_akhir;
    }
}

if (!empty($filter_departemen)) {
    $sql .= " AND dep_akhir.id = :departemen_id";
    $params[':departemen_id'] = $filter_departemen;
}
if (!empty($filter_ruangan)) {
    $sql .= " AND ru_akhir.id = :ruangan_id";
    $params[':ruangan_id'] = $filter_ruangan;
}
if (!empty($filter_penjamin)) {
    if ($filter_penjamin == 'BPJS') {
        $sql .= " AND rk.namarekanan ILIKE '%BPJS%'";
    } elseif ($filter_penjamin == 'UMUM') {
        $sql .= " AND (rk.namarekanan IS NULL OR (rk.namarekanan NOT ILIKE '%BPJS%' AND rk.namarekanan NOT ILIKE '%LAPAD RUHAMA%'))";
    } elseif ($filter_penjamin == 'LAPAD RUHAMA') {
        $sql .= " AND rk.namarekanan ILIKE '%LAPAD RUHAMA%'";
    }
}
if (!empty($filter_carabayar)) {
    $sql .= " AND cb.carabayar ILIKE :carabayar";
    $params[':carabayar'] = '%' . $filter_carabayar . '%';
}
if (!empty($search)) {
    $sql .= " AND (ps.namapasien ILIKE :search OR ps.nocm ILIKE :search OR pd.noregistrasi ILIKE :search)";
    $params[':search'] = '%' . $search . '%';
}

$countSql = "SELECT COUNT(*) as total FROM ({$sql}) as subquery";
$stmtCount = $pdo->prepare($countSql);
foreach ($params as $key => $value) {
    $stmtCount->bindValue($key, $value);
}
$stmtCount->execute();
$total_records = $stmtCount->fetchColumn();
$total_pages = ceil($total_records / $limit);

$sql .= " ORDER BY pd.tglpulang::date DESC, LOWER(ps.namapasien) ASC LIMIT :limit OFFSET :offset";
$params[':limit'] = $limit;
$params[':offset'] = $offset;

$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$data = $stmt->fetchAll();

if ($tmBatchStartRequest) {
    tmBatchStartExport(
        $data,
        $tmBatchStartToken,
        $tgl_pulang_filter,
        $tgl_awal,
        $tgl_akhir,
        $filter_tipe
    );
}

if ($tmResumeBatchStartRequest) {
    tmResumeStartExport(
        $data,
        $tmResumeStartToken,
        $tgl_pulang_filter,
        $tgl_awal,
        $tgl_akhir,
        $filter_tipe,
        $kdProfile
    );
}

if ($tmSalinanBatchStartRequest) {
    tmSalinanStartExport(
        $data,
        $tmSalinanBatchStartToken,
        $tgl_pulang_filter,
        $tgl_awal,
        $tgl_akhir,
        $filter_tipe
    );
}

// Baca layanan yang masuk billing untuk pasien pada halaman ini, lalu petakan
// jenis pemeriksaan yang perlu ditampilkan sebagai penanda di nama tabel.
$billingFlagsByRegistration = array();
$billingRegistrationIds = array_values(array_unique(array_filter(array_map(function ($row) {
    return isset($row['id_registrasi']) ? (string) $row['id_registrasi'] : '';
}, $data), function ($id) {
    return trim($id) !== '';
})));

if (!empty($billingRegistrationIds)) {
    $billingPlaceholders = array();
    $billingParams = array(':billing_kdprofile' => (int) $kdProfile);
    foreach ($billingRegistrationIds as $index => $registrationId) {
        $placeholder = ':billing_registration_' . $index;
        $billingPlaceholders[] = $placeholder;
        $billingParams[$placeholder] = $registrationId;
    }

    $billingSql = "
        SELECT
            apd.noregistrasifk AS id_registrasi,
            MAX(CASE WHEN prd.namaproduk ILIKE '%USG%' THEN 1 ELSE 0 END) AS has_usg,
            MAX(CASE WHEN prd.namaproduk ILIKE '%CTG%' THEN 1 ELSE 0 END) AS has_ctg,
            MAX(CASE WHEN prd.namaproduk ILIKE '%ECG%'
                      OR prd.namaproduk ILIKE '%EKG%' THEN 1 ELSE 0 END) AS has_ecg,
            MAX(CASE WHEN prd.namaproduk ILIKE '%PERSALINAN%' THEN 1 ELSE 0 END) AS has_persalinan,
            MAX(CASE WHEN prd.namaproduk ILIKE '%TRANSFUSI%'
                      OR prd.namaproduk ILIKE '%TRANFUSI%' THEN 1 ELSE 0 END) AS has_transfusi,
            -- Detect childbirth/obstetric surgery billing separately from the room-based ANC label.
            MAX(CASE WHEN pp.hargasatuan > 0
                      AND (prd.namaproduk ILIKE '%PERSALINAN%'
                           OR prd.namaproduk ILIKE '%OPERASI%'
                           OR prd.namaproduk ILIKE '%BEDAH%'
                           OR prd.namaproduk ILIKE '%SECTIO%'
                           OR prd.namaproduk ILIKE '%SEKSIO%'
                           OR prd.namaproduk ILIKE '%CAESAR%'
                           OR prd.namaproduk ILIKE '%CESAR%'
                           OR prd.namaproduk ~* '(^|[^A-Z0-9])SC([^A-Z0-9]|$)')
                      THEN 1 ELSE 0 END) AS has_shk_delivery
        FROM pelayananpasien_t pp
        INNER JOIN antrianpasiendiperiksa_t apd ON apd.norec = pp.noregistrasifk
        INNER JOIN produk_m prd ON prd.id = pp.produkfk
        WHERE pp.statusenabled = true
          AND pp.kdprofile = :billing_kdprofile
          AND pp.jumlah > 0
          AND apd.noregistrasifk IN (" . implode(', ', $billingPlaceholders) . ")
        GROUP BY apd.noregistrasifk
    ";
    $billingStmt = $pdo->prepare($billingSql);
    foreach ($billingParams as $key => $value) {
        $billingStmt->bindValue(
            $key,
            $value,
            $key === ':billing_kdprofile' ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }
    $billingStmt->execute();
    foreach ($billingStmt->fetchAll() as $billingRow) {
        $billingFlagsByRegistration[(string) $billingRow['id_registrasi']] = $billingRow;
    }
}

// Hitung lama dirawat dan siapkan nama tabel beserta penanda layanan billing.
foreach ($data as &$row) {
    $billingFlags = $billingFlagsByRegistration[(string) ($row['id_registrasi'] ?? '')] ?? array();
    $billingLabels = array();
    foreach (array(
        'has_usg' => 'USG',
        'has_ctg' => 'CTG',
        'has_ecg' => 'ECG',
        'has_persalinan' => 'PERSALINAN',
        'has_transfusi' => 'TRANSFUSI',
    ) as $flag => $label) {
        if (!empty($billingFlags[$flag])) {
            $billingLabels[] = $label;
        }
    }
    $isFemaleNonBaby = empty($row['is_bayi'])
        && stripos((string) ($row['jeniskelamin'] ?? ''), 'perempuan') !== false;
    $isInMaternityWard = stripos((string) ($row['ruangan_akhir'] ?? ''), 'lavender') !== false;
    if ($isFemaleNonBaby && $isInMaternityWard) {
        $billingLabels[] = 'ANC';
    }
    if (
        ($isFemaleNonBaby && $isInMaternityWard && !empty($billingFlags['has_shk_delivery']))
        || !empty($row['has_shk_self'])
        || !empty($row['has_shk_baby_sep'])
        || !empty($row['has_shk_baby_no_sep'])
    ) {
        $billingLabels[] = 'SHK';
    }

    $patientName = trim((string) ($row['namapasien'] ?? ''));
    $patientName = function_exists('mb_substr')
        ? mb_substr($patientName, 0, 25, 'UTF-8')
        : substr($patientName, 0, 25);

    $isFlowchartRoom = preg_match(
        '/(?:^|[^A-Z0-9])(?:ICU|NICU|PICU|PICCU)(?=$|[^A-Z0-9])/i',
        (string) ($row['ruangan_akhir'] ?? '')
    ) === 1;
    $patientDisplayLabels = $billingLabels;
    if ($isFlowchartRoom) {
        array_unshift($patientDisplayLabels, 'FLOWCHART');
    }
    if (!empty($patientDisplayLabels)) {
        $patientName .= ($patientName !== '' ? ' - ' : '') . implode(' - ', $patientDisplayLabels);
    }
    // Label kelas dari ruangan akhir ditulis pada nama pasien: Tulip = kls 1,
    // Dahlia = kls 2, selainnya kls 3 (misalnya "BUDI - USG (kls 1)").
    $patientClassLabel = tmPatientClassLabel($row['ruangan_akhir'] ?? '');
    if ($patientName !== '') {
        $patientName .= ' (' . $patientClassLabel . ')';
    }
    $row['namapasien_tabel'] = $patientName;
    $noRm = trim((string) ($row['nocm'] ?? ''));
    $row['nama_pasien_tampilan'] = $noRm !== '' ? $noRm . ' - ' . $patientName : $patientName;

    $lamaDirawat = '-';
    $hariPerawatan = 0;
    if (!empty($row['tgl_masuk']) && !empty($row['tglpulang'])) {
        $hari = floor((strtotime($row['tglpulang']) - strtotime($row['tgl_masuk'])) / 86400);
        $jam = floor(((strtotime($row['tglpulang']) - strtotime($row['tgl_masuk'])) % 86400) / 3600);
        $lamaDirawat = $hari . ' hari ' . $jam . ' jam';
        $hariPerawatan = $hari;
    }
    $row['lama_dirawat'] = $lamaDirawat;
    $row['hari_perawatan'] = $hariPerawatan + 1;
}
unset($row);

function hitungUmur($tgl_lahir) {
    if (empty($tgl_lahir)) return '-';
    $birth = new DateTime($tgl_lahir);
    $now = new DateTime();
    $diff = $now->diff($birth);
    $umur = '';
    if ($diff->y > 0) $umur .= $diff->y . ' thn ';
    if ($diff->m > 0) $umur .= $diff->m . ' bln ';
    if ($diff->d > 0 && $diff->y == 0 && $diff->m == 0) $umur .= $diff->d . ' hr';
    return trim($umur);
}

function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

if ($export_excel == 'true') {
    // (kode export excel tidak diubah)
    exit;
}

// Cek pasien pada halaman ini yang memiliki Resume Medis Rawat Inap aktif di port 8002.
// Pasien tanpa resume rawat inap tidak ditawarkan tombol Resume aktif dan dilewati di Generate Semua Resume.
$resumeRanapMap = array();
$resumeLookupReady = false;
if ($token !== '' && !empty($data)) {
    $resumePairs = array();
    foreach ($data as $resumeRow) {
        $resumeNoreg = trim((string) ($resumeRow['noregistrasi'] ?? ''));
        if ($resumeNoreg !== '') {
            $resumePairs[] = array('noregistrasi' => $resumeNoreg);
        }
    }
    $resumeLookupError = '';
    $resumeLookupResult = tmResumeLookupAvailability($resumePairs, $token, (int) $kdProfile, $resumeLookupError, 10, 3);
    if (is_array($resumeLookupResult)) {
        $resumeRanapMap = $resumeLookupResult;
        $resumeLookupReady = true;
    }
}

// ============================================================
// BUAT PARAMETER UNTUK RESET SEARCH
// ============================================================
$resetParams = $_GET;
unset($resetParams['search']);
unset($resetParams['page']);
$resetQuery = http_build_query($resetParams);
$resetUrl = '?' . $resetQuery;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <link rel="icon" type="image/png" href="logo_only.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        @media print {
            .print-hide { display: none !important; }
            .table-container { margin: 0 !important; padding: 0 !important; overflow: visible !important; width: 100% !important; }
            table { width: 100% !important; border-collapse: collapse !important; font-size: 10pt !important; }
            th, td { border: 1px solid #000 !important; padding: 4px !important; background-color: #fff !important; color: #000 !important; }
            th { background-color: #f0f0f0 !important; font-weight: bold !important; }
            tr { page-break-inside: avoid; }
        }
        @media screen {
            .table-container { overflow-x: auto; max-width: 100%; }
            table th, table td { padding: 0.25rem 0.5rem !important; font-size: 0.75rem !important; line-height: 1rem !important; }
        }
        .patient-row.is-selected {
            background-color: #bbf7d0 !important;
        }
        .btn-laboratorium-modal {
                cursor: pointer;
            }
        .btn-detail {
            background-color: #3b82f6;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.75rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            margin-right: 2px;
        }
        .btn-detail:hover {
            background-color: #1d4ed8;
        }
        .btn-radiologi {
            background-color: #a079fc;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.75rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            text-decoration: none;
            display: inline-block;
            margin-right: 2px;
        }
        .btn-radiologi:hover {
            background-color: #7c3aed;
        }
        .btn-emr {
            background-color: #10b981;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.75rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            text-decoration: none;
            display: inline-block;
            margin-right: 2px;
        }
        .btn-emr:hover {
            background-color: #059669;
        }
        .btn-rekam-medis {
            background-color: #2563eb;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.65rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            text-decoration: none;
            display: inline-block;
            white-space: nowrap;
        }
        .btn-rekam-medis:hover {
            background-color: #1d4ed8;
        }
        .btn-rekam-medis-2 {
            background-color: #6d28d9;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.65rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            text-decoration: none;
            display: inline-block;
            white-space: nowrap;
        }
        .btn-rekam-medis-2:hover {
            background-color: #5b21b6;
        }
        .btn-rekam-medis-salinan {
            background-color: #7c3aed;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.55rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            text-decoration: none;
            display: inline-block;
            white-space: nowrap;
        }
        a.btn-rekam-medis-salinan:hover {
            background-color: #6d28d9;
            color: white;
        }
        .btn-resume {
            background-color: #0d9488;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.65rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            text-decoration: none;
            display: inline-block;
            white-space: nowrap;
        }
        a.btn-resume:hover {
            background-color: #0f766e;
        }
        .btn-billing {
            background-color: #f59e0b;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.75rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            text-decoration: none;
            display: inline-block;
        }
        .btn-billing:hover {
            background-color: #d97706;
        }
        .btn-laboratorium {
            background-color: #0ea5e9;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.75rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            text-decoration: none;
            display: inline-block;
            margin-right: 2px;
        }
        .btn-laboratorium:hover {
            background-color: #0284c7;
        }
        .btn-cetak-surat {
            background-color: #dc2626;
            color: white;
            font-weight: bold;
            padding: 0.25rem 0.75rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            text-decoration: none;
            display: inline-block;
            margin-right: 2px;
        }
        .btn-cetak-surat:hover {
            background-color: #b91c1c;
        }

        .btn-action {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 12px;
    border-radius: 9999px;
    font-size: 0.75rem;
    font-weight: 500;
    border: none;
    cursor: pointer;
}
.btn-hasil { background: #10b981; color: white; }
.btn-cetak { background: #f59e0b; color: white; }
.btn-hasil:disabled, .btn-cetak:disabled {
    background: #d1d5db;
    color: #6b7280;
    cursor: not-allowed;
    opacity: 0.5;
}
.btn-emr-modal {
    cursor: pointer;
}
.btn-bundle {
    background-color: #8b5cf6;
    color: white;
    font-weight: bold;
    padding: 0.25rem 0.75rem;
    border-radius: 0.25rem;
    font-size: 0.75rem;
    border: none;
    cursor: pointer;
    display: inline-block;
    margin-right: 2px;
}
.btn-bundle:hover {
    background-color: #7c3aed;
}
/* ===== Read-only SPRI print-date information ===== */
.spri-dates { list-style: none; padding: 0; margin: 0.35rem 0 0; }
.spri-dates li { display: flex; justify-content: space-between; gap: 0.6rem; font-size: 0.70rem; color: #4b5563; padding: 0.12rem 0; border-bottom: 1px dashed #f3f4f6; }
.spri-dates li span:last-child { font-weight: 600; color: #111827; }
    </style>
</head>
<body class="bg-gray-100 p-4">
    <!-- Status proses Rekam Medis: penyesuaian tanggal cetak SPRI dan pemeriksaan Asesmen sebelum PDF dibuka. -->
    <div id="rekamMedisProgress" class="fixed inset-0 bg-gray-900 bg-opacity-60 flex items-center justify-center p-4 hidden print-hide" style="z-index:1200;" role="dialog" aria-modal="true" aria-labelledby="rekamMedisProgressTitle">
        <div class="w-full max-w-md rounded-xl bg-white shadow-2xl p-6 text-center">
            <div id="rekamMedisProgressIcon" class="text-3xl text-emerald-600 mb-3"><i class="fas fa-spinner fa-spin"></i></div>
            <h3 id="rekamMedisProgressTitle" class="text-lg font-semibold text-gray-800">Menyiapkan Rekam Medis</h3>
            <p id="rekamMedisProgressStatus" class="mt-2 text-sm text-gray-600" aria-live="polite">Memeriksa data...</p>
            <p id="rekamMedisProgressError" class="mt-3 text-sm text-red-700 hidden" role="alert"></p>
            <button id="closeRekamMedisProgress" type="button" class="mt-4 px-4 py-2 rounded-lg bg-gray-600 hover:bg-gray-700 text-white text-sm hidden">Tutup</button>
        </div>
    </div>

    <div id="batchRekamMedisModal" class="fixed inset-0 bg-gray-900 bg-opacity-60 flex items-center justify-center p-4 hidden print-hide" style="z-index:1250;" role="dialog" aria-modal="true" aria-labelledby="batchRekamMedisTitle">
        <div class="w-full max-w-3xl rounded-xl bg-white shadow-2xl p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div class="flex items-start gap-3">
                    <div id="batchRekamMedisIcon" class="text-2xl text-emerald-600"><i class="fas fa-spinner fa-spin"></i></div>
                    <div>
                        <h3 id="batchRekamMedisTitle" class="text-lg font-semibold text-gray-800">Generate Semua Rekam Medis</h3>
                        <p id="batchRekamMedisSummary" class="mt-1 text-sm text-gray-600" aria-live="polite">Menyiapkan daftar pasien...</p>
                    </div>
                </div>
                <button id="closeBatchRekamMedis" type="button" class="px-3 py-1.5 rounded-lg bg-gray-600 hover:bg-gray-700 text-white text-sm hidden">Tutup</button>
            </div>
            <div id="batchRekamMedisProgress" class="mt-4 h-2 w-full rounded-full bg-gray-200 overflow-hidden" role="progressbar" aria-label="Progres generate rekam medis" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <div id="batchRekamMedisProgressBar" class="h-full rounded-full bg-emerald-500 transition-all duration-300" style="width:0%"></div>
            </div>
            <div class="mt-4 rounded-lg border border-emerald-100 bg-emerald-50 p-3">
                <p id="batchRekamMedisCurrentPatient" class="text-sm font-semibold text-gray-800">Menunggu daftar pasien...</p>
                <p id="batchRekamMedisCurrentStep" class="mt-1 text-xs text-gray-600" aria-live="polite">Perbaikan data akan dilakukan sebelum PDF dibuat.</p>
            </div>
            <div id="batchRekamMedisLog" class="mt-3 max-h-64 overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 p-2 text-xs space-y-1" aria-live="polite"></div>
            <p id="batchRekamMedisError" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700 hidden" role="alert"></p>
        </div>
    </div>

    <!-- Modal Generate Semua Resume Medis Rawat Inap (PDF gambar dari port 8002) -->
    <div id="batchResumeModal" class="fixed inset-0 bg-gray-900 bg-opacity-60 flex items-center justify-center p-4 hidden print-hide" style="z-index:1260;" role="dialog" aria-modal="true" aria-labelledby="batchResumeTitle">
        <div class="w-full max-w-3xl rounded-xl bg-white shadow-2xl p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div class="flex items-start gap-3">
                    <div id="batchResumeIcon" class="text-2xl text-teal-600"><i class="fas fa-spinner fa-spin"></i></div>
                    <div>
                        <h3 id="batchResumeTitle" class="text-lg font-semibold text-gray-800">Generate Semua Resume</h3>
                        <p id="batchResumeSummary" class="mt-1 text-sm text-gray-600" aria-live="polite">Menyiapkan daftar resume rawat inap...</p>
                    </div>
                </div>
                <button id="closeBatchResume" type="button" class="px-3 py-1.5 rounded-lg bg-gray-600 hover:bg-gray-700 text-white text-sm hidden">Tutup</button>
            </div>
            <div id="batchResumeProgress" class="mt-4 h-2 w-full rounded-full bg-gray-200 overflow-hidden" role="progressbar" aria-label="Progres generate resume" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <div id="batchResumeProgressBar" class="h-full rounded-full bg-teal-500 transition-all duration-300" style="width:0%"></div>
            </div>
            <div class="mt-4 rounded-lg border border-teal-100 bg-teal-50 p-3">
                <p id="batchResumeCurrentPatient" class="text-sm font-semibold text-gray-800">Menunggu daftar pasien...</p>
                <p id="batchResumeCurrentStep" class="mt-1 text-xs text-gray-600" aria-live="polite">Resume diambil dari port 8002 dalam format PDF gambar. Pasien tanpa resume rawat inap dilewati.</p>
            </div>
            <div id="batchResumeLog" class="mt-3 max-h-64 overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 p-2 text-xs space-y-1" aria-live="polite"></div>
            <p id="batchResumeError" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700 hidden" role="alert"></p>
        </div>
    </div>

    <!-- Modal Generate Semua Rekam Medis Salinan (PDF SALINAN dari port 8002) -->
    <div id="batchSalinanModal" class="fixed inset-0 bg-gray-900 bg-opacity-60 flex items-center justify-center p-4 hidden print-hide" style="z-index:1270;" role="dialog" aria-modal="true" aria-labelledby="batchSalinanTitle">
        <div class="w-full max-w-3xl rounded-xl bg-white shadow-2xl p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div class="flex items-start gap-3">
                    <div id="batchSalinanIcon" class="text-2xl text-violet-600"><i class="fas fa-spinner fa-spin"></i></div>
                    <div>
                        <h3 id="batchSalinanTitle" class="text-lg font-semibold text-gray-800">Generate Semua Rekam Medis Salinan</h3>
                        <p id="batchSalinanSummary" class="mt-1 text-sm text-gray-600" aria-live="polite">Menyiapkan daftar pasien...</p>
                    </div>
                </div>
                <button id="closeBatchSalinan" type="button" class="px-3 py-1.5 rounded-lg bg-gray-600 hover:bg-gray-700 text-white text-sm hidden">Tutup</button>
            </div>
            <div id="batchSalinanProgress" class="mt-4 h-2 w-full rounded-full bg-gray-200 overflow-hidden" role="progressbar" aria-label="Progres generate rekam medis salinan" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <div id="batchSalinanProgressBar" class="h-full rounded-full bg-violet-500 transition-all duration-300" style="width:0%"></div>
            </div>
            <div class="mt-4 rounded-lg border border-violet-100 bg-violet-50 p-3">
                <p id="batchSalinanCurrentPatient" class="text-sm font-semibold text-gray-800">Menunggu daftar pasien...</p>
                <p id="batchSalinanCurrentStep" class="mt-1 text-xs text-gray-600" aria-live="polite">Perbaikan data akan dilakukan sebelum PDF Salinan dibuat.</p>
            </div>
            <div id="batchSalinanLog" class="mt-3 max-h-64 overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 p-2 text-xs space-y-1" aria-live="polite"></div>
            <p id="batchSalinanError" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700 hidden" role="alert"></p>
        </div>
    </div>

    <!-- Radiologi & Laboratorium standalone dihapus — sekarang terintegrasi di modal EMR (ajax_emr_detail.php) -->
    <!-- Modal EMR (AJAX) — card LIST_EMR native PHP (port dari frontend Vue t-emr-detail) -->
    <div id="emrModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50 hidden print-hide">
        <div class="relative top-4 mx-auto p-3 border w-full max-w-6xl shadow-lg rounded-lg bg-white mb-8">
            <div class="flex justify-between items-center border-b pb-2 mb-3 gap-3">
                <h3 class="text-base font-semibold text-gray-800 truncate">
                    <i class="fas fa-notes-medical text-emerald-600 mr-1"></i>
                    EMR — <span id="emrNoreg"></span>
                </h3>
                <div class="flex items-center gap-1.5 flex-shrink-0">
                    <button id="reloadEmrModal"
                            class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-emerald-600 hover:bg-emerald-50 transition"
                            type="button" title="Muat ulang daftar EMR" aria-label="Muat ulang daftar EMR">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                    <button id="closeEmrModal"
                            class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 transition"
                            type="button" aria-label="Tutup">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            <div id="emrContent" class="text-sm">
                <div class="flex justify-center items-center py-8">
                    <i class="fas fa-spinner fa-spin text-2xl text-gray-400"></i>
                    <span class="ml-2 text-gray-500">Memuat data...</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal informasi tanggal SPRI tersimpan dan tanggal yang dipakai saat cetak (read-only). -->
    <div id="spriModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50 hidden print-hide">
        <div class="relative top-10 mx-auto p-4 border w-full max-w-md shadow-lg rounded-lg bg-white mb-8" style="border-color:#fbbf24;">
            <div class="flex justify-between items-center border-b pb-2 mb-3" style="border-color:#fde68a;">
                <h3 class="text-sm font-semibold" style="color:#92400e;">
                    <i class="fas fa-calendar-alt text-amber-500 mr-1"></i>
                    Tanggal SPRI — <span id="spriNoreg"></span>
                </h3>
                <div class="flex items-center gap-1 flex-shrink-0">
                    <button id="reloadSpriModal" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:text-amber-600 hover:bg-amber-50 transition" type="button" title="Muat ulang tanggal SPRI" aria-label="Muat ulang tanggal SPRI">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                    <button id="closeSpriModal" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 transition" type="button" aria-label="Tutup">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            <div id="spriContent" class="text-sm">
                <div class="flex justify-center items-center py-6">
                    <i class="fas fa-spinner fa-spin text-xl text-gray-400"></i>
                    <span class="ml-2 text-gray-500">Memuat tanggal SPRI...</span>
                </div>
            </div>
        </div>
    </div>
    <!-- Modal Bundle (AJAX) -->
<div id="bundleModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50 hidden print-hide">
    <div class="relative top-10 mx-auto p-5 border w-full max-w-4xl shadow-lg rounded-lg bg-white">
        <div class="flex justify-between items-center border-b pb-2 mb-3">
            <h3 class="text-lg font-semibold text-gray-800">
                Daftar Bundle PDF - <span id="bundleNoreg"></span>
            </h3>
            <button id="closeBundleModal" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div id="bundleContent" class="text-sm">
            <div class="flex justify-center items-center py-8">
                <i class="fas fa-spinner fa-spin text-2xl text-gray-400"></i>
                <span class="ml-2 text-gray-500">Memuat data...</span>
            </div>
        </div>
    </div>
</div>
<div class="max-w-full mx-auto bg-white rounded-lg shadow-lg overflow-hidden">
    <!-- Header -->
    <div class="px-4 py-3 flex flex-col gap-3 sm:flex-row sm:justify-between sm:items-center print-hide">
        <div>
            <h1 class="text-lg font-bold">Laporan Kunjungan Pasien</h1>
            <p class="text-xs text-gray-300">RSUD Malangbong</p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            <form method="GET" class="flex flex-wrap items-end gap-2">
                <?php
                    $dateFilterParams = $_GET;
                    foreach (['filter_tipe', 'tgl_awal', 'tgl_akhir', 'tgl_pulang_filter', 'search', 'page', 'action', 'export_excel'] as $dateParam) {
                        unset($dateFilterParams[$dateParam]);
                    }
                    foreach ($dateFilterParams as $key => $value) {
                        if ($key !== '' && is_scalar($value)) {
                            echo '<input type="hidden" name="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '">';
                        }
                    }
                ?>
                <div class="min-w-[170px]">
                    <label for="tgl_pulang_filter" class="block text-xs font-semibold text-gray-700">Tanggal Pulang</label>
                    <input type="date" id="tgl_pulang_filter" name="tgl_pulang_filter" required
                           value="<?= htmlspecialchars($tgl_pulang_filter, ENT_QUOTES, 'UTF-8') ?>"
                           class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-green-500 focus:border-green-500">
                </div>
                <button type="submit" class="bg-green-500 hover:bg-green-700 text-white px-3 py-1.5 rounded-lg text-sm font-semibold flex items-center gap-2 whitespace-nowrap">
                    <i class="fas fa-filter"></i> Filter Tanggal Pulang
                </button>
            </form>
            <button id="toggleFilterBtn" class="bg-gray-500 hover:bg-gray-700 text-white px-3 py-1.5 rounded-lg text-sm font-semibold flex items-center gap-2 whitespace-nowrap" type="button">
                <i class="fas fa-sliders-h"></i> Filter Lainnya
            </button>
        </div>
    </div>

    <!-- Modal Filter -->
    <div id="filterModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50 hidden print-hide">
        <div class="relative top-20 mx-auto p-5 border w-full max-w-4xl shadow-lg rounded-lg bg-white">
            <div class="flex justify-between items-center border-b pb-2 mb-3">
                <h3 class="text-lg font-semibold text-gray-800">Filter Data</h3>
                <button id="closeModalBtn" class="text-gray-500 hover:text-gray-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <input type="hidden" name="filter_tipe" value="<?= htmlspecialchars($filter_tipe, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="tgl_awal" value="<?= htmlspecialchars($tgl_awal, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="tgl_akhir" value="<?= htmlspecialchars($tgl_akhir, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="tgl_pulang_filter" value="<?= htmlspecialchars($tgl_pulang_filter, ENT_QUOTES, 'UTF-8') ?>">
                <div>
                    <label class="block text-xs font-semibold text-gray-700">🏥 Departemen</label>
                    <select name="filter_departemen" class="w-full border rounded px-2 py-1 text-xs">
                        <option value="">Semua</option>
                        <?php foreach ($departemenList as $d): ?>
                            <option value="<?= $d['id'] ?>" <?= $filter_departemen==$d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['namadepartemen']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">🏥 Ruangan</label>
                    <select name="filter_ruangan" class="w-full border rounded px-2 py-1 text-xs">
                        <option value="">Semua</option>
                        <?php foreach ($ruanganList as $r): ?>
                            <option value="<?= $r['id'] ?>" <?= $filter_ruangan==$r['id'] ? 'selected' : '' ?>><?= htmlspecialchars($r['namaruangan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">👥 Penjamin</label>
                    <select name="filter_penjamin" class="w-full border rounded px-2 py-1 text-xs">
                        <option value="">Semua</option>
                        <option value="BPJS" <?= $filter_penjamin=='BPJS' ? 'selected' : '' ?>>BPJS</option>
                        <option value="UMUM" <?= $filter_penjamin=='UMUM' ? 'selected' : '' ?>>UMUM</option>
                        <option value="ASURANSI" <?= $filter_penjamin=='ASURANSI' ? 'selected' : '' ?>>ASURANSI</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">💳 Cara Bayar</label>
                    <select name="filter_carabayar" class="w-full border rounded px-2 py-1 text-xs">
                        <option value="">Semua</option>
                        <?php foreach ($carabayarList as $cb): ?>
                            <option value="<?= htmlspecialchars($cb['carabayar']) ?>" <?= $filter_carabayar==$cb['carabayar'] ? 'selected' : '' ?>><?= htmlspecialchars($cb['carabayar']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex items-end justify-end gap-2 col-span-1 md:col-span-3">
                    <button type="submit" class="bg-green-500 hover:bg-green-700 text-white px-4 py-1 rounded text-sm font-semibold">Terapkan Filter</button>
                    <a href="?" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-1 rounded text-sm font-semibold">Reset</a>
                    <a href="?<?= http_build_query(array_merge($_GET, ['export_excel'=>'true', 'page'=>1])) ?>" class="bg-green-500 hover:bg-green-700 text-white px-4 py-1 rounded text-sm font-semibold">📎 Export Excel</a>
                </div>
            </form>
        </div>
    </div>

    <!-- SEARCH BAR & FILTER -->
    <div class="bg-white px-4 py-2 print-hide border-b border-gray-200">
        <form method="GET" class="flex flex-wrap items-center gap-3" id="filterForm">
            <?php
                $hiddenParams = $_GET;
                unset($hiddenParams['filter_departemen']);
                unset($hiddenParams['filter_penjamin']);
                unset($hiddenParams['search']);
                unset($hiddenParams['page']);
                if ($searchAllPeriods) {
                    foreach (['filter_tipe', 'tgl_awal', 'tgl_akhir', 'tgl_pulang_filter'] as $dateParam) {
                        unset($hiddenParams[$dateParam]);
                    }
                }
                foreach ($hiddenParams as $key => $value) {
                    if ($key !== '') {
                        echo '<input type="hidden" name="' . htmlspecialchars($key) . '" value="' . htmlspecialchars($value) . '">';
                    }
                }
            ?>
            <div class="relative flex-1 min-w-[180px] max-w-md">
                <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                       placeholder="🔍 Cari Nama / No.RM / No.Reg..." 
                       class="w-full border border-gray-300 rounded-lg pl-8 pr-4 py-1.5 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-green-500" 
                       autofocus>
            </div>
            <button type="submit" class="bg-green-500 hover:bg-green-700 text-white px-4 py-1.5 rounded-lg text-sm font-semibold flex-shrink-0">Cari</button>
            <?php if (!empty($search)): ?>
                <a href="<?= $resetUrl ?>" class="text-sm text-gray-600 hover:text-gray-800 flex-shrink-0">Reset</a>
            <?php endif; ?>

            <div class="hidden sm:block w-px h-8 bg-gray-300"></div>

            <!-- Filter Departemen -->
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-sm font-medium text-gray-700 whitespace-nowrap">Dept:</span>
                <label class="inline-flex items-center cursor-pointer">
                    <input type="radio" name="filter_departemen" value="" 
                           <?= ($filter_departemen == '' ? 'checked' : '') ?>
                           onchange="this.form.submit()" class="sr-only peer">
                    <span class="px-3 py-1 text-sm font-medium rounded-full border border-gray-300 peer-checked:bg-green-500 peer-checked:text-white peer-checked:border-green-500 hover:bg-gray-50 transition-colors whitespace-nowrap">
                        Semua
                    </span>
                </label>
                <label class="inline-flex items-center cursor-pointer">
                    <input type="radio" name="filter_departemen" value="16" 
                           <?= ($filter_departemen == '16' ? 'checked' : '') ?>
                           onchange="this.form.submit()" class="sr-only peer">
                    <span class="px-3 py-1 text-sm font-medium rounded-full border border-gray-300 peer-checked:bg-green-500 peer-checked:text-white peer-checked:border-green-500 hover:bg-gray-50 transition-colors whitespace-nowrap">
                        Rawat Inap
                    </span>
                </label>
                <label class="inline-flex items-center cursor-pointer">
                    <input type="radio" name="filter_departemen" value="18" 
                           <?= ($filter_departemen == '18' ? 'checked' : '') ?>
                           onchange="this.form.submit()" class="sr-only peer">
                    <span class="px-3 py-1 text-sm font-medium rounded-full border border-gray-300 peer-checked:bg-green-500 peer-checked:text-white peer-checked:border-green-500 hover:bg-gray-50 transition-colors whitespace-nowrap">
                        Rawat Jalan
                    </span>
                </label>
            </div>

            <div class="hidden sm:block w-px h-8 bg-gray-300"></div>

            <!-- Filter Penjamin -->
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-sm font-medium text-gray-700 whitespace-nowrap">Penjamin:</span>
                <label class="inline-flex items-center cursor-pointer">
                    <input type="radio" name="filter_penjamin" value="" 
                           <?= ($filter_penjamin == '' ? 'checked' : '') ?>
                           onchange="this.form.submit()" class="sr-only peer">
                    <span class="px-3 py-1 text-sm font-medium rounded-full border border-gray-300 peer-checked:bg-green-500 peer-checked:text-white peer-checked:border-green-500 hover:bg-gray-50 transition-colors whitespace-nowrap">
                        Semua
                    </span>
                </label>
                <label class="inline-flex items-center cursor-pointer">
                    <input type="radio" name="filter_penjamin" value="BPJS" 
                           <?= ($filter_penjamin == 'BPJS' ? 'checked' : '') ?>
                           onchange="this.form.submit()" class="sr-only peer">
                    <span class="px-3 py-1 text-sm font-medium rounded-full border border-gray-300 peer-checked:bg-green-500 peer-checked:text-white peer-checked:border-green-500 hover:bg-gray-50 transition-colors whitespace-nowrap">
                        BPJS
                    </span>
                </label>
                <label class="inline-flex items-center cursor-pointer">
                    <input type="radio" name="filter_penjamin" value="UMUM" 
                           <?= ($filter_penjamin == 'UMUM' ? 'checked' : '') ?>
                           onchange="this.form.submit()" class="sr-only peer">
                    <span class="px-3 py-1 text-sm font-medium rounded-full border border-gray-300 peer-checked:bg-green-500 peer-checked:text-white peer-checked:border-green-500 hover:bg-gray-50 transition-colors whitespace-nowrap">
                        UMUM
                    </span>
                </label>
                <label class="inline-flex items-center cursor-pointer">
                    <input type="radio" name="filter_penjamin" value="LAPAD RUHAMA" 
                           <?= ($filter_penjamin == 'LAPAD RUHAMA' ? 'checked' : '') ?>
                           onchange="this.form.submit()" class="sr-only peer">
                    <span class="px-3 py-1 text-sm font-medium rounded-full border border-gray-300 peer-checked:bg-green-500 peer-checked:text-white peer-checked:border-green-500 hover:bg-gray-50 transition-colors whitespace-nowrap">
                        ASURANSI
                    </span>
                </label>
            </div>
        </form>
    </div>

    <div class="px-4 py-2 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-gray-100 bg-emerald-50 print-hide">
        <p class="text-xs text-gray-600">Rekam Medis: pasien sesuai syarat tombol Rekam Medis. Salinan: pasien di halaman ini sesuai syarat tombol Rekam Medis Salinan. Resume: pasien di halaman ini yang punya Resume Medis Rawat Inap (yang tidak punya dilewati).</p>
        <div class="flex flex-wrap items-center gap-2">
            <?php
                $laporanOperasiPeriodeUrl = 'http://192.168.22.251:8002/service/emr/laporan-operasi-periode?' . http_build_query(array(
                    'user' => $userCetak,
                    'kdprofile' => $kdProfile,
                    'token' => $token,
                ));
            ?>
            <?php if ($token !== ''): ?>
                <a href="<?= htmlspecialchars($laporanOperasiPeriodeUrl, ENT_QUOTES, 'UTF-8') ?>"
                   target="_blank" rel="noopener noreferrer"
                   class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-semibold flex items-center justify-center gap-2 whitespace-nowrap">
                    <i class="fas fa-file-medical"></i> Laporan Operasi Periode
                </a>
            <?php else: ?>
                <span class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-semibold flex items-center justify-center gap-2 whitespace-nowrap opacity-50 cursor-not-allowed"
                      title="Token cetak tidak tersedia. Muat ulang halaman.">
                    <i class="fas fa-file-medical"></i> Laporan Operasi Periode
                </span>
            <?php endif; ?>
            <button id="generateAllResume" type="button"
                    <?= $token === '' ? 'disabled' : '' ?>
                    data-token="<?= htmlspecialchars((string) $token, ENT_QUOTES, 'UTF-8') ?>"
                    title="Buat ZIP berisi PDF Resume Medis Rawat Inap (PDF gambar dari port 8002) untuk pasien di halaman ini yang memiliki resume; yang tidak punya resume rawat inap dilewati"
                    class="bg-teal-600 hover:bg-teal-700 disabled:opacity-50 disabled:cursor-not-allowed text-white px-4 py-2 rounded-lg text-sm font-semibold flex items-center justify-center gap-2 whitespace-nowrap">
                <i class="fas fa-file-pdf"></i> Generate Semua Resume (ZIP)
            </button>
            <button id="generateAllRekamMedis" type="button"
                    <?= $token === '' ? 'disabled' : '' ?>
                    data-token="<?= htmlspecialchars((string) $token, ENT_QUOTES, 'UTF-8') ?>"
                    class="bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed text-white px-4 py-2 rounded-lg text-sm font-semibold flex items-center justify-center gap-2 whitespace-nowrap">
                <i class="fas fa-file-archive"></i> Generate Semua Rekam Medis (ZIP)
            </button>
            <button id="generateAllSalinanRekamMedis" type="button"
                    <?= $token === '' ? 'disabled' : '' ?>
                    data-token="<?= htmlspecialchars((string) $token, ENT_QUOTES, 'UTF-8') ?>"
                    title="Buat ZIP berisi Salinan Rekam Medis (bertanda SALINAN, ttd acak milik masing-masing dokter/petugas; Rekam Medis asli tidak berubah) untuk pasien di halaman ini sesuai syarat tombol Rekam Medis Salinan"
                    class="bg-violet-600 hover:bg-violet-700 disabled:opacity-50 disabled:cursor-not-allowed text-white px-4 py-2 rounded-lg text-sm font-semibold flex items-center justify-center gap-2 whitespace-nowrap">
                <i class="fas fa-copy"></i> Generate Semua Rekam Medis Salinan (ZIP)
            </button>
        </div>
    </div>

    <!-- Tabel Data Pasien -->
    <div class="table-container">
        <table class="min-w-full">
            <thead>
                <tr>
                    <th class="text-xs px-1 py-1">No</th>
                    <th class="text-xs px-1 py-1">No RM - Nama Pasien</th>
                    <th class="text-xs px-1 py-1">Tgl Pulang</th>
                    <th class="text-xs px-1 py-1">Ruang Akhir</th>
                    <th class="text-xs px-1 py-1">Cara Bayar</th>
                    <th class="text-xs px-1 py-1 print-hide">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($data)): ?>
                    <tr><td colspan="6" class="text-center py-4 text-gray-500">❌ Tidak ada data</td></tr>
                <?php else: ?>
                    <?php $NO = 1; foreach ($data as $row): ?>
                        <?php 
                            $nocmfk = $row['nocmfk'] ?? '';
                            $norec_pd = $row['norec_pd'] ?? '';
                            $norec_apd = $row['norec_apd'] ?? '';
                            $linkEmr = 'https://192.168.22.81/module/emr/profile-pasien/page-emr/surat-permintaan-dirawat?'
                                . http_build_query(array(
                                    'nocmfk' => $nocmfk,
                                    'norec_pasien_daftar' => $norec_pd,
                                    'norec_pd' => $norec_pd,
                                    'norec_apd' => $norec_apd,
                                    'jenisobgyn' => '',
                                    'jenisinterna' => '',
                                    'jenistrauma' => '',
                                    'norec_emr' => $row['emrpasienfk_surat'] ?? '',
                                    'edit' => 'true',
                                ));
                            $linkBilling = "/service/kasir/billing/report/rincian-biaya?noregistrasi=" . urlencode($row['noregistrasi']) . "&bangsa=" . urlencode($row['bangsa'] ?? 'WNI') . "&user=" . urlencode($userCetak) . "&kdprofile=" . $kdProfile . "&token=" . urlencode($token);
                            $penjamin = (string) ($row['penjamin'] ?? '');
                            $isLapadPatient = stripos($penjamin, 'LAPAD') !== false;
                            $sepNumber = trim((string) ($row['nosep'] ?? ''));
                            $hasSep = !in_array(strtoupper($sepNumber), array('', '-', 'NULL', 'N/A'), true);
                            $canShowRekamMedis = $isLapadPatient
                                || (stripos($penjamin, 'BPJS') !== false && $hasSep);
                            $linkRekamMedis = '';
                            if ($canShowRekamMedis && !empty($row['noregistrasi']) && !empty($norec_pd) && $token !== '') {
                                $linkRekamMedis = 'http://192.168.22.251:8002/service/emr/cetak-all-rekam-medis?' . http_build_query(array(
                                    'noregistrasi' => $row['noregistrasi'],
                                    'norec_pd' => $norec_pd,
                                    'user' => $userCetak,
                                    'kdprofile' => $kdProfile,
                                    'bangsa' => $row['bangsa'] ?? 'WNI',
                                    'token' => $token,
                                ));
                            }
                            $rekamMedis2Noreg = trim((string) ($row['noregistrasi'] ?? ''));
                            $rekamMedis2DemoPatient = $rekamMedis2DemoEnabled
                                && in_array($rekamMedis2Noreg, $rekamMedis2DemoRegistrations, true);
                            $linkRekamMedis2 = '';
                            if ($rekamMedis2DemoPatient && $canShowRekamMedis && $rekamMedis2Noreg !== '' && !empty($norec_pd) && $token !== '') {
                                $linkRekamMedis2 = 'http://192.168.22.251:8002/service/emr/cetak-all-rekam-medis-2?' . http_build_query(array(
                                    'noregistrasi' => $rekamMedis2Noreg,
                                    'norec_pd' => $norec_pd,
                                    'user' => $userCetak,
                                    'kdprofile' => $kdProfile,
                                    'bangsa' => $row['bangsa'] ?? 'WNI',
                                    'token' => $token,
                                ));
                            }
                            $salinanNoreg = trim((string) ($row['noregistrasi'] ?? ''));
                            $salinanNorecPd = trim((string) ($norec_pd ?? ''));
                            $linkRekamMedisSalinan = '';
                            $salinanButtonEnabled = ($salinanNoreg !== '' && $salinanNorecPd !== '' && $token !== '');
                            if ($salinanButtonEnabled) {
                                $linkRekamMedisSalinan = 'http://192.168.22.251:8002/service/emr/cetak-salinan-rekam-medis?' . http_build_query(array(
                                    'noregistrasi' => $salinanNoreg,
                                    'norec_pd' => $salinanNorecPd,
                                    'user' => $userCetak,
                                    'kdprofile' => $kdProfile,
                                    'bangsa' => $row['bangsa'] ?? 'WNI',
                                    'token' => $token,
                                ));
                            }
                            $linkResume = '';
                            $resumeButtonEnabled = false;
                            $resumeButtonTitle = 'Pasien tidak memiliki resume rawat inap';
                            $noregRowKey = (string) ($row['noregistrasi'] ?? '');
                            if ($token === '') {
                                $resumeButtonTitle = 'Token cetak tidak tersedia. Muat ulang halaman.';
                            } elseif ($norec_pd !== '' && $noregRowKey !== '') {
                                if ($resumeLookupReady && !isset($resumeRanapMap[$noregRowKey])) {
                                    $resumeButtonEnabled = false;
                                } else {
                                    $resumePatientParams = array(
                                        'noregistrasi' => $noregRowKey,
                                        'norec_pd' => $norec_pd,
                                        'bangsa' => !empty($row['bangsa']) ? (string) $row['bangsa'] : 'WNI',
                                    );
                                    if ($resumeLookupReady && !empty($resumeRanapMap[$noregRowKey]['emrid'])) {
                                        $resumePatientParams['emrid'] = $resumeRanapMap[$noregRowKey]['emrid'];
                                    }
                                    if ($resumeLookupReady && !empty($resumeRanapMap[$noregRowKey]['emrpasienfk'])) {
                                        $resumePatientParams['emrpasienfk'] = $resumeRanapMap[$noregRowKey]['emrpasienfk'];
                                    }
                                    $linkResume = tmResumeBuildPdfUrl(
                                        'http://192.168.22.251:8002/service',
                                        $resumePatientParams,
                                        $userCetak,
                                        $kdProfile,
                                        $token
                                    );
                                    $resumeButtonEnabled = true;
                                    $resumeButtonTitle = 'Cetak langsung Resume Medis Rawat Inap (PDF gambar dari port 8002, tidak bisa disalin teksnya)';
                                }
                            }
                            $hasRadiologi = $row['has_radiologi'] ?? 0;
                            // === Rujukan Manual ===
                            $emrpasienfk_rujukan = $row['emrpasienfk_rujukan'] ?? '';
                            if (!empty($emrpasienfk_rujukan)) {
                                $linkRujukan = "https://192.168.22.81/service/emr/cetak/RujukanPasien?pdf=true"
                                    . "&emrpasienfk=" . urlencode($emrpasienfk_rujukan)
                                    . "&user=" . urlencode($userCetak)
                                    . "&kdprofile=" . $kdProfile
                                    . "&token=" . urlencode($token);
                            }
                        ?>
                        <tr
    class="hover:bg-gray-200 transition-all patient-row cursor-pointer"
    title="Klik sekali untuk menandai pasien; klik dua kali untuk membuka Rekam Medis"
    data-nosep="<?= htmlspecialchars((string) ($row['nosep'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
    data-emr-url="<?= htmlspecialchars($linkEmr, ENT_QUOTES, 'UTF-8') ?>">
                            <th class="text-xs px-1 py-1"><?= $NO++ ?></th>
                            <td class="border text-xs px-1 py-0.5"><?= htmlspecialchars((string) ($row['nama_pasien_tampilan'] ?? $row['namapasien_tabel'] ?? $row['namapasien'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="border text-xs px-1 py-0.5 font-bold"><?= htmlspecialchars(tmFormatTanggalId($row['tglpulang'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="border text-xs px-1 py-0.5 font-bold"><?= htmlspecialchars($row['ruangan_akhir'] ?? '-') ?></td>
                            <td class="border text-xs px-1 py-0.5">
                                <?php
                                $penjamin = $row['penjamin'];
                                if ($penjamin == 'BPJS KESEHATAN') {
                                    echo '<span class="px-2 py-1 bg-blue-200 rounded-full text-xs ">BPJS</span>';
                                } elseif ($penjamin == 'Diri Sendiri') {
                                    echo '<span class="px-2 py-1 bg-red-200 rounded-full text-xs ">UMUM</span>';
                                } else {
                                    echo '<span class="px-2 py-1 bg-yellow-200 rounded-full text-xs ">LAPAD</span>';
                                }
                                ?>
                            </td>
                            <td class="border flex justify-content-between text-xs px-1 py-0.5 print-hide text-center gap-1">
                                <!-- Tombol EMR → modal card LIST_EMR (ajax_emr_detail.php native) -->
                                <button type="button"
                                        class="btn-emr btn-emr-modal"
                                        data-norec_pd="<?= htmlspecialchars($norec_pd) ?>"
                                        data-noregistrasi="<?= htmlspecialchars($row['noregistrasi']) ?>"
                                        data-nocmfk="<?= htmlspecialchars($row['nocmfk']) ?>"
                                        data-norec_apd="<?= htmlspecialchars($row['norec_apd']) ?>"
                                        data-emr_surat_fk="<?= htmlspecialchars($row['emrpasienfk_surat'] ?? '') ?>"
                                        data-nama="<?= htmlspecialchars($row['namapasien']) ?>"
                                        title="Lihat daftar EMR pasien">
                                    <i class="fas fa-stethoscope"></i> EMR
                                </button>
                                <?php if ($canShowRekamMedis): ?>
                                    <?php if ($linkRekamMedis !== ''): ?>
                                        <a href="<?= htmlspecialchars($linkRekamMedis, ENT_QUOTES, 'UTF-8') ?>"
                                           target="_blank" rel="noopener noreferrer" class="btn-rekam-medis"
                                           data-norec_pd="<?= htmlspecialchars($norec_pd, ENT_QUOTES, 'UTF-8') ?>"
                                           data-noregistrasi="<?= htmlspecialchars($row['noregistrasi'], ENT_QUOTES, 'UTF-8') ?>"
                                           data-emr_surat_fk="<?= htmlspecialchars($row['emrpasienfk_surat'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                           data-token="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"
                                           title="Cetak seluruh rekam medis pasien dalam satu PDF">
                                            <i class="fas fa-file-medical-alt"></i> Rekam Medis
                                        </a>
                                    <?php else: ?>
                                        <span class="btn-rekam-medis" style="opacity:0.55;cursor:not-allowed;"
                                              title="Token cetak atau data pendaftaran tidak tersedia">
                                            <i class="fas fa-file-medical-alt"></i> Rekam Medis
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($rekamMedis2DemoPatient): ?>
                                        <?php if ($linkRekamMedis2 !== ''): ?>
                                            <a href="<?= htmlspecialchars($linkRekamMedis2, ENT_QUOTES, 'UTF-8') ?>"
                                               target="_blank" rel="noopener noreferrer" class="btn-rekam-medis-2"
                                               data-norec_pd="<?= htmlspecialchars($norec_pd, ENT_QUOTES, 'UTF-8') ?>"
                                               data-noregistrasi="<?= htmlspecialchars($rekamMedis2Noreg, ENT_QUOTES, 'UTF-8') ?>"
                                               data-emr_surat_fk="<?= htmlspecialchars($row['emrpasienfk_surat'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                               data-token="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"
                                               title="Cetak seluruh rekam medis melalui alur Rekam Medis 2">
                                                <i class="fas fa-file-medical-alt"></i> Rekam Medis 2
                                            </a>
                                        <?php else: ?>
                                            <span class="btn-rekam-medis-2" style="opacity:0.55;cursor:not-allowed;"
                                                  title="Token cetak atau data pendaftaran tidak tersedia">
                                                <i class="fas fa-file-medical-alt"></i> Rekam Medis 2
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <!-- Tombol Rekam Medis Salinan: Rekam Medis lengkap bertanda SALINAN dengan ttd acak milik masing-masing orang, tanpa mengubah Rekam Medis asli -->
                                <?php if ($salinanButtonEnabled && $linkRekamMedisSalinan !== ''): ?>
                                    <a href="<?= htmlspecialchars($linkRekamMedisSalinan, ENT_QUOTES, 'UTF-8') ?>"
                                       target="_blank" rel="noopener noreferrer" class="btn-rekam-medis-salinan"
                                       title="Cetak Salinan Rekam Medis Lengkap (isi dokumen sama seperti Rekam Medis lengkap, bertanda SALINAN, ttd diambil random dari 100 variasi ttd milik masing-masing dokter/petugas dari link ttd; Rekam Medis asli tidak berubah)">
                                        <i class="fas fa-copy"></i> Rekam Medis Salinan
                                    </a>
                                <?php else: ?>
                                    <span class="btn-rekam-medis-salinan" style="opacity:0.45;cursor:not-allowed;"
                                          title="<?= $token === '' ? 'Token cetak tidak tersedia. Muat ulang halaman.' : 'Data pendaftaran / nomor registrasi pasien tidak tersedia' ?>">
                                        <i class="fas fa-copy"></i> Rekam Medis Salinan
                                    </span>
                                <?php endif; ?>
                                <!-- Tombol Resume: langsung PDF Resume Medis Rawat Inap dari port 8002 -->
                                <?php if ($resumeButtonEnabled && $linkResume !== ''): ?>
                                    <a href="<?= htmlspecialchars($linkResume, ENT_QUOTES, 'UTF-8') ?>"
                                       target="_blank" rel="noopener noreferrer" class="btn-resume"
                                       title="<?= htmlspecialchars($resumeButtonTitle, ENT_QUOTES, 'UTF-8') ?>">
                                        <i class="fas fa-file-pdf"></i> Resume
                                    </a>
                                <?php else: ?>
                                    <span class="btn-resume" style="opacity:0.45;cursor:not-allowed;"
                                          title="<?= htmlspecialchars($resumeButtonTitle, ENT_QUOTES, 'UTF-8') ?>">
                                        <i class="fas fa-file-pdf"></i> Resume
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="bg-gray-50 px-4 py-2 flex justify-between items-center flex-wrap gap-1 no-print">
        <div class="text-xs text-gray-600">Menampilkan <?= $offset+1 ?> - <?= min($offset+$limit, $total_records) ?> dari <?= number_format($total_records) ?></div>
        <div class="flex gap-1">
            <?php if ($page > 1): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page-1])) ?>" class="px-2 py-0.5 border rounded text-xs hover:bg-gray-200">« Prev</a>
            <?php endif; ?>
            <?php for($i = max(1, $page-2); $i <= min($total_pages, $page+2); $i++): ?>
                <?php if ($i == $page): ?>
                    <span class="px-2 py-0.5 bg-green-500 text-white rounded text-xs"><?= $i ?></span>
                <?php else: ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>" class="px-2 py-0.5 border rounded text-xs hover:bg-gray-200"><?= $i ?></a>
                <?php endif; ?>
            <?php endfor; ?>
            <?php if ($page < $total_pages): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page+1])) ?>" class="px-2 py-0.5 border rounded text-xs hover:bg-gray-200">Next »</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Filter Modal
    const toggleBtn = document.getElementById('toggleFilterBtn');
    const filterModal = document.getElementById('filterModal');
    const closeFilterBtn = document.getElementById('closeModalBtn');
    toggleBtn.addEventListener('click', () => { filterModal.classList.toggle('hidden'); });
    closeFilterBtn.addEventListener('click', () => { filterModal.classList.add('hidden'); });
    window.addEventListener('click', (e) => { if (e.target === filterModal) filterModal.classList.add('hidden'); });

    window.showExpertise = function(text) {
        const expertiseModal = document.createElement('div');
        expertiseModal.className = 'fixed inset-0 bg-black bg-opacity-50 z-[60] flex justify-center items-center';
        expertiseModal.innerHTML = `
            <div class="bg-white rounded-xl max-w-lg w-11/12 p-6 max-h-[80vh] overflow-y-auto">
                <div class="flex justify-between items-start mb-4">
                    <h4 class="font-bold text-lg">Hasil Expertise</h4>
                    <button class="text-gray-500 hover:text-gray-700" onclick="this.closest('.fixed').remove()">&times;</button>
                </div>
                <pre class="whitespace-pre-wrap text-sm">${text}</pre>
            </div>
        `;
        document.body.appendChild(expertiseModal);
        expertiseModal.addEventListener('click', function(e) {
            if (e.target === expertiseModal) expertiseModal.remove();
        });
    };

        // === EMR Modal (card LIST_EMR native PHP — ajax_emr_detail.php) ===
    const emrModal = document.getElementById('emrModal');
    const emrContent = document.getElementById('emrContent');
    const emrNoreg = document.getElementById('emrNoreg');
    const closeEmrBtn = document.getElementById('closeEmrModal');

    function closeEmrModal() {
        emrModal.classList.add('hidden');
        emrContent.innerHTML = `<div class="flex justify-center items-center py-8">
            <i class="fas fa-spinner fa-spin text-2xl text-gray-400"></i>
            <span class="ml-2 text-gray-500">Memuat data...</span>
        </div>`;
    }

    if (closeEmrBtn) closeEmrBtn.addEventListener('click', closeEmrModal);
    window.addEventListener('click', function(e) {
        if (e.target === emrModal) closeEmrModal();
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && emrModal && !emrModal.classList.contains('hidden')) {
            closeEmrModal();
        }
    });

    // Tombol EMR yang terakhir diklik (untuk tombol "Muat ulang" di modal)
    let emrLastBtn = null;

    function loadEmrModal(btn) {
        emrLastBtn = btn;
        // data-* dibaca lewat dataset (nilai sudah di-decode HTML entity)
        const norecPd = btn.dataset.norec_pd || '';
        const noregistrasi = btn.dataset.noregistrasi || '';
        const nocmfk = btn.dataset.nocmfk || '';
        const norecApd = btn.dataset.norec_apd || '';
        const emrSuratFk = btn.dataset.emr_surat_fk || '';
        const nama = btn.dataset.nama || noregistrasi;

        emrNoreg.textContent = nama ? (noregistrasi + ' · ' + nama) : noregistrasi;
        emrContent.innerHTML = `<div class="flex justify-center items-center py-8">
            <i class="fas fa-spinner fa-spin text-2xl text-gray-400"></i>
            <span class="ml-2 text-gray-500">Memuat data EMR...</span>
        </div>`;

        const params = new URLSearchParams();
        params.set('norec_pd', norecPd);
        params.set('noregistrasi', noregistrasi);
        params.set('nocmfk', nocmfk);
        params.set('norec_apd', norecApd);
        if (emrSuratFk) params.set('emr_surat_fk', emrSuratFk);
        // token terbaru dari URL (bila ada) supaya daftar EMR ikut terbarui
        const emrToken = <?= json_encode($tokenFromUrl); ?>;
        if (emrToken) params.set('token', emrToken);

        fetch('ajax_emr_detail.php?' + params.toString())
            .then(response => {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.text();
            })
            .then(html => {
                emrContent.innerHTML = html;
                // Jalankan ulang <script> inline dari response AJAX
                emrContent.querySelectorAll('script').forEach(function (oldScript) {
                    const s = document.createElement('script');
                    if (oldScript.src) {
                        s.src = oldScript.src;
                    } else {
                        s.textContent = oldScript.textContent;
                    }
                    document.body.appendChild(s);
                    oldScript.remove();
                });
            })
            .catch(error => {
                emrContent.innerHTML = `<p class="text-red-500 text-center py-4">Gagal memuat data EMR: ${error.message}</p>`;
            });
    }

    document.body.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-emr-modal');
        if (!btn) return;

        e.preventDefault();
        e.stopPropagation();

        emrModal.classList.remove('hidden');
        loadEmrModal(btn);
    });

    const reloadEmrBtn = document.getElementById('reloadEmrModal');
    if (reloadEmrBtn) {
        reloadEmrBtn.addEventListener('click', function() {
            if (emrLastBtn) loadEmrModal(emrLastBtn);
        });
    }

    // === Read-only SPRI date details ===
    const spriModal = document.getElementById('spriModal');
    const spriContent = document.getElementById('spriContent');
    const spriNoreg = document.getElementById('spriNoreg');
    const closeSpriBtn = document.getElementById('closeSpriModal');
    const reloadSpriBtn = document.getElementById('reloadSpriModal');
    let spriCtx = { norec_pd: '', emrpasienfk: '', noregistrasi: '' };

    const SPRI_DATE_LABELS = [
        ['tanggalTindakan', 'Tanggal Tindakan'],
        ['tanggalRawatInap', 'Tanggal Rawat Inap'],
        ['tanggal', 'Tanggal Surat (samping tulisan "Garut")'],
        ['tanggalAdmission', 'Tanggal Admission (samping tulisan "Garut")'],
        ['tglPembuatan', 'Tgl Pembuatan'],
    ];

    function escapeSpriHtml(value) {
        return String(value).replace(/[&<>"']/g, function (character) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[character];
        });
    }

    function closeSpriModal() {
        if (!spriModal) return;
        spriModal.classList.add('hidden');
        spriContent.innerHTML = `<div class="flex justify-center items-center py-6">
            <i class="fas fa-spinner fa-spin text-xl text-gray-400"></i>
            <span class="ml-2 text-gray-500">Memuat tanggal SPRI...</span>
        </div>`;
    }

    function openSpriModal() {
        if (!spriModal) return;
        spriModal.classList.remove('hidden');
    }

    function renderSpriPanel(data, sourceLabel, tglMasuk) {
        const d = data || {};
        let rows = '';
        SPRI_DATE_LABELS.forEach(function (pair) {
            const val = d[pair[0]] || '-';
            rows += `<li><span>${pair[1]}</span><span>${escapeSpriHtml(val)}</span></li>`;
        });
        return `
            <div class="text-xs rounded-md p-2" style="color:#92400e;background:#fffbeb;border:1px solid #fde68a;">
                <b>Tanggal Masuk billing:</b> ${escapeSpriHtml(tglMasuk || '-')}<br>
                Tanggal SPRI pada hasil cetak mengikuti tanggal ini. Data SPRI tersimpan tidak diubah.
            </div>
            <div class="mt-3 text-xs" style="color:#4b5563;">
                Tanggal yang saat ini tersimpan pada dokumen SPRI:
                <ul class="spri-dates">${rows}</ul>
                <div class="mt-1" style="color:#9ca3af;">Sumber data: ${escapeSpriHtml(sourceLabel)}</div>
            </div>
        `;
    }

    function loadSpriModal() {
        if (!spriCtx.norec_pd) return;
        const params = new URLSearchParams();
        params.set('action', 'get');
        params.set('norec_pd', spriCtx.norec_pd);
        if (spriCtx.emrpasienfk) params.set('emrpasienfk', spriCtx.emrpasienfk);

        spriContent.innerHTML = `<div class="flex justify-center items-center py-6">
            <i class="fas fa-spinner fa-spin text-xl text-gray-400"></i>
            <span class="ml-2 text-gray-500">Memuat tanggal SPRI...</span>
        </div>`;

        fetch('ajax_update_spri.php?' + params.toString())
            .then(response => {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.json();
            })
            .then(res => {
                if (!res || !res.success) {
                    throw new Error((res && res.message) ? res.message : 'Gagal memuat tanggal SPRI.');
                }
                const data = res.data || {};
                const tglMasuk = res.tgl_masuk || '';
                const bits = [];
                if (res.peringatan) {
                    bits.push(`<i class="fas fa-exclamation-triangle"></i> ${escapeSpriHtml(res.peringatan)}`);
                }
                if (res.sesuai === false && tglMasuk) {
                    bits.push(`<i class="fas fa-info-circle"></i> Tanggal tersimpan berbeda; hasil cetak memakai tanggal masuk billing (${escapeSpriHtml(tglMasuk)}) tanpa mengubah data.`);
                }
                let warnHtml = '';
                if (bits.length) {
                    warnHtml = `<div class="mt-2 text-xs text-left" style="color:#b45309;background:#fffbeb;border:1px solid #fde68a;border-radius:.4rem;padding:.4rem .5rem;">${bits.map(function (x) { return `<div>${x}</div>`; }).join('')}</div>`;
                }
                const labelSrc = (res.source === 'mongodb') ? 'MongoDB (dokumen SPRI)'
                    : (res.source === 'rest') ? 'REST API (dokumen SPRI)'
                    : 'fallback tanggal pendaftaran';
                spriContent.innerHTML = renderSpriPanel(data, labelSrc, tglMasuk) + warnHtml;
            })
            .catch(error => {
                spriContent.innerHTML = `<p class="text-red-500 text-center py-4 text-xs">Gagal memuat tanggal SPRI: ${escapeSpriHtml(error.message)}</p>`;
            });
    }

    function showSpriDates(btn) {
        spriCtx = {
            norec_pd: btn.dataset.norec_pd || '',
            emrpasienfk: btn.dataset.emrpasienfk || '',
            noregistrasi: btn.dataset.noregistrasi || '',
        };
        if (!spriCtx.norec_pd) return;
        spriNoreg.textContent = spriCtx.noregistrasi || '-';
        openSpriModal();
        loadSpriModal();
    }

    // This modal is informational only; it does not offer an SPRI date save.
    document.body.addEventListener('click', function(e) {
        const btn = e.target.closest('.qp-btn-spri-info');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        showSpriDates(btn);
    });

    if (reloadSpriBtn) reloadSpriBtn.addEventListener('click', loadSpriModal);
    if (closeSpriBtn) closeSpriBtn.addEventListener('click', closeSpriModal);
    window.addEventListener('click', function(e) {
        if (e.target === spriModal) closeSpriModal();
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && spriModal && !spriModal.classList.contains('hidden')) {
            closeSpriModal();
        }
    });

    // === Rekam Medis: use the billing date for SPRI print output and repair Asesmen Sementara ===
    const rekamMedisProgress = document.getElementById('rekamMedisProgress');
    const rekamMedisProgressTitle = document.getElementById('rekamMedisProgressTitle');
    const rekamMedisProgressStatus = document.getElementById('rekamMedisProgressStatus');
    const rekamMedisProgressIcon = document.getElementById('rekamMedisProgressIcon');
    const rekamMedisProgressError = document.getElementById('rekamMedisProgressError');
    const closeRekamMedisProgress = document.getElementById('closeRekamMedisProgress');

    function showRekamMedisProgress() {
        rekamMedisProgress.classList.remove('hidden');
        rekamMedisProgressTitle.textContent = 'Menyiapkan Rekam Medis';
        rekamMedisProgressStatus.textContent = 'Memeriksa data...';
        rekamMedisProgressError.textContent = '';
        rekamMedisProgressError.classList.add('hidden');
        rekamMedisProgressIcon.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        closeRekamMedisProgress.classList.add('hidden');
    }

    function updateRekamMedisProgress(status) {
        rekamMedisProgressStatus.textContent = status;
    }

    function failRekamMedisProgress(message) {
        rekamMedisProgressTitle.textContent = 'Rekam Medis belum dapat dibuka';
        rekamMedisProgressIcon.innerHTML = '<i class="fas fa-exclamation-circle text-red-600"></i>';
        rekamMedisProgressError.textContent = message;
        rekamMedisProgressError.classList.remove('hidden');
        closeRekamMedisProgress.classList.remove('hidden');
    }

    function closeRekamMedisProgressModal() {
        rekamMedisProgress.classList.add('hidden');
    }

    if (closeRekamMedisProgress) {
        closeRekamMedisProgress.addEventListener('click', closeRekamMedisProgressModal);
    }

    function openRekamMedisLoadingTab() {
        let tab = null;
        try {
            tab = window.open('about:blank', '_blank');
            if (!tab) return null;
            tab.document.open();
            tab.document.write('<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Menyiapkan Rekam Medis</title><style>body{margin:0;background:#f3f4f6;color:#1f2937;font:16px system-ui,-apple-system,Segoe UI,sans-serif;display:grid;min-height:100vh;place-items:center}.card{background:#fff;border-radius:16px;box-shadow:0 12px 36px #0002;padding:32px;max-width:440px;margin:20px;text-align:center}.spinner{width:34px;height:34px;border:4px solid #d1fae5;border-top-color:#059669;border-radius:50%;margin:0 auto 18px;animation:spin .9s linear infinite}p{color:#4b5563;line-height:1.5}#error{color:#b91c1c}button{border:0;border-radius:8px;background:#4b5563;color:#fff;padding:9px 16px;cursor:pointer}@keyframes spin{to{transform:rotate(360deg)}}</style></head><body><main class="card"><div id="spinner" class="spinner"></div><h1>Menyiapkan Rekam Medis</h1><p id="status" aria-live="polite">Memeriksa data...</p><p id="error" hidden></p><button id="close" type="button" hidden onclick="window.close()">Tutup tab</button></main></body></html>');
            tab.document.close();
            return tab;
        } catch (error) {
            if (tab && !tab.closed) tab.close();
            return null;
        }
    }

    function updateRekamMedisLoadingTab(tab, status, errorMessage) {
        if (!tab || tab.closed) return;
        try {
            const doc = tab.document;
            const statusNode = doc.getElementById('status');
            const errorNode = doc.getElementById('error');
            const spinner = doc.getElementById('spinner');
            const closeButton = doc.getElementById('close');
            if (statusNode) statusNode.textContent = status;
            if (errorMessage) {
                if (spinner) {
                    spinner.style.animation = 'none';
                    spinner.style.border = '0';
                    spinner.style.width = '34px';
                    spinner.style.height = '34px';
                    spinner.textContent = '!';
                    spinner.style.fontSize = '30px';
                    spinner.style.color = '#b91c1c';
                }
                if (errorNode) {
                    errorNode.textContent = errorMessage;
                    errorNode.hidden = false;
                }
                if (closeButton) closeButton.hidden = false;
            }
        } catch (error) {
            // The loading tab may have been closed while the repair was running.
        }
    }

    function prepareSpriPrintDate(setStatus) {
        // New SPRI dates are populated from PasienDaftar.tglregistrasi (Tgl Masuk
        // on billing); existing SPRI data is only aligned in memory while printing.
        setStatus('Memastikan tanggal SPRI mengikuti Tgl Masuk pada billing...');
    }

    async function ensureSpriForRekamMedis(button, setStatus) {
        setStatus('Memeriksa SPRI untuk pendaftaran ini...');
        const response = await fetch('ajax_ensure_spri.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                norec_pd: button.dataset.norec_pd || '',
                noregistrasi: button.dataset.noregistrasi || '',
                token: button.dataset.token || ''
            })
        });
        const result = await response.json();
        if (!response.ok || !result || !result.success) {
            throw new Error((result && result.message) ? result.message : 'Gagal memeriksa atau membuat SPRI.');
        }
        return result.data || {};
    }

    async function ensureAsesmenSementaraIsGadar(button, setStatus) {
        setStatus('Memeriksa Status Pasien pada Asesmen Sementara...');
        const response = await fetch('ajax_repair_asesmen_gadar.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                norec_pd: button.dataset.norec_pd || '',
                noregistrasi: button.dataset.noregistrasi || '',
                token: button.dataset.token || ''
            })
        });
        const result = await response.json();
        if (!response.ok || !result || !result.success) {
            throw new Error((result && result.message) ? result.message : 'Gagal memeriksa Status Pasien Asesmen Sementara.');
        }
        return result.data || {};
    }

    document.body.addEventListener('click', async function(e) {
        const button = e.target.closest('.btn-rekam-medis');
        if (!button || button.tagName !== 'A') return;
        e.preventDefault();
        e.stopPropagation();
        if (button.dataset.busy === '1') return;

        const norecPd = button.dataset.norec_pd || '';
        const noregistrasi = button.dataset.noregistrasi || '';
        const token = button.dataset.token || '';
        if (!norecPd || !noregistrasi || !token) {
            showRekamMedisProgress();
            failRekamMedisProgress('Data pendaftaran atau token cetak tidak tersedia. Muat ulang halaman dan coba kembali.');
            return;
        }

        // Open synchronously from the click gesture so browser popup blockers
        // do not prevent the PDF tab after the asynchronous repairs finish.
        const loadingTab = openRekamMedisLoadingTab();
        button.dataset.busy = '1';
        button.style.opacity = '0.6';
        showRekamMedisProgress();
        const setStatus = function(status) {
            updateRekamMedisProgress(status);
            updateRekamMedisLoadingTab(loadingTab, status, '');
        };

        try {
            prepareSpriPrintDate(setStatus);
            const spriResult = await ensureSpriForRekamMedis(button, setStatus);
            const billingDateLabel = spriResult.billing_date || 'tanggal masuk billing';
            if (spriResult.exists) {
                setStatus(`SPRI sudah tersedia (${billingDateLabel}); tidak dibuat ulang.`);
            } else if (spriResult.created) {
                setStatus(spriResult.cppt_found
                    ? `SPRI dibuat dari CPPT dokter tanggal ${billingDateLabel}.`
                    : `SPRI dibuat tanggal ${billingDateLabel}; CPPT dokter pada tanggal tersebut tidak ditemukan.`);
            }

            const assessmentResult = await ensureAsesmenSementaraIsGadar(button, setStatus);
            if (!assessmentResult.found) {
                setStatus('Asesmen Sementara belum tersedia; melanjutkan tanpa perubahan.');
            } else if (assessmentResult.repaired) {
                setStatus('Status Pasien Asesmen Sementara berhasil diperbaiki menjadi Gawat Darurat.');
            } else {
                setStatus('Status Pasien Asesmen Sementara sudah Gawat Darurat.');
            }

            setStatus('Perbaikan selesai. Membuka file Rekam Medis...');
            if (loadingTab && !loadingTab.closed) {
                loadingTab.location.replace(button.href);
                closeRekamMedisProgressModal();
                button.dataset.busy = '';
                button.style.opacity = '';
            } else if (!loadingTab) {
                // If popups are blocked, preserve the user's request by opening
                // the existing PDF in the current tab after all repairs finish.
                window.location.assign(button.href);
            } else {
                failRekamMedisProgress('Tab Rekam Medis ditutup sebelum selesai. Klik Rekam Medis kembali untuk mencoba lagi.');
                button.dataset.busy = '';
                button.style.opacity = '';
            }
        } catch (error) {
            const message = error && error.message ? error.message : 'Terjadi kesalahan saat menyiapkan Rekam Medis.';
            failRekamMedisProgress(message);
            updateRekamMedisLoadingTab(loadingTab, 'Perbaikan gagal. Rekam Medis belum dibuka.', message);
            button.dataset.busy = '';
            button.style.opacity = '';
        }
    });

    // Rekam Medis 2 has an independent click path and is exposed only for
    // explicitly allow-listed demo registrations.
    document.body.addEventListener('click', async function(e) {
        const button = e.target.closest('.btn-rekam-medis-2');
        if (!button || button.tagName !== 'A') return;
        e.preventDefault();
        e.stopPropagation();
        if (button.dataset.busy === '1') return;

        const norecPd = button.dataset.norec_pd || '';
        const noregistrasi = button.dataset.noregistrasi || '';
        const token = button.dataset.token || '';
        if (!norecPd || !noregistrasi || !token) {
            showRekamMedisProgress();
            failRekamMedisProgress('Data pendaftaran atau token cetak tidak tersedia. Muat ulang halaman dan coba kembali.');
            rekamMedisProgressTitle.textContent = 'Rekam Medis 2 belum dapat dibuka';
            return;
        }

        const loadingTab = openRekamMedisLoadingTab();
        if (loadingTab && !loadingTab.closed) {
            loadingTab.document.title = 'Menyiapkan Rekam Medis 2';
            const heading = loadingTab.document.querySelector('h1');
            if (heading) heading.textContent = 'Menyiapkan Rekam Medis 2';
        }
        button.dataset.busy = '1';
        button.style.opacity = '0.6';
        showRekamMedisProgress();
        rekamMedisProgressTitle.textContent = 'Menyiapkan Rekam Medis 2';
        const setStatus = function(status) {
            updateRekamMedisProgress(status);
            updateRekamMedisLoadingTab(loadingTab, status, '');
        };

        try {
            prepareSpriPrintDate(setStatus);
            const spriResult = await ensureSpriForRekamMedis(button, setStatus);
            const billingDateLabel = spriResult.billing_date || 'tanggal masuk billing';
            if (spriResult.exists) {
                setStatus(`SPRI sudah tersedia (${billingDateLabel}); tidak dibuat ulang.`);
            } else if (spriResult.created) {
                setStatus(spriResult.cppt_found
                    ? `SPRI dibuat dari CPPT dokter tanggal ${billingDateLabel}.`
                    : `SPRI dibuat tanggal ${billingDateLabel}; CPPT dokter pada tanggal tersebut tidak ditemukan.`);
            }

            const assessmentResult = await ensureAsesmenSementaraIsGadar(button, setStatus);
            if (!assessmentResult.found) {
                setStatus('Asesmen Sementara belum tersedia; melanjutkan tanpa perubahan.');
            } else if (assessmentResult.repaired) {
                setStatus('Status Pasien Asesmen Sementara berhasil diperbaiki menjadi Gawat Darurat.');
            } else {
                setStatus('Status Pasien Asesmen Sementara sudah Gawat Darurat.');
            }

            setStatus('Perbaikan selesai. Membuka file Rekam Medis 2...');
            if (loadingTab && !loadingTab.closed) {
                loadingTab.location.replace(button.href);
                closeRekamMedisProgressModal();
                button.dataset.busy = '';
                button.style.opacity = '';
            } else if (!loadingTab) {
                window.location.assign(button.href);
            } else {
                failRekamMedisProgress('Tab Rekam Medis 2 ditutup sebelum selesai. Klik Rekam Medis 2 kembali untuk mencoba lagi.');
                button.dataset.busy = '';
                button.style.opacity = '';
            }
        } catch (error) {
            const message = error && error.message ? error.message : 'Terjadi kesalahan saat menyiapkan Rekam Medis 2.';
            failRekamMedisProgress(message);
            updateRekamMedisLoadingTab(loadingTab, 'Perbaikan gagal. Rekam Medis 2 belum dibuka.', message);
            button.dataset.busy = '';
            button.style.opacity = '';
        }
    });

    // === Generate current-page Rekam Medis as one dated ZIP ===
    const generateAllRekamMedisButton = document.getElementById('generateAllRekamMedis');
    const batchRekamMedisModal = document.getElementById('batchRekamMedisModal');
    const batchRekamMedisTitle = document.getElementById('batchRekamMedisTitle');
    const batchRekamMedisIcon = document.getElementById('batchRekamMedisIcon');
    const batchRekamMedisSummary = document.getElementById('batchRekamMedisSummary');
    const batchRekamMedisProgress = document.getElementById('batchRekamMedisProgress');
    const batchRekamMedisProgressBar = document.getElementById('batchRekamMedisProgressBar');
    const batchRekamMedisCurrentPatient = document.getElementById('batchRekamMedisCurrentPatient');
    const batchRekamMedisCurrentStep = document.getElementById('batchRekamMedisCurrentStep');
    const batchRekamMedisLog = document.getElementById('batchRekamMedisLog');
    const batchRekamMedisError = document.getElementById('batchRekamMedisError');
    const closeBatchRekamMedis = document.getElementById('closeBatchRekamMedis');

    function setBatchRekamMedisProgress(percent) {
        const safePercent = Math.max(0, Math.min(100, Number(percent) || 0));
        batchRekamMedisProgressBar.style.width = safePercent + '%';
        batchRekamMedisProgress.setAttribute('aria-valuenow', String(Math.round(safePercent)));
    }

    function addBatchRekamMedisLog(patient, message, success) {
        const line = document.createElement('div');
        line.className = 'rounded px-2 py-1 ' + (success ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-700');
        const name = patient && patient.nama_pasien ? patient.nama_pasien : 'Pasien';
        const registration = patient && patient.noregistrasi ? patient.noregistrasi : '-';
        line.textContent = `${name} (${registration}) — ${message}`;
        batchRekamMedisLog.appendChild(line);
        batchRekamMedisLog.scrollTop = batchRekamMedisLog.scrollHeight;
    }

    function setBatchPatientStatus(index, total, patient, step) {
        const displayName = patient.nama_pasien || 'Pasien';
        const sep = patient.nosep || 'tanpa SEP';
        batchRekamMedisCurrentPatient.textContent = `Pasien ${index + 1} dari ${total}: ${displayName} — SEP ${sep}`;
        batchRekamMedisCurrentStep.textContent = step;
    }

    function batchActionUrl(action, includeActiveFilters) {
        const params = new URLSearchParams();
        if (includeActiveFilters) {
            const current = new URLSearchParams(window.location.search);
            ['tgl_pulang_filter', 'tgl_awal', 'tgl_akhir', 'filter_tipe', 'filter_departemen', 'filter_ruangan', 'filter_penjamin', 'filter_carabayar', 'search', 'page'].forEach(function (key) {
                if (current.has(key)) params.set(key, current.get(key));
            });
        }
        params.set('action', action);
        return window.location.pathname + '?' + params.toString();
    }

    async function postBatchRekamMedisAction(action, payload, includeActiveFilters, allowRecordedFailure) {
        const response = await fetch(batchActionUrl(action, includeActiveFilters), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(payload || {})
        });
        let result;
        try {
            result = await response.json();
        } catch (error) {
            throw new Error('Server tidak mengembalikan respons JSON yang valid.');
        }
        if (!response.ok) {
            throw new Error((result && result.message) ? result.message : `Permintaan gagal (HTTP ${response.status}).`);
        }
        if (!result || (!result.success && !(allowRecordedFailure && result.recorded))) {
            throw new Error((result && result.message) ? result.message : 'Proses Rekam Medis gagal.');
        }
        return result;
    }

    if (closeBatchRekamMedis) {
        closeBatchRekamMedis.addEventListener('click', function() {
            batchRekamMedisModal.classList.add('hidden');
        });
    }

    if (generateAllRekamMedisButton) {
        generateAllRekamMedisButton.addEventListener('click', async function() {
            if (generateAllRekamMedisButton.disabled) return;

            const token = generateAllRekamMedisButton.dataset.token || '';
            if (!token) {
                batchRekamMedisModal.classList.remove('hidden');
                batchRekamMedisTitle.textContent = 'Generate Rekam Medis tidak dapat dimulai';
                batchRekamMedisSummary.textContent = '';
                batchRekamMedisError.textContent = 'Token cetak tidak tersedia. Muat ulang halaman dan coba kembali.';
                batchRekamMedisError.classList.remove('hidden');
                closeBatchRekamMedis.classList.remove('hidden');
                return;
            }

            // Reserve a tab synchronously so the final ZIP can download even after a long batch.
            let downloadTab = null;
            try {
                downloadTab = window.open('about:blank', '_blank');
                if (downloadTab) {
                    downloadTab.document.open();
                    downloadTab.document.write('<!doctype html><html lang="id"><meta charset="utf-8"><title>Menyiapkan ZIP</title><body style="font:16px sans-serif;padding:2rem;color:#374151">Menyiapkan ZIP Rekam Medis...</body></html>');
                    downloadTab.document.close();
                }
            } catch (error) {
                downloadTab = null;
            }

            generateAllRekamMedisButton.disabled = true;
            batchRekamMedisModal.classList.remove('hidden');
            batchRekamMedisTitle.textContent = 'Generate Semua Rekam Medis';
            batchRekamMedisIcon.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            batchRekamMedisIcon.className = 'text-2xl text-emerald-600';
            batchRekamMedisSummary.textContent = 'Menyiapkan daftar pasien pada halaman ini sesuai filter aktif...';
            batchRekamMedisCurrentPatient.textContent = 'Membaca daftar pasien...';
            batchRekamMedisCurrentStep.textContent = 'Perbaikan data dilakukan sebelum masing-masing PDF dibuat.';
            batchRekamMedisError.textContent = '';
            batchRekamMedisError.classList.add('hidden');
            batchRekamMedisLog.innerHTML = '';
            closeBatchRekamMedis.classList.add('hidden');
            setBatchRekamMedisProgress(0);

            let jobId = '';
            let succeeded = 0;
            let failed = 0;
            let fatalError = null;
            try {
                const start = await postBatchRekamMedisAction('batch_rm_start', { token: token }, true, false);
                jobId = start.job_id;
                const patients = Array.isArray(start.patients) ? start.patients : [];
                const total = Number(start.total) || patients.length;
                if (!jobId || total < 1 || patients.length !== total) {
                    throw new Error('Daftar pasien batch tidak lengkap. Muat ulang halaman dan coba lagi.');
                }

                batchRekamMedisSummary.textContent = `${total} pasien akan diproses. File akan disimpan di folder ZIP “${start.date_folder}”.`;
                for (let index = 0; index < patients.length; index++) {
                    const patient = patients[index];
                    const patientContext = {
                        dataset: {
                            norec_pd: patient.norec_pd || '',
                            noregistrasi: patient.noregistrasi || '',
                            token: token
                        }
                    };
                    const repairNotes = [];
                    let repairError = null;

                    try {
                        setBatchPatientStatus(index, total, patient, '1/3 — Memeriksa atau menyiapkan SPRI...');
                        const spriResult = await ensureSpriForRekamMedis(patientContext, function(step) {
                            setBatchPatientStatus(index, total, patient, '1/3 — ' + step);
                        });
                        if (spriResult.exists) {
                            repairNotes.push('SPRI tersedia; tidak dibuat ulang');
                        } else if (spriResult.created) {
                            repairNotes.push('SPRI dibuat mengikuti tanggal masuk billing');
                        } else {
                            repairNotes.push('SPRI sudah diperiksa');
                        }

                        setBatchPatientStatus(index, total, patient, '2/3 — Memeriksa dan memperbaiki Asesmen Sementara...');
                        const assessmentResult = await ensureAsesmenSementaraIsGadar(patientContext, function(step) {
                            setBatchPatientStatus(index, total, patient, '2/3 — ' + step);
                        });
                        if (!assessmentResult.found) {
                            repairNotes.push('Asesmen Sementara tidak ditemukan; dilanjutkan tanpa perubahan');
                        } else if (assessmentResult.repaired) {
                            repairNotes.push('Status Asesmen Sementara diperbaiki menjadi Gawat Darurat');
                        } else {
                            repairNotes.push('Status Asesmen Sementara sudah Gawat Darurat');
                        }
                    } catch (error) {
                        repairError = error && error.message ? error.message : 'Perbaikan data pasien gagal.';
                    }

                    if (repairError) {
                        await postBatchRekamMedisAction('batch_rm_skip', {
                            job_id: jobId,
                            index: index,
                            message: 'Perbaikan sebelum cetak gagal: ' + repairError
                        }, false, false);
                        failed++;
                        addBatchRekamMedisLog(patient, 'dilewati — ' + repairError, false);
                    } else {
                        setBatchPatientStatus(index, total, patient, '3/3 — Membuat PDF Rekam Medis dan menyimpan dengan nama file dari tombol Rekam Medis...');
                        const pdfResult = await postBatchRekamMedisAction('batch_rm_add_pdf', {
                            job_id: jobId,
                            index: index,
                            token: token
                        }, false, true);
                        if (pdfResult.success) {
                            succeeded++;
                            addBatchRekamMedisLog(patient, `${repairNotes.join('; ')}; PDF ${pdfResult.filename} berhasil ditambahkan`, true);
                        } else {
                            failed++;
                            addBatchRekamMedisLog(patient, `PDF gagal dibuat: ${pdfResult.message || 'kesalahan backend'}`, false);
                        }
                    }

                    const finished = index + 1;
                    setBatchRekamMedisProgress((finished / total) * 100);
                    batchRekamMedisSummary.textContent = `${finished} dari ${total} pasien diproses — ${succeeded} berhasil, ${failed} gagal.`;
                }

                setBatchPatientStatus(patients.length - 1, patients.length, patients[patients.length - 1], 'Semua pasien selesai diproses. Menyiapkan ZIP untuk diunduh...');
                const result = await postBatchRekamMedisAction('batch_rm_finish', { job_id: jobId }, false, false);
                batchRekamMedisTitle.textContent = 'Generate Rekam Medis selesai';
                batchRekamMedisIcon.innerHTML = '<i class="fas fa-check-circle"></i>';
                batchRekamMedisIcon.className = 'text-2xl text-emerald-600';
                batchRekamMedisSummary.textContent = `${result.success_count} PDF berhasil; ${result.failure_count} gagal. ZIP: ${result.filename}`;
                batchRekamMedisCurrentStep.textContent = result.failure_count > 0
                    ? 'ZIP berisi PDF yang berhasil. Lihat daftar di bawah untuk pasien yang gagal.'
                    : 'ZIP berhasil dibuat dan unduhan dimulai otomatis.';
                setBatchRekamMedisProgress(100);

                if (downloadTab && !downloadTab.closed) {
                    downloadTab.location.replace(result.download_url);
                } else {
                    const downloadLink = document.createElement('a');
                    downloadLink.href = result.download_url;
                    downloadLink.download = result.filename;
                    downloadLink.style.display = 'none';
                    document.body.appendChild(downloadLink);
                    downloadLink.click();
                    downloadLink.remove();
                }
            } catch (error) {
                fatalError = error && error.message ? error.message : 'Generate ZIP Rekam Medis gagal.';
                batchRekamMedisTitle.textContent = 'Generate Rekam Medis belum selesai';
                batchRekamMedisIcon.innerHTML = '<i class="fas fa-exclamation-circle"></i>';
                batchRekamMedisIcon.className = 'text-2xl text-red-600';
                batchRekamMedisError.textContent = fatalError;
                batchRekamMedisError.classList.remove('hidden');
                batchRekamMedisCurrentStep.textContent = 'Tidak ada unduhan otomatis karena proses ZIP belum selesai.';
                if (downloadTab && !downloadTab.closed) downloadTab.close();
            } finally {
                closeBatchRekamMedis.classList.remove('hidden');
                generateAllRekamMedisButton.disabled = false;
            }
        });
    }

    // === Generate current-page Rekam Medis Salinan as one dated ZIP ===
    // Same flow as Generate Semua Rekam Medis above (SPRI check, Asesmen repair,
    // then one PDF per patient), but PDFs come from the salinan endpoint.
    const generateAllSalinanRekamMedisButton = document.getElementById('generateAllSalinanRekamMedis');
    const batchSalinanModal = document.getElementById('batchSalinanModal');
    const batchSalinanTitle = document.getElementById('batchSalinanTitle');
    const batchSalinanIcon = document.getElementById('batchSalinanIcon');
    const batchSalinanSummary = document.getElementById('batchSalinanSummary');
    const batchSalinanProgress = document.getElementById('batchSalinanProgress');
    const batchSalinanProgressBar = document.getElementById('batchSalinanProgressBar');
    const batchSalinanCurrentPatient = document.getElementById('batchSalinanCurrentPatient');
    const batchSalinanCurrentStep = document.getElementById('batchSalinanCurrentStep');
    const batchSalinanLog = document.getElementById('batchSalinanLog');
    const batchSalinanError = document.getElementById('batchSalinanError');
    const closeBatchSalinan = document.getElementById('closeBatchSalinan');

    function setBatchSalinanProgress(percent) {
        const safePercent = Math.max(0, Math.min(100, Number(percent) || 0));
        batchSalinanProgressBar.style.width = safePercent + '%';
        batchSalinanProgress.setAttribute('aria-valuenow', String(Math.round(safePercent)));
    }

    function addBatchSalinanLog(patient, message, success) {
        const line = document.createElement('div');
        line.className = 'rounded px-2 py-1 ' + (success ? 'bg-violet-50 text-violet-800' : 'bg-red-50 text-red-700');
        const name = patient && patient.nama_pasien ? patient.nama_pasien : 'Pasien';
        const registration = patient && patient.noregistrasi ? patient.noregistrasi : '-';
        line.textContent = `${name} (${registration}) — ${message}`;
        batchSalinanLog.appendChild(line);
        batchSalinanLog.scrollTop = batchSalinanLog.scrollHeight;
    }

    function setBatchSalinanPatientStatus(index, total, patient, step) {
        const displayName = patient.nama_pasien || 'Pasien';
        const sep = patient.nosep || 'tanpa SEP';
        batchSalinanCurrentPatient.textContent = `Pasien ${index + 1} dari ${total}: ${displayName} — SEP ${sep}`;
        batchSalinanCurrentStep.textContent = step;
    }

    async function postBatchSalinanAction(action, payload, includeActiveFilters, allowRecordedFailure) {
        return postBatchRekamMedisAction(action, payload, includeActiveFilters, allowRecordedFailure);
    }

    if (closeBatchSalinan) {
        closeBatchSalinan.addEventListener('click', function() {
            batchSalinanModal.classList.add('hidden');
        });
    }

    if (generateAllSalinanRekamMedisButton) {
        generateAllSalinanRekamMedisButton.addEventListener('click', async function() {
            if (generateAllSalinanRekamMedisButton.disabled) return;

            const token = generateAllSalinanRekamMedisButton.dataset.token || '';
            if (!token) {
                batchSalinanModal.classList.remove('hidden');
                batchSalinanTitle.textContent = 'Generate Rekam Medis Salinan tidak dapat dimulai';
                batchSalinanSummary.textContent = '';
                batchSalinanError.textContent = 'Token cetak tidak tersedia. Muat ulang halaman dan coba kembali.';
                batchSalinanError.classList.remove('hidden');
                closeBatchSalinan.classList.remove('hidden');
                return;
            }

            // Reserve a tab synchronously so the final ZIP can download even after a long batch.
            let downloadTab = null;
            try {
                downloadTab = window.open('about:blank', '_blank');
                if (downloadTab) {
                    downloadTab.document.open();
                    downloadTab.document.write('<!doctype html><html lang="id"><meta charset="utf-8"><title>Menyiapkan ZIP</title><body style="font:16px sans-serif;padding:2rem;color:#374151">Menyiapkan ZIP Rekam Medis Salinan...</body></html>');
                    downloadTab.document.close();
                }
            } catch (error) {
                downloadTab = null;
            }

            generateAllSalinanRekamMedisButton.disabled = true;
            batchSalinanModal.classList.remove('hidden');
            batchSalinanTitle.textContent = 'Generate Semua Rekam Medis Salinan';
            batchSalinanIcon.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            batchSalinanIcon.className = 'text-2xl text-violet-600';
            batchSalinanSummary.textContent = 'Menyiapkan daftar pasien pada halaman ini sesuai filter aktif...';
            batchSalinanCurrentPatient.textContent = 'Membaca daftar pasien...';
            batchSalinanCurrentStep.textContent = 'Perbaikan data dilakukan sebelum masing-masing PDF Salinan dibuat.';
            batchSalinanError.textContent = '';
            batchSalinanError.classList.add('hidden');
            batchSalinanLog.innerHTML = '';
            closeBatchSalinan.classList.add('hidden');
            setBatchSalinanProgress(0);

            let jobId = '';
            let succeeded = 0;
            let failed = 0;
            let fatalError = null;
            try {
                const start = await postBatchSalinanAction('batch_salinan_start', { token: token }, true, false);
                jobId = start.job_id;
                const patients = Array.isArray(start.patients) ? start.patients : [];
                const total = Number(start.total) || patients.length;
                if (!jobId || total < 1 || patients.length !== total) {
                    throw new Error('Daftar pasien batch salinan tidak lengkap. Muat ulang halaman dan coba lagi.');
                }

                batchSalinanSummary.textContent = `${total} pasien akan diproses. File akan disimpan di folder ZIP “${start.date_folder}”.`;
                for (let index = 0; index < patients.length; index++) {
                    const patient = patients[index];
                    const patientContext = {
                        dataset: {
                            norec_pd: patient.norec_pd || '',
                            noregistrasi: patient.noregistrasi || '',
                            token: token
                        }
                    };
                    const repairNotes = [];
                    let repairError = null;

                    try {
                        setBatchSalinanPatientStatus(index, total, patient, '1/3 — Memeriksa atau menyiapkan SPRI...');
                        const spriResult = await ensureSpriForRekamMedis(patientContext, function(step) {
                            setBatchSalinanPatientStatus(index, total, patient, '1/3 — ' + step);
                        });
                        if (spriResult.exists) {
                            repairNotes.push('SPRI tersedia; tidak dibuat ulang');
                        } else if (spriResult.created) {
                            repairNotes.push('SPRI dibuat mengikuti tanggal masuk billing');
                        } else {
                            repairNotes.push('SPRI sudah diperiksa');
                        }

                        setBatchSalinanPatientStatus(index, total, patient, '2/3 — Memeriksa dan memperbaiki Asesmen Sementara...');
                        const assessmentResult = await ensureAsesmenSementaraIsGadar(patientContext, function(step) {
                            setBatchSalinanPatientStatus(index, total, patient, '2/3 — ' + step);
                        });
                        if (!assessmentResult.found) {
                            repairNotes.push('Asesmen Sementara tidak ditemukan; dilanjutkan tanpa perubahan');
                        } else if (assessmentResult.repaired) {
                            repairNotes.push('Status Asesmen Sementara diperbaiki menjadi Gawat Darurat');
                        } else {
                            repairNotes.push('Status Asesmen Sementara sudah Gawat Darurat');
                        }
                    } catch (error) {
                        repairError = error && error.message ? error.message : 'Perbaikan data pasien gagal.';
                    }

                    if (repairError) {
                        await postBatchSalinanAction('batch_salinan_skip', {
                            job_id: jobId,
                            index: index,
                            message: 'Perbaikan sebelum cetak gagal: ' + repairError
                        }, false, false);
                        failed++;
                        addBatchSalinanLog(patient, 'dilewati — ' + repairError, false);
                    } else {
                        setBatchSalinanPatientStatus(index, total, patient, '3/3 — Membuat PDF Salinan Rekam Medis (bertanda SALINAN) dan menyimpan ke ZIP...');
                        const pdfResult = await postBatchSalinanAction('batch_salinan_add_pdf', {
                            job_id: jobId,
                            index: index,
                            token: token
                        }, false, true);
                        if (pdfResult.success) {
                            succeeded++;
                            addBatchSalinanLog(patient, `${repairNotes.join('; ')}; PDF Salinan ${pdfResult.filename} berhasil ditambahkan`, true);
                        } else {
                            failed++;
                            addBatchSalinanLog(patient, `PDF Salinan gagal dibuat: ${pdfResult.message || 'kesalahan backend'}`, false);
                        }
                    }

                    const finished = index + 1;
                    setBatchSalinanProgress((finished / total) * 100);
                    batchSalinanSummary.textContent = `${finished} dari ${total} pasien diproses — ${succeeded} berhasil, ${failed} gagal.`;
                }

                setBatchSalinanPatientStatus(patients.length - 1, patients.length, patients[patients.length - 1], 'Semua pasien selesai diproses. Menyiapkan ZIP Salinan untuk diunduh...');
                const result = await postBatchSalinanAction('batch_salinan_finish', { job_id: jobId }, false, false);
                batchSalinanTitle.textContent = 'Generate Rekam Medis Salinan selesai';
                batchSalinanIcon.innerHTML = '<i class="fas fa-check-circle"></i>';
                batchSalinanIcon.className = 'text-2xl text-violet-600';
                batchSalinanSummary.textContent = `${result.success_count} PDF Salinan berhasil; ${result.failure_count} gagal. ZIP: ${result.filename}`;
                batchSalinanCurrentStep.textContent = result.failure_count > 0
                    ? 'ZIP berisi PDF Salinan yang berhasil. Lihat daftar di bawah untuk pasien yang gagal.'
                    : 'ZIP berhasil dibuat dan unduhan dimulai otomatis.';
                setBatchSalinanProgress(100);

                if (downloadTab && !downloadTab.closed) {
                    downloadTab.location.replace(result.download_url);
                } else {
                    const downloadLink = document.createElement('a');
                    downloadLink.href = result.download_url;
                    downloadLink.download = result.filename;
                    downloadLink.style.display = 'none';
                    document.body.appendChild(downloadLink);
                    downloadLink.click();
                    downloadLink.remove();
                }
            } catch (error) {
                fatalError = error && error.message ? error.message : 'Generate ZIP Rekam Medis Salinan gagal.';
                batchSalinanTitle.textContent = 'Generate Rekam Medis Salinan belum selesai';
                batchSalinanIcon.innerHTML = '<i class="fas fa-exclamation-circle"></i>';
                batchSalinanIcon.className = 'text-2xl text-red-600';
                batchSalinanError.textContent = fatalError;
                batchSalinanError.classList.remove('hidden');
                batchSalinanCurrentStep.textContent = 'Tidak ada unduhan otomatis karena proses ZIP belum selesai.';
                if (downloadTab && !downloadTab.closed) downloadTab.close();
            } finally {
                closeBatchSalinan.classList.remove('hidden');
                generateAllSalinanRekamMedisButton.disabled = false;
            }
        });
    }

    // === Bundle Modal ===
    const bundleModal = document.getElementById('bundleModal');
    const bundleContent = document.getElementById('bundleContent');
    const bundleNoreg = document.getElementById('bundleNoreg');
    const closeBundleBtn = document.getElementById('closeBundleModal');

    function closeBundleModal() {
        bundleModal.classList.add('hidden');
        bundleContent.innerHTML = `<div class="flex justify-center items-center py-8">
            <i class="fas fa-spinner fa-spin text-2xl text-gray-400"></i>
            <span class="ml-2 text-gray-500">Memuat data...</span>
        </div>`;
    }

    closeBundleBtn.addEventListener('click', closeBundleModal);
    window.addEventListener('click', function(e) {
        if (e.target === bundleModal) closeBundleModal();
    });

    document.body.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-bundle-modal');
        if (!btn) return;

        e.preventDefault();
        const noregistrasi = btn.dataset.noregistrasi;
        const nama = btn.dataset.nama || noregistrasi;

        bundleModal.classList.remove('hidden');
        bundleNoreg.textContent = noregistrasi;
        bundleContent.innerHTML = `<div class="flex justify-center items-center py-8">
            <i class="fas fa-spinner fa-spin text-2xl text-gray-400"></i>
            <span class="ml-2 text-gray-500">Memuat data...</span>
        </div>`;

        fetch(`ajax_bundle_detail.php?noregistrasi=${encodeURIComponent(noregistrasi)}`)
            .then(response => {
                if (!response.ok) throw new Error('Gagal memuat');
                return response.text();
            })
            .then(html => {
                bundleContent.innerHTML = html;
            })
            .catch(error => {
                bundleContent.innerHTML = `<p class="text-red-500 text-center py-4">Gagal memuat data bundle: ${error.message}</p>`;
            });
    });
    });



</script>

<script>
// === Generate Semua Resume Medis Rawat Inap (PDF gambar dari port 8002) ===
(function () {
    const generateAllResumeButton = document.getElementById('generateAllResume');
    const batchResumeModal = document.getElementById('batchResumeModal');
    if (!generateAllResumeButton || !batchResumeModal) return;

    const batchResumeIcon = document.getElementById('batchResumeIcon');
    const batchResumeTitle = document.getElementById('batchResumeTitle');
    const batchResumeSummary = document.getElementById('batchResumeSummary');
    const batchResumeProgress = document.getElementById('batchResumeProgress');
    const batchResumeProgressBar = document.getElementById('batchResumeProgressBar');
    const batchResumeCurrentPatient = document.getElementById('batchResumeCurrentPatient');
    const batchResumeCurrentStep = document.getElementById('batchResumeCurrentStep');
    const batchResumeLog = document.getElementById('batchResumeLog');
    const batchResumeError = document.getElementById('batchResumeError');
    const closeBatchResume = document.getElementById('closeBatchResume');

    function setBatchResumeProgress(percent) {
        const safePercent = Math.max(0, Math.min(100, Number(percent) || 0));
        batchResumeProgressBar.style.width = safePercent + '%';
        batchResumeProgress.setAttribute('aria-valuenow', String(Math.round(safePercent)));
    }

    function addBatchResumeLog(patient, message, level) {
        const line = document.createElement('div');
        const colorClass = level === 'success'
            ? 'bg-emerald-50 text-emerald-800'
            : (level === 'warn' ? 'bg-amber-50 text-amber-800' : 'bg-red-50 text-red-700');
        line.className = 'rounded px-2 py-1 ' + colorClass;
        const name = patient && patient.nama_pasien ? patient.nama_pasien : 'Pasien';
        const registration = patient && patient.noregistrasi ? patient.noregistrasi : '-';
        line.textContent = `${name} (${registration}) — ${message}`;
        batchResumeLog.appendChild(line);
        batchResumeLog.scrollTop = batchResumeLog.scrollHeight;
    }

    function setBatchResumePatientStatus(index, total, patient, step) {
        const displayName = (patient && patient.nama_pasien) ? patient.nama_pasien : 'Pasien';
        const regNumber = (patient && patient.noregistrasi) ? patient.noregistrasi : '-';
        const sepText = patient && patient.nosep ? ` · SEP ${patient.nosep}` : '';
        batchResumeCurrentPatient.textContent = `Pasien ${index + 1} dari ${total}: ${displayName} — No. Reg ${regNumber}${sepText}`;
        batchResumeCurrentStep.textContent = step;
    }

    function batchResumeActionUrl(action, includeActiveFilters) {
        const params = new URLSearchParams();
        if (includeActiveFilters) {
            const current = new URLSearchParams(window.location.search);
            ['tgl_pulang_filter', 'tgl_awal', 'tgl_akhir', 'filter_tipe', 'filter_departemen', 'filter_ruangan', 'filter_penjamin', 'filter_carabayar', 'search', 'page'].forEach(function (key) {
                if (current.has(key)) params.set(key, current.get(key));
            });
        }
        params.set('action', action);
        return window.location.pathname + '?' + params.toString();
    }

    async function postBatchResumeAction(action, payload, includeActiveFilters) {
        const response = await fetch(batchResumeActionUrl(action, includeActiveFilters), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(payload || {})
        });
        let result;
        try {
            result = await response.json();
        } catch (error) {
            throw new Error('Server tidak mengembalikan respons JSON yang valid saat memproses resume.');
        }
        if (!response.ok || !result || !result.success) {
            throw new Error((result && result.message) ? result.message : `Permintaan generate resume gagal (HTTP ${response.status}).`);
        }
        return result;
    }

    closeBatchResume.addEventListener('click', function() {
        batchResumeModal.classList.add('hidden');
    });

    generateAllResumeButton.addEventListener('click', async function() {
        if (generateAllResumeButton.disabled) return;

        const token = generateAllResumeButton.dataset.token || '';
        if (!token) {
            batchResumeModal.classList.remove('hidden');
            batchResumeTitle.textContent = 'Generate Semua Resume tidak dapat dimulai';
            batchResumeSummary.textContent = '';
            batchResumeError.textContent = 'Token cetak tidak tersedia. Muat ulang halaman dan coba kembali.';
            batchResumeError.classList.remove('hidden');
            closeBatchResume.classList.remove('hidden');
            return;
        }

        // Reserve a tab synchronously from the click gesture for the final ZIP download.
        let downloadTab = null;
        try {
            downloadTab = window.open('about:blank', '_blank');
            if (downloadTab) {
                downloadTab.document.open();
                downloadTab.document.write('<!doctype html><html lang="id"><meta charset="utf-8"><title>Menyiapkan ZIP Resume</title><body style="font:16px sans-serif;padding:2rem;color:#374151">Menyiapkan ZIP Resume Medis Rawat Inap...</body></html>');
                downloadTab.document.close();
            }
        } catch (error) {
            downloadTab = null;
        }

        generateAllResumeButton.disabled = true;
        batchResumeModal.classList.remove('hidden');
        batchResumeTitle.textContent = 'Generate Semua Resume';
        batchResumeIcon.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        batchResumeIcon.className = 'text-2xl text-teal-600';
        batchResumeSummary.textContent = 'Memeriksa pasien pada halaman ini yang memiliki Resume Medis Rawat Inap...';
        batchResumeCurrentPatient.textContent = 'Membaca daftar pasien...';
        batchResumeCurrentStep.textContent = 'PDF diambil dari port 8002 dalam bentuk gambar (tidak dapat disalin teksnya maupun diedit sebagai teks). Pasien tanpa resume rawat inap akan dilewati.';
        batchResumeError.textContent = '';
        batchResumeError.classList.add('hidden');
        batchResumeLog.innerHTML = '';
        closeBatchResume.classList.add('hidden');
        setBatchResumeProgress(0);

        let initialSkippedFromServer = 0;
        let jobId = '';
        let fatalError = null;
        try {
            const start = await postBatchResumeAction('batch_resume_start', { token: token }, true);
            jobId = start.job_id || '';
            const patients = Array.isArray(start.patients) ? start.patients : [];
            const total = Number(start.total) || patients.length;
            initialSkippedFromServer = Number(start.skipped_no_resume) || 0;
            if (!jobId || total < 1 || patients.length !== total) {
                throw new Error('Daftar pasien untuk generate resume tidak lengkap. Muat ulang halaman dan coba lagi.');
            }

            let startSummary = `${total} pasien dengan Resume Medis Rawat Inap akan diproses menjadi PDF gambar di folder ZIP “${start.date_folder}”.`;
            if (initialSkippedFromServer > 0) {
                startSummary += ` ${initialSkippedFromServer} pasien tanpa resume rawat inap langsung dilewati.`;
            }
            batchResumeSummary.textContent = startSummary;

            let succeeded = 0;
            let skippedAtRuntime = 0;
            let failed = 0;
            for (let index = 0; index < patients.length; index++) {
                const patient = patients[index];
                setBatchResumePatientStatus(index, total, patient, 'Mengambil PDF Resume Medis Rawat Inap (gambar) dari port 8002...');
                const itemResult = await postBatchResumeAction('batch_resume_add_pdf', {
                    job_id: jobId,
                    index: index,
                    token: token
                }, false);

                if (itemResult.outcome === 'added') {
                    succeeded++;
                    addBatchResumeLog(patient, `PDF gambar ${itemResult.filename} berhasil ditambahkan ke ZIP`, 'success');
                } else if (itemResult.outcome === 'skipped') {
                    skippedAtRuntime++;
                    addBatchResumeLog(patient, 'dilewati — tidak memiliki resume rawat inap', 'warn');
                } else {
                    failed++;
                    addBatchResumeLog(patient, 'gagal — ' + (itemResult.message || 'PDF Resume Medis Rawat Inap tidak dapat dibuat'), 'error');
                }

                const finished = index + 1;
                setBatchResumeProgress((finished / total) * 100);
                const totalSkipped = initialSkippedFromServer + skippedAtRuntime;
                batchResumeSummary.textContent = `${finished} dari ${total} pasien diproses — ${succeeded} berhasil, ${totalSkipped} dilewati, ${failed} gagal.`;
            }

            batchResumeCurrentPatient.textContent = 'Semua pasien selesai diperiksa.';
            batchResumeCurrentStep.textContent = 'Menyiapkan file ZIP Resume Medis Rawat Inap untuk diunduh...';
            const result = await postBatchResumeAction('batch_resume_finish', { job_id: jobId }, false);
            batchResumeTitle.textContent = 'Generate Semua Resume selesai';
            batchResumeIcon.innerHTML = '<i class="fas fa-check-circle"></i>';
            batchResumeIcon.className = 'text-2xl text-teal-600';
            batchResumeSummary.textContent = `${result.success_count} PDF gambar berhasil; ${result.skipped_count || 0} pasien tanpa resume rawat inap dilewati; ${result.failure_count} gagal. ZIP: ${result.filename}`;
            batchResumeCurrentStep.textContent = result.failure_count > 0
                ? 'ZIP berisi PDF Resume yang berhasil dibuat. Detail pasien yang gagal ada di daftar log.'
                : 'ZIP berhasil dibuat dan unduhan dimulai otomatis. Setiap halaman PDF adalah gambar sehingga teks tidak bisa disalin.';
            setBatchResumeProgress(100);

            if (downloadTab && !downloadTab.closed) {
                downloadTab.location.replace(result.download_url);
            } else {
                const downloadLink = document.createElement('a');
                downloadLink.href = result.download_url;
                downloadLink.download = result.filename;
                downloadLink.style.display = 'none';
                document.body.appendChild(downloadLink);
                downloadLink.click();
                downloadLink.remove();
            }
        } catch (error) {
            fatalError = error && error.message ? error.message : 'Generate ZIP Resume gagal.';
            batchResumeTitle.textContent = 'Generate Semua Resume belum selesai';
            batchResumeIcon.innerHTML = '<i class="fas fa-exclamation-circle"></i>';
            batchResumeIcon.className = 'text-2xl text-red-600';
            batchResumeError.textContent = fatalError;
            batchResumeError.classList.remove('hidden');
            batchResumeCurrentStep.textContent = 'ZIP tidak diunduh karena proses belum berhasil menyelesaikan pasiennya.';
            if (downloadTab && !downloadTab.closed) downloadTab.close();
        } finally {
            closeBatchResume.classList.remove('hidden');
            generateAllResumeButton.disabled = false;
        }
    });
})();
</script>
<script>
let lastPatientRowClick = null;
let lastPatientRowClickAt = 0;

document.addEventListener('click', async function(e) {
    const tr = e.target.closest('.patient-row');
    if (!tr || e.target.closest('a,button')) return;

    // Satu klik langsung memberi penanda hijau, terlepas dari tersedianya No SEP.
    tr.classList.add('bg-green-200', 'is-selected');

    // Jangan menyalin No SEP dua kali saat rangkaian double-click.
    const now = Date.now();
    const isSecondClickInDoubleClick = lastPatientRowClick === tr && now - lastPatientRowClickAt <= 600;
    lastPatientRowClick = tr;
    lastPatientRowClickAt = now;
    if (isSecondClickInDoubleClick) return;

    const nosep = (tr.dataset.nosep || '').trim();
    if (!nosep || nosep === '-') return;
    if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') return;

    try {
        await navigator.clipboard.writeText(nosep);
        showToast('No SEP berhasil dicopy : ' + nosep);
    } catch (err) {
        console.log(err);
    }
});

document.addEventListener('dblclick', function(e) {
    const tr = e.target.closest('.patient-row');
    if (!tr || e.target.closest('a,button')) return;

    const emrUrl = tr.dataset.emrUrl || '';
    if (!emrUrl) return;

    e.preventDefault();
    const emrTab = window.open(emrUrl, '_blank');
    if (emrTab) emrTab.opener = null;
});

function showToast(text){

    const toast=document.createElement("div");

    toast.className="fixed bottom-5 right-5 bg-green-600 text-white px-5 py-3 rounded-lg shadow-xl z-50";

    toast.innerHTML="📋 "+text;

    document.body.appendChild(toast);

    setTimeout(()=>{

        toast.remove();

    },1800);

}
document.addEventListener('contextmenu', function(e) {
    const tr = e.target.closest('tr');

    if (!tr) return;

    const btnEmr = tr.querySelector('.btn-emr-modal');

    if (btnEmr) {
        e.preventDefault(); // matikan menu klik kanan browser
        btnEmr.click();     // otomatis klik tombol EMR
    }
});
</script>
</body>
</html>