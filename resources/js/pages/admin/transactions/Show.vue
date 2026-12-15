<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CreditCard, ReceiptText, RefreshCw, Send } from '@lucide/vue';
import QrcodeVue from 'qrcode.vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';

type PaymentStatus = 'pending' | 'paid' | 'partial' | 'failed' | 'refunded';
type Detail = { label: string; value: string | null };
type Props = {
    transaction: {
        id: number;
        transactionable_type: string | null;
        invoice_number: string | null;
        qr_code: string | null;
        customer_name: string | null;
        amount: number;
        payment_method: string | null;
        payment_status: PaymentStatus;
        qris_url: string | null;
        qris_expiry_at: string | null;
        reference: string;
        created_at: string | null;
        booking_source_label: string;
        is_free: boolean;
        free_reason: string | null;
        input_by_label: string;
        handled_by_label: string;
        item_name: string;
        details: Detail[];
        access_devices: Array<{
            id: number;
            name: string;
            type: string | null;
            device_code: string | null;
            unit_name: string | null;
            sport_name: string | null;
            status: string;
        }>;
        mqtt_retry: {
            available: boolean;
            reason: string | null;
            device_id: number | null;
            device_name: string | null;
            device_code: string | null;
            starts_at: string | null;
            ends_at: string | null;
            minutes: number;
        } | null;
    };
};

const props = defineProps<Props>();

const statusMeta: Record<PaymentStatus, { label: string; badge: string; dot: string }> = {
    paid: {
        label: 'Lunas',
        badge: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        dot: 'bg-emerald-500',
    },
    partial: {
        label: 'DP / Sebagian',
        badge: 'bg-blue-500/10 text-blue-600 dark:text-blue-400',
        dot: 'bg-blue-500',
    },
    pending: {
        label: 'Pending',
        badge: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
        dot: 'bg-amber-500',
    },
    failed: {
        label: 'Gagal',
        badge: 'bg-red-500/10 text-red-600 dark:text-red-400',
        dot: 'bg-red-500',
    },
    refunded: {
        label: 'Refund',
        badge: 'bg-muted text-muted-foreground',
        dot: 'bg-muted-foreground/60',
    },
};

const methodLabel: Record<string, string> = {
    cash: 'Tunai',
    bank_transfer: 'Transfer Bank',
    qris: 'QRIS',
};

const meta = computed(() => props.transaction);
const status = computed(() => statusMeta[meta.value.payment_status] ?? statusMeta.pending);
const sendingMqtt = ref(false);
const checkingQris = ref(false);
const showQrisModal = ref(false);

function checkQrisStatus() {
    if (checkingQris.value || meta.value.payment_status !== 'pending') return;
    router.post(`/admin/transactions/${meta.value.id}/qris/check`, {}, {
        preserveScroll: true,
        onStart: () => { checkingQris.value = true; },
        onFinish: () => { checkingQris.value = false; },
    });
}

function retryMqtt() {
    if (!meta.value.mqtt_retry?.available || sendingMqtt.value) return;

    router.post(`/admin/transactions/${meta.value.id}/mqtt/retry`, {}, {
        preserveScroll: true,
        onStart: () => { sendingMqtt.value = true; },
        onFinish: () => { sendingMqtt.value = false; },
    });
}

function formatIDR(value: number) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

function formatDateTime(value: string | null) {
    if (!value) return '—';

    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
}
</script>

<template>
    <Head :title="`Detail Transaksi #${meta.id}`" />

    <div class="space-y-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Keuangan"
            title="Detail Transaksi"
            description="Informasi pembayaran dan rincian pesanan."
        >
        </PageHeader>

        <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="flex flex-col gap-5 p-5 md:flex-row md:items-center md:justify-between md:p-6">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold" :class="status.badge">
                            <span class="size-1.5 rounded-full" :class="status.dot" />
                            {{ status.label }}
                        </span>
                        <span class="text-xs text-muted-foreground">Transaksi #{{ meta.id }}</span>
                    </div>
                    <h2 class="mt-3 break-all font-mono text-lg font-semibold tracking-tight md:text-xl">
                        {{ meta.invoice_number || 'Invoice belum tersedia' }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ formatDateTime(meta.created_at) }}</p>
                </div>

                <div class="rounded-xl bg-muted/50 px-5 py-4 md:min-w-[250px]">
                    <p class="text-xs font-medium text-muted-foreground">Total pembayaran</p>
                    <p class="mt-1 text-2xl font-bold tracking-tight tabular-nums">{{ formatIDR(meta.amount) }}</p>
                    <div class="mt-2 flex items-center gap-2 text-sm text-muted-foreground">
                        <CreditCard class="size-4 shrink-0" />
                        {{ meta.is_free ? 'FREE' : (meta.payment_method ? (methodLabel[meta.payment_method] ?? meta.payment_method) : 'Belum ada metode') }}
                    </div>
                </div>
            </div>

            <div class="grid border-t sm:grid-cols-3">
                <div class="border-b p-5 sm:border-b-0 sm:border-r">
                    <p class="text-xs text-muted-foreground">Pelanggan</p>
                    <p class="mt-1 break-words text-sm font-semibold">{{ meta.customer_name || 'Umum / walk-in' }}</p>
                </div>
                <div class="border-b p-5 sm:border-b-0 sm:border-r">
                    <p class="text-xs text-muted-foreground">Referensi</p>
                    <p class="mt-1 break-all font-mono text-sm font-semibold">{{ meta.reference || '—' }}</p>
                </div>
                <div class="p-5">
                    <p class="text-xs text-muted-foreground">Status pembayaran</p>
                    <p class="mt-1 text-sm font-semibold">{{ status.label }}</p>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border bg-card p-5 shadow-sm">
            <h3 class="font-semibold">Sumber dan petugas transaksi</h3>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div>
                    <p class="text-xs text-muted-foreground">Booking Source</p>
                    <p class="mt-1 text-sm font-semibold">{{ meta.booking_source_label }}</p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">Input By</p>
                    <p class="mt-1 text-sm font-semibold">{{ meta.input_by_label }}</p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">Handled By</p>
                    <p class="mt-1 text-sm font-semibold">{{ meta.handled_by_label }}</p>
                </div>
                <div v-if="meta.is_free">
                    <p class="text-xs text-muted-foreground">Jenis pembayaran</p>
                    <p class="mt-1 text-sm font-semibold text-emerald-600">FREE · Rp0</p>
                </div>
                <div v-if="meta.is_free" class="sm:col-span-3">
                    <p class="text-xs text-muted-foreground">Alasan FREE</p>
                    <p class="mt-1 whitespace-pre-wrap text-sm font-semibold">{{ meta.free_reason || '—' }}</p>
                </div>
            </div>
        </section>

        <section v-if="meta.payment_method === 'qris' && meta.payment_status === 'pending'" class="rounded-2xl border bg-card p-5 shadow-sm">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="font-semibold">Pembayaran QRIS</h3>
                    <p class="mt-1 text-sm text-muted-foreground">Pembayaran masih menunggu konfirmasi dari Midtrans.</p>
                    <p v-if="meta.qris_expiry_at" class="mt-1 text-xs text-muted-foreground">Berlaku sampai {{ formatDateTime(meta.qris_expiry_at) }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button v-if="meta.qris_url" type="button" class="inline-flex h-10 items-center justify-center rounded-lg border px-4 text-sm font-semibold transition-colors hover:bg-muted" @click="showQrisModal = true">Tampilkan QRIS</button>
                    <button type="button" :disabled="checkingQris" class="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60" @click="checkQrisStatus">
                        <RefreshCw class="size-4" :class="{ 'animate-spin': checkingQris }" />
                        {{ checkingQris ? 'Memeriksa...' : 'Cek Status QRIS' }}
                    </button>
                </div>
            </div>
        </section>

        <div v-if="showQrisModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" @click.self="showQrisModal = false">
            <section role="dialog" aria-modal="true" aria-labelledby="qris-modal-title" class="w-full max-w-md rounded-2xl bg-card p-5 shadow-2xl">
                <div class="flex items-center justify-between gap-4">
                    <h3 id="qris-modal-title" class="font-semibold">QRIS Pembayaran</h3>
                    <button type="button" class="rounded-lg px-3 py-1 text-sm text-muted-foreground hover:bg-muted" @click="showQrisModal = false">Tutup</button>
                </div>
                <p class="mt-2 text-sm text-muted-foreground">Pindai kode QR berikut menggunakan aplikasi pembayaran.</p>
                <div class="mt-5 flex justify-center rounded-xl bg-white p-4">
                    <img :src="meta.qris_url || ''" alt="Kode QRIS pembayaran" class="max-h-[min(65vh,420px)] max-w-full object-contain" />
                </div>
                <p class="mt-4 text-center text-xs text-muted-foreground">Invoice: {{ meta.invoice_number }}</p>
            </section>
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
            <section class="min-w-0 overflow-hidden rounded-2xl border bg-card shadow-sm">
                <div class="flex items-center gap-3 border-b p-5">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <ReceiptText class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Rincian pesanan</p>
                        <h3 class="mt-0.5 break-words font-semibold">{{ meta.item_name }}</h3>
                    </div>
                </div>

                <dl v-if="meta.details.length" class="divide-y">
                    <div
                        v-for="detail in meta.details"
                        :key="detail.label"
                        class="grid gap-1 px-5 py-4 sm:grid-cols-[minmax(150px,0.38fr)_minmax(0,1fr)] sm:gap-6"
                    >
                        <dt class="text-sm text-muted-foreground">{{ detail.label }}</dt>
                        <dd class="min-w-0 break-words text-sm font-medium sm:text-right">{{ detail.value || '—' }}</dd>
                    </div>
                </dl>
                <div v-else class="px-5 py-12 text-center text-sm text-muted-foreground">
                    Rincian pesanan belum tersedia.
                </div>
            </section>

            <aside class="space-y-6">
                <section v-if="meta.mqtt_retry" class="rounded-2xl border bg-card p-5 shadow-sm">
                    <div class="flex items-center gap-2">
                        <div class="flex size-9 items-center justify-center rounded-lg bg-primary/10 text-primary">
                            <Send class="size-4" />
                        </div>
                        <div>
                            <h3 class="font-semibold">Kontrol Perangkat</h3>
                            <p class="text-xs text-muted-foreground">Pengiriman ulang perintah akses MQTT</p>
                        </div>
                    </div>

                    <div v-if="meta.mqtt_retry.device_name" class="mt-4 rounded-lg bg-muted/50 p-3">
                        <p class="text-xs text-muted-foreground">Device tujuan</p>
                        <p class="mt-1 text-sm font-semibold">{{ meta.mqtt_retry.device_name }}</p>
                        <p v-if="meta.mqtt_retry.device_code" class="mt-0.5 font-mono text-xs text-muted-foreground">Kode Device: {{ meta.mqtt_retry.device_code }}</p>
                    </div>

                    <div v-if="meta.mqtt_retry.ends_at" class="mt-3 rounded-lg bg-muted/50 p-3">
                        <p class="text-xs text-muted-foreground">Sisa waktu penggunaan</p>
                        <p class="mt-1 text-sm font-semibold tabular-nums">
                            {{ meta.mqtt_retry.minutes > 0 ? `${meta.mqtt_retry.minutes} menit` : '0 menit (waktu penggunaan berakhir)' }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">Berakhir: {{ formatDateTime(meta.mqtt_retry.ends_at) }}</p>
                    </div>

                    <button
                        v-if="meta.mqtt_retry.available"
                        type="button"
                        :disabled="sendingMqtt"
                        class="mt-4 inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                        @click="retryMqtt"
                    >
                        <RefreshCw class="size-4" :class="{ 'animate-spin': sendingMqtt }" />
                        {{ sendingMqtt ? 'Mengirim...' : 'Kirim Ulang MQTT' }}
                    </button>
                    <p v-else class="mt-4 rounded-lg bg-muted/60 p-3 text-sm text-muted-foreground">
                        {{ meta.mqtt_retry.reason }}
                    </p>
                </section>

                <section v-if="['booking', 'walk_in', 'membership', 'trainer_package', 'class'].includes(meta.transactionable_type ?? '')" class="rounded-2xl border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-semibold">Device yang terkait</h3>
                        <span class="rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-600">
                            {{ meta.access_devices.length }} tersedia
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">Device transaksi ini. Jika tidak ditentukan secara spesifik, daftar diambil dari seluruh device aktif pada olahraga terkait.</p>
                    <div v-if="meta.access_devices.length" class="mt-4 divide-y">
                        <div v-for="device in meta.access_devices" :key="device.id" class="flex items-start justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold">{{ device.name }}</p>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    Device ID: <span class="font-mono font-semibold">#{{ device.id }}</span>
                                    <span v-if="device.unit_name"> · {{ device.unit_name }}</span>
                                    <span v-if="device.type"> · {{ device.type }}</span>
                                </p>
                                <p v-if="device.device_code" class="mt-1 font-mono text-xs text-muted-foreground">Kode: {{ device.device_code }}</p>
                            </div>
                            <span class="shrink-0 rounded-full px-2 py-1 text-xs font-medium" :class="device.status === 'active' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-muted text-muted-foreground'">{{ device.status === 'active' ? 'Aktif' : 'Tidak aktif' }}</span>
                        </div>
                    </div>
                    <p v-else class="mt-4 rounded-lg bg-muted/50 p-3 text-sm text-muted-foreground">
                        Belum ada device aktif yang terhubung dengan olahraga pada transaksi ini.
                    </p>
                </section>

                <section v-if="meta.qr_code" class="rounded-2xl border bg-card p-5 text-center shadow-sm">
                    <h3 class="font-semibold">{{ meta.transactionable_type === 'membership' ? 'QR Code Member' : 'QR Akses' }}</h3>
                    <p class="mt-1 text-xs text-muted-foreground">{{ meta.transactionable_type === 'membership' ? 'Gunakan QR ini untuk akses sebagai member.' : 'Pindai QR ini untuk akses layanan.' }}</p>
                    <div class="mx-auto mt-5 inline-flex max-w-full rounded-xl bg-white p-3">
                        <QrcodeVue :value="meta.qr_code" :size="190" level="M" render-as="svg" />
                    </div>
                    <p class="mt-3 break-all font-mono text-xs text-muted-foreground">{{ meta.qr_code }}</p>
                    <a
                        v-if="meta.transactionable_type !== 'membership'"
                        :href="`/verify?code=${encodeURIComponent(meta.qr_code)}`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-4 inline-flex h-10 w-full items-center justify-center rounded-lg border bg-background px-4 text-sm font-medium transition-colors hover:bg-muted"
                    >
                        Buka halaman verifikasi
                    </a>
                </section>

                <section class="rounded-2xl border bg-card p-5 shadow-sm">
                    <h3 class="font-semibold">Informasi pembayaran</h3>
                    <div class="mt-4 space-y-4">
                        <div class="flex items-start justify-between gap-4">
                            <span class="text-sm text-muted-foreground">Metode</span>
                            <span class="text-right text-sm font-medium">{{ meta.payment_method ? (methodLabel[meta.payment_method] ?? meta.payment_method) : '—' }}</span>
                        </div>
                        <div class="flex items-start justify-between gap-4">
                            <span class="text-sm text-muted-foreground">Waktu transaksi</span>
                            <span class="text-right text-sm font-medium">{{ formatDateTime(meta.created_at) }}</span>
                        </div>
                        <div class="flex items-start justify-between gap-4 border-t pt-4">
                            <span class="text-sm text-muted-foreground">Total</span>
                            <span class="text-right text-base font-bold tabular-nums">{{ formatIDR(meta.amount) }}</span>
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</template>
