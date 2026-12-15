<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ArrowLeft, Copy, Download } from '@lucide/vue';
import { computed, ref } from 'vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

const props = defineProps<{ receipt: Record<string, any>; receiptUrl: string }>();
const r = computed(() => props.receipt);
const copied = ref(false);
const toastMessage = ref('');
const toastVisible = ref(false);
const toastError = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | undefined;
const copyClicks = ref(0);
const invoice = computed(() => r.value.code ?? r.value.invoice ?? '');
const customerName = computed(() => r.value.customerName ?? r.value.customer_name ?? '—');
const customerEmail = computed(() => r.value.customerEmail ?? r.value.customer_email ?? '—');
const customerPhone = computed(() => r.value.customerPhone ?? r.value.customer_phone ?? '—');
const paymentStatus = computed(() => r.value.paymentStatus ?? r.value.payment_status ?? 'unpaid');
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
    copyClicks.value += 1;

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
function showToast(message: string, isError = false) {
    toastMessage.value = message;
    toastError.value = isError;
    toastVisible.value = true;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toastVisible.value = false; }, 2800);
}
async function downloadReceipt() {
    const card = document.querySelector('.receipt-card');
    if (!card) { showToast('Bukti transaksi tidak ditemukan.', true); return; }
    showToast('Menyiapkan gambar bukti transaksi...');
    try {
        await document.fonts.ready;
        const clone = card.cloneNode(true);
        clone.querySelector('[data-receipt-actions]')?.remove();
        const copyStyles = (source, target) => {
            const style = window.getComputedStyle(source);
            target.setAttribute('style', Array.from(style).map((key) => key + ':' + style.getPropertyValue(key) + ';').join(''));
            Array.from(source.children).forEach((child, index) => { if (target.children[index]) copyStyles(child, target.children[index]); });
        };
        copyStyles(card, clone);
        const width = Math.ceil(card.scrollWidth);
        const height = Math.ceil(card.scrollHeight);
        clone.setAttribute('xmlns', 'http://www.w3.org/1999/xhtml');
        clone.style.width = width + 'px';
        clone.style.height = height + 'px';
        const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + width * 2 + '" height="' + height * 2 + '" viewBox="0 0 ' + width + ' ' + height + '"><foreignObject width="100%" height="100%">' + new XMLSerializer().serializeToString(clone) + '</foreignObject></svg>';
        const url = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml;charset=utf-8' }));
        const image = new Image();
        image.onload = () => {
            const canvas = document.createElement('canvas'); canvas.width = width * 2; canvas.height = height * 2;
            const context = canvas.getContext('2d');
            if (!context) { URL.revokeObjectURL(url); showToast('Gagal membuat gambar.', true); return; }
            context.scale(2, 2); context.drawImage(image, 0, 0, width, height); URL.revokeObjectURL(url);
            canvas.toBlob((blob) => {
                if (!blob) { showToast('Gagal membuat gambar.', true); return; }
                const downloadUrl = URL.createObjectURL(blob); const link = document.createElement('a');
                link.href = downloadUrl; link.download = 'bukti-transaksi-' + invoice.value + '.png'; link.click();
                URL.revokeObjectURL(downloadUrl); showToast('Gambar bukti transaksi berhasil diunduh');
            }, 'image/png');
        };
        image.onerror = () => { URL.revokeObjectURL(url); showToast('Gagal membuat gambar. Coba browser lain.', true); };
        image.src = url;
    } catch { showToast('Gagal membuat gambar bukti transaksi.', true); }
}

</script>

<template>
    <Head :title="'Bukti transaksi ' + invoice" />
    <PublicLayout>
        <Transition name="toast">
            <div v-if="toastVisible" role="status" class="receipt-toast fixed left-1/2 top-5 z-[100] -translate-x-1/2 rounded-full px-5 py-3 text-sm font-semibold shadow-xl" :class="toastError ? 'bg-rose-600 text-white' : 'bg-slate-900 text-white'">
                {{ toastMessage }}
            </div>
        </Transition>
        <main class="receipt-page min-h-screen bg-slate-50 px-4 py-8 text-slate-900 sm:py-12">
            <div class="mx-auto max-w-3xl">
                <article class="receipt-card overflow-hidden rounded-3xl bg-white shadow-[0_20px_70px_rgba(15,23,42,0.10)]">
                    <header class="bg-[#a4da01] px-6 py-7 text-[#10251b] sm:px-8">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div class="mb-3 inline-flex rounded-full bg-white/70 px-3 py-1 text-xs font-bold text-[#24420a]">{{ transactionType }}</div>
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#365b12]">Nomor transaksi</p>
                                <h1 class="mt-2 break-all text-2xl font-extrabold tracking-tight sm:text-3xl">{{ invoice }}</h1>
                                <p class="mt-3 text-sm text-[#365b12]">Status pembayaran: <span class="font-bold text-[#18330a]">{{ label(paymentStatus) }}</span></p>
                            </div>
                            <div class="rounded-xl bg-white/75 px-4 py-3">
                                <p class="text-xs text-slate-600">Total pembayaran</p>
                                <p class="mt-1 text-xl font-extrabold text-[#24420a]">{{ money(total) }}</p>
                            </div>
                        </div>
                    </header>
                    <div class="space-y-7 p-6 sm:p-8">
                        <p v-if="paymentError" role="alert" class="rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{{ paymentError }}</p>
                        <section v-if="qrisUrl && paymentStatus !== 'fully_paid'" class="rounded-2xl border border-lime-200 p-5 text-center sm:p-6">
                            <h3 class="font-bold">Pembayaran QRIS</h3><p class="mt-1 text-sm text-slate-500">Pindai kode QR berikut untuk menyelesaikan pembayaran.</p>
                            <img :src="qrisUrl" alt="Kode QRIS pembayaran" class="mx-auto mt-4 aspect-square w-56 rounded-xl border border-slate-200 bg-white object-contain p-2" />
                            <p v-if="expiry" class="mt-3 text-xs text-slate-500">Berlaku sampai {{ new Date(expiry).toLocaleString('id-ID') }}</p>
                        </section>
                        <section><h3 class="text-sm font-bold uppercase tracking-wide text-slate-500">Detail transaksi</h3><div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div v-for="item in details" :key="item[0]" class="rounded-xl bg-slate-50 p-4"><p class="text-sm text-slate-500">{{ item[0] }}</p><p class="mt-1 font-semibold">{{ item[1] }}</p></div>
                        </div>
                        <div v-if="breakdown.length" class="mt-4 rounded-xl bg-slate-50 p-4"><h4 class="font-semibold">Rincian biaya</h4><div v-for="(item, index) in breakdown" :key="index" class="mt-3 flex justify-between gap-4 text-sm"><span>{{ item.label }}<small v-if="item.minutes" class="block text-slate-400">{{ item.minutes }} menit</small></span><strong>{{ money(item.amount) }}</strong></div></div>
                        <p v-if="!isClass && !isWalkIn && r.trainerAddonPrice" class="mt-3 text-sm text-slate-600">Tambahan trainer: {{ money(r.trainerAddonPrice) }}</p>
                        </section>
                        <section class="border-t border-dashed border-slate-200 pt-6"><h3 class="text-sm font-bold uppercase tracking-wide text-slate-500">Informasi pemesan</h3><dl class="mt-4 grid gap-4 sm:grid-cols-2"><div><dt class="text-sm text-slate-500">Nama</dt><dd class="mt-1 font-semibold">{{ customerName }}</dd></div><div><dt class="text-sm text-slate-500">Email</dt><dd class="mt-1 break-all font-semibold">{{ customerEmail }}</dd></div><div><dt class="text-sm text-slate-500">Nomor HP</dt><dd class="mt-1 font-semibold">{{ customerPhone }}</dd></div></dl></section>
                        <section data-receipt-actions class="border-t border-slate-100 pt-6">
                            <div class="flex flex-col gap-3 sm:flex-row">
                                <button type="button" class="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-[#a4da01] px-6 py-3 text-sm font-bold text-[#10251b] transition hover:bg-lime-400" @click="downloadReceipt">
                                    <Download class="size-4" /> Download bukti transaksi
                                </button>
                                <button type="button" class="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-xl px-6 py-3 text-sm font-bold transition-colors duration-200" :class="copied ? (copyClicks % 2 ? 'bg-emerald-600 text-white' : 'bg-green-800 text-white') : (copyClicks % 2 ? 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-100' : 'bg-rose-100 text-rose-800')" @click="copyReceiptLink">
                                    <Copy class="size-4" /> Salin tautan
                                </button>
                            </div>
                        </section>
                    </div>
                </article>
                <div class="mt-6 flex justify-center"><a href="/" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-6 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-100"><ArrowLeft class="size-4" /> Kembali ke beranda</a></div>
            </div>
        </main>
    </PublicLayout>
</template>

<style>
@media print {
    body { background: white !important; }
    .receipt-page { min-height: 0 !important; padding: 0 !important; background: white !important; }
    .receipt-card { box-shadow: none !important; border: 1px solid #e5e7eb; }
    .receipt-page a, .receipt-page button, .receipt-toast { display: none !important; }
}
.toast-enter-active, .toast-leave-active { transition: opacity .2s ease, transform .2s ease; }
.toast-enter-from, .toast-leave-to { opacity: 0; transform: translate(-50%, -8px); }
</style>
