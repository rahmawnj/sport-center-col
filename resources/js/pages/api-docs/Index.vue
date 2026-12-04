<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';

type ApiResult = { status: number | null; elapsed: number | null; body: string; error: string; headers: string };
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
const memberId = ref('1');
const faceFile = ref<File | null>(null);
const faceFileInput = ref<HTMLInputElement | null>(null);
const accessPayload = ref(JSON.stringify({ device_id: 'DEVICE_CODE', device_type: 'member', member_code: 'MEMBER_CODE' }, null, 2));
const accessExample = ref<'member' | 'qrcode' | 'face'>('member');
const midtransAction = ref<'status' | 'va' | 'qris' | 'notify_status'>('va');
const midtransEnvironment = ref<'1' | '2'>('2');
const midtransOrderId = ref('ORDER-TEST-' + Date.now().toString(36).toUpperCase());
const midtransStatus = ref('settlement');
const midtransPayload = ref(JSON.stringify({
    payment_type: 'bank_transfer',
    transaction_details: { order_id: '', gross_amount: 10000 },
    bank_transfer: { bank: 'bca' },
}, null, 2));
const copied = ref('');

onMounted(() => { origin.value = window.location.origin; });

const accessPayloadError = computed(() => {
    try { JSON.parse(accessPayload.value); return ''; }
    catch (error) { return error instanceof Error ? error.message : 'JSON tidak valid'; }
});
const midtransPayloadError = computed(() => {
    if (midtransAction.value !== 'va' && midtransAction.value !== 'qris') return '';
    try { JSON.parse(midtransPayload.value); return ''; }
    catch (error) { return error instanceof Error ? error.message : 'JSON tidak valid'; }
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
function setAccessExample(key: 'member' | 'qrcode' | 'face') {
    accessExample.value = key;
    const examples = {
        member: { device_id: 'DEVICE_CODE', device_type: 'member', member_code: 'MEMBER_CODE' },
        qrcode: { device_id: 'DEVICE_CODE', device_type: 'qrcode', scan_code: 'BK-000001' },
        face: { operator: 'VerifyPush', info: { DeviceID: 'DEVICE_CODE', IdCard: 'MEMBER_CODE', VerifyStatus: '1', Similarity1: '95.5' } },
    };
    accessPayload.value = JSON.stringify(examples[key], null, 2);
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
async function sendAccess() {
    if (accessPayloadError.value) { accessResult.value.error = 'JSON tidak valid: ' + accessPayloadError.value; return; }
    await runRequest(accessResult.value, accessLoading, '/api/device/access', {
        method: 'POST', headers: jsonHeaders(), body: accessPayload.value,
    });
}
function selectMidtransAction(action: 'status' | 'va' | 'qris' | 'notify_status') {
    midtransAction.value = action;
    if (action === 'va' || action === 'qris') {
        midtransOrderId.value = 'ORDER-' + action.toUpperCase() + '-TEST-' + Date.now().toString(36).toUpperCase();
        const payload = action === 'va'
            ? { payment_type: 'bank_transfer', transaction_details: { order_id: midtransOrderId.value, gross_amount: 10000 }, bank_transfer: { bank: 'bca' } }
            : { payment_type: 'qris', transaction_details: { order_id: midtransOrderId.value, gross_amount: 10000 }, qris: { acquirer: 'gopay' } };
        midtransPayload.value = JSON.stringify(payload, null, 2);
    }
    midtransResult.value = emptyResult();
}
async function sendMidtrans() {
    if (!midtransOrderId.value.trim()) { midtransResult.value.error = 'Order ID wajib diisi.'; return; }
    let payload: Record<string, unknown> | undefined;
    if (midtransAction.value === 'va' || midtransAction.value === 'qris') {
        if (midtransPayloadError.value) { midtransResult.value.error = 'JSON tidak valid: ' + midtransPayloadError.value; return; }
        payload = JSON.parse(midtransPayload.value);
        const details = payload.transaction_details as Record<string, unknown> | undefined;
        if (details) details.order_id = midtransOrderId.value;
        else payload.transaction_details = { order_id: midtransOrderId.value };
    }
    const body = {
        server_key: midtransEnvironment.value,
        action: midtransAction.value,
        order_id: midtransOrderId.value,
        ...(midtransAction.value === 'notify_status' ? { transaction_status: midtransStatus.value } : {}),
        ...(payload ? { payload } : {}),
    };
    await runRequest(midtransResult.value, midtransLoading, '/api-docs', {
        method: 'POST', headers: jsonHeaders(), body: JSON.stringify(body),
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
    <main class="min-h-screen bg-slate-950 text-slate-100">
        <div class="mx-auto flex min-h-screen max-w-[1600px] flex-col lg:flex-row">
            <aside class="w-full shrink-0 border-b border-white/10 bg-slate-950/95 px-4 py-4 sm:px-6 lg:sticky lg:top-0 lg:h-screen lg:w-56 lg:border-b-0 lg:border-r lg:px-5 lg:py-7">
                <div class="flex h-full flex-col">
                    <a href="/dashboard" class="mb-7 inline-flex text-xs text-slate-500 transition hover:text-white">← Dashboard</a>
                    <div class="mb-8">
                        <span class="text-[10px] font-bold uppercase tracking-[0.18em] text-cyan-300">Sport Center</span>
                        <h1 class="mt-1 text-xl font-bold tracking-tight text-white">API Docs</h1>
                        <p class="mt-1 text-xs text-slate-500">Developer reference</p>
                    </div>
                    <p class="mb-3 hidden text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-600 lg:block">On this page</p>
                    <nav class="flex gap-1 overflow-x-auto pb-1 lg:flex-col lg:gap-1.5 lg:overflow-visible">
                        <a href="#members" class="group flex shrink-0 items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm text-slate-400 transition hover:border-cyan-300 hover:bg-white/[0.04] hover:text-white"><span class="font-mono text-[10px] text-slate-600 group-hover:text-cyan-300">01</span><span>Members</span></a>
                        <a href="#face-photo" class="group flex shrink-0 items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm text-slate-400 transition hover:border-cyan-300 hover:bg-white/[0.04] hover:text-white"><span class="font-mono text-[10px] text-slate-600 group-hover:text-cyan-300">02</span><span>Face Photo</span></a>
                        <a href="#device-access" class="group flex shrink-0 items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm text-slate-400 transition hover:border-cyan-300 hover:bg-white/[0.04] hover:text-white"><span class="font-mono text-[10px] text-slate-600 group-hover:text-cyan-300">03</span><span>Device Access</span></a>
                        <a href="#midtrans" class="group flex shrink-0 items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm text-slate-400 transition hover:border-violet-300 hover:bg-white/[0.04] hover:text-white"><span class="font-mono text-[10px] text-slate-600 group-hover:text-violet-300">04</span><span>Midtrans</span></a>
                    </nav>
                    <div class="mt-auto hidden border-t border-white/10 pt-5 text-[11px] leading-5 text-slate-500 lg:block">
                        <p class="mb-1 uppercase tracking-wider text-slate-600">Base URL</p>
                        <code class="break-all text-cyan-300">{{ origin || 'http://localhost' }}</code>
                        <p class="mt-2">REST API <span class="px-1 text-slate-700">·</span> JSON</p>
                    </div>
                </div>
            </aside>
            <div class="min-w-0 flex-1 space-y-8 px-4 py-7 sm:px-6 lg:px-10 lg:py-9">
            <header class="border-b border-white/10 pb-7">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full border border-cyan-400/30 bg-cyan-400/10 px-3 py-1 text-xs font-semibold text-cyan-300">DEVELOPER REFERENCE</span>
                    <span class="text-xs text-slate-500">Sport Center · REST API</span>
                </div>
                <h1 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">API Documentation</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-400">Referensi endpoint aplikasi dan Midtrans. Setiap endpoint memiliki request editor serta response panel sendiri, jadi hasil pengujian tidak saling menimpa.</p>
                <div class="mt-5 flex flex-wrap gap-2 text-xs">
                    <span class="rounded-lg bg-white/5 px-3 py-2 text-slate-300">Base URL: <code class="text-cyan-300">{{ origin || 'http://localhost' }}</code></span>
                    <span class="rounded-lg bg-white/5 px-3 py-2 text-slate-300">Format: JSON</span>
                    <span class="rounded-lg bg-white/5 px-3 py-2 text-slate-300">API prefix: /api</span>
                </div>
            </header>

            <section id="members" class="scroll-mt-6 space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-cyan-300">01 · Members</p>
                    <h2 class="mt-1 text-xl font-semibold">Get member list</h2>
                    <p class="mt-1 text-sm text-slate-400">Mengambil daftar member beserta nama dan URL foto wajah untuk integrasi aplikasi face-registration.</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/[0.03] p-4 sm:p-6">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-emerald-400/10 px-2.5 py-1 font-mono text-xs font-bold text-emerald-300">GET</span><code class="text-sm text-slate-200">/api/members</code><span class="text-xs text-slate-500">Public · JSON response</span></div>
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        <div class="space-y-3">
                            <h3 class="text-sm font-semibold">Request</h3>
                            <p class="text-sm text-slate-400">Tidak membutuhkan query parameter maupun request body.</p>
                            <div class="rounded-xl bg-slate-950 p-3"><p class="mb-2 text-xs text-slate-500">cURL</p><pre class="overflow-x-auto whitespace-pre-wrap text-xs leading-5 text-emerald-200">{{ curl('GET', '/api/members') }}</pre><button class="mt-3 text-xs text-cyan-300 hover:text-white" @click="copyText('members-curl', curl('GET', '/api/members'))">{{ copied === 'members-curl' ? 'Tersalin ✓' : 'Salin cURL' }}</button></div>
                            <button :disabled="membersLoading" class="rounded-lg bg-cyan-300 px-4 py-2.5 text-sm font-bold text-slate-950 disabled:opacity-50" @click="sendMembers">{{ membersLoading ? 'Mengirim…' : '▶ Send request' }}</button>
                        </div>
                        <div class="min-w-0 rounded-xl border border-white/10 bg-slate-950/80">
                            <div class="flex items-center justify-between border-b border-white/10 p-3"><strong class="text-sm">Response · Members</strong><span v-if="membersResult.status" class="font-mono text-xs" :class="membersResult.status < 300 ? 'text-emerald-300' : 'text-rose-300'">HTTP {{ membersResult.status }}</span><span v-else class="text-xs text-slate-500">Belum dikirim</span></div>
                            <div class="p-3"><p class="mb-2 text-xs text-slate-500">Body · {{ membersResult.elapsed ?? '—' }} ms</p><pre class="min-h-36 overflow-auto whitespace-pre-wrap break-all text-xs leading-5 text-emerald-200">{{ membersResult.body || 'Belum ada response.' }}</pre><p v-if="membersResult.error" class="mt-2 text-xs text-rose-300">{{ membersResult.error }}</p><pre v-if="membersResult.headers" class="mt-3 text-xs text-slate-500">{{ membersResult.headers }}</pre></div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="face-photo" class="scroll-mt-6 space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-cyan-300">02 · Face registration</p>
                    <h2 class="mt-1 text-xl font-semibold">Upload / replace member face photo</h2>
                    <p class="mt-1 text-sm text-slate-400">Menyimpan foto wajah member. Foto lama akan diganti dan file sebelumnya dihapus jika upload berhasil.</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/[0.03] p-4 sm:p-6">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-sky-400/10 px-2.5 py-1 font-mono text-xs font-bold text-sky-300">POST</span><code class="text-sm text-slate-200">/api/members/{member}/face-photo</code><span class="text-xs text-slate-500">Multipart form-data · Throttle 10/min</span></div>
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        <div class="space-y-3">
                            <h3 class="text-sm font-semibold">Path parameter</h3>
                            <label class="block text-sm text-slate-300">member ID<input v-model="memberId" type="text" class="mt-1 w-full rounded-lg border border-white/10 bg-slate-950 px-3 py-2.5 font-mono text-sm outline-none focus:border-cyan-300" placeholder="1"></label>
                            <label class="block text-sm text-slate-300">photo · JPEG / JPG / PNG · Maks. 10 MB<input ref="faceFileInput" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="mt-2 block w-full rounded-lg border border-white/10 bg-slate-950 p-2 text-xs text-slate-300" @change="onFaceFile"></label>
                            <div class="rounded-lg bg-slate-950 p-3 text-xs leading-5 text-slate-400">Field form-data: <code class="text-cyan-200">photo</code> (file). Tidak perlu mengatur Content-Type manual, browser akan membuat multipart boundary.</div>
                            <button :disabled="faceLoading || !memberId.trim()" class="rounded-lg bg-cyan-300 px-4 py-2.5 text-sm font-bold text-slate-950 disabled:opacity-50" @click="sendFacePhoto">{{ faceLoading ? 'Mengupload…' : '▶ Upload face photo' }}</button>
                        </div>
                        <div class="min-w-0 rounded-xl border border-white/10 bg-slate-950/80">
                            <div class="flex items-center justify-between border-b border-white/10 p-3"><strong class="text-sm">Response · Face photo</strong><span v-if="faceResult.status" class="font-mono text-xs" :class="faceResult.status < 300 ? 'text-emerald-300' : 'text-rose-300'">HTTP {{ faceResult.status }}</span><span v-else class="text-xs text-slate-500">Belum dikirim</span></div>
                            <div class="p-3"><p class="mb-2 text-xs text-slate-500">Body · {{ faceResult.elapsed ?? '—' }} ms</p><pre class="min-h-36 overflow-auto whitespace-pre-wrap break-all text-xs leading-5 text-emerald-200">{{ faceResult.body || 'Belum ada response.' }}</pre><p v-if="faceResult.error" class="mt-2 text-xs text-rose-300">{{ faceResult.error }}</p><pre v-if="faceResult.headers" class="mt-3 text-xs text-slate-500">{{ faceResult.headers }}</pre></div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="device-access" class="scroll-mt-6 space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-cyan-300">03 · Gate integration</p>
                    <h2 class="mt-1 text-xl font-semibold">Device access validation</h2>
                    <p class="mt-1 text-sm text-slate-400">Satu endpoint untuk validasi member code, QR booking/tiket, dan callback face device.</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/[0.03] p-4 sm:p-6">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-sky-400/10 px-2.5 py-1 font-mono text-xs font-bold text-sky-300">POST</span><code class="text-sm text-slate-200">/api/device/access</code><span class="text-xs text-slate-500">JSON · No Laravel throttle</span></div>
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        <div class="space-y-3">
                            <h3 class="text-sm font-semibold">Request body</h3>
                            <div class="flex flex-wrap gap-2"><button v-for="item in (['member','qrcode','face'] as const)" :key="item" class="rounded-lg border px-3 py-2 text-xs font-semibold" :class="accessExample === item ? 'border-cyan-300/50 bg-cyan-300/10 text-cyan-200' : 'border-white/10 text-slate-400'" @click="setAccessExample(item)">{{ item === 'member' ? 'Member scan' : item === 'qrcode' ? 'QR booking' : 'Face callback' }}</button></div>
                            <textarea v-model="accessPayload" spellcheck="false" class="min-h-56 w-full rounded-xl border border-white/10 bg-slate-950 p-3 font-mono text-xs leading-5 text-cyan-100 outline-none focus:border-cyan-300"></textarea>
                            <p v-if="accessPayloadError" class="text-xs text-rose-300">{{ accessPayloadError }}</p>
                            <div class="rounded-lg bg-slate-950 p-3 text-xs leading-5 text-slate-400"><strong class="text-slate-300">Field penting</strong><br>Member: device_id, device_type=member, member_code.<br>QR: device_id, device_type=qrcode, scan_code.<br>Face: operator=VerifyPush, info.DeviceID, info.IdCard, info.VerifyStatus, info.Similarity1.</div>
                            <button :disabled="accessLoading || !!accessPayloadError" class="rounded-lg bg-cyan-300 px-4 py-2.5 text-sm font-bold text-slate-950 disabled:opacity-50" @click="sendAccess">{{ accessLoading ? 'Mengirim…' : '▶ Send request' }}</button>
                        </div>
                        <div class="min-w-0 rounded-xl border border-white/10 bg-slate-950/80">
                            <div class="flex items-center justify-between border-b border-white/10 p-3"><strong class="text-sm">Response · Device access</strong><span v-if="accessResult.status" class="font-mono text-xs" :class="accessResult.status < 300 ? 'text-emerald-300' : 'text-rose-300'">HTTP {{ accessResult.status }}</span><span v-else class="text-xs text-slate-500">Belum dikirim</span></div>
                            <div class="p-3"><p class="mb-2 text-xs text-slate-500">Body · {{ accessResult.elapsed ?? '—' }} ms</p><pre class="min-h-56 overflow-auto whitespace-pre-wrap break-all text-xs leading-5 text-emerald-200">{{ accessResult.body || 'Belum ada response.' }}</pre><p v-if="accessResult.error" class="mt-2 text-xs text-rose-300">{{ accessResult.error }}</p><pre v-if="accessResult.headers" class="mt-3 text-xs text-slate-500">{{ accessResult.headers }}</pre><p class="mt-3 text-xs leading-5 text-slate-500">HTTP 200 dengan allowed=false berarti request valid, tetapi akses ditolak oleh aturan aplikasi. HTTP 422 berarti validasi payload gagal.</p></div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="midtrans" class="scroll-mt-6 space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-violet-300">04 · Payment gateway</p>
                    <h2 class="mt-1 text-xl font-semibold">Midtrans API tools</h2>
                    <p class="mt-1 text-sm text-slate-400">Backend meneruskan request ke Midtrans. Server Key disimpan di konfigurasi server dan tidak dikirim ke browser.</p>
                </div>
                <div class="rounded-2xl border border-violet-300/20 bg-violet-300/[0.03] p-4 sm:p-6">
                    <div class="flex flex-wrap items-center gap-3"><span class="rounded-md bg-sky-400/10 px-2.5 py-1 font-mono text-xs font-bold text-sky-300">POST</span><code class="text-sm text-slate-200">/api-docs</code><span class="text-xs text-amber-200">Internal proxy · Requires Superadmin login</span></div>
                    <p class="mt-2 text-xs leading-5 text-slate-500">Endpoint internal playground ini bukan endpoint publik Midtrans. Request status, charge VA/QRIS, dan simulator callback dipilih melalui action.</p>
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        <div class="space-y-3">
                            <h3 class="text-sm font-semibold">Request configuration</h3>
                            <div class="grid grid-cols-2 gap-2">
                                <button v-for="item in (['status','va','qris','notify_status'] as const)" :key="item" class="rounded-lg border p-3 text-left text-xs font-semibold" :class="midtransAction === item ? 'border-violet-300/50 bg-violet-300/10 text-violet-200' : 'border-white/10 text-slate-400'" @click="selectMidtransAction(item)">{{ item === 'status' ? 'GET · Transaction status' : item === 'va' ? 'POST · Virtual Account' : item === 'qris' ? 'POST · QRIS charge' : 'SIMULATOR · Callback' }}</button>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="text-xs text-slate-400">Environment<select v-model="midtransEnvironment" class="mt-1 w-full rounded-lg border border-white/10 bg-slate-950 px-3 py-2.5 text-sm text-white"><option value="2">Sandbox</option><option value="1">Production</option></select></label>
                                <label class="text-xs text-slate-400">Order ID<input v-model="midtransOrderId" class="mt-1 w-full rounded-lg border border-white/10 bg-slate-950 px-3 py-2.5 font-mono text-xs text-white"></label>
                            </div>
                            <label v-if="midtransAction === 'notify_status'" class="block text-xs text-slate-400">Simulated transaction_status<select v-model="midtransStatus" class="mt-1 w-full rounded-lg border border-white/10 bg-slate-950 px-3 py-2.5 text-sm text-white"><option v-for="s in ['settlement','capture','pending','expire','cancel','deny']" :key="s" :value="s">{{ s }}</option></select></label>
                            <div v-else-if="midtransAction !== 'status'">
                                <label class="mb-2 block text-xs text-slate-400">Request body · JSON</label>
                                <textarea v-model="midtransPayload" spellcheck="false" class="min-h-48 w-full rounded-xl border border-white/10 bg-slate-950 p-3 font-mono text-xs leading-5 text-violet-100 outline-none focus:border-violet-300"></textarea>
                                <p v-if="midtransPayloadError" class="mt-1 text-xs text-rose-300">{{ midtransPayloadError }}</p>
                                <p class="mt-1 text-xs text-slate-500">Order ID pada transaction_details disamakan otomatis dengan field Order ID.</p>
                            </div>
                            <div class="rounded-lg bg-slate-950 p-3 text-xs leading-5 text-slate-400">Upstream: {{ midtransEnvironment === '1' ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com' }} · {{ midtransAction === 'status' ? '/v2/{order_id}/status' : midtransAction === 'notify_status' ? 'Simulasi callback aplikasi' : '/v2/charge' }}</div>
                            <button :disabled="midtransLoading || !midtransOrderId.trim() || !!midtransPayloadError" class="rounded-lg bg-violet-300 px-4 py-2.5 text-sm font-bold text-slate-950 disabled:opacity-50" @click="sendMidtrans">{{ midtransLoading ? 'Memproses…' : '▶ Send Midtrans request' }}</button>
                            <p class="text-xs leading-5 text-amber-200/80">Gunakan Sandbox. Production dapat membuat transaksi sungguhan. Settlement/capture pada simulator dapat melunasi transaksi Walk-in dan mengaktifkan sesi.</p>
                        </div>
                        <div class="min-w-0 rounded-xl border border-white/10 bg-slate-950/80">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 p-3"><strong class="text-sm">Response · Midtrans</strong><span v-if="midtransResult.status" class="font-mono text-xs" :class="midtransResult.status < 300 ? 'text-emerald-300' : 'text-rose-300'">HTTP {{ midtransResult.status }}</span><span v-else class="text-xs text-slate-500">Belum dikirim</span></div>
                            <div class="p-3"><p class="mb-2 text-xs text-slate-500">Body · {{ midtransResult.elapsed ?? '—' }} ms</p><pre class="min-h-64 overflow-auto whitespace-pre-wrap break-all text-xs leading-5 text-emerald-200">{{ midtransResult.body || 'Belum ada response.' }}</pre><p v-if="midtransResult.error" class="mt-2 text-xs text-rose-300">{{ midtransResult.error }}</p><pre v-if="midtransResult.headers" class="mt-3 text-xs text-slate-500">{{ midtransResult.headers }}</pre></div>
                        </div>
                    </div>
                </div>
            </section>

            <footer class="border-t border-white/10 pt-5 text-xs leading-5 text-slate-500">Sport Center API Reference · Endpoint yang ditampilkan mengikuti route API yang saat ini terdaftar. Jaga data member, foto, dan kredensial pembayaran saat melakukan pengujian.</footer>
            </div>
        </div>
    </main>
</template>
