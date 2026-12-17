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

// APP_URL describes the user-facing Laravel URL and may point to an old host.
// The EMR application used by the Rekam Medis PDF is the explicit internal
// endpoint below; deployments may override it with SIMRS_EMR_API_BASE.
$apiBase = getenv('SIMRS_EMR_API_BASE');
if (!is_string($apiBase) || trim($apiBase) === '') {
    $apiBase = 'http://192.168.22.251:8002/service';
}
$apiBase = rtrim(trim($apiBase), '/');
if (!preg_match('~^https?://~i', $apiBase)) {
    tmAsesmenJsonOut(array('success' => false, 'message' => 'Konfigurasi alamat backend Asesmen Sementara tidak valid.'), 500);
}
if (!preg_match('~/service$~i', $apiBase)) {
    $apiBase .= '/service';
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
$contentType = '';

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
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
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
            if (preg_match('~^Content-Type:\s*(.+)$~i', $headerLine, $matches)) {
                $contentType = trim($matches[1]);
            }
        }
    }
}

if ($responseBody === false) {
    tmAsesmenJsonOut(array('success' => false, 'message' => 'Backend Asesmen Sementara tidak dapat dihubungi.'), 502);
}

$backendResponse = json_decode($responseBody, true);
if (!is_array($backendResponse)) {
    error_log(sprintf(
        'Asesmen Sementara repair API returned non-JSON: HTTP %d, content-type %s, JSON error %s',
        $httpCode,
        $contentType !== '' ? $contentType : '(missing)',
        json_last_error_msg()
    ));
    $diagnostic = $httpCode > 0 ? 'HTTP ' . $httpCode : 'status HTTP tidak diketahui';
    if ($contentType !== '') {
        $diagnostic .= ', Content-Type ' . $contentType;
    }
    tmAsesmenJsonOut(array(
        'success' => false,
        'message' => 'Respons backend Asesmen Sementara bukan JSON yang valid (' . $diagnostic . ').',
    ), 502);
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
