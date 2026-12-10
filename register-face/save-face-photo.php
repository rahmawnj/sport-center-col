<?php
declare(strict_types=1);

ini_set('session.gc_maxlifetime', '28800');
$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 28800,
    'path' => '/',
    'httponly' => true,
    'secure' => $secureCookie,
    'samesite' => 'Lax',
]);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (empty($_SESSION['face_register_authorized'])) {
    respond(401, ['success' => false, 'message' => 'Sesi Register Face berakhir. Muat ulang dan masukkan PIN kembali.']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
}
if (!function_exists('curl_init')) {
    respond(500, ['success' => false, 'message' => 'Ekstensi PHP cURL belum aktif. Aktifkan extension=curl.']);
}

$memberId = filter_var($_POST['member_id'] ?? null, FILTER_VALIDATE_INT);
$file = $_FILES['photo'] ?? null;
if (!$memberId || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    respond(422, ['success' => false, 'message' => 'Pilih member dan ambil foto yang valid terlebih dahulu.']);
}
if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > 10 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
    respond(422, ['success' => false, 'message' => 'Ukuran foto tidak valid atau melebihi 10 MB.']);
}

$faceEnvPath = __DIR__ . '/.env';
$faceEnv = is_file($faceEnvPath) ? (parse_ini_file($faceEnvPath, false, INI_SCANNER_RAW) ?: []) : [];
$pin = (string) ($faceEnv['FACE_REGISTER_PIN'] ?? '');
if ($pin === '') {
    respond(503, ['success' => false, 'message' => 'FACE_REGISTER_PIN belum dikonfigurasi di register-face/.env.']);
}
$serverUrl = rtrim((string) ($faceEnv['SERVER_URL'] ?? 'https://7zone.id'), '/');
$membersApiUrl = rtrim((string) (getenv('MEMBERS_API_URL') ?: $serverUrl . '/api/members'), '/');
$targetUrl = $membersApiUrl . '/' . $memberId . '/face-photo';
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
    respond(422, ['success' => false, 'message' => 'Format foto harus JPEG atau PNG.']);
}

$ch = curl_init($targetUrl);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-Face-Register-Token: ' . $pin],
    CURLOPT_POSTFIELDS => ['photo' => new CURLFile($file['tmp_name'], $mime, basename((string) ($file['name'] ?? 'face-photo.jpg')))],
]);
$response = curl_exec($ch);
$error = curl_error($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response === false) {
    respond(502, ['success' => false, 'message' => 'Tidak dapat menghubungi API Laravel untuk menyimpan foto: ' . $error]);
}
$result = json_decode((string) $response, true);
if ($status < 200 || $status >= 300 || !is_array($result) || empty($result['success'])) {
    respond($status >= 400 && $status < 500 ? $status : 502, [
        'success' => false,
        'message' => is_array($result) ? (string) ($result['message'] ?? 'Penyimpanan foto ke server gagal.') : 'Respons API Laravel tidak valid.',
    ]);
}
respond(200, $result);
