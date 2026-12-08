<?php
/**
 * Thin server-side proxy for the local Kinyarwanda ASR service.
 * Keeps MCARE_ASR_SERVICE_TOKEN out of the browser.
 * Only role-5 (mother) sessions may call this endpoint.
 */
require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if ((int)($_SESSION['log_role'] ?? 0) !== 5) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$csrf = (string)($_POST['_csrf'] ?? '');
$expected = (string)($_SESSION['csrf_token'] ?? '');
if ($expected === '' || !hash_equals($expected, $csrf)) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid request token.']);
    exit;
}

$asrUrl  = rtrim((string)(getenv('MCARE_ASR_SERVICE_URL') ?: 'http://127.0.0.1:8001'), '/');
$asrToken = (string)(getenv('MCARE_ASR_SERVICE_TOKEN') ?: '');

if ($asrToken === '') {
    http_response_code(503);
    echo json_encode(['error' => 'Voice transcription is not configured on this server.']);
    exit;
}

if (!isset($_FILES['audio']) || $_FILES['audio']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(422);
    echo json_encode(['error' => 'No audio file received.']);
    exit;
}

$maxBytes = 25 * 1024 * 1024;
if ($_FILES['audio']['size'] > $maxBytes) {
    http_response_code(413);
    echo json_encode(['error' => 'Recording is too large (25 MB maximum).']);
    exit;
}

$allowed = ['audio/wav', 'audio/x-wav', 'audio/webm', 'audio/ogg', 'audio/flac', 'audio/x-flac', 'application/octet-stream'];
$mime = mime_content_type($_FILES['audio']['tmp_name']) ?: $_FILES['audio']['type'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(415);
    echo json_encode(['error' => 'Unsupported audio format. Please use WAV or WebM.']);
    exit;
}

if (!function_exists('curl_init')) {
    http_response_code(503);
    echo json_encode(['error' => 'cURL is not available on this server.']);
    exit;
}

$ch = curl_init($asrUrl . '/v1/transcribe');
$cfile = new CURLFile($_FILES['audio']['tmp_name'], $mime, 'audio');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => ['audio' => $cfile],
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $asrToken],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT        => 60,
]);
$body   = curl_exec($ch);
$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr = curl_error($ch);
curl_close($ch);

if ($body === false || $status === 0) {
    error_log('M-CARE ASR proxy cURL error: ' . $curlErr);
    http_response_code(503);
    echo json_encode(['error' => 'Voice service is unavailable. Please type your message.']);
    exit;
}

http_response_code($status);
echo $body;
