<?php
// Proxy the authenticated backend repair endpoint so the tm page does not
// need to make a cross-origin browser request to the SIMRS API.
function tmAsesmenJsonOut($payload, $status = 200)
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
    echo json_encode($payload);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tmAsesmenJsonOut(array('success' => false, 'message' => 'Method tidak diizinkan.'), 405);
}

$request = json_decode(file_get_contents('php://input'), true);
if (!is_array($request)) {
    $request = $_POST;
}
$norecPd = isset($request['norec_pd']) ? trim((string) $request['norec_pd']) : '';
$noregistrasi = isset($request['noregistrasi']) ? trim((string) $request['noregistrasi']) : '';
$token = isset($request['token']) ? trim((string) $request['token']) : '';

if ($norecPd === '' || $noregistrasi === '') {
    tmAsesmenJsonOut(array('success' => false, 'message' => 'Nomor registrasi dan data pendaftaran wajib diisi.'), 422);
}
if ($token === '' || preg_match('/[\r\n]/', $token)) {
    tmAsesmenJsonOut(array('success' => false, 'message' => 'Token backend tidak tersedia.'), 401);
}

$apiBase = 'https://192.168.22.81/service';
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
        if (trim($envKey) !== 'APP_URL') {
            continue;
        }
        $envValue = trim($envValue);
        $envLength = strlen($envValue);
        if ($envLength >= 2 && (($envValue[0] === '"' && $envValue[$envLength - 1] === '"') || ($envValue[0] === "'" && $envValue[$envLength - 1] === "'"))) {
            $envValue = substr($envValue, 1, $envLength - 2);
        }
        if ($envValue !== '') {
            $envValue = rtrim($envValue, '/');
            $apiBase = preg_match('~/service$~i', $envValue) ? $envValue : $envValue . '/service';
        }
        break 2;
    }
}

$url = rtrim($apiBase, '/') . '/emr/repair-asesmen-sementara-gadar?' . http_build_query(array('token' => $token));
$body = json_encode(array(
    'norec_pd' => $norecPd,
    'noregistrasi' => $noregistrasi,
));
$headers = array(
    'Content-Type: application/json',
    'Accept: application/json',
    'token: ' . $token,
    'skip_encrypt: true',
);
$responseBody = false;
$httpCode = 0;

if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ));
    $responseBody = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
} else {
    $context = stream_context_create(array(
        'http' => array(
            'method' => 'POST',
            'header' => implode("\r\n", $headers) . "\r\n",
            'content' => $body,
            'ignore_errors' => true,
            'timeout' => 60,
        ),
        'ssl' => array(
            'verify_peer' => false,
            'verify_peer_name' => false,
        ),
    ));
    $responseBody = @file_get_contents($url, false, $context);
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $headerLine) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~i', $headerLine, $matches)) {
                $httpCode = (int) $matches[1];
            }
        }
    }
}

if ($responseBody === false) {
    tmAsesmenJsonOut(array('success' => false, 'message' => 'Backend Asesmen Sementara tidak dapat dihubungi.'), 502);
}

$backendResponse = json_decode($responseBody, true);
if (!is_array($backendResponse)) {
    tmAsesmenJsonOut(array('success' => false, 'message' => 'Respons backend Asesmen Sementara tidak valid.'), 502);
}
$backendCode = isset($backendResponse['metaData']['code']) ? (int) $backendResponse['metaData']['code'] : $httpCode;
if ($httpCode < 200 || $httpCode >= 300 || $backendCode < 200 || $backendCode >= 300) {
    $message = isset($backendResponse['metaData']['message'])
        ? (string) $backendResponse['metaData']['message']
        : 'Gagal memeriksa atau memperbaiki Asesmen Sementara.';
    $status = ($httpCode >= 400 && $httpCode < 600) ? $httpCode : (($backendCode >= 400 && $backendCode < 600) ? $backendCode : 502);
    tmAsesmenJsonOut(array('success' => false, 'message' => $message), $status);
}

$message = isset($backendResponse['metaData']['message']) ? (string) $backendResponse['metaData']['message'] : 'Asesmen Sementara sudah siap.';
tmAsesmenJsonOut(array(
    'success' => true,
    'message' => $message,
    'data' => isset($backendResponse['response']) ? $backendResponse['response'] : array(),
));
