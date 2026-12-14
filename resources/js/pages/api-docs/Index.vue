<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';

type ApiResult = { status: number | null; elapsed: number | null; body: string; error: string; headers: string };
type ApiDevice = { id: number; name: string; device_code: string | null; connection_type: 'api' | 'mqtt' | null; status: string };
const props = defineProps<{ devices: ApiDevice[] }>();
const emptyResult = (): ApiResult => ({ status: null, elapsed: null, body: '', error: '', headers: '' });
const origin = ref('');
const membersResult = ref<ApiResult>(emptyResult());
const faceResult = ref<ApiResult>(emptyResult());
const accessResult = ref<ApiResult>(emptyResult());
const midtransResult = ref<ApiResult>(emptyResult());
const membersLoading = ref(false);
const faceLoading = ref(false);
const accessLoading = ref(false);
const midtransLoading = ref(false);
const midtransOrderId = ref('');
const midtransStatus = ref<'settlement' | 'pending' | 'cancel' | 'expire' | 'deny'>('settlement');
const memberId = ref('1');
const faceFile = ref<File | null>(null);
const faceFileInput = ref<HTMLInputElement | null>(null);
const accessExample = ref<'member' | 'qrcode' | 'walkin' | 'class'>('member');
const accessDeviceId = ref('');
const accessMemberCode = ref('MEMBER_CODE');
const accessScanCode = ref('BK-000001');
const walkinScanCode = ref('INV20261207123456WALK');
const classScanCode = ref('INV20261207123456CLS');
const accessTestDate = ref(new Date().toLocaleDateString('en-CA'));
const accessTestTime = ref(new Date().toTimeString().slice(0, 8));
const selectedAccessDevice = computed(() => props.devices.find((device) => String(device.id) === accessDeviceId.value));
const selectedDeviceCanTest = computed(() => selectedAccessDevice.value?.connection_type === 'api' && selectedAccessDevice.value.status === 'active');
const selectedDeviceConnectionLabel = computed(() => selectedAccessDevice.value?.connection_type === 'mqtt' ? 'MQTT' : selectedAccessDevice.value?.connection_type === 'api' ? 'API' : 'Belum dipilih / tidak diketahui');
const faceCallbackResult = ref<ApiResult>(emptyResult());
const faceCallbackLoading = ref(false);
const faceDeviceId = ref('DEVICE_CODE');
const faceMemberCode = ref('MEMBER_CODE');
const faceVerifyStatus = ref('1');
const faceSimilarity = ref('95.5');
const accessPayload = computed(() => {
    const payload = accessExample.value === 'member'
        ? { device_id: accessDeviceId.value, device_type: 'member', member_code: accessMemberCode.value }
        : accessExample.value === 'qrcode'
            ? { device_id: accessDeviceId.value, device_type: 'qrcode', scan_code: accessScanCode.value }
            : accessExample.value === 'walkin'
                ? { device_id: accessDeviceId.value, device_type: 'walkin', scan_code: walkinScanCode.value }
                : { device_id: accessDeviceId.value, device_type: 'class', scan_code: classScanCode.value };

    return JSON.stringify({
        ...payload,
        test_date: accessTestDate.value,
        test_time: accessTestTime.value,
    }, null, 2);
});
const faceCallbackPayload = computed(() => JSON.stringify({
    operator: 'VerifyPush',
    info: { DeviceID: faceDeviceId.value, IdCard: faceMemberCode.value, VerifyStatus: faceVerifyStatus.value, Similarity1: faceSimilarity.value },
}, null, 2));
const copied = ref('');
const activeSection = ref('members');
let sectionObserver: IntersectionObserver | null = null;

onMounted(() => {
    origin.value = window.location.origin;
    const sectionIds = ['members', 'face-photo', 'device-access', 'face-callback', 'midtrans'];
    sectionObserver = new IntersectionObserver((entries) => {
        const visible = entries
            .filter((entry) => entry.isIntersecting)
            .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
        if (visible.length) activeSection.value = visible[0].target.id;
    }, {
        rootMargin: '-18% 0px -68% 0px',
        threshold: 0,
    });

    sectionIds.forEach((id) => {
        const section = document.getElementById(id);
        if (section) sectionObserver?.observe(section);
    });
});

onBeforeUnmount(() => {
    sectionObserver?.disconnect();
    sectionObserver = null;
});

function pretty(raw: string) {
    try { return JSON.stringify(JSON.parse(raw), null, 2); }
    catch { return raw || '(response kosong)'; }
}
function setResult(result: ApiResult, response: Response, elapsed: number, raw: string) {
    result.status = response.status;
    result.elapsed = elapsed;
    result.body = pretty(raw);
    result.headers = [
        'content-type: ' + (response.headers.get('content-type') ?? '—'),
        'retry-after: ' + (response.headers.get('retry-after') ?? '—'),
    ].join('\n');
}
async function runRequest(result: ApiResult, loading: { value: boolean }, url: string, init?: RequestInit) {
    result.status = null; result.elapsed = null; result.body = ''; result.error = ''; result.headers = '';
    loading.value = true;
    const started = performance.now();
    try {
        const response = await fetch(url, { credentials: 'same-origin', ...init });
        const raw = await response.text();
        setResult(result, response, Math.round(performance.now() - started), raw);
        if (!response.ok) result.error = 'HTTP ' + response.status + ' ' + response.statusText;
    } catch (error) {
        result.elapsed = Math.round(performance.now() - started);
        result.error = error instanceof Error ? error.message : 'Request gagal dikirim.';
    } finally { loading.value = false; }
}
function jsonHeaders() {
    const xsrf = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}),
    };
}
function setAccessExample(key: 'member' | 'qrcode' | 'walkin' | 'class') {
    accessExample.value = key;
}
async function sendMembers() {
    await runRequest(membersResult.value, membersLoading, '/api/members', { headers: { Accept: 'application/json' } });
}
function onFaceFile(event: Event) {
    const target = event.target as HTMLInputElement;
    faceFile.value = target.files?.[0] ?? null;
}
async function sendFacePhoto() {
    faceResult.value = emptyResult();
    if (!faceFile.value) { faceResult.value.error = 'Pilih file foto terlebih dahulu.'; return; }
    const form = new FormData();
    form.append('photo', faceFile.value);
    const xsrf = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');
    await runRequest(faceResult.value, faceLoading, '/api/members/' + encodeURIComponent(memberId.value) + '/face-photo', {
        method: 'POST',
        headers: { Accept: 'application/json', ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}) },
        body: form,
    });
}
async function sendMidtransSimulation() {
    if (!midtransOrderId.value.trim()) {
        midtransResult.value = emptyResult();
        midtransResult.value.error = 'Masukkan Order ID / Invoice terlebih dahulu.';
        return;
    }
    await runRequest(midtransResult.value, midtransLoading, '/api-docs/midtrans/simulate', {
        method: 'POST',
        headers: jsonHeaders(),
        body: JSON.stringify({ order_id: midtransOrderId.value.trim(), transaction_status: midtransStatus.value }),
    });
}
async function sendAccess() {
    if (!selectedDeviceCanTest.value) {
        accessResult.value = emptyResult();
        accessResult.value.error = 'Pengujian hanya tersedia untuk perangkat berstatus aktif dengan connection_type API. Perangkat MQTT tidak dapat diuji melalui simulator HTTP ini.';
        return;
    }
    await runRequest(accessResult.value, accessLoading, '/api/device/access', {
        method: 'POST', headers: jsonHeaders(), body: accessPayload.value,
    });
}
async function sendFaceCallback() {
    await runRequest(faceCallbackResult.value, faceCallbackLoading, '/api/device/access', {
        method: 'POST', headers: jsonHeaders(), body: faceCallbackPayload.value,
    });
}
async function copyText(key: string, value: string) {
    try { await navigator.clipboard.writeText(value); copied.value = key; window.setTimeout(() => { copied.value = ''; }, 1500); }
    catch { copied.value = ''; }
}
function curl(method: string, path: string, body?: string) {
    return `curl -X ${method} '${origin.value}${path}' \\\n  -H 'Accept: application/json'${body ? ` \\\n  -H 'Content-Type: application/json' \\\n  -d '${body}'` : ''}`;
}
</script>

<template>
    <Head title="Sport Center API Documentation" />
    <main class="min-h-screen bg-slate-50 text-slate-800">
        <div class="mx-auto flex min-h-screen max-w-[1600px] flex-col lg:flex-row">
            <aside class="w-full shrink-0 border-b border-slate-200 bg-white px-4 py-4 sm:px-6 lg:sticky lg:top-0 lg:h-screen lg:w-56 lg:border-b-0 lg:border-r lg:px-5 lg:py-7">
                <div class="flex h-full flex-col">
                    <a href="/dashboard" class="mb-7 inline-flex text-xs text-slate-500 transition hover:text-slate-900">← Dashboard</a>
                    <div class="mb-8">
                        <span class="text-[10px] font-bold uppercase tracking-[0.18em] text-emerald-700">Sport Center</span>
                        <h1 class="mt-1 text-xl font-bold tracking-tight text-slate-900">API Docs</h1>
                        <p class="mt-1 text-xs text-slate-500">Developer reference</p>
                    </div>
                    <p class="mb-3 hidden text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-500 lg:block">On this page</p>
                    <nav class="flex gap-1 overflow-x-auto pb-1 lg:flex-col lg:gap-1.5 lg:overflow-visible">
                        <a href="#members" class="group flex shrink-0 items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm text-slate-500 transition hover:border-emerald-600 hover:bg-emerald-50 hover:text-slate-900" :class="activeSection === 'members' ? 'border-emerald-600 bg-emerald-600/[0.08] text-slate-900' : ''"><span class="font-mono text-[10px] text-slate-500 group-hover:text-emerald-700">01</span><span>Members</span></a>
                        <a href="#face-photo" class="group flex shrink-0 items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm text-slate-500 transition hover:border-emerald-600 hover:bg-emerald-50 hover:text-slate-900" :class="activeSection === 'face-photo' ? 'border-emerald-600 bg-emerald-600/[0.08] text-slate-900' : ''"><span class="font-mono text-[10px] text-slate-500 group-hover:text-emerald-700">02</span><span>Face Photo</span></a>
                        <a href="#device-access" class="group flex shrink-0 items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm text-slate-500 transition hover:border-emerald-600 hover:bg-emerald-50 hover:text-slate-900" :class="activeSection === 'device-access' ? 'border-emerald-600 bg-emerald-600/[0.08] text-slate-900' : ''"><span class="font-mono text-[10px] text-slate-500 group-hover:text-emerald-700">03</span><span>Device Access</span></a>
                        <a href="#face-callback" class="group flex shrink-0 items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm text-slate-500 transition hover:border-emerald-600 hover:bg-emerald-50 hover:text-slate-900" :class="activeSection === 'face-callback' ? 'border-emerald-600 bg-emerald-600/[0.08] text-slate-900' : ''"><span class="font-mono text-[10px] text-slate-500 group-hover:text-emerald-700">04</span><span>Face Callback</span></a>
                        <a href="#midtrans" class="group flex shrink-0 items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm text-slate-500 transition hover:border-emerald-600 hover:bg-emerald-50 hover:text-slate-900" :class="activeSection === 'midtrans' ? 'border-emerald-600 bg-emerald-50 text-slate-900' : ''"><span class="font-mono text-[10px] text-slate-500 group-hover:text-emerald-700">05</span><span>Midtrans</span></a>
                    </nav>
                    <div class="mt-auto hidden border-t border-slate-200 pt-5 text-[11px] leading-5 text-slate-500 lg:block">
                        <p class="mb-1 uppercase tracking-wider text-slate-500">Base URL</p>
                        <code class="break-all text-emerald-700">{{ origin || 'http://localhost' }}</code>
                        <p class="mt-2">REST API <span class="px-1 text-slate-400">·</span> JSON</p>
                    </div>
                </div>
            </aside>
            <div class="min-w-0 flex-1 space-y-8 px-4 py-7 sm:px-6 lg:px-10 lg:py-9">
            <header class="border-b border-slate-200 pb-7">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">DEVELOPER REFERENCE</span>
                    <span class="text-xs text-slate-500">Sport Center · REST API</span>
                </div>
                <h1 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">API Documentation</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">Referensi endpoint aplikasi dan Midtrans. Setiap endpoint memiliki request editor serta response panel sendiri, jadi hasil pengujian tidak saling menimpa.</p>
                <div class="mt-5 flex flex-wrap gap-2 text-xs">
                    <span class="rounded-lg bg-slate-100 px-3 py-2 text-slate-400">Base URL: <code class="text-emerald-700">{{ origin || 'http://localhost' }}</code></span>
                    <span class="rounded-lg bg-slate-100 px-3 py-2 text-slate-400">Format: JSON</span>
                    <span class="rounded-lg bg-slate-100 px-3 py-2 text-slate-400">API prefix: /api</span>
                </div>
            </header>

            <section id="members" class="scroll-mt-6 space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700">01 · Members</p>
                    <h2 class="mt-1 text-xl font-semibold">Get member list</h2>
                    <p class="mt-1 text-sm text-slate-500">Mengambil daftar member beserta nama dan URL foto wajah untuk integrasi aplikasi face-registration.</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-emerald-50 px-2.5 py-1 font-mono text-xs font-bold text-emerald-700">GET</span><code class="text-sm text-slate-800">/api/members</code><span class="text-xs text-slate-500">Public · JSON response</span></div>
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        <div class="space-y-3">
                            <h3 class="text-sm font-semibold">Request</h3>
                            <p class="text-sm text-slate-500">Tidak membutuhkan query parameter maupun request body.</p>
                            <div class="rounded-xl bg-slate-50 p-3"><p class="mb-2 text-xs text-slate-500">cURL</p><pre class="overflow-x-auto whitespace-pre-wrap text-xs leading-5 text-emerald-800">{{ curl('GET', '/api/members') }}</pre><button class="mt-3 text-xs text-emerald-700 hover:text-slate-900" @click="copyText('members-curl', curl('GET', '/api/members'))">{{ copied === 'members-curl' ? 'Tersalin ✓' : 'Salin cURL' }}</button></div>
                            <button :disabled="membersLoading" class="rounded-lg bg-[#a4da01] px-4 py-2.5 text-sm font-bold text-[#001428] transition hover:bg-[#b8ec24] disabled:opacity-50" @click="sendMembers">{{ membersLoading ? 'Mengirim…' : '▶ Send request' }}</button>
                        </div>
                        <div class="min-w-0 rounded-xl border border-slate-200 bg-white">
                            <div class="flex items-center justify-between border-b border-slate-200 p-3"><strong class="text-sm">Response · Members</strong><span v-if="membersResult.status" class="font-mono text-xs" :class="membersResult.status < 300 ? 'text-emerald-700' : 'text-rose-700'">HTTP {{ membersResult.status }}</span><span v-else class="text-xs text-slate-500">Belum dikirim</span></div>
                            <div class="p-3"><p class="mb-2 text-xs text-slate-500">Body · {{ membersResult.elapsed ?? '—' }} ms</p><pre class="min-h-36 overflow-auto whitespace-pre-wrap break-all text-xs leading-5 text-emerald-800">{{ membersResult.body || 'Belum ada response.' }}</pre><p v-if="membersResult.error" class="mt-2 text-xs text-rose-700">{{ membersResult.error }}</p><pre v-if="membersResult.headers" class="mt-3 text-xs text-slate-500">{{ membersResult.headers }}</pre></div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="face-photo" class="scroll-mt-6 space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700">02 · Face registration</p>
                    <h2 class="mt-1 text-xl font-semibold">Upload / replace member face photo</h2>
                    <p class="mt-1 text-sm text-slate-500">Menyimpan foto wajah member. Foto lama akan diganti dan file sebelumnya dihapus jika upload berhasil.</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-blue-50 px-2.5 py-1 font-mono text-xs font-bold text-blue-700">POST</span><code class="text-sm text-slate-800">/api/members/{member}/face-photo</code><span class="text-xs text-slate-500">Multipart form-data · Throttle 10/min</span></div>
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        <div class="space-y-3">
                            <h3 class="text-sm font-semibold">Path parameter</h3>
                            <label class="block text-sm text-slate-400">member ID<input v-model="memberId" type="text" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-sm outline-none focus:border-emerald-600" placeholder="1"></label>
                            <label class="block text-sm text-slate-400">photo · JPEG / JPG / PNG · Maks. 10 MB<input ref="faceFileInput" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="mt-2 block w-full rounded-lg border border-slate-200 bg-slate-50 p-2 text-xs text-slate-400" @change="onFaceFile"></label>
                            <div class="rounded-lg bg-slate-50 p-3 text-xs leading-5 text-slate-500">Field form-data: <code class="text-emerald-700">photo</code> (file). Tidak perlu mengatur Content-Type manual, browser akan membuat multipart boundary.</div>
                            <button :disabled="faceLoading || !memberId.trim()" class="rounded-lg bg-[#a4da01] px-4 py-2.5 text-sm font-bold text-[#001428] transition hover:bg-[#b8ec24] disabled:opacity-50" @click="sendFacePhoto">{{ faceLoading ? 'Mengupload…' : '▶ Upload face photo' }}</button>
                        </div>
                        <div class="min-w-0 rounded-xl border border-slate-200 bg-white">
                            <div class="flex items-center justify-between border-b border-slate-200 p-3"><strong class="text-sm">Response · Face photo</strong><span v-if="faceResult.status" class="font-mono text-xs" :class="faceResult.status < 300 ? 'text-emerald-700' : 'text-rose-700'">HTTP {{ faceResult.status }}</span><span v-else class="text-xs text-slate-500">Belum dikirim</span></div>
                            <div class="p-3"><p class="mb-2 text-xs text-slate-500">Body · {{ faceResult.elapsed ?? '—' }} ms</p><pre class="min-h-36 overflow-auto whitespace-pre-wrap break-all text-xs leading-5 text-emerald-800">{{ faceResult.body || 'Belum ada response.' }}</pre><p v-if="faceResult.error" class="mt-2 text-xs text-rose-700">{{ faceResult.error }}</p><pre v-if="faceResult.headers" class="mt-3 text-xs text-slate-500">{{ faceResult.headers }}</pre></div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="device-access" class="scroll-mt-6 space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700">03 · Gate integration</p>
                    <h2 class="mt-1 text-xl font-semibold">Device access validation</h2>
                    <p class="mt-1 text-sm text-slate-500">Pengujian akses member, QR booking, QR walk-in, dan QR sesi kelas.</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-blue-50 px-2.5 py-1 font-mono text-xs font-bold text-blue-700">POST</span><code class="text-sm text-slate-800">/api/device/access</code><span class="text-xs text-slate-500">JSON · No Laravel throttle</span></div>
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        <div class="space-y-3">
                            <h3 class="text-sm font-semibold">Request parameters</h3>
                            <div class="flex flex-wrap gap-2"><button v-for="item in (['member','qrcode','walkin','class'] as const)" :key="item" class="rounded-lg border px-3 py-2 text-xs font-semibold" :class="accessExample === item ? 'border-[#a4da01] bg-[#a4da01]/20 text-[#001428]' : 'border-slate-200 text-slate-600 hover:border-[#a4da01] hover:text-[#001428]'" @click="setAccessExample(item)">{{ item === 'member' ? 'Member scan' : item === 'qrcode' ? 'QR booking' : item === 'walkin' ? 'QR walk-in' : 'QR sesi kelas' }}</button></div>
                            <div class="space-y-2">
                                <label class="block text-xs text-slate-500">Pilih perangkat <span class="font-semibold text-rose-600">Wajib</span>
                                    <select v-model="accessDeviceId" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-emerald-600">
                                        <option value="">Pilih device dari database</option>
                                        <option v-for="device in props.devices" :key="device.id" :value="String(device.id)">{{ device.name }} · ID {{ device.id }} · {{ device.connection_type?.toUpperCase() ?? 'TIDAK DIATUR' }} · {{ device.status }}</option>
                                    </select>
                                </label>
                                <p v-if="selectedAccessDevice" class="text-xs" :class="selectedDeviceCanTest ? 'text-emerald-700' : 'text-rose-700'">Koneksi: <strong>{{ selectedDeviceConnectionLabel }}</strong> · {{ selectedAccessDevice.status }}. {{ selectedDeviceCanTest ? 'Perangkat siap diuji melalui HTTP API.' : selectedAccessDevice.connection_type === 'mqtt' ? 'Perangkat MQTT tidak dapat diuji melalui simulator HTTP.' : 'Perangkat harus aktif dan memiliki connection_type API.' }}</p>
                                <p v-else class="text-xs text-slate-500">Pilih perangkat untuk memeriksa jenis koneksinya sebelum pengujian.</p>
                            </div>
                            <template v-if="['member', 'qrcode'].includes(accessExample)">
                                <div v-if="accessExample === 'member'">
                                    <label class="block text-xs text-slate-500">Device type <span class="font-semibold text-rose-600">Wajib</span><select disabled class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2.5 text-sm text-slate-700"><option>member</option></select></label>
                                    <label class="mt-3 block text-xs text-slate-500">Member Code <span class="font-semibold text-rose-600">Wajib</span><input v-model="accessMemberCode" type="text" placeholder="Contoh: MBR-0001" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-sm text-slate-800 outline-none focus:border-emerald-600"></label>
                                </div>
                                <div v-else>
                                    <label class="block text-xs text-slate-500">Device type <span class="font-semibold text-rose-600">Wajib</span><select disabled class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2.5 text-sm text-slate-700"><option>qrcode</option></select></label>
                                    <label class="mt-3 block text-xs text-slate-500">Scan Code / Booking QR <span class="font-semibold text-rose-600">Wajib</span><input v-model="accessScanCode" type="text" placeholder="Contoh: BK-000001" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-sm text-slate-800 outline-none focus:border-emerald-600"></label>
                                </div>
                            </template>

                            <template v-else>
                                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs leading-5 text-slate-600">Mode simulasi dokumentasi. Scan Code menggunakan <code>invoice_number</code> transaksi. Walk-in akan memulai sesi saat QR valid dipindai, sedangkan Sesi Kelas hanya diterima pada jadwal yang aktif dan sudah dibayar.</div>
                                <label v-if="accessExample === 'walkin'" class="block text-xs text-slate-500">Walk-in QR / Scan Code<input v-model="walkinScanCode" type="text" placeholder="INV20261207123456WALK" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-sm text-slate-800 outline-none focus:border-emerald-600"></label>
                                <label v-else class="block text-xs text-slate-500">Sesi Kelas QR / Scan Code<input v-model="classScanCode" type="text" placeholder="INV20261207123456CLS" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-sm text-slate-800 outline-none focus:border-emerald-600"></label>
                            </template>
                            <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-3">
                                <div class="mb-3">
                                    <h4 class="text-xs font-semibold text-slate-800">Waktu simulasi gate</h4>
                                    <p class="mt-1 text-[11px] leading-5 text-slate-500">Atur tanggal dan jam scan untuk skenario pengujian. Nilai ini ikut dikirim dalam request body.</p>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <label class="block text-xs text-slate-600">Tanggal scan
                                        <input v-model="accessTestDate" type="date" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-emerald-600">
                                    </label>
                                    <label class="block text-xs text-slate-600">Jam scan
                                        <input v-model="accessTestTime" type="time" step="1" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-emerald-600">
                                    </label>
                                </div>
                            </div>
                            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3"><div class="mb-2 flex items-center justify-between"><span class="text-xs font-semibold text-slate-600">Generated JSON body</span><button class="text-xs font-semibold text-emerald-700" @click="copyText('access-json', accessPayload)">{{ copied === 'access-json' ? 'Tersalin ✓' : 'Salin JSON' }}</button></div><pre class="max-h-48 overflow-auto whitespace-pre-wrap break-all font-mono text-xs leading-5 text-emerald-800">{{ accessPayload }}</pre></div>
                            <button :disabled="accessLoading || !selectedDeviceCanTest || (accessExample === 'member' ? !accessMemberCode.trim() : accessExample === 'qrcode' ? !accessScanCode.trim() : accessExample === 'walkin' ? !walkinScanCode.trim() : !classScanCode.trim())" class="rounded-lg bg-[#a4da01] px-4 py-2.5 text-sm font-bold text-[#001428] transition hover:bg-[#b8ec24] disabled:opacity-50" @click="sendAccess">{{ accessLoading ? 'Mengirim…' : '▶ Send request' }}</button>
                        </div>
                        <div class="min-w-0 rounded-xl border border-slate-200 bg-white">
                            <div class="flex items-center justify-between border-b border-slate-200 p-3"><strong class="text-sm">Response · Device access</strong><span v-if="accessResult.status" class="font-mono text-xs" :class="accessResult.status < 300 ? 'text-emerald-700' : 'text-rose-700'">HTTP {{ accessResult.status }}</span><span v-else class="text-xs text-slate-500">Belum dikirim</span></div>
                            <div class="p-3"><p class="mb-2 text-xs text-slate-500">Body · {{ accessResult.elapsed ?? '—' }} ms</p><pre class="min-h-56 overflow-auto whitespace-pre-wrap break-all text-xs leading-5 text-emerald-800">{{ accessResult.body || 'Belum ada response.' }}</pre><p v-if="accessResult.error" class="mt-2 text-xs text-rose-700">{{ accessResult.error }}</p><pre v-if="accessResult.headers" class="mt-3 text-xs text-slate-500">{{ accessResult.headers }}</pre><p class="mt-3 text-xs leading-5 text-slate-500">HTTP 200 dengan allowed=false berarti request valid, tetapi akses ditolak oleh aturan aplikasi. HTTP 422 berarti validasi payload gagal.</p></div>
                        </div>
                    </div>
                </div>
            </section>


            <section id="face-callback" class="scroll-mt-6 space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700">04 · Face device integration</p>
                    <h2 class="mt-1 text-xl font-semibold">Face Recognition Callback</h2>
                    <p class="mt-1 text-sm text-slate-500">Pengujian callback perangkat FaceRec melalui endpoint <code>/api/device/access</code>.</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-blue-50 px-2.5 py-1 font-mono text-xs font-bold text-blue-700">POST</span><code class="text-sm text-slate-800">/api/device/access</code><span class="text-xs text-slate-500">JSON · operator VerifyPush</span></div>
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        <div class="space-y-3">
                            <h3 class="text-sm font-semibold">Callback parameters</h3>
                            <div class="rounded-lg bg-slate-50 p-3 text-xs leading-5 text-slate-600">Callback memakai <code>operator=VerifyPush</code>. Parameter berikut dipetakan dari object <code>info</code> milik perangkat FaceRec.</div>
                            <label class="block text-xs text-slate-500">DeviceID <span class="font-semibold text-rose-600">Wajib</span><input v-model="faceDeviceId" type="text" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-sm text-slate-800 outline-none focus:border-emerald-600"></label>
                            <label class="block text-xs text-slate-500">IdCard / Member Code <span class="font-semibold text-rose-600">Wajib</span><input v-model="faceMemberCode" type="text" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-sm text-slate-800 outline-none focus:border-emerald-600"></label>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="block text-xs text-slate-500">VerifyStatus <select v-model="faceVerifyStatus" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-800"><option value="1">1 · Berhasil</option><option value="0">0 · Gagal</option></select></label>
                                <label class="block text-xs text-slate-500">Similarity1 (0–100)<input v-model="faceSimilarity" type="number" min="0" max="100" step="0.001" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-emerald-600"></label>
                            </div>
                            <p class="text-xs text-slate-500">Similarity minimum default: 80. Nilai di bawah batas akan ditolak.</p>
                            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3"><div class="mb-2 flex items-center justify-between"><span class="text-xs font-semibold text-slate-600">Generated JSON body</span><button class="text-xs font-semibold text-emerald-700" @click="copyText('face-callback-json', faceCallbackPayload)">{{ copied === 'face-callback-json' ? 'Tersalin ✓' : 'Salin JSON' }}</button></div><pre class="max-h-48 overflow-auto whitespace-pre-wrap break-all font-mono text-xs leading-5 text-emerald-800">{{ faceCallbackPayload }}</pre></div>
                            <button :disabled="faceCallbackLoading || !faceDeviceId.trim() || !faceMemberCode.trim()" class="rounded-lg bg-[#a4da01] px-4 py-2.5 text-sm font-bold text-[#001428] transition hover:bg-[#b8ec24] disabled:opacity-50" @click="sendFaceCallback">{{ faceCallbackLoading ? 'Mengirim…' : '▶ Send callback' }}</button>
                        </div>
                        <div class="min-w-0 rounded-xl border border-slate-200 bg-white">
                            <div class="flex items-center justify-between border-b border-slate-200 p-3"><strong class="text-sm">Response · Face callback</strong><span v-if="faceCallbackResult.status" class="font-mono text-xs" :class="faceCallbackResult.status < 300 ? 'text-emerald-700' : 'text-rose-700'">HTTP {{ faceCallbackResult.status }}</span><span v-else class="text-xs text-slate-500">Belum dikirim</span></div>
                            <div class="p-3"><p class="mb-2 text-xs text-slate-500">Body · {{ faceCallbackResult.elapsed ?? '—' }} ms</p><pre class="min-h-56 overflow-auto whitespace-pre-wrap break-all text-xs leading-5 text-emerald-800">{{ faceCallbackResult.body || 'Belum ada response.' }}</pre><p v-if="faceCallbackResult.error" class="mt-2 text-xs text-rose-700">{{ faceCallbackResult.error }}</p><pre v-if="faceCallbackResult.headers" class="mt-3 text-xs text-slate-500">{{ faceCallbackResult.headers }}</pre></div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="midtrans" class="scroll-mt-6 space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700">05 · Payment gateway</p>
                    <h2 class="mt-1 text-xl font-semibold">Midtrans API</h2>
                    <p class="mt-1 text-sm text-slate-500">Dokumentasi endpoint Midtrans secara terpisah. URL Sandbox dan Production dicantumkan langsung di setiap endpoint.</p>
                </div>

                <article class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6 space-y-4">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-emerald-50 px-2.5 py-1 font-mono text-xs font-bold text-emerald-700">GET</span><h3 class="text-base font-semibold">Get Transaction Status</h3></div>
                    <p class="text-sm text-slate-500">Memeriksa status pembayaran berdasarkan Order ID.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-lg bg-slate-50 p-3"><p class="mb-1 text-[10px] uppercase tracking-wider text-slate-500">Sandbox URL</p><code class="break-all text-xs text-emerald-700">https://api.sandbox.midtrans.com/v2/{order_id}/status</code></div>
                        <div class="rounded-lg bg-slate-50 p-3"><p class="mb-1 text-[10px] uppercase tracking-wider text-slate-500">Production URL</p><code class="break-all text-xs text-emerald-700">https://api.midtrans.com/v2/{order_id}/status</code></div>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3 text-xs leading-5 text-slate-500">Authentication: HTTP Basic Auth. Username adalah Server Key Midtrans, password kosong. Ganti <code class="text-emerald-700">{order_id}</code> dengan Order ID transaksi.</div>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6 space-y-4">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-blue-50 px-2.5 py-1 font-mono text-xs font-bold text-blue-700">POST</span><h3 class="text-base font-semibold">Create Virtual Account</h3></div>
                    <p class="text-sm text-slate-500">Membuat pembayaran melalui transfer bank/Virtual Account.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-lg bg-slate-50 p-3"><p class="mb-1 text-[10px] uppercase tracking-wider text-slate-500">Sandbox URL</p><code class="break-all text-xs text-emerald-700">https://api.sandbox.midtrans.com/v2/charge</code></div>
                        <div class="rounded-lg bg-slate-50 p-3"><p class="mb-1 text-[10px] uppercase tracking-wider text-slate-500">Production URL</p><code class="break-all text-xs text-emerald-700">https://api.midtrans.com/v2/charge</code></div>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3"><p class="mb-2 text-xs text-slate-500">Request body · JSON</p><pre class="overflow-x-auto text-xs leading-5 text-emerald-800">{
  "payment_type": "bank_transfer",
  "transaction_details": {
    "order_id": "ORDER-VA-001",
    "gross_amount": 10000
  },
  "bank_transfer": {
    "bank": "bca"
  }
}</pre></div>
                    <p class="text-xs leading-5 text-slate-500">Authentication menggunakan Server Key melalui HTTP Basic Auth. Server Key hanya boleh digunakan di backend, jangan ditanam di frontend.</p>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6 space-y-4">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-blue-50 px-2.5 py-1 font-mono text-xs font-bold text-blue-700">POST</span><h3 class="text-base font-semibold">Create QRIS Charge</h3></div>
                    <p class="text-sm text-slate-500">Membuat transaksi pembayaran QRIS melalui Midtrans.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-lg bg-slate-50 p-3"><p class="mb-1 text-[10px] uppercase tracking-wider text-slate-500">Sandbox URL</p><code class="break-all text-xs text-emerald-700">https://api.sandbox.midtrans.com/v2/charge</code></div>
                        <div class="rounded-lg bg-slate-50 p-3"><p class="mb-1 text-[10px] uppercase tracking-wider text-slate-500">Production URL</p><code class="break-all text-xs text-emerald-700">https://api.midtrans.com/v2/charge</code></div>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3"><p class="mb-2 text-xs text-slate-500">Request body · JSON</p><pre class="overflow-x-auto text-xs leading-5 text-emerald-800">{
  "payment_type": "qris",
  "transaction_details": {
    "order_id": "ORDER-QRIS-001",
    "gross_amount": 10000
  },
  "qris": {
    "acquirer": "gopay"
  }
}</pre></div>
                    <p class="text-xs leading-5 text-slate-500">Authentication menggunakan Server Key melalui HTTP Basic Auth. Pastikan Order ID unik untuk setiap transaksi.</p>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6 space-y-4">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-amber-50 px-2.5 py-1 font-mono text-xs font-bold text-amber-300">POST</span><h3 class="text-base font-semibold">Payment Notification Callback</h3></div>                    <div class="mt-5 border-t border-slate-200 pt-5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h4 class="text-sm font-semibold text-slate-900">Local callback simulator</h4>
                                <p class="mt-1 text-xs leading-5 text-slate-500">Kirim simulasi notifikasi ke handler callback aplikasi. Hanya aktif pada environment local/testing.</p>
                            </div>
                            <span class="rounded-md bg-amber-50 px-2 py-1 text-[10px] font-semibold uppercase tracking-wider text-amber-800">Development only</span>
                        </div>
                        <div class="mt-3 grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                            <div class="space-y-3">
                                <label class="block text-xs text-slate-400">Order ID / Invoice
                                    <input id="midtrans-order-id" v-model="midtransOrderId" type="text" placeholder="Contoh: INV20261204123456ABCD" class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-xs text-slate-900 outline-none focus:border-emerald-600">
                                </label>
                                <div>
                                    <p class="mb-2 text-xs font-semibold text-slate-600">Pilih status notifikasi</p>
                                    <div class="flex flex-wrap gap-2">
                                        <button v-for="status in ['settlement', 'pending', 'cancel', 'expire', 'deny'] as const" :key="status" type="button" :disabled="midtransLoading" :aria-pressed="midtransStatus === status" class="rounded-lg border px-3 py-2 text-xs font-semibold capitalize transition disabled:opacity-50" :class="midtransStatus === status ? 'border-[#a4da01] bg-[#a4da01] text-[#001428]' : 'border-slate-200 bg-white text-slate-600 hover:border-[#a4da01] hover:bg-[#a4da01]/15 hover:text-[#001428]'" @click="midtransStatus = status">{{ status }}</button>
                                    </div>
                                </div>
                                <button type="button" :disabled="midtransLoading || !midtransOrderId.trim()" class="inline-flex items-center justify-center rounded-lg bg-[#a4da01] px-4 py-2.5 text-sm font-bold text-[#001428] transition hover:bg-[#b8ec24] disabled:cursor-not-allowed disabled:opacity-50" @click="sendMidtransSimulation">{{ midtransLoading ? 'Mengirim…' : '▶ Kirim simulasi' }}</button>
                                <p class="text-[11px] leading-5 text-slate-500">Simulator membuat signature di backend memakai Server Key dari konfigurasi aplikasi, lalu menjalankan handler callback yang sama dengan notifikasi Midtrans.</p>
                            </div>
                            <div class="min-w-0 rounded-xl border border-slate-200 bg-white">
                                <div class="flex items-center justify-between border-b border-slate-200 p-3"><strong class="text-xs">Simulator response</strong><span v-if="midtransResult.status" class="font-mono text-xs" :class="midtransResult.status < 300 ? 'text-emerald-700' : 'text-rose-700'">HTTP {{ midtransResult.status }}</span><span v-else class="text-xs text-slate-500">Belum dikirim</span></div>
                                <div class="p-3"><p class="mb-2 text-[10px] text-slate-500">Body · {{ midtransResult.elapsed ?? '—' }} ms</p><pre class="max-h-72 min-h-24 overflow-auto whitespace-pre-wrap break-all text-[11px] leading-5 text-emerald-800">{{ midtransResult.body || 'Belum ada response.' }}</pre><p v-if="midtransResult.error" class="mt-2 text-xs text-rose-700">{{ midtransResult.error }}</p></div>
                            </div>
                        </div>
                    </div>

                    <p class="text-sm text-slate-500">URL callback milik aplikasi Sport Center yang didaftarkan pada konfigurasi Payment Notification URL di dashboard Midtrans. Midtrans mengirim notifikasi status transaksi ke endpoint ini.</p>
                    <div class="rounded-lg bg-slate-50 p-3"><p class="mb-1 text-[10px] uppercase tracking-wider text-slate-500">Application callback URL</p><code class="break-all text-xs text-emerald-700">{{ origin || 'https://your-domain.com' }}/payments/midtrans/notification</code></div>
                    <p class="text-xs leading-5 text-slate-500">Method: POST · Content-Type: application/json. Endpoint ini memverifikasi signature_key sebelum memperbarui status pembayaran. Gunakan URL domain publik HTTPS saat konfigurasi di Midtrans, bukan localhost.</p>
                </article>
                <p class="rounded-lg border border-amber-300/20 bg-amber-50 p-3 text-xs leading-5 text-amber-800">Catatan keamanan: jangan pernah mengirim Server Key dari browser atau menyimpan Server Key di source code frontend. Request ke API Midtrans harus dilakukan dari backend.</p>
            </section>

            <footer class="border-t border-slate-200 pt-5 text-xs leading-5 text-slate-500">Sport Center API Reference · Endpoint yang ditampilkan mengikuti route API yang saat ini terdaftar. Jaga data member, foto, dan kredensial pembayaran saat melakukan pengujian.</footer>
            </div>
        </div>
    </main>
</template>
