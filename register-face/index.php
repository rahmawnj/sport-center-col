<?php
declare(strict_types=1);

$assetBase = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/register-face/index.php'))), '/') . '/';
$isSettingsPage = basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'settings.php';

if ($isSettingsPage) {
$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params(['httponly' => true, 'secure' => $secureCookie, 'samesite' => 'Strict', 'path' => '/']);
session_start();
$faceEnv = is_file(__DIR__ . '/.env') ? parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW) : [];
$accessPin = (string) (getenv('FACE_REGISTER_PIN') ?: ($faceEnv['FACE_REGISTER_PIN'] ?? ''));
if ($accessPin === '') {
    http_response_code(503);
    exit('PIN Register Face belum dikonfigurasi. Isi FACE_REGISTER_PIN pada register-face/.env.');
}
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_regenerate_id(true);
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'unlock') {
    $now = time();
    if (($now - (int) ($_SESSION['pin_blocked_until'] ?? 0)) < 0) {
        $loginError = 'Terlalu banyak percobaan. Coba lagi satu menit.';
    } elseif (!hash_equals((string) ($_SESSION['pin_csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
        $loginError = 'Sesi tidak valid. Muat ulang halaman.';
    } elseif (hash_equals($accessPin, (string) ($_POST['pin'] ?? ''))) {
        session_regenerate_id(true);
        $_SESSION['face_register_authorized'] = true;
        $_SESSION['pin_attempts'] = 0;
        unset($_SESSION['pin_blocked_until']);
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    } else {
        $_SESSION['pin_attempts'] = (int) ($_SESSION['pin_attempts'] ?? 0) + 1;
        if ($_SESSION['pin_attempts'] >= 5) {
            $_SESSION['pin_blocked_until'] = $now + 60;
            $_SESSION['pin_attempts'] = 0;
            $loginError = 'Terlalu banyak percobaan. Coba lagi satu menit.';
        } else {
            $loginError = 'PIN yang dimasukkan salah.';
        }
    }
}
if (empty($_SESSION['face_register_authorized'])) {
    if (empty($_SESSION['pin_csrf'])) {
        $_SESSION['pin_csrf'] = bin2hex(random_bytes(32));
    }
    ?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sport Center</title><link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/style.css?v=20261210-8"></head><body class="pin-page"><main class="pin-card"><div class="brand-mark">SC</div><div class="eyebrow">SPORT CENTER / SECURITY</div><h1>Sport Center</h1><p>Masukkan PIN untuk membuka halaman pendaftaran wajah.</p><?php if ($loginError): ?><div class="pin-error"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?><form method="post"><input type="hidden" name="action" value="unlock"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['pin_csrf'], ENT_QUOTES, 'UTF-8') ?>"><label for="pin">PIN Akses</label><input id="pin" name="pin" type="password" autocomplete="current-password" placeholder="Masukkan PIN" required autofocus><button class="button button-primary" type="submit">Buka Halaman</button></form></main></body></html><?php
    exit;
}

}


$faceSettingsEnv = is_file(__DIR__ . '/.env')
    ? (parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW) ?: [])
    : [];
$serverUrl = rtrim((string) ($faceSettingsEnv['SERVER_URL'] ?? 'https://7zone.id'), '/');
$settingsCsrf = '';
if ($isSettingsPage) {
    if (empty($_SESSION['settings_csrf'])) {
        $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
    }
    $settingsCsrf = (string) $_SESSION['settings_csrf'];
}
$faceSettings = [
    'server_url' => $serverUrl,
    'ip' => (string) ($faceSettingsEnv['FACEREC_IP'] ?? '192.168.18.165'),
    'device_id' => (string) ($faceSettingsEnv['FACEREC_DEVICE_ID'] ?? '1310023'),
    'username' => (string) ($faceSettingsEnv['FACEREC_USERNAME'] ?? ''),
    'password' => (string) ($faceSettingsEnv['FACEREC_PASSWORD'] ?? ''),
];

$apiUrl = getenv('MEMBERS_API_URL') ?: $serverUrl . '/api/members';
if (isset($_GET['members'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $refreshResponse = @file_get_contents($apiUrl, false, $context ?? stream_context_create([
        'http' => ['timeout' => 8, 'ignore_errors' => true, 'header' => "Accept: application/json\r\n"],
    ]));
    if ($refreshResponse === false) {
        http_response_code(502);
        echo json_encode(['success' => false, 'message' => 'API member tidak dapat diakses.']);
    } else {
        echo $refreshResponse;
    }
    exit;
}
$members = [];
$error = null;
$context = stream_context_create([
    'http' => [
        'timeout' => 8,
        'ignore_errors' => true,
        'header' => "Accept: application/json\r\n",
    ],
]);
$response = @file_get_contents($apiUrl, false, $context);
if ($response === false) {
    $error = 'Tidak bisa mengambil data member. Pastikan Laravel aktif dan endpoint API bisa diakses.';
} else {
    $payload = json_decode($response, true);
    if (!is_array($payload) || empty($payload['success']) || !is_array($payload['data'] ?? null)) {
        $error = 'Respons API tidak sesuai format yang diharapkan.';
    } else {
        foreach ($payload['data'] as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if ($name !== '') {
                $members[] = ['id' => (int) ($item['id'] ?? 0), 'name' => $name, 'active' => (bool) ($item['has_active_package'] ?? false)];
            }
        }
    }
}
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sport Center</title>
  <?php if ($isSettingsPage): ?>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <?php endif; ?>
  <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/style.css?v=20261210-8">
</head>
<body>
  <div class="app-shell">


    <main class="main-content">
      <header class="topbar">
        <div><div class="eyebrow">MEMBER MANAGEMENT / BIOMETRICS</div><h1><?= $isSettingsPage ? 'Pengaturan FaceRec' : 'Register Face' ?></h1><p class="page-subtitle"><?= $isSettingsPage ? 'Kelola koneksi perangkat untuk pendaftaran wajah member.' : 'Daftarkan wajah member ke perangkat FaceRec.' ?></p></div>
        <div class="topbar-actions"><?php if ($isSettingsPage): ?><a class="logout-link" href="?logout=1">Keluar</a><?php else: ?><button type="button" class="button button-refresh" id="refreshButton" onclick="window.location.reload()" aria-label="Refresh halaman" title="Refresh halaman"><span aria-hidden="true">↻</span></button><button type="button" class="button button-camera" id="cameraButton">Aktifkan Kamera</button><?php endif; ?></div>
      </header>

      <section class="settings-panel panel" id="settingsPanel" <?= $isSettingsPage ? '' : 'hidden' ?>>
        <div class="settings-heading">
          <div>
            <div class="eyebrow">PENGATURAN PERANGKAT</div>
            <h2>Koneksi FaceRec</h2>
            <p>Atur alamat perangkat dan kredensial untuk koneksi FaceRec.</p>
          </div>
        </div>
        <form id="faceRecSettingsForm" class="settings-form"><input type="hidden" id="settingsCsrf" value="<?= htmlspecialchars($settingsCsrf, ENT_QUOTES, 'UTF-8') ?>">
          <div class="row g-3">
            <div class="col-12">
              <label for="serverUrl" class="form-label">URL Server</label>
              <input id="serverUrl" name="serverUrl" type="url" class="form-control form-control-lg" value="<?= htmlspecialchars($faceSettings['server_url'], ENT_QUOTES, 'UTF-8') ?>" placeholder="https://7zone.id" autocomplete="url" required>
              <div class="form-text">Alamat server Laravel untuk mengambil data member dan menyimpan foto wajah.</div>
            </div>
            <div class="col-12">
              <label for="faceRecIp" class="form-label">IP perangkat</label>
              <input id="faceRecIp" name="faceRecIp" type="text" class="form-control form-control-lg" value="<?= htmlspecialchars(preg_replace('#^https?://#i', '', $faceSettings['ip']), ENT_QUOTES, 'UTF-8') ?>" placeholder="192.168.18.165:8080" autocomplete="off" spellcheck="false" required>
              <div class="form-text">Masukkan IP atau domain perangkat, opsional dengan port. Tanpa protokol.</div>
            </div>
            <div class="col-12">
              <label for="faceRecDeviceId" class="form-label">ID perangkat</label>
              <input id="faceRecDeviceId" name="faceRecDeviceId" type="number" class="form-control form-control-lg" min="1" value="<?= htmlspecialchars($faceSettings['device_id'], ENT_QUOTES, 'UTF-8') ?>" inputmode="numeric" required>
            </div>
            <div class="col-md-6">
              <label for="faceRecUsername" class="form-label">Username</label>
              <input id="faceRecUsername" name="faceRecUsername" type="text" class="form-control form-control-lg" autocomplete="username" value="<?= htmlspecialchars($faceSettings['username'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Masukkan username" required>
            </div>
            <div class="col-md-6">
              <label for="faceRecPassword" class="form-label">Password</label>
              <input id="faceRecPassword" name="faceRecPassword" type="password" class="form-control form-control-lg" autocomplete="current-password" value="<?= htmlspecialchars($faceSettings['password'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Masukkan password" required>
            </div>
          </div>
          <div class="settings-actions">
            <p class="settings-note">Semua pengaturan disimpan di file server register-face/.env.</p>
            <div class="settings-submit"><button type="submit" class="btn btn-success px-4">Simpan Pengaturan</button></div>
          </div>
          <div id="settingsMessage" class="message" role="status" aria-live="polite"></div>
        </form>
      </section>

      <div id="registerContent" <?= $isSettingsPage ? 'hidden' : '' ?>>
      <section class="stats-row">
        <article class="stat-card"><div class="stat-label">TOTAL MEMBER</div><div class="stat-number" id="totalMemberCount"><?= count($members) ?></div><div class="stat-foot">Data member terdaftar</div></article>
        <article class="stat-card"><div class="stat-label">TUJUAN PENDAFTARAN</div><div class="stat-number stat-word">FaceRec</div><div class="stat-foot">Data wajah dikirim langsung ke perangkat</div></article>
        <article class="stat-card"><div class="stat-label">STATUS KAMERA</div><div class="stat-number stat-word" id="cameraStatus">Belum aktif</div><div class="stat-foot">Aktifkan saat siap memotret</div></article>
      </section>

      <?php if ($error): ?>
        <div class="notice error"><strong>API belum terhubung</strong><span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span><code><?= htmlspecialchars($apiUrl, ENT_QUOTES, 'UTF-8') ?></code></div>
      <?php endif; ?>

      <section class="workspace">
        <div class="panel member-panel">
          <div class="panel-heading"><div><div class="eyebrow">DIRECTORY</div><h2>Daftar Member</h2></div><button type="button" class="refresh-button" id="refreshMembersButton" aria-label="Perbarui daftar member" title="Perbarui sekarang"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 7v5h-5M4 17v-5h5M5.6 9A7 7 0 0 1 18 6l2 6M4 12l2 6a7 7 0 0 0 12.4-3"/></svg></button><span class="count-pill" id="memberCount"><?= count($members) ?> member</span></div>
          <label class="search-box"><span>⌕</span><input type="search" id="memberSearch" placeholder="Cari nama member..." autocomplete="off"></label>
          <div class="member-groups" id="memberList" data-api-url="?members=1">
            <?php foreach ([true => 'active', false => 'inactive'] as $active => $group): ?>
              <?php $groupMembers = array_values(array_filter($members, fn ($member) => $member['active'] === (bool) $active)); ?>
              <section class="member-group" data-status="<?= $group ?>">
                <div class="member-group-heading"><strong><?= $active ? 'Member Aktif' : 'Member Belum Aktif' ?></strong><span><?= count($groupMembers) ?></span></div>
                <div class="member-group-items">
                <?php foreach ($groupMembers as $member): ?>
                  <button class="member-item" type="button" data-member-id="<?= $member['id'] ?>" data-name="<?= htmlspecialchars($member['name'], ENT_QUOTES, 'UTF-8') ?>" data-active="<?= $active ? '1' : '0' ?>">
                    <span class="avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($member['name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="member-copy"><strong><?= htmlspecialchars($member['name'], ENT_QUOTES, 'UTF-8') ?></strong><small>Member Sport Center</small></span>
                    <span class="member-status <?= $active ? 'status-active' : 'status-inactive' ?>"><?= $active ? 'Aktif' : 'Belum aktif' ?></span>
                  </button>
                <?php endforeach; ?>
                <?php if (!$groupMembers): ?><div class="group-empty">Tidak ada member.</div><?php endif; ?>
                </div>
              </section>
            <?php endforeach; ?>
          </div>
          <div class="panel-foot">Pilih nama member sebelum mengambil foto.</div>
        </div>

        <div class="panel capture-panel">
          <div class="panel-heading"><div><div class="eyebrow">PHOTO CAPTURE</div><h2>Ambil Foto Wajah</h2></div><span class="camera-tag">● Camera</span></div>
          <div class="selected-member" id="selectedMember"><div class="selected-avatar">?</div><div><small>MEMBER DIPILIH</small><strong id="selectedName">Pilih member di sebelah kiri</strong></div></div>
          <div class="camera-stage" id="cameraStage">
            <div class="camera-placeholder" id="cameraPlaceholder"><div class="camera-symbol">◎</div><strong>Kamera belum diaktifkan</strong><span>Pastikan kamera tersedia dan izinkan akses browser.</span></div>
            <video id="cameraVideo" autoplay playsinline muted hidden></video>
            <img id="photoPreview" alt="Pratinjau foto wajah" hidden>
            <canvas id="captureCanvas" hidden></canvas>
            <div class="camera-corner top-left"></div><div class="camera-corner top-right"></div><div class="camera-corner bottom-left"></div><div class="camera-corner bottom-right"></div>
          </div>
          <div class="camera-hint"><span class="hint-dot"></span> Posisikan wajah di tengah area kamera, dengan pencahayaan yang cukup.</div>
          <div class="action-row"><button type="button" class="button button-secondary" id="retakeButton" disabled>Ulangi Foto</button><button type="button" class="button button-primary" id="captureButton" disabled>Ambil Foto</button></div>
          <div class="save-row"><div><strong>Daftarkan wajah member</strong><span>Foto disimpan di server Sport Center dan didaftarkan ke perangkat FaceRec.</span></div><button type="button" class="button button-save" id="saveButton" disabled>Daftarkan</button></div>
          <div id="message" class="message" role="status" aria-live="polite"></div>
        </div>
      </section>
      </div>
      
    </main>
  </div>
  <nav class="floating-menu" aria-label="Navigasi Register Face">
    <div class="floating-menu-items">
      <a class="floating-menu-item <?= !$isSettingsPage ? 'active' : '' ?>" href="./">
        <span class="floating-menu-tooltip">Sport Center</span><span class="floating-menu-icon">◉</span>
      </a>
      <a class="floating-menu-item <?= $isSettingsPage ? 'active' : '' ?>" href="settings">
        <span class="floating-menu-tooltip">Pengaturan FaceRec</span><span class="floating-menu-icon">⚙</span>
      </a>
    </div>
    <button class="floating-menu-trigger" type="button" aria-label="Buka menu navigasi" title="Menu">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>
  </nav>
  <script src="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/js/app.js?v=20261210-4"></script>
</body>
</html>
