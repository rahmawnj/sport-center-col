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
    respond(401, ['success' => false, 'message' => 'Akses Register Face terkunci.']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input) || !hash_equals((string) ($_SESSION['settings_csrf'] ?? ''), (string) ($input['csrf'] ?? ''))) {
    respond(419, ['success' => false, 'message' => 'Sesi tidak valid. Muat ulang halaman.']);
}

$serverUrl = rtrim(trim((string) ($input['server_url'] ?? '')), '/');
$serverParts = parse_url($serverUrl);
$validServerUrl = is_array($serverParts) && in_array(strtolower((string) ($serverParts['scheme'] ?? '')), ['http', 'https'], true)
    && !empty($serverParts['host']) && empty($serverParts['user']) && empty($serverParts['pass'])
    && empty($serverParts['query']) && empty($serverParts['fragment']);
$ip = trim((string) ($input['ip'] ?? ''));
$deviceId = filter_var($input['device_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$username = trim((string) ($input['username'] ?? ''));
$password = (string) ($input['password'] ?? '');

if (!$validServerUrl || $ip === '' || !preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/i', $ip)
    || filter_var(explode(':', $ip)[0], FILTER_VALIDATE_IP) === false
       && !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*$/i', explode(':', $ip)[0])
    || $deviceId === false || $username === '' || $password === '') {
    respond(422, ['success' => false, 'message' => 'Lengkapi IP/domain, Device ID, username, dan password dengan format yang benar.']);
}

$envPath = __DIR__ . '/.env';
$existing = is_file($envPath) ? (parse_ini_file($envPath, false, INI_SCANNER_RAW) ?: []) : [];
$existing['SERVER_URL'] = $serverUrl;
$existing['FACEREC_IP'] = $ip;
$existing['FACEREC_DEVICE_ID'] = (string) $deviceId;
$existing['FACEREC_USERNAME'] = $username;
$existing['FACEREC_PASSWORD'] = $password;

$lines = [];
foreach ($existing as $key => $value) {
    if (!preg_match('/^[A-Z0-9_]+$/', (string) $key)) {
        continue;
    }
    $escaped = str_replace(["\\", '"', "\r", "\n"], ["\\\\", '\\"', '', ''], (string) $value);
    $lines[] = $key . '="' . $escaped . '"';
}
$content = implode("\n", $lines) . "\n";
if (file_put_contents($envPath, $content, LOCK_EX) === false) {
    respond(500, ['success' => false, 'message' => 'Tidak bisa menulis register-face/.env. Periksa izin tulis folder.']);
}
@chmod($envPath, 0600);
respond(200, ['success' => true, 'message' => 'Pengaturan berhasil disimpan ke server.']);
