(() => {
  const list = document.getElementById('memberList');
  const search = document.getElementById('memberSearch');
  const video = document.getElementById('cameraVideo');
  const placeholder = document.getElementById('cameraPlaceholder');
  const preview = document.getElementById('photoPreview');
  const canvas = document.getElementById('captureCanvas');
  const cameraButton = document.getElementById('cameraButton');
  const captureButton = document.getElementById('captureButton');
  const retakeButton = document.getElementById('retakeButton');
  const saveButton = document.getElementById('saveButton');
  const cameraStatus = document.getElementById('cameraStatus');
  const selectedName = document.getElementById('selectedName');
  const selectedAvatar = document.querySelector('.selected-avatar');
  const message = document.getElementById('message');
  const navRegister = document.getElementById('navRegister');
  const navSettings = document.getElementById('navSettings');
  const registerContent = document.getElementById('registerContent');
  const settingsPanel = document.getElementById('settingsPanel');
  const settingsForm = document.getElementById('faceRecSettingsForm');
  const faceRecIpInput = document.getElementById('faceRecIp');
  const faceRecDeviceIdInput = document.getElementById('faceRecDeviceId');
  const faceRecUsernameInput = document.getElementById('faceRecUsername');
  const faceRecPasswordInput = document.getElementById('faceRecPassword');
  const settingsMessage = document.getElementById('settingsMessage');
  const FACE_REC_IP_KEY = 'sportCenter.faceRecIp';
  const FACE_REC_DEVICE_ID_KEY = 'sportCenter.faceRecDeviceId';
  let selectedMember = '';
  let selectedMemberId = null;
  let memberRefreshTimer = null;
  let memberRefreshInProgress = false;
  let stream = null;
  let capturedBlob = null;
  let lastSavedDataUrl = null;

  function normalizeDeviceUrl(value) {
    let url = String(value || '').trim().replace(/\/+$/, '');
    if (!url) return '';
    if (!/^https?:\/\//i.test(url)) url = 'http://' + url;
    return url;
  }
  function showView(view) {
    const settings = view === 'settings';
    registerContent.hidden = settings;
    settingsPanel.hidden = !settings;
    navRegister.classList.toggle('active', !settings);
    navSettings.classList.toggle('active', settings);
    const pageTitle = document.getElementById('pageTitle');
    const pageSubtitle = document.getElementById('pageSubtitle');
    if (pageTitle) pageTitle.textContent = settings ? 'Pengaturan FaceRec' : 'Register Face';
    if (pageSubtitle) pageSubtitle.textContent = settings
      ? 'Kelola koneksi perangkat untuk pendaftaran wajah member.'
      : 'Daftarkan wajah member ke perangkat FaceRec.';
  }
  navRegister?.addEventListener('click', () => showView('register'));
  navSettings?.addEventListener('click', () => showView('settings'));
  if (faceRecIpInput) faceRecIpInput.value = localStorage.getItem(FACE_REC_IP_KEY) || 'http://192.168.18.165';
  if (faceRecDeviceIdInput) faceRecDeviceIdInput.value = localStorage.getItem(FACE_REC_DEVICE_ID_KEY) || '1310023';
  settingsForm?.addEventListener('submit', event => {
    event.preventDefault();
    const url = normalizeDeviceUrl(faceRecIpInput.value);
    try {
      const parsed = new URL(url);
      if (!['http:', 'https:'].includes(parsed.protocol)) throw new Error('Gunakan URL HTTP atau HTTPS.');
      const deviceId = Number(faceRecDeviceIdInput?.value || 0);
      if (!Number.isInteger(deviceId) || deviceId <= 0) throw new Error('Device ID harus berupa angka positif.');
      localStorage.setItem(FACE_REC_IP_KEY, parsed.origin);
      localStorage.setItem(FACE_REC_DEVICE_ID_KEY, String(deviceId));
      faceRecIpInput.value = parsed.origin;
      settingsMessage.textContent = 'IP dan Device ID tersimpan. Username/password tidak disimpan dan diminta setiap sesi pengiriman.';
      settingsMessage.className = 'message success';
    } catch (error) {
      settingsMessage.textContent = error.message || 'Alamat IP / URL tidak valid.';
      settingsMessage.className = 'message error';
    }
  });

  function notify(text, type = '') {
    message.textContent = text;
    message.className = 'message' + (type ? ' ' + type : '');
  }
  function stopCamera() {
    if (stream) stream.getTracks().forEach(track => track.stop());
    stream = null;
    video.srcObject = null;
    video.hidden = true;
    cameraStatus.textContent = 'Belum aktif';
  }
  function selectMember(button) {
    document.querySelectorAll('.member-item').forEach(item => item.classList.toggle('selected', item === button));
    selectedMember = button.dataset.name || '';
    selectedMemberId = button.dataset.memberId || null;
    selectedName.textContent = selectedMember || 'Pilih member di sebelah kiri';
    selectedAvatar.textContent = selectedMember ? Array.from(selectedMember)[0].toUpperCase() : '?';
    capturedBlob = null;
    lastSavedDataUrl = null;
    const sendButton = document.getElementById('sendFaceRecButton');
    if (sendButton) sendButton.hidden = true;
    captureButton.disabled = !stream || !selectedMember;
    saveButton.disabled = true;
    saveButton.textContent = 'Daftarkan';
    retakeButton.disabled = true;
    preview.hidden = true;
    if (!stream) placeholder.hidden = false;
    else video.hidden = false;
    notify('');
  }
  function bindMemberButtons() {
    list?.querySelectorAll('.member-item').forEach(button => {
      button.addEventListener('click', () => selectMember(button));
    });
  }
  bindMemberButtons();
  const firstMember = list?.querySelector('.member-item');
  if (firstMember) selectMember(firstMember);

  function applyMemberSearch() {
    const query = search?.value.trim().toLocaleLowerCase('id') || '';
    list?.querySelectorAll('.member-item').forEach(item => {
      item.hidden = !item.dataset.name.toLocaleLowerCase('id').includes(query);
    });
    list?.querySelectorAll('.member-group').forEach(group => {
      const visible = [...group.querySelectorAll('.member-item')].some(item => !item.hidden);
      group.hidden = !visible;
    });
  }
  search?.addEventListener('input', applyMemberSearch);

  function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, char => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[char]);
  }
  function renderMemberGroups(members) {
    const active = members.filter(member => member.has_active_package);
    const inactive = members.filter(member => !member.has_active_package);
    const selected = selectedMemberId;
    const renderGroup = (items, isActive) => {
      const label = isActive ? 'Member Aktif' : 'Member Belum Aktif';
      const status = isActive ? 'Aktif' : 'Belum aktif';
      return `<section class="member-group" data-status="${isActive ? 'active' : 'inactive'}">
        <div class="member-group-heading"><strong>${label}</strong><span>${items.length}</span></div>
        <div class="member-group-items">${items.length ? items.map(member => {
          const name = escapeHtml(member.name || '');
          const initial = escapeHtml(Array.from(member.name || '?')[0].toUpperCase());
          return `<button class="member-item${String(member.id) === String(selected) ? ' selected' : ''}" type="button" data-member-id="${escapeHtml(member.id)}" data-name="${name}" data-active="${isActive ? '1' : '0'}">
            <span class="avatar">${initial}</span><span class="member-copy"><strong>${name}</strong><small>Member Sport Center</small></span>
            <span class="member-status ${isActive ? 'status-active' : 'status-inactive'}">${status}</span>
          </button>`;
        }).join('') : '<div class="group-empty">Tidak ada member.</div>'}</div>
      </section>`;
    };
    list.innerHTML = renderGroup(active, true) + renderGroup(inactive, false);
    const total = document.getElementById('totalMemberCount');
    const count = document.getElementById('memberCount');
    if (total) total.textContent = String(members.length);
    if (count) count.textContent = members.length + ' member';
    bindMemberButtons();
    applyMemberSearch();
    const selectedButton = selected ? list.querySelector(`.member-item[data-member-id="${CSS.escape(String(selected))}"]`) : null;
    if (selectedButton) {
      selectedMember = selectedButton.dataset.name || '';
      selectedName.textContent = selectedMember;
      selectedAvatar.textContent = Array.from(selectedMember)[0]?.toUpperCase() || '?';
      selectedButton.classList.add('selected');
    } else if (selected) {
      selectedMember = '';
      selectedMemberId = null;
      selectedName.textContent = 'Pilih member di sebelah kiri';
      selectedAvatar.textContent = '?';
      capturedBlob = null;
      lastSavedDataUrl = null;
      saveButton.disabled = true;
      preview.hidden = true;
      notify('Member yang dipilih sudah tidak tersedia. Silakan pilih member lain.', 'error');
    }
  }
  async function refreshMembers() {
    if (memberRefreshInProgress || document.hidden || !list) return;
    const refreshButton = document.getElementById('refreshMembersButton');
    refreshButton?.classList.add('is-refreshing');
    refreshButton?.setAttribute('aria-busy', 'true');
    memberRefreshInProgress = true;
    try {
      const response = await fetch(list.dataset.apiUrl || '?members=1', {
        headers: { 'Accept': 'application/json' },
        cache: 'no-store'
      });
      if (!response.ok) throw new Error('Gagal mengambil data member.');
      const payload = await response.json();
      if (!payload.success || !Array.isArray(payload.data)) throw new Error('Format data member tidak valid.');
      renderMemberGroups(payload.data);
      const status = document.getElementById('memberRefreshStatus');
      if (status) status.textContent = 'Terakhir diperbarui ' + new Date().toLocaleTimeString('id-ID') + ' · otomatis 1 menit';
    } catch (error) {
      const status = document.getElementById('memberRefreshStatus');
      if (status) status.textContent = 'Gagal memperbarui. Akan dicoba lagi otomatis.';
    } finally {
      memberRefreshInProgress = false;
      refreshButton?.classList.remove('is-refreshing');
      refreshButton?.removeAttribute('aria-busy');
    }
  }
  document.getElementById('refreshMembersButton')?.addEventListener('click', refreshMembers);
  memberRefreshTimer = window.setInterval(refreshMembers, 60000);

  cameraButton.addEventListener('click', async () => {
    if (stream) {
      stopCamera();
      placeholder.hidden = false;
      cameraButton.textContent = 'Aktifkan Kamera';
      captureButton.disabled = true;
      notify('Kamera dimatikan.');
      return;
    }
    if (!navigator.mediaDevices?.getUserMedia) {
      notify('Browser tidak mendukung kamera. Buka aplikasi melalui localhost atau HTTPS.', 'error');
      return;
    }
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
      video.srcObject = stream;
      video.hidden = false;
      preview.hidden = true;
      placeholder.hidden = true;
      await video.play();
      cameraStatus.textContent = 'Aktif';
      cameraButton.textContent = 'Matikan Kamera';
      const selectedButton = list.querySelector('.member-item.selected');
      captureButton.disabled = !selectedMember;
      saveButton.disabled = true;
      saveButton.textContent = 'Daftarkan';
      capturedBlob = null;
      notify('Kamera aktif. Posisikan wajah lalu ambil foto.', 'success');
    } catch (error) {
      stopCamera();
      cameraButton.textContent = 'Aktifkan Kamera';
      notify('Akses kamera gagal. Periksa izin kamera browser dan pastikan kamera tidak dipakai aplikasi lain.', 'error');
    }
  });

  captureButton.addEventListener('click', async () => {
    const selectedButton = list.querySelector('.member-item.selected');
    if (!stream || !selectedMember || !video.videoWidth) return;
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    capturedBlob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.92));
    if (!capturedBlob) {
      notify('Foto gagal diproses. Coba ambil ulang.', 'error');
      return;
    }
    lastSavedDataUrl = null;
    const sendButton = document.getElementById('sendFaceRecButton');
    if (sendButton) sendButton.hidden = true;
    preview.src = URL.createObjectURL(capturedBlob);
    preview.hidden = false;
    video.hidden = true;
    retakeButton.disabled = false;
    saveButton.disabled = false;
    saveButton.textContent = 'Daftarkan';
    notify('Foto berhasil diambil. Periksa pratinjau sebelum mendaftarkan.', 'success');
  });

  retakeButton.addEventListener('click', () => {
    if (!stream) {
      notify('Aktifkan kamera kembali untuk mengambil foto ulang.', 'error');
      return;
    }
    capturedBlob = null;
    preview.hidden = true;
    video.hidden = false;
    saveButton.disabled = true;
    retakeButton.disabled = true;
    notify('');
  });

  saveButton.addEventListener('click', async () => {
    if (!capturedBlob || !selectedMember) return;
    const confirmed = window.confirm('Daftarkan wajah ' + selectedMember + ' ke perangkat FaceRec? Foto tidak akan disimpan di server aplikasi.');
    if (!confirmed) return;
    saveButton.disabled = true;
    saveButton.textContent = 'Mengirim ke FaceRec...';
    try {
      lastSavedDataUrl = await blobToDataUrl(capturedBlob);
      await sendToFaceRec();
    } finally {
      saveButton.disabled = !capturedBlob;
      saveButton.textContent = 'Daftarkan';
    }
  });

  function blobToDataUrl(blob) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(String(reader.result));
      reader.onerror = () => reject(new Error('Foto gagal dibaca untuk dikirim ke FaceRec.'));
      reader.readAsDataURL(blob);
    });
  }

  async function sendToFaceRec() {
    const button = saveButton;
    if (!selectedMember || !lastSavedDataUrl) {
      notify('Ambil foto terlebih dahulu.', 'error');
      return;
    }
    const baseUrl = normalizeDeviceUrl(localStorage.getItem(FACE_REC_IP_KEY) || 'http://192.168.18.165');
    const username = String(faceRecUsernameInput?.value || '').trim();
    const password = String(faceRecPasswordInput?.value || '');
    const deviceId = Number(localStorage.getItem(FACE_REC_DEVICE_ID_KEY) || 1310023);
    if (!baseUrl) {
      notify('Atur IP FaceRec terlebih dahulu di menu Setting FaceRec.', 'error');
      showView('settings');
      return;
    }
    if (!username || !password) {
      notify('Isi username dan password Basic Auth perangkat di menu Setting FaceRec.', 'error');
      showView('settings');
      faceRecUsernameInput?.focus();
      return;
    }
    button.disabled = true;
    button.textContent = 'Mengirim...';
    const now = new Date();
    const dateTime = value => value.toISOString().slice(0, 19);
    const validBegin = dateTime(now);
    const validEndDate = new Date(now);
    validEndDate.setFullYear(validEndDate.getFullYear() + 10);
    const person = {
      PersonType: 0,
      Name: selectedMember,
      Gender: 0,
      Nation: 1,
      CardType: 0,
      IdCard: '',
      Birthday: '',
      Telnum: '',
      Native: '',
      Address: '',
      Notes: 'Sport Center member',
      MjCardFrom: 2,
      WiegandType: 1,
      CardMode: 0,
      MjCardNo: 0,
      Tempvalid: 0,
      CustomizeID: 120,
      PersonUUID: (typeof crypto.randomUUID === 'function' ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => { const r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16); })),
      isCheckSimilarity: 0,
      ValidBegin: validBegin,
      ValidEnd: dateTime(validEndDate),
      picinfo: lastSavedDataUrl
    };
    const payload = {
      operator: 'AddPersons',
      DeviceID: deviceId,
      Total: 1,
      Personinfo_0: person
    };
    try {
      const response = await fetch('send-to-facerec.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({
          device_url: baseUrl,
          username,
          password,
          payload
        })
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        throw new Error(result.message || 'Pengiriman ke FaceRec gagal.');
      }
      notify('Wajah ' + selectedMember + ' berhasil didaftarkan ke FaceRec. Respons perangkat: ' + (result.device_response || '(kosong)'), 'success');
    } catch (error) {
      notify('Pendaftaran ke FaceRec gagal. ' + (error.message || 'Periksa koneksi perangkat.'), 'error');
    } finally {
      button.disabled = false;
      button.textContent = 'Daftarkan';
    }
  }

  window.addEventListener('beforeunload', stopCamera);
})();
