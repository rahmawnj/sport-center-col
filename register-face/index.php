<?php
declare(strict_types=1);

$apiUrl = getenv('MEMBERS_API_URL') ?: 'http://127.0.0.1:8000/api/members';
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
  <title>Register Face — Sport Center</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <div class="app-shell">
    <aside class="sidebar">
      <div class="brand-mark">SC</div>
      <div class="brand-copy"><strong>SPORT CENTER</strong><span>MEMBER SYSTEM</span></div>
      <div class="side-label">WORKSPACE</div>
      <button type="button" class="side-link active" id="navRegister"><span class="side-icon">◉</span> Register Face</button>
      <button type="button" class="side-link" id="navSettings"><span class="side-icon">⚙</span> Setting FaceRec</button>
      <div class="sidebar-note"><span class="status-dot"></span> Laravel connected</div>
      <div class="sidebar-bottom">Face registration is sent directly to the FaceRec device.</div>
    </aside>

    <main class="main-content">
      <header class="topbar">
        <div><div class="eyebrow">MEMBER MANAGEMENT / BIOMETRICS</div><h1>Register Face</h1><p class="page-subtitle">Daftarkan foto wajah member untuk kebutuhan pengenalan wajah.</p></div>
        <div class="topbar-actions"><div class="local-badge"><span class="status-dot"></span> FACEREC DEVICE</div><a class="logout-link" href="?logout=1">Keluar</a></div>
      </header>

      <section class="settings-panel panel" id="settingsPanel" hidden>
        <div class="settings-heading">
          <div>
            <div class="eyebrow">PENGATURAN PERANGKAT</div>
            <h2>Koneksi FaceRec</h2>
            <p>Atur alamat perangkat dan kredensial untuk pendaftaran wajah.</p>
          </div>
          <span class="settings-icon">⚙</span>
        </div>
        <form id="faceRecSettingsForm" class="settings-form">
          <div class="settings-field">
            <label for="faceRecIp">Alamat IP / URL</label>
            <input id="faceRecIp" name="faceRecIp" type="url" placeholder="http://192.168.18.165" autocomplete="url" required>
          </div>
          <div class="settings-field">
            <label for="faceRecDeviceId">Device ID</label>
            <input id="faceRecDeviceId" name="faceRecDeviceId" type="number" min="1" value="1310023" inputmode="numeric" required>
          </div>
          <div class="settings-field">
            <label for="faceRecUsername">Username</label>
            <input id="faceRecUsername" name="faceRecUsername" type="text" autocomplete="username" placeholder="Username perangkat" required>
          </div>
          <div class="settings-field">
            <label for="faceRecPassword">Password</label>
            <input id="faceRecPassword" name="faceRecPassword" type="password" autocomplete="current-password" placeholder="Password perangkat" required>
          </div>
          <div class="settings-actions">
            <span>Kredensial hanya digunakan saat pendaftaran wajah.</span>
            <button type="submit" class="button button-primary">Simpan Pengaturan</button>
          </div>
          <div id="settingsMessage" class="message" role="status" aria-live="polite"></div>
        </form>
      </section>

      <div id="registerContent">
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
          <div class="panel-heading"><div><div class="eyebrow">DIRECTORY</div><h2>Daftar Member</h2><p class="member-refresh" id="memberRefreshStatus">Pembaruan otomatis setiap 1 menit</p></div><button type="button" class="refresh-button" id="refreshMembersButton" aria-label="Perbarui daftar member" title="Perbarui sekarang"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 7v5h-5M4 17v-5h5M5.6 9A7 7 0 0 1 18 6l2 6M4 12l2 6a7 7 0 0 0 12.4-3"/></svg></button><span class="count-pill" id="memberCount"><?= count($members) ?> member</span></div>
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
          <div class="action-row"><button type="button" class="button button-secondary" id="cameraButton">Aktifkan Kamera</button><button type="button" class="button button-secondary" id="retakeButton" disabled>Ulangi Foto</button><button type="button" class="button button-primary" id="captureButton" disabled>Ambil Foto</button></div>
          <div class="save-row"><div><strong>Daftarkan wajah member</strong><span>Foto hanya dikirim langsung ke perangkat FaceRec, tanpa disimpan di server aplikasi.</span></div><button type="button" class="button button-save" id="saveButton" disabled>Daftarkan</button></div>
          <div id="message" class="message" role="status" aria-live="polite"></div>
        </div>
      </section>
      </div>
      <footer class="footer"><span>SPORT CENTER · REGISTER FACE</span><span>Standalone PHP · Laravel API</span></footer>
    </main>
  </div>
  <script src="assets/js/app.js"></script>
</body>
</html>
