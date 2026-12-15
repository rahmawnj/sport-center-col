<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Printer, Receipt } from '@lucide/vue';

type ReceiptData = {
    invoice: string | null;
    date: string | null;
    customer: string;
    email: string | null;
    phone: string | null;
    type: string;
    item: string;
    source: string;
    paymentMethod: string;
    paymentStatus: string;
    amount: number;
    paidAmount: number;
    isFree: boolean;
    freeReason: string | null;
};

defineProps<{ receipt: ReceiptData }>();

function formatIDR(value: number) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

function formatDate(value: string | null) {
    if (!value) return '—';
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'long',
        timeStyle: 'short',
    }).format(new Date(value));
}
</script>

<template>
    <Head :title="`Nota ${receipt.invoice || 'Transaksi'}`" />
    <main class="min-h-screen bg-slate-100 px-4 py-8 text-slate-900 print:min-h-0 print:bg-white print:p-0">
        <div class="mx-auto max-w-3xl">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 print:hidden">
                <Link href="/admin/transactions" class="inline-flex items-center gap-2 text-sm font-medium text-slate-600 hover:text-slate-950">
                    <ArrowLeft class="size-4" /> Kembali ke transaksi
                </Link>
                <button type="button" class="inline-flex items-center gap-2 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800" @click="window.print()">
                    <Printer class="size-4" /> Cetak nota
                </button>
            </div>

            <article class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 print:rounded-none print:shadow-none print:ring-0">
                <header class="flex items-start justify-between gap-4 border-b border-dashed border-slate-300 px-7 py-7 sm:px-9">
                    <div>
                        <div class="flex items-center gap-2 text-emerald-700">
                            <Receipt class="size-5" />
                            <span class="text-xs font-bold uppercase tracking-[0.2em]">Sport Center</span>
                        </div>
                        <h1 class="mt-3 text-2xl font-bold">Nota Transaksi</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ receipt.type }}</p>
                    </div>
                    <div class="text-right">
                        <p class="text-xs text-slate-500">Nomor invoice</p>
                        <p class="mt-1 break-all font-mono text-sm font-bold">{{ receipt.invoice || '—' }}</p>
                        <p class="mt-2 text-xs text-slate-500">{{ formatDate(receipt.date) }}</p>
                    </div>
                </header>

                <div class="space-y-7 px-7 py-7 sm:px-9">
                    <section class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pelanggan</p>
                            <p class="mt-2 font-semibold">{{ receipt.customer }}</p>
                            <p v-if="receipt.email" class="mt-1 break-all text-sm text-slate-600">{{ receipt.email }}</p>
                            <p v-if="receipt.phone" class="mt-1 text-sm text-slate-600">{{ receipt.phone }}</p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Sumber transaksi</p>
                            <p class="mt-2 font-semibold">{{ receipt.source }}</p>
                            <p class="mt-1 text-sm text-slate-600">Metode pembayaran: {{ receipt.paymentMethod }}</p>
                            <p class="mt-1 text-sm text-slate-600">Status: {{ receipt.paymentStatus }}</p>
                        </div>
                    </section>

                    <section class="border-y border-slate-200 py-5">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Detail pesanan</p>
                        <p class="mt-2 font-semibold">{{ receipt.item || receipt.type }}</p>
                        <p v-if="receipt.isFree" class="mt-2 text-sm font-medium text-emerald-700">Transaksi gratis<span v-if="receipt.freeReason">: {{ receipt.freeReason }}</span></p>
                    </section>

                    <section class="ml-auto max-w-sm space-y-3">
                        <div class="flex justify-between gap-4 text-sm text-slate-600">
                            <span>Total transaksi</span>
                            <span class="font-semibold text-slate-900">{{ formatIDR(receipt.amount) }}</span>
                        </div>
                        <div class="flex justify-between gap-4 text-sm text-slate-600">
                            <span>Jumlah dibayar</span>
                            <span class="font-semibold text-slate-900">{{ formatIDR(receipt.paidAmount) }}</span>
                        </div>
                        <div class="flex justify-between gap-4 border-t border-slate-300 pt-3 text-base font-bold">
                            <span>Status pembayaran</span>
                            <span>{{ receipt.paymentStatus }}</span>
                        </div>
                    </section>

                    <footer class="border-t border-dashed border-slate-300 pt-5 text-center text-xs leading-5 text-slate-500">
                        Terima kasih telah menggunakan layanan Sport Center.<br />
                        Simpan nota ini sebagai bukti pencatatan transaksi.
                    </footer>
                </div>
            </article>
        </div>
    </main>
</template>

<style>
@media print {
    @page { size: A4; margin: 14mm; }
}
</style>
