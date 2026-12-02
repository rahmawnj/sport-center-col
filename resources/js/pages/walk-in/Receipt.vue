<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Receipt = {
    invoice: string; customer_name: string; customer_email: string | null; customer_phone: string | null;
    facility: string; court: string | null; date: string | null; start_time: string | null; end_time: string | null;
    duration_minutes: number; total: number; payment_method: string; payment_status: string;
    qris_url: string | null; qris_expiry_at: string | null; payment_error: string | null;
    breakdown: { label: string; minutes?: number; amount: number }[];
};
const props = defineProps<{ receipt: Receipt; receiptUrl: string }>();
const copied = ref(false);
const money = (value: number) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
const duration = (minutes: number) => Math.floor(minutes / 60) + ' jam' + (minutes % 60 ? ' ' + (minutes % 60) + ' menit' : '');
async function copyLink() {
    try {
        await navigator.clipboard.writeText(props.receiptUrl);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}
</script>

<template>
    <Head :title="'Nota ' + receipt.invoice" />
    <PublicLayout>
        <main class="min-h-screen bg-slate-50 px-4 py-12 text-slate-900">
            <article class="mx-auto max-w-2xl overflow-hidden rounded-3xl bg-white shadow-xl">
                <header class="bg-[#001428] px-7 py-8 text-white">
                    <p class="text-xs font-bold uppercase tracking-[.2em] text-[#a4da01]">Walk-in berhasil dibuat</p>
                    <h1 class="mt-2 text-3xl font-black">Nota pembelian</h1>
                    <p class="mt-3 text-sm text-slate-300">{{ receipt.invoice }}</p>
                </header>
                <div class="space-y-6 p-6 sm:p-8">
                    <div v-if="receipt.payment_error" class="rounded-xl bg-rose-50 p-4 text-sm text-rose-800">{{ receipt.payment_error }}</div>
                    <section v-if="receipt.qris_url && receipt.payment_status !== 'fully_paid'" class="rounded-2xl border border-lime-200 bg-lime-50 p-5 text-center">
                        <h2 class="font-extrabold text-slate-900">Scan QRIS untuk membayar</h2>
                        <p class="mt-1 text-sm text-slate-600">Gunakan aplikasi mobile banking atau dompet digital yang mendukung QRIS.</p>
                        <img :src="receipt.qris_url" alt="QRIS pembayaran Walk-in" class="mx-auto mt-4 w-64 max-w-full rounded-xl bg-white p-2" />
                        <div class="mx-auto mt-4 max-w-full rounded-xl border border-lime-200 bg-white p-3 text-left">
                            <p class="text-xs font-bold text-slate-500">Link QRIS dari Midtrans</p>
                            <a :href="receipt.qris_url" target="_blank" rel="noopener noreferrer" class="mt-1 block break-all text-sm font-semibold text-blue-700 underline">{{ receipt.qris_url }}</a>
                            <p class="mt-2 text-xs text-slate-500">Buka link ini di tab baru untuk melihat gambar QRIS sandbox dari Midtrans.</p>
                        </div>
                        <p v-if="receipt.qris_expiry_at" class="mt-3 text-xs text-slate-500">Berlaku sampai {{ new Date(receipt.qris_expiry_at).toLocaleString('id-ID') }}</p>
                        <p class="mt-2 text-xs text-slate-500">Halaman ini dapat dimuat ulang setelah pembayaran. Sesi aktif otomatis setelah Midtrans mengonfirmasi pembayaran.</p>
                    </section>
                    <div class="flex items-center justify-between gap-4 rounded-2xl bg-lime-50 p-4">
                        <div><p class="text-xs text-slate-500">Total pembayaran</p><strong class="mt-1 block text-2xl font-black text-[#001428]">{{ money(receipt.total) }}</strong></div>
                        <span class="rounded-full bg-amber-100 px-3 py-2 text-xs font-bold text-amber-800">{{ receipt.payment_status === 'unpaid' ? 'Belum dibayar' : receipt.payment_status }}</span>
                    </div>
                    <section>
                        <h2 class="font-extrabold">Detail penggunaan</h2>
                        <dl class="mt-3 grid grid-cols-2 gap-4 text-sm">
                            <div><dt class="text-slate-500">Fasilitas</dt><dd class="mt-1 font-semibold">{{ receipt.facility }}</dd></div>
                            <div><dt class="text-slate-500">Lapangan</dt><dd class="mt-1 font-semibold">{{ receipt.court || 'Tidak ditentukan' }}</dd></div>
                            <div><dt class="text-slate-500">Tanggal</dt><dd class="mt-1 font-semibold">{{ receipt.date || 'Menunggu pembayaran' }}</dd></div>
                            <div><dt class="text-slate-500">Jam mulai</dt><dd class="mt-1 font-semibold">{{ receipt.start_time && receipt.end_time ? receipt.start_time + '–' + receipt.end_time : 'Menunggu pembayaran' }}</dd></div>
                            <div><dt class="text-slate-500">Durasi</dt><dd class="mt-1 font-semibold">{{ duration(receipt.duration_minutes) }}</dd></div>
                            <div><dt class="text-slate-500">Pembayaran</dt><dd class="mt-1 font-semibold">{{ receipt.payment_method === 'cash' ? 'Bayar di tempat' : receipt.payment_method === 'qris' ? 'QRIS Midtrans' : 'Transfer bank' }}</dd></div>
                        </dl>
                    </section>
                    <section class="border-t border-dashed border-slate-200 pt-5">
                        <h2 class="font-extrabold">Rincian tarif</h2>
                        <div v-for="(item, index) in receipt.breakdown" :key="index" class="mt-3 flex justify-between gap-4 text-sm">
                            <span class="text-slate-600">{{ item.label }}<small v-if="item.minutes" class="block text-xs text-slate-400">{{ item.minutes }} menit</small></span>
                            <strong :class="item.amount < 0 ? 'text-emerald-700' : ''">{{ money(item.amount) }}</strong>
                        </div>
                    </section>
                    <section class="border-t border-slate-100 pt-5 text-sm">
                        <h2 class="font-extrabold">Pemesan</h2>
                        <p class="mt-2">{{ receipt.customer_name }}</p>
                        <p class="mt-1 text-slate-500">{{ receipt.customer_email || '—' }} · {{ receipt.customer_phone || '—' }}</p>
                    </section>
                    <p v-if="receipt.payment_status !== 'fully_paid'" class="rounded-xl bg-amber-50 p-4 text-sm leading-6 text-amber-900">Pembelian tersimpan, tetapi belum dianggap lunas. Selesaikan pembayaran. Fasilitas baru aktif setelah pembayaran berhasil diverifikasi.</p>
                    <p v-else class="rounded-xl bg-emerald-50 p-4 text-sm leading-6 text-emerald-900">Pembayaran berhasil. Sesi Walk-in sudah diaktifkan.</p>
                    <div class="flex flex-col gap-3 sm:flex-row">
                        <button type="button" class="flex-1 rounded-xl border border-slate-200 px-5 py-3 text-sm font-bold" @click="copyLink">{{ copied ? 'Tautan disalin' : 'Salin tautan nota' }}</button>
                        <a href="/" class="flex-1 rounded-xl bg-[#a4da01] px-5 py-3 text-center text-sm font-extrabold text-[#001428]">Kembali ke beranda</a>
                    </div>
                </div>
            </article>
        </main>
    </PublicLayout>
</template>
