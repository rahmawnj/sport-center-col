<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';

type ExampleKey = 'member' | 'qrcode' | 'face';

const examples: Record<ExampleKey, { label: string; description: string; payload: Record<string, unknown> }> = {
    member: {
        label: 'Scan member code',
        description: 'Memeriksa membership aktif milik member pada fasilitas perangkat.',
        payload: { device_id: 'DEVICE_CODE', device_type: 'member', member_code: 'MEMBER_CODE' },
    },
    qrcode: {
        label: 'Scan QR / booking',
        description: 'Memeriksa kode QR transaksi atau booking. Format booking publik: BK-000001.',
        payload: { device_id: 'DEVICE_CODE', device_type: 'qrcode', scan_code: 'BK-000001' },
    },
    face: {
        label: 'Face device callback',
        description: 'Simulasi callback VerifyPush dari perangkat face recognition.',
        payload: {
            operator: 'VerifyPush',
            info: { DeviceID: 'DEVICE_CODE', IdCard: 'MEMBER_CODE', VerifyStatus: '1', Similarity1: '95.5' },
        },
    },
};

const selected = ref<ExampleKey>('member');
const payload = ref(JSON.stringify(examples.member.payload, null, 2));
const loading = ref(false);
const httpStatus = ref<number | null>(null);
const responseBody = ref('');
const responseHeaders = ref('');
const elapsed = ref<number | null>(null);
const errorMessage = ref('');
const copied = ref(false);
const appOrigin = ref('');

onMounted(() => {
    appOrigin.value = window.location.origin;
});

const decision = computed(() => {
    try {
        const result = JSON.parse(responseBody.value);
        return result.allowed === true ? 'ALLOWED' : result.allowed === false ? 'DENIED' : '—';
    } catch {
        return '—';
    }
});

const parsedPayload = computed(() => {
    try {
        return { valid: true, value: JSON.parse(payload.value) as Record<string, unknown>, message: '' };
    } catch (error) {
        return { valid: false, value: null, message: error instanceof Error ? error.message : 'JSON tidak valid.' };
    }
});

const curlCommand = computed(() => [
    "curl -X POST '" + appOrigin.value + "/api/device/access' \\",
    "  -H 'Accept: application/json' \\",
    "  -H 'Content-Type: application/json' \\",
    "  -d '" + payload.value.replace(/'/g, "'\\''") + "'",
].join('\n'));

function chooseExample(key: ExampleKey) {
    selected.value = key;
    payload.value = JSON.stringify(examples[key].payload, null, 2);
    responseBody.value = '';
    responseHeaders.value = '';
    httpStatus.value = null;
    elapsed.value = null;
    errorMessage.value = '';
}

async function sendRequest() {
    errorMessage.value = '';
    responseBody.value = '';
    responseHeaders.value = '';
    httpStatus.value = null;
    elapsed.value = null;

    if (!parsedPayload.value.valid) {
        errorMessage.value = 'JSON tidak valid: ' + parsedPayload.value.message;
        return;
    }

    loading.value = true;
    const startedAt = performance.now();

    try {
        const response = await fetch('/api/device/access', {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify(parsedPayload.value.value),
        });

        elapsed.value = Math.round(performance.now() - startedAt);
        httpStatus.value = response.status;
        responseHeaders.value = [
            'content-type: ' + (response.headers.get('content-type') ?? 'unknown'),
            'retry-after: ' + (response.headers.get('retry-after') ?? '—'),
        ].join('\n');

        const raw = await response.text();
        try {
            responseBody.value = JSON.stringify(JSON.parse(raw), null, 2);
        } catch {
            responseBody.value = raw || '(response kosong)';
        }
    } catch (error) {
        elapsed.value = Math.round(performance.now() - startedAt);
        errorMessage.value = error instanceof Error ? error.message : 'Request gagal dikirim.';
    } finally {
        loading.value = false;
    }
}

async function copyCurl() {
    try {
        await navigator.clipboard.writeText(curlCommand.value);
        copied.value = true;
        window.setTimeout(() => (copied.value = false), 1800);
    } catch {
        copied.value = false;
        errorMessage.value = 'Browser tidak mengizinkan clipboard. Salin perintah cURL secara manual.';
    }
}

type MidtransAction = 'status' | 'va' | 'qris' | 'notify_status';
const midtransTransactionStatus = ref<'pending' | 'settlement' | 'capture' | 'expire' | 'cancel' | 'deny'>('settlement');
const midtransAction = ref<MidtransAction>('va');
const midtransKey = ref<'1' | '2'>('2');
function createMidtransPlaygroundOrderId(action: 'va' | 'qris') {
    const suffix = Date.now().toString(36).toUpperCase();
    return `ORDER-${action.toUpperCase()}-TEST-${suffix}`;
}

const midtransOrderId = ref(createMidtransPlaygroundOrderId('va'));
const midtransPayloads: Record<'va' | 'qris', Record<string, unknown>> = {
    va: {
        payment_type: 'bank_transfer',
        transaction_details: { order_id: '', gross_amount: 10000 },
        bank_transfer: { bank: 'bca' },
    },
    qris: {
        payment_type: 'qris',
        transaction_details: { order_id: '', gross_amount: 10000 },
        qris: { acquirer: 'gopay' },
    },
};
const midtransPayload = ref(JSON.stringify(midtransPayloads.va, null, 2));
const midtransLoading = ref(false);
const midtransResult = ref<Record<string, unknown> | null>(null);
const midtransError = ref('');
const midtransHttpStatus = computed(() => midtransResult.value?.http_status as number | undefined);
const midtransRequestUrl = computed(() => midtransAction.value === 'status'
    ? '/v2/' + encodeURIComponent(midtransOrderId.value || '{order_id}') + '/status'
    : midtransAction.value === 'notify_status' ? '/payments/midtrans/notification (simulasi response Midtrans)' : '/v2/charge');

const midtransParsedBody = computed<Record<string, unknown> | null>(() => {
    const raw = midtransResult.value?.raw_body;
    if (typeof raw !== 'string') return null;
    try {
        return JSON.parse(raw) as Record<string, unknown>;
    } catch {
        return null;
    }
});
const midtransQrisUrl = computed(() => {
    const actions = midtransParsedBody.value?.actions;
    if (!Array.isArray(actions)) return '';
    const action = actions.find((item) => {
        return item && typeof item === 'object' && (item as Record<string, unknown>).name === 'generate-qr-code';
    }) as Record<string, unknown> | undefined;
    return typeof action?.url === 'string' ? action.url : '';
});

function checkMidtransPaymentStatus() {
    setMidtransAction('status');
    void sendMidtransRequest();
}

async function copyMidtransQrisUrl() {
    if (!midtransQrisUrl.value) return;
    try {
        await navigator.clipboard.writeText(midtransQrisUrl.value);
    } catch {
        midtransError.value = 'Browser tidak mengizinkan clipboard. Salin URL QRIS secara manual.';
    }
}

function setMidtransAction(action: MidtransAction) {
    midtransAction.value = action;
    if (action === 'va' || action === 'qris') {
        midtransOrderId.value = createMidtransPlaygroundOrderId(action);
        const payload = structuredClone(midtransPayloads[action]);
        (payload.transaction_details as Record<string, unknown>).order_id = midtransOrderId.value;
        midtransPayload.value = JSON.stringify(payload, null, 2);
    }
    midtransResult.value = null;
    midtransError.value = '';
}

async function sendMidtransRequest() {
    midtransError.value = '';
    midtransResult.value = null;
    let parsed: Record<string, unknown> | undefined;

    if (midtransAction.value === 'va' || midtransAction.value === 'qris') {
        // Sample IDs must be unique: Midtrans rejects a previously used order_id with HTTP 406.
        if (/^ORDER-(VA|QRIS)-TEST-/i.test(midtransOrderId.value)) {
            midtransOrderId.value = createMidtransPlaygroundOrderId(midtransAction.value);
        }
        try {
            parsed = JSON.parse(midtransPayload.value);
        } catch (error) {
            midtransError.value = 'JSON payload tidak valid: ' + (error instanceof Error ? error.message : 'periksa format JSON');
            return;
        }
        const details = parsed.transaction_details as Record<string, unknown> | undefined;
        if (details) details.order_id = midtransOrderId.value;
        else parsed.transaction_details = { order_id: midtransOrderId.value };
    }

    midtransLoading.value = true;
    try {
        const xsrf = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');
        const response = await fetch('/api-docs/midtrans', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}),
            },
            body: JSON.stringify({
                server_key: midtransKey.value,
                action: midtransAction.value,
                order_id: midtransOrderId.value,
                ...(midtransAction.value === 'notify_status' ? { transaction_status: midtransTransactionStatus.value } : {}),
                ...(parsed ? { payload: parsed } : {}),
            }),
        });
        const body = await response.json();
        midtransResult.value = body;
        if (!response.ok) {
            midtransError.value = response.status === 406
                ? 'Midtrans menolak Order ID karena sudah pernah digunakan. Gunakan Order ID baru. Untuk contoh bawaan playground, ID baru dibuat otomatis setiap kali mengirim request.'
                : body.message || body.status_message || 'Request gagal.';
        }
    } catch (error) {
        midtransError.value = error instanceof Error ? error.message : 'Gagal mengirim request ke backend.';
    } finally {
        midtransLoading.value = false;
    }
}

</script>

<template>
    <Head title="API Docs & Playground" />
    <main class="min-h-screen bg-slate-950 text-slate-100">
        <div class="mx-auto max-w-7xl space-y-7 px-4 py-8 sm:px-6 lg:px-8">
            <header class="flex flex-col justify-between gap-4 border-b border-white/10 pb-6 sm:flex-row sm:items-end">
                <div>
                    <a href="/dashboard" class="mb-4 inline-flex text-sm text-slate-400 transition hover:text-white">← Kembali ke dashboard</a>
                    <div class="mb-2 flex items-center gap-2">
                        <span class="rounded-full border border-cyan-400/30 bg-cyan-400/10 px-2.5 py-1 text-xs font-semibold tracking-wide text-cyan-300">DEVELOPER TOOLS</span>
                        <span class="text-xs text-slate-500">Sport Center API</span>
                    </div>
                    <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">API Docs <span class="text-cyan-400">& Playground</span></h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-400">Dokumentasi dan tempat mencoba endpoint gate secara langsung. Kirim payload, lihat HTTP status, waktu respons, dan JSON response dari server.</p>
                </div>
                <div class="rounded-xl border border-white/10 bg-white/[0.04] px-4 py-3">
                    <p class="text-xs text-slate-500">Endpoint utama</p>
                    <p class="mt-1 font-mono text-sm text-cyan-300">POST /api/device/access</p>
                </div>
            </header>

            <section class="grid gap-4 md:grid-cols-3">
                <article class="rounded-2xl border border-white/10 bg-white/[0.04] p-5">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Method</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-300">POST</p>
                    <p class="mt-1 text-sm text-slate-400">JSON request body</p>
                </article>
                <article class="rounded-2xl border border-white/10 bg-white/[0.04] p-5">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Rate limit</p>
                    <p class="mt-2 text-2xl font-bold text-emerald-300">Unlimited</p>
                    <p class="mt-1 text-sm text-slate-400">Throttle Laravel dinonaktifkan untuk endpoint ini</p>
                </article>
                <article class="rounded-2xl border border-white/10 bg-white/[0.04] p-5">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Response format</p>
                    <p class="mt-2 text-2xl font-bold">JSON</p>
                    <p class="mt-1 text-sm text-slate-400">status, allowed, message, data</p>
                </article>
            </section>

            <section class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.1fr)_minmax(380px,0.9fr)]">
                <div class="space-y-5">
                    <div class="rounded-2xl border border-white/10 bg-white/[0.04] p-5 sm:p-6">
                        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-semibold">Request playground</h2>
                                <p class="mt-1 text-sm text-slate-400">Pilih skenario, sesuaikan JSON, lalu kirim.</p>
                            </div>
                            <span class="rounded-lg bg-emerald-400/10 px-3 py-1.5 text-xs font-semibold text-emerald-300">LIVE REQUEST</span>
                        </div>

                        <div class="mb-5 grid gap-2 sm:grid-cols-3">
                            <button v-for="(item, key) in examples" :key="key" type="button" class="rounded-xl border p-3 text-left transition" :class="selected === key ? 'border-cyan-400/60 bg-cyan-400/10 text-cyan-200' : 'border-white/10 bg-slate-900/70 text-slate-300 hover:border-white/25'" @click="chooseExample(key as ExampleKey)">
                                <span class="block text-sm font-semibold">{{ item.label }}</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ key === 'member' ? 'Member code' : key === 'qrcode' ? 'QR booking/tiket' : 'Face callback' }}</span>
                            </button>
                        </div>

                        <p class="mb-3 text-sm leading-6 text-slate-400">{{ examples[selected].description }}</p>
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <label for="request-json" class="text-sm font-semibold">Request body</label>
                            <span class="text-xs" :class="parsedPayload.valid ? 'text-emerald-300' : 'text-rose-300'">{{ parsedPayload.valid ? 'JSON valid' : 'JSON tidak valid' }}</span>
                        </div>
                        <textarea id="request-json" v-model="payload" spellcheck="false" class="min-h-64 w-full resize-y rounded-xl border border-white/10 bg-slate-950 p-4 font-mono text-sm leading-6 text-cyan-100 outline-none transition focus:border-cyan-400/60 focus:ring-2 focus:ring-cyan-400/10"></textarea>
                        <p v-if="!parsedPayload.valid" class="mt-2 text-xs text-rose-300">{{ parsedPayload.message }}</p>

                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <button type="button" :disabled="loading || !parsedPayload.valid" class="inline-flex items-center justify-center rounded-xl bg-cyan-400 px-5 py-3 text-sm font-bold text-slate-950 transition hover:bg-cyan-300 disabled:cursor-not-allowed disabled:opacity-50" @click="sendRequest">
                                <span v-if="loading">Mengirim request…</span>
                                <span v-else>▶ Kirim request</span>
                            </button>
                            <button type="button" class="rounded-xl border border-white/15 px-4 py-3 text-sm font-semibold text-slate-300 transition hover:bg-white/5" @click="chooseExample(selected)">Reset contoh</button>
                        </div>
                        <p class="mt-3 text-xs leading-5 text-amber-200/80">Request dikirim ke server aplikasi yang sedang dibuka. Gunakan data uji; jangan gunakan QR/member code pelanggan sungguhan tanpa izin.</p>
                    </div>

                    <div class="rounded-2xl border border-white/10 bg-white/[0.04] p-5 sm:p-6">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <h2 class="text-lg font-semibold">cURL</h2>
                            <button type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-300 hover:bg-white/5" @click="copyCurl">{{ copied ? 'Tersalin ✓' : 'Salin cURL' }}</button>
                        </div>
                        <pre class="overflow-x-auto rounded-xl bg-slate-950 p-4 text-xs leading-6 text-emerald-200"><code>{{ curlCommand }}</code></pre>
                    </div>
                </div>

                <div class="space-y-5">
                    <div class="overflow-hidden rounded-2xl border border-white/10 bg-white/[0.04]">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-5 py-4">
                            <div>
                                <h2 class="font-semibold">Response</h2>
                                <p class="mt-1 text-xs text-slate-500">Hasil aktual dari endpoint</p>
                            </div>
                            <span v-if="httpStatus !== null" class="rounded-lg px-3 py-1.5 font-mono text-xs font-bold" :class="httpStatus >= 200 && httpStatus < 300 ? 'bg-emerald-400/10 text-emerald-300' : 'bg-rose-400/10 text-rose-300'">HTTP {{ httpStatus }}</span>
                            <span v-else class="rounded-lg bg-slate-800 px-3 py-1.5 text-xs text-slate-400">Belum dikirim</span>
                        </div>
                        <div class="grid grid-cols-2 gap-3 border-b border-white/10 p-5">
                            <div class="rounded-xl bg-slate-950/80 p-3">
                                <p class="text-xs text-slate-500">Response time</p>
                                <p class="mt-1 text-xl font-bold">{{ elapsed === null ? '—' : elapsed + ' ms' }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-950/80 p-3">
                                <p class="text-xs text-slate-500">Decision</p>
                                <p class="mt-1 text-xl font-bold" :class="decision === 'ALLOWED' ? 'text-emerald-300' : decision === 'DENIED' ? 'text-rose-300' : 'text-slate-300'">
                                    {{ decision }}
                                </p>
                            </div>
                        </div>
                        <div class="p-5">
                            <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Response body</p>
                            <pre class="min-h-64 overflow-auto rounded-xl bg-slate-950 p-4 text-xs leading-6 text-slate-200"><code>{{ responseBody || 'Belum ada response. Kirim request untuk melihat hasilnya.' }}</code></pre>
                            <div v-if="errorMessage" class="mt-3 rounded-xl border border-rose-400/20 bg-rose-400/10 p-3 text-sm text-rose-200">{{ errorMessage }}</div>
                            <div v-if="responseHeaders" class="mt-4">
                                <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Headers penting</p>
                                <pre class="rounded-xl bg-slate-950 p-3 text-xs leading-5 text-slate-400">{{ responseHeaders }}</pre>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-cyan-400/20 bg-cyan-400/[0.06] p-5">
                        <h3 class="font-semibold text-cyan-200">Cara membaca response</h3>
                        <ul class="mt-3 space-y-2 text-sm leading-6 text-slate-300">
                            <li><span class="font-mono text-cyan-200">HTTP 200</span> + <span class="font-mono">allowed: true</span> berarti akses diberikan.</li>
                            <li><span class="font-mono text-cyan-200">HTTP 200</span> + <span class="font-mono">allowed: false</span> berarti request diproses tetapi akses ditolak oleh aturan gate.</li>
                            <li><span class="font-mono text-amber-200">HTTP 422</span> berarti payload tidak lolos validasi.</li>
                            <li><span class="font-mono text-amber-200">HTTP 429</span> tidak lagi berasal dari throttle Laravel endpoint ini; periksa proxy/server jika masih muncul.</li>
                            <li>Network error berarti browser tidak berhasil menjangkau endpoint.</li>
                        </ul>
                    </div>
                </div>
            </section>


            <section class="rounded-2xl border border-violet-400/20 bg-violet-400/[0.04] p-5 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div class="mb-2 inline-flex rounded-full border border-violet-300/20 bg-violet-300/10 px-2.5 py-1 text-xs font-semibold text-violet-200">MIDTRANS PLAYGROUND</div>
                        <h2 class="text-xl font-semibold">Midtrans API tester</h2>
                        <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-400">Kirim request dari backend ke Midtrans dan lihat HTTP status serta response body mentah. Server Key tidak pernah dikirim ke browser.</p>
                    </div>
                    <span class="rounded-lg bg-slate-900 px-3 py-2 text-xs text-slate-300">Backend proxy · Basic Auth</span>
                </div>
                <div class="mt-5 grid gap-4 lg:grid-cols-2">
                    <div class="space-y-4">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <button type="button" class="rounded-xl border p-4 text-left transition" :class="midtransAction === 'status' ? 'border-violet-300/60 bg-violet-300/10' : 'border-white/10 bg-slate-950/70 hover:border-violet-300/40'" @click="setMidtransAction('status')">
                                <span class="text-xs font-bold text-violet-200">GET</span>
                                <span class="mt-1 block text-sm font-semibold text-white">Cek status transaksi</span>
                                <span class="mt-1 block text-xs leading-5 text-slate-400">Ambil status transaksi berdasarkan Order ID.</span>
                            </button>
                            <button type="button" class="rounded-xl border p-4 text-left transition" :class="midtransAction === 'va' ? 'border-violet-300/60 bg-violet-300/10' : 'border-white/10 bg-slate-950/70 hover:border-violet-300/40'" @click="setMidtransAction('va')">
                                <span class="text-xs font-bold text-violet-200">POST</span>
                                <span class="mt-1 block text-sm font-semibold text-white">Buat Virtual Account</span>
                                <span class="mt-1 block text-xs leading-5 text-slate-400">Kirim Charge API dengan metode bank transfer.</span>
                            </button>
                            <button type="button" class="rounded-xl border p-4 text-left transition" :class="midtransAction === 'qris' ? 'border-violet-300/60 bg-violet-300/10' : 'border-white/10 bg-slate-950/70 hover:border-violet-300/40'" @click="setMidtransAction('qris')">
                                <span class="text-xs font-bold text-violet-200">POST</span>
                                <span class="mt-1 block text-sm font-semibold text-white">Buat pembayaran QRIS</span>
                                <span class="mt-1 block text-xs leading-5 text-slate-400">Kirim Charge API untuk menghasilkan QRIS.</span>
                            </button>
                            <button type="button" class="rounded-xl border p-4 text-left transition" :class="midtransAction === 'notify_status' ? 'border-emerald-300/60 bg-emerald-300/[0.08]' : 'border-white/10 bg-slate-950/70 hover:border-emerald-300/40'" @click="setMidtransAction('notify_status')">
                                <span class="text-xs font-bold text-emerald-200">SIMULATOR</span>
                                <span class="mt-1 block text-sm font-semibold text-white">Simulasi callback pembayaran</span>
                                <span class="mt-1 block text-xs leading-5 text-slate-400">Uji settlement, capture, pending, expire, cancel, atau deny.</span>
                            </button>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block text-sm">
                                <span class="mb-2 block font-medium text-slate-300">Server Key</span>
                                <select v-model="midtransKey" class="w-full rounded-xl border border-white/10 bg-slate-950 px-3 py-3 text-sm text-white outline-none focus:border-violet-300">
                                    <option value="1">Production · Server Key P</option>
                                    <option value="2">Sandbox · Server Key SB</option>
                                </select>
                                <span class="mt-1 block text-xs text-slate-500">Pilih kredensial sekaligus environment request.</span>
                            </label>
                            <label class="block text-sm">
                                <span class="mb-2 block font-medium text-slate-300">Order ID</span>
                                <input v-model="midtransOrderId" type="text" maxlength="100" class="w-full rounded-xl border border-white/10 bg-slate-950 px-3 py-3 font-mono text-sm text-white outline-none focus:border-violet-300" placeholder="ORDER-TEST-001">
                            </label>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-slate-950/70 p-4">
                            <p class="text-sm font-semibold text-slate-200">Request URL</p>
                            <code class="mt-2 block break-all text-xs text-violet-200">{{ midtransAction === 'status' ? 'GET' : 'POST' }} {{ midtransRequestUrl }}</code>
                            <p class="mt-2 text-xs leading-5 text-slate-500">{{ midtransAction === 'status' ? 'Mengambil status transaksi berdasarkan Order ID.' : midtransAction === 'notify_status' ? 'Server membuat response/notifikasi Midtrans dengan status pilihan, menandatanganinya memakai Sandbox Server Key, lalu mengirimkannya ke callback aplikasi.' : 'VA dan QRIS sama-sama menggunakan endpoint Charge API, tetapi payload payment_type berbeda.' }}</p>
                        </div>
                        <div v-if="midtransAction === 'notify_status'" class="space-y-3 rounded-xl border border-emerald-300/20 bg-emerald-300/[0.06] p-4 text-xs leading-5 text-slate-300">
                            <div>
                                <p class="font-semibold text-emerald-200">Simulasikan response/notifikasi Midtrans</p>
                                <p class="mt-2">Pilih hasil transaksi yang ingin dikirim ke aplikasi. Gunakan ini saat callback asli tidak sampai ke localhost.</p>
                            </div>
                            <label class="block text-sm">
                                <span class="mb-2 block font-medium text-slate-200">Transaction Status dari Midtrans</span>
                                <select v-model="midtransTransactionStatus" class="w-full rounded-xl border border-white/10 bg-slate-950 px-3 py-3 text-sm text-white outline-none focus:border-emerald-300">
                                    <option value="settlement">settlement · Pembayaran berhasil</option>
                                    <option value="capture">capture · Pembayaran berhasil</option>
                                    <option value="pending">pending · Menunggu pembayaran</option>
                                    <option value="expire">expire · Kedaluwarsa</option>
                                    <option value="cancel">cancel · Dibatalkan</option>
                                    <option value="deny">deny · Ditolak</option>
                                </select>
                            </label>
                            <p class="text-amber-200">Settlement/capture akan melunasi transaksi dan mengaktifkan sesi Walk-in. Status lainnya tidak mengaktifkan sesi.</p>
                        </div>
                        <div v-else-if="midtransAction !== 'status'">
                            <label for="midtrans-payload" class="mb-2 block text-sm font-semibold text-slate-300">{{ midtransAction === 'va' ? 'Virtual Account request body (JSON)' : 'QRIS request body (JSON)' }}</label>
                            <textarea id="midtrans-payload" v-model="midtransPayload" spellcheck="false" class="min-h-64 w-full rounded-xl border border-white/10 bg-slate-950 p-4 font-mono text-xs leading-6 text-violet-100 outline-none focus:border-violet-300"></textarea>
                            <p class="mt-2 text-xs leading-5 text-slate-500">Order ID pada transaction_details akan disamakan otomatis dengan field Order ID di atas.</p>
                        </div>
                        <div class="rounded-xl border border-violet-300/20 bg-violet-300/[0.05] p-4 text-xs leading-5 text-slate-300">
                            <p class="font-semibold text-violet-200">Endpoint Midtrans</p>
                            <a class="mt-1 block break-all text-violet-200 underline underline-offset-2" href="https://api.sandbox.midtrans.com/v2/charge" target="_blank" rel="noreferrer">https://api.sandbox.midtrans.com/v2/charge</a>
                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                                <a href="https://docs.midtrans.com/docs/coreapi-core-api-bank-transfer-integration" target="_blank" rel="noreferrer" class="underline underline-offset-2 hover:text-white">Dokumentasi VA</a>
                                <a href="https://docs.midtrans.com/reference/qris" target="_blank" rel="noreferrer" class="underline underline-offset-2 hover:text-white">Dokumentasi QRIS</a>
                                <a v-if="midtransAction === 'qris'" href="https://simulator.sandbox.midtrans.com/openapi/qris/index" target="_blank" rel="noreferrer" class="underline underline-offset-2 hover:text-white">QRIS Sandbox Simulator</a>
                            </div>
                            <p class="mt-2 text-slate-500">Production menggunakan https://api.midtrans.com/v2/charge. URL yang benar-benar dipakai akan tampil pada hasil response.</p>
                        </div>
                        <button type="button" :disabled="midtransLoading || !midtransOrderId.trim()" class="w-full rounded-xl bg-violet-300 px-5 py-3 text-sm font-bold text-slate-950 transition hover:bg-violet-200 disabled:cursor-not-allowed disabled:opacity-50" @click="sendMidtransRequest">
                            {{ midtransLoading ? 'Memproses request…' : midtransAction === 'notify_status' ? 'Kirim response status Midtrans' : 'Kirim request ke Midtrans' }}
                        </button>
                        <p class="text-xs leading-5 text-amber-200/80">{{ midtransAction === 'notify_status' ? 'Mode simulasi Sandbox: tidak mengubah status transaksi di server Midtrans. Aplikasi menerima notifikasi bertanda tangan seperti dari Midtrans dan memproses status yang dipilih.' : 'Gunakan Sandbox untuk pengujian. VA/QRIS membuat transaksi pembayaran di environment yang dipilih. Jangan gunakan order pelanggan tanpa izin.' }}</p>
                    </div>
                    <div class="min-w-0 rounded-xl border border-white/10 bg-slate-950/80">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-4 py-3">
                            <div><p class="text-sm font-semibold">Raw Midtrans response</p><p class="mt-1 text-xs text-slate-500">Body asli dari upstream Midtrans</p></div>
                            <span v-if="midtransHttpStatus" class="rounded-lg px-3 py-1.5 font-mono text-xs font-bold" :class="midtransHttpStatus >= 200 && midtransHttpStatus < 300 ? 'bg-emerald-400/10 text-emerald-300' : 'bg-rose-400/10 text-rose-300'">HTTP {{ midtransHttpStatus }}</span>
                            <span v-else class="rounded-lg bg-white/5 px-3 py-1.5 text-xs text-slate-500">Belum ada response</span>
                        </div>
                        <div class="space-y-3 p-4">
                            <div v-if="midtransResult" class="grid grid-cols-2 gap-2 text-xs">
                                <div class="rounded-lg bg-white/5 p-3"><span class="block text-slate-500">Environment</span><strong class="mt-1 block text-slate-200">{{ midtransResult.environment || '—' }}</strong></div>
                                <div class="rounded-lg bg-white/5 p-3"><span class="block text-slate-500">Elapsed</span><strong class="mt-1 block text-slate-200">{{ midtransResult.elapsed_ms ?? '—' }} ms</strong></div>
                            </div>
                            <div v-if="midtransError" class="rounded-lg border border-rose-400/20 bg-rose-400/10 p-3 text-sm leading-5 text-rose-200">{{ midtransError }}</div>
                            <pre class="min-h-72 overflow-auto whitespace-pre-wrap break-all rounded-lg bg-black/40 p-4 text-xs leading-6 text-emerald-200"><code>{{ midtransResult?.raw_body || (midtransResult ? JSON.stringify(midtransResult, null, 2) : 'Belum ada response. Jalankan request untuk melihat hasil mentah.') }}</code></pre>
                            <div v-if="midtransResult?.response_headers" class="rounded-lg bg-white/5 p-3"><p class="mb-2 text-xs font-semibold text-slate-400">Upstream headers</p><pre class="whitespace-pre-wrap text-xs leading-5 text-slate-400">{{ JSON.stringify(midtransResult.response_headers, null, 2) }}</pre></div>
                            <div v-if="midtransQrisUrl" class="space-y-3 rounded-xl border border-violet-300/20 bg-violet-300/[0.06] p-4">
                                <div>
                                    <p class="text-sm font-semibold text-violet-200">QRIS berhasil dibuat</p>
                                    <p class="mt-1 text-xs leading-5 text-slate-400">Salin URL gambar QRIS ini ke QRIS Sandbox Simulator untuk menyelesaikan pembayaran.</p>
                                </div>
                                <img :src="midtransQrisUrl" alt="QRIS Midtrans Sandbox" class="mx-auto max-h-64 max-w-full rounded-lg bg-white p-2">
                                <a :href="midtransQrisUrl" target="_blank" rel="noreferrer" class="block break-all text-xs text-cyan-200 underline">{{ midtransQrisUrl }}</a>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" class="rounded-lg bg-violet-300 px-3 py-2 text-xs font-bold text-slate-950" @click="copyMidtransQrisUrl">Salin URL QRIS</button>
                                    <a href="https://simulator.sandbox.midtrans.com/openapi/qris/index" target="_blank" rel="noreferrer" class="rounded-lg border border-violet-200/30 px-3 py-2 text-xs font-semibold text-violet-100">Buka QRIS Sandbox Simulator ↗</a>
                                </div>
                                <button type="button" :disabled="midtransLoading" class="w-full rounded-lg border border-emerald-300/30 px-3 py-2.5 text-xs font-bold text-emerald-200 disabled:opacity-50" @click="checkMidtransPaymentStatus">Cek status pembayaran via GET Status API</button>
                            </div>
                            <div v-if="midtransResult?.url" class="break-all text-xs text-slate-500">{{ midtransResult.method }} {{ midtransResult.url }}</div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="rounded-2xl border border-white/10 bg-white/[0.04] p-5 sm:p-6">
                <h2 class="text-lg font-semibold">Dokumentasi endpoint</h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full min-w-[620px] text-left text-sm">
                        <thead class="text-xs uppercase tracking-wider text-slate-500">
                            <tr class="border-b border-white/10"><th class="pb-3 pr-4">Field</th><th class="pb-3 pr-4">Tipe</th><th class="pb-3">Keterangan</th></tr>
                        </thead>
                        <tbody class="divide-y divide-white/5 text-slate-300">
                            <tr><td class="py-3 pr-4 font-mono text-cyan-200">device_id</td><td class="py-3 pr-4">string</td><td class="py-3">Kode perangkat dari data Devices (device_code). ID numerik juga diterima.</td></tr>
                            <tr><td class="py-3 pr-4 font-mono text-cyan-200">device_type</td><td class="py-3 pr-4">member | qrcode</td><td class="py-3">Jenis identifikasi untuk request API biasa.</td></tr>
                            <tr><td class="py-3 pr-4 font-mono text-cyan-200">member_code</td><td class="py-3 pr-4">string</td><td class="py-3">Wajib jika device_type = member.</td></tr>
                            <tr><td class="py-3 pr-4 font-mono text-cyan-200">scan_code</td><td class="py-3 pr-4">string</td><td class="py-3">Wajib jika device_type = qrcode. Contoh booking publik: BK-000001.</td></tr>
                            <tr><td class="py-3 pr-4 font-mono text-cyan-200">operator</td><td class="py-3 pr-4">string</td><td class="py-3">Gunakan VerifyPush untuk callback face device.</td></tr>
                            <tr><td class="py-3 pr-4 font-mono text-cyan-200">info</td><td class="py-3 pr-4">object</td><td class="py-3">Berisi DeviceID, IdCard, VerifyStatus, Similarity1 untuk face callback.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="mt-5 grid gap-3 md:grid-cols-2">
                    <div class="rounded-xl border border-white/10 bg-slate-950/60 p-4">
                        <h3 class="text-sm font-semibold text-emerald-300">Contoh akses diterima</h3>
                        <pre class="mt-2 overflow-x-auto text-xs leading-5 text-slate-300"><code>{
  "status": "success",
  "allowed": true,
  "message": "Akses diberikan.",
  "data": { "type": "member" }
}</code></pre>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-slate-950/60 p-4">
                        <h3 class="text-sm font-semibold text-rose-300">Contoh akses ditolak</h3>
                        <pre class="mt-2 overflow-x-auto text-xs leading-5 text-slate-300"><code>{
  "status": "success",
  "allowed": false,
  "message": "Membership tidak aktif...",
  "data": { "type": "member" }
}</code></pre>
                    </div>
                </div>
                <p class="mt-5 rounded-xl border border-amber-400/20 bg-amber-400/[0.06] p-4 text-sm leading-6 text-amber-100/90">
                    <strong>Status implementasi saat ini:</strong> endpoint yang ada menerima member code, QR booking/tiket, dan callback face device. Pengujian paket trainer dan pendaftaran class belum dapat dianggap didukung sampai logic aksesnya ditambahkan ke backend. Playground ini mengirim request nyata ke endpoint saat ini, bukan membuat simulasi hasil.
                </p>
            </section>

            <footer class="border-t border-white/10 pt-5 text-xs text-slate-500">
                Sport Center · Internal API documentation · Endpoint: /api/device/access
            </footer>
        </div>
    </main>
</template>
