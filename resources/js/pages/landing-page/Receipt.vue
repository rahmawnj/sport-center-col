<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ArrowLeft, Copy } from '@lucide/vue';
import { computed, ref } from 'vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

const props = defineProps<{ receipt: Record<string, any>; receiptUrl: string }>();
const r = computed(() => props.receipt);
const copied = ref(false);
const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | undefined;
const invoice = computed(() => r.value.code ?? r.value.invoice ?? '');
const customerName = computed(() => r.value.customerName ?? r.value.customer_name ?? '—');
const customerEmail = computed(() => r.value.customerEmail ?? r.value.customer_email ?? '—');
const customerPhone = computed(() => r.value.customerPhone ?? r.value.customer_phone ?? '—');
const paymentStatus = computed(() => r.value.paymentStatus ?? r.value.payment_status ?? 'unpaid');
const paymentMethod = computed(() => r.value.paymentMethod ?? r.value.payment_method ?? null);
const qrisUrl = computed(() => r.value.qrisUrl ?? r.value.qris_url ?? null);
const expiry = computed(() => r.value.qrisExpiryAt ?? r.value.qris_expiry_at ?? null);
const paymentError = computed(() => r.value.paymentError ?? r.value.payment_error ?? null);
const total = computed(() => Number(r.value.total ?? 0));
const isClass = computed(() => 'className' in r.value);
const isWalkIn = computed(() => 'duration_minutes' in r.value);
const transactionType = computed(() => isClass.value ? 'Kelas' : isWalkIn.value ? 'Walk-in' : 'Booking');
const details = computed(() => {
    if (isClass.value) return [
        ['Kegiatan', r.value.className],
        ['Tanggal', r.value.date || '—'],
        ['Waktu', (r.value.startTime || '—') + '–' + (r.value.endTime || '—')],
        ['Durasi', r.value.duration ? r.value.duration + ' menit' : '—'],
        ['Instruktur', r.value.trainer || 'Akan diumumkan'],
    ];
    if (isWalkIn.value) return [
        ['Unit', r.value.court || 'Tidak ditentukan'],
        ['Tanggal', r.value.date || '—'],
        ['Waktu', r.value.start_time && r.value.end_time ? r.value.start_time + '–' + r.value.end_time : '—'],
        ['Durasi', duration(Number(r.value.duration_minutes || 0))],
    ];
    return [
        ['Unit', r.value.court || '—'],
        ['Tanggal', r.value.date || '—'],
        ['Waktu', (r.value.startTime || '—') + '–' + (r.value.endTime || '—')],
        ...(r.value.trainer ? [['Trainer', r.value.trainer]] : []),
    ];
});
const breakdown = computed(() => r.value.breakdown ?? []);
function duration(minutes: number) { return Math.floor(minutes / 60) + ' jam' + (minutes % 60 ? ' ' + (minutes % 60) + ' menit' : ''); }
function money(value: number) { return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value); }
function label(value: string) {
    const labels: Record<string, string> = { pending: 'Menunggu pembayaran', confirmed: 'Terkonfirmasi', attended: 'Sudah hadir', no_show: 'Tidak hadir', cancelled: 'Dibatalkan', unpaid: 'Belum dibayar', fully_paid: 'Lunas', cash: 'Tunai', qris: 'QRIS', bank_transfer: 'Transfer bank' };
    return labels[value] ?? String(value || '—').replaceAll('_', ' ');
}
async function copyReceiptLink() {
    const link = props.receiptUrl || window.location.href;
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(link);
        } else {
            const input = document.createElement('textarea');
            input.value = link;
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            const success = document.execCommand('copy');
            input.remove();
            if (!success) throw new Error('Clipboard copy failed');
        }

        copied.value = true;
        showToast('Tautan berhasil disalin');
    } catch {
        copied.value = false;
        showToast('Tautan gagal disalin. Silakan salin alamat secara manual.', true);
    }
}
function showToast(message: string, _isError = false) {
    toastMessage.value = message;
    toastVisible.value = true;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toastVisible.value = false; }, 2800);
}


</script>

<template>
    <Head :title="'Bukti transaksi ' + invoice" />
    <PublicLayout>
        <Transition name="toast">
            <div v-if="toastVisible" role="status" class="receipt-toast fixed left-1/2 top-5 z-[100] -translate-x-1/2 rounded-full bg-slate-900 px-5 py-3 text-sm font-semibold text-white shadow-xl">
                {{ toastMessage }}
            </div>
        </Transition>
        <main class="receipt-page min-h-screen bg-slate-50 px-4 py-8 text-slate-900 sm:py-12">
            <div class="mx-auto max-w-3xl">
                <article class="receipt-card relative overflow-hidden rounded-xl border border-slate-200 bg-white shadow-[0_12px_40px_rgba(15,23,42,0.08)]">
                    <div class="h-2 bg-[#a4da01]"></div>
                    <header class="border-b border-dashed border-slate-300 bg-white px-6 py-7 text-slate-900 sm:px-9">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-xs font-black uppercase tracking-[0.22em] text-emerald-700">Bukti Transaksi</p>
                                <h1 class="mt-2 text-xl font-extrabold tracking-tight sm:text-2xl">DreamSports</h1>
                                <p class="mt-1 text-xs font-medium uppercase tracking-wider text-slate-500">{{ transactionType }}</p>
                                <div class="mt-5 space-y-1 text-xs text-slate-500">
                                    <p><span class="font-semibold text-slate-600">No. Invoice:</span> <span class="break-all font-mono font-bold text-slate-800">{{ invoice }}</span></p>
                                    <p><span class="font-semibold text-slate-600">Status:</span> <span class="font-bold text-slate-800">{{ label(paymentStatus) }}</span></p>
                                </div>
                            </div>
                            <div v-if="paymentStatus === 'fully_paid'" class="paid-stamp mt-1 shrink-0 rotate-[-9deg] rounded-lg border-[3px] border-double border-emerald-700 px-4 py-2 text-center text-emerald-800 shadow-sm">
                                <p class="text-[10px] font-black uppercase tracking-[0.24em]">Pembayaran</p>
                                <p class="text-2xl font-black leading-none tracking-[0.12em]">LUNAS</p>
                                <p class="mt-1 text-[9px] font-bold uppercase tracking-[0.2em]">Terverifikasi</p>
                            </div>
                        </div>
                    </header>
                    <div class="space-y-7 px-6 py-7 sm:px-9">
                        <p v-if="paymentError" role="alert" class="rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{{ paymentError }}</p>
                        <section><h3 class="border-b border-slate-200 pb-3 text-xs font-black uppercase tracking-[0.16em] text-slate-500">Rincian transaksi</h3><div class="mt-2 divide-y divide-dashed divide-slate-200">
                            <div v-for="item in details" :key="item[0]" class="flex items-start justify-between gap-4 py-3 text-sm"><span class="text-slate-500">{{ item[0] }}</span><span class="text-right font-semibold text-slate-800">{{ item[1] }}</span></div>
                        </div>
                        <div v-if="breakdown.length" class="mt-4 border-t border-dashed border-slate-200 pt-3"><h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Rincian biaya</h4><div v-for="(item, index) in breakdown" :key="index" class="mt-3 flex justify-between gap-4 text-sm"><span class="text-slate-600">{{ item.label }}<small v-if="item.minutes" class="block text-slate-400">{{ item.minutes }} menit</small></span><strong class="text-slate-800">{{ money(item.amount) }}</strong></div></div>
                        <p v-if="!isClass && !isWalkIn && r.trainerAddonPrice" class="mt-3 text-sm text-slate-600">Tambahan trainer: {{ money(r.trainerAddonPrice) }}</p>
                        </section>

                        <section class="border-y-2 border-double border-slate-300 py-5">
                            <div class="flex items-center justify-between gap-4 text-sm">
                                <span class="font-semibold text-slate-600">Total pembayaran</span>
                                <strong class="text-2xl font-black tracking-tight text-slate-900">{{ money(total) }}</strong>
                            </div>
                            <div class="mt-4 flex flex-wrap justify-between gap-x-6 gap-y-2 border-t border-dashed border-slate-200 pt-3 text-xs">
                                <span class="text-slate-500">Metode pembayaran</span>
                                <strong class="text-slate-800">{{ paymentMethod ? label(paymentMethod) : '—' }}</strong>
                            </div>
                            <div class="mt-2 flex flex-wrap justify-between gap-x-6 gap-y-2 text-xs">
                                <span class="text-slate-500">Status pembayaran</span>
                                <strong :class="paymentStatus === 'fully_paid' ? 'text-emerald-700' : 'text-amber-700'">{{ label(paymentStatus) }}</strong>
                            </div>
                        </section>
                        <section v-if="qrisUrl && paymentStatus !== 'fully_paid'" class="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-5 text-center sm:p-6">
                            <h3 class="font-bold">Pembayaran QRIS</h3>
                            <p class="mt-1 text-sm text-slate-500">Pindai kode QR berikut untuk menyelesaikan pembayaran.</p>
                            <img :src="qrisUrl" alt="Kode QRIS pembayaran" class="mx-auto mt-4 aspect-square w-56 rounded-xl border border-slate-200 bg-white object-contain p-2" />
                            <p v-if="expiry" class="mt-3 text-xs text-slate-500">Berlaku sampai {{ new Date(expiry).toLocaleString('id-ID') }}</p>
                        </section>
                        <section class="border-t border-dashed border-slate-300 pt-6"><h3 class="text-xs font-black uppercase tracking-[0.16em] text-slate-500">Informasi pemesan</h3><dl class="mt-4 grid gap-4 sm:grid-cols-2"><div><dt class="text-sm text-slate-500">Nama</dt><dd class="mt-1 font-semibold">{{ customerName }}</dd></div><div><dt class="text-sm text-slate-500">Email</dt><dd class="mt-1 break-all font-semibold">{{ customerEmail }}</dd></div><div><dt class="text-sm text-slate-500">Nomor HP</dt><dd class="mt-1 font-semibold">{{ customerPhone }}</dd></div></dl></section>
                        <section data-receipt-actions class="flex justify-end border-t border-dashed border-slate-300 pt-4">
                            <button
                                type="button"
                                aria-label="Salin tautan bukti transaksi"
                                title="Salin tautan"
                                class="inline-flex items-center justify-center gap-2 rounded-lg bg-lime-100 px-3 py-2 text-xs font-semibold text-green-800 transition hover:bg-lime-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-lime-500"
                                @click="copyReceiptLink"
                            >
                                <Copy class="size-3.5" />
                                <span>Copy</span>
                            </button>
                        </section>
                    </div>
                </article>
                <p class="mt-5 text-center text-[10px] font-medium uppercase tracking-[0.2em] text-slate-400">Terima kasih telah menggunakan layanan kami</p>
                <div class="mt-6 flex justify-center"><a href="/" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-6 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-100"><ArrowLeft class="size-4" /> Kembali ke beranda</a></div>
            </div>
        </main>
    </PublicLayout>
</template>

<style>
@media print {
    body { background: white !important; }
    .receipt-page { min-height: 0 !important; padding: 0 !important; background: white !important; }
    .receipt-card { box-shadow: none !important; border: 1px solid #d1d5db; border-radius: 8px !important; }
    .receipt-page a, .receipt-page button, .receipt-toast { display: none !important; }
}
.toast-enter-active, .toast-leave-active { transition: opacity .2s ease, transform .2s ease; }
.toast-enter-from, .toast-leave-to { opacity: 0; transform: translate(-50%, -8px); }
</style>
