<?php
// BLAZE X STORE - Free Fire UID lookup proxy
// Uses the provider endpoint supplied by the site owner.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function blaze_respond($status, $payload) {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$uid = isset($_GET['uid']) ? trim((string)$_GET['uid']) : '';
if (!preg_match('/^[0-9]{6,15}$/', $uid)) {
    blaze_respond(400, ['error' => 'Please enter a valid Free Fire UID.']);
}

$endpoint = 'https://info.killersharmabot.online/player-info?uid=' . rawurlencode($uid);
$body = false;
$httpCode = 0;
$detail = '';

if (function_exists('curl_init')) {
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: Mozilla/5.0 BLAZE-X-STORE'],
    ]);
    $body = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false) $detail = curl_error($ch);
    curl_close($ch);
} else {
    $context = stream_context_create(['http' => [
        'method' => 'GET',
        'timeout' => 25,
        'header' => "Accept: application/json\r\nUser-Agent: Mozilla/5.0 BLAZE-X-STORE\r\n",
        'ignore_errors' => true,
    ]]);
    $body = @file_get_contents($endpoint, false, $context);
    if ($body === false) $detail = 'Hosting server could not establish an outbound HTTPS connection.';
    if (isset($http_response_header) && preg_match('/\s([0-9]{3})\s/', $http_response_header[0], $m)) {
        $httpCode = (int)$m[1];
    }
}

if ($body === false || $body === '') {
    blaze_respond(502, [
        'error' => 'UID provider could not be reached from the hosting server.',
        'detail' => $detail !== '' ? $detail : 'Provider returned no response.',
        'provider_http_status' => $httpCode,
    ]);
}

$data = json_decode($body, true);
if (!is_array($data)) {
    blaze_respond(502, [
        'error' => 'UID provider returned an invalid JSON response.',
        'detail' => json_last_error_msg(),
        'provider_http_status' => $httpCode,
    ]);
}

if ($httpCode < 200 || $httpCode >= 300) {
    blaze_respond(502, [
        'error' => 'UID provider returned an HTTP error.',
        'detail' => 'Provider HTTP status: ' . $httpCode,
        'provider_http_status' => $httpCode,
    ]);
}

// The supplied provider returns player data under basicInfo.
if (!isset($data['basicInfo']) && !isset($data['basicinfo']) && !isset($data['AccountInfo']) && !isset($data['data'])) {
    blaze_respond(502, [
        'error' => 'UID provider response did not contain player information.',
        'detail' => 'Expected basicInfo or AccountInfo in the JSON response.',
        'provider_http_status' => $httpCode,
    ]);
}

blaze_respond(200, $data);
