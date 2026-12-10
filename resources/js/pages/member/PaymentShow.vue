<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ArrowLeft, CalendarDays, CreditCard, FileText, MapPin, UserRound, XCircle } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import MemberDashboardLayout from '@/layouts/member/MemberDashboardLayout.vue';

defineOptions({ layout: MemberDashboardLayout });

type Payment = {
    id: number;
    invoice_number: string | null;
    customer_name: string | null;
    transaction_type: string | null;
    purchased_items: {
        type: string;
        name: string;
        sport: string | null;
        detail: string | null;
        trainer?: string | null;
    }[];
    class_details: {
        name: string | null;
        sport: string | null;
        trainer: string | null;
        date: string | null;
        start_time: string;
        end_time: string;
    } | null;
    amount: number;
    payment_method: string | null;
    payment_status: string;
    qris_url: string | null;
    qris_expiry_at: string | null;
    payment_error: string | null;
    booking_status: string | null;
    can_cancel: boolean;
    cancelled_at: string | null;
    created_at: string | null;
};

const props = defineProps<{ payment: Payment }>();
const cancelDialogOpen = ref(false);
const cancelling = ref(false);

const cancelPayment = () => {
    if (cancelling.value) return;
    router.post('/member/payments/' + props.payment.id + '/cancel', {}, {
        onStart: () => { cancelling.value = true; },
        onFinish: () => { cancelling.value = false; },
        onSuccess: () => { cancelDialogOpen.value = false; },
    });
};

const currency = (value: number) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);

const dateLabel = (value: string | null) =>
    value
        ? new Date(value).toLocaleString('id-ID', {
              day: '2-digit',
              month: 'long',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '—';

const classDateLabel = (value: string | null) =>
    value
        ? new Date(value + 'T00:00:00').toLocaleDateString('id-ID', {
              weekday: 'long',
              day: '2-digit',
              month: 'long',
              year: 'numeric',
          })
        : '—';

const statusLabel = (value: string) =>
    ({
        fully_paid: 'Lunas',
        paid: 'Lunas',
        unpaid: 'Belum dibayar',
        pending: 'Menunggu pembayaran',
        dp_paid: 'DP dibayar',
        cancelled: 'Dibatalkan',
        failed: 'Gagal',
        expired: 'Kedaluwarsa',
        refunded: 'Dikembalikan',
    }[value] || value);

const statusClass = (value: string) => {
    if (['fully_paid', 'paid'].includes(value)) return 'bg-emerald-100 text-emerald-800';
    if (['unpaid', 'pending', 'dp_paid'].includes(value)) return 'bg-amber-100 text-amber-800';
    return 'bg-rose-100 text-rose-800';
};

const methodLabel = (value: string | null) =>
    ({ cash: 'Tunai', bank_transfer: 'Transfer bank', qris: 'QRIS' }[value || ''] || value || 'Belum ditentukan');

const typeLabel = (value: string | null) =>
    value === 'membership'
        ? 'Membership + Personal Trainer'
        : value === 'trainer_package'
          ? 'Personal Trainer'
          : value === 'booking'
            ? 'Booking Lapangan'
            : value === 'class'
              ? 'Kelas'
              : 'Transaksi';
</script>

<template>
    <Head title="Detail Pembayaran" />
    <div class="w-full space-y-5">
        <header>
            <Link href="/member/payments" class="mb-3 inline-flex items-center gap-2 text-sm font-semibold text-slate-500 transition hover:text-emerald-700">
                <ArrowLeft class="size-4" /> Kembali ke pembayaran
            </Link>
            <p class="text-xs font-bold uppercase tracking-[.18em] text-emerald-700">Riwayat transaksi</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Detail Pembayaran</h1>
            <p class="mt-1 text-sm text-slate-500">Informasi produk dan transaksi dalam satu ringkasan.</p>
        </header>

        <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4 bg-[#001428] px-5 py-5 text-white sm:px-7 sm:py-6">
                <div>
                    <p class="text-sm font-medium text-slate-300">Total pembayaran</p>
                    <p class="mt-1.5 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ currency(payment.amount) }}</p>
                </div>
                <span class="inline-flex items-center rounded-full px-3 py-1.5 text-xs font-bold" :class="statusClass(payment.cancelled_at ? 'cancelled' : payment.payment_status)">
                    {{ payment.cancelled_at ? 'Dibatalkan' : statusLabel(payment.payment_status) }}
                </span>
            </div>

            <div class="grid divide-y divide-slate-100 md:grid-cols-[minmax(0,1.2fr)_minmax(280px,.8fr)] md:divide-x md:divide-y-0">
                <section class="min-w-0 p-5 sm:p-7">
                    <div class="flex items-center gap-2">
                        <CreditCard class="size-4 text-emerald-700" />
                        <h2 class="text-sm font-bold text-slate-900">Produk yang dibeli</h2>
                    </div>
                    <div v-if="payment.purchased_items?.length" class="mt-4 divide-y divide-slate-100">
                        <div v-for="(item, index) in payment.purchased_items" :key="index" class="py-4 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ item.type }}</p>
                                    <h3 class="mt-1 font-bold text-slate-900">{{ item.name }}</h3>
                                </div>
                                <span v-if="item.detail" class="shrink-0 rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">{{ item.detail }}</span>
                            </div>
                            <div v-if="item.sport || item.trainer" class="mt-2 flex flex-wrap gap-x-4 gap-y-1.5 text-sm text-slate-500">
                                <span v-if="item.sport" class="inline-flex items-center gap-1.5"><MapPin class="size-3.5" />{{ item.sport }}</span>
                                <span v-if="item.trainer" class="inline-flex items-center gap-1.5"><UserRound class="size-3.5" />{{ item.trainer }}</span>
                            </div>
                        </div>
                    </div>
                    <div v-else-if="payment.class_details" class="mt-4">
                        <h3 class="font-bold text-slate-900">{{ payment.class_details.name || 'Kelas' }}</h3>
                        <div class="mt-3 space-y-2 text-sm text-slate-600">
                            <p v-if="payment.class_details.sport" class="flex items-center gap-2"><MapPin class="size-4 text-slate-400" />{{ payment.class_details.sport }}</p>
                            <p class="flex items-center gap-2"><UserRound class="size-4 text-slate-400" />{{ payment.class_details.trainer || 'Trainer belum ditentukan' }}</p>
                            <p class="flex items-center gap-2"><CalendarDays class="size-4 text-slate-400" />{{ classDateLabel(payment.class_details.date) }} · {{ payment.class_details.start_time }}–{{ payment.class_details.end_time }}</p>
                        </div>
                    </div>
                    <p v-else class="mt-4 text-sm text-slate-500">{{ typeLabel(payment.transaction_type) }}</p>

                    <div v-if="payment.class_details && payment.purchased_items?.length" class="mt-5 border-t border-slate-100 pt-4">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Jadwal kelas</p>
                        <p class="mt-2 font-semibold text-slate-800">{{ payment.class_details.name || 'Kelas' }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ classDateLabel(payment.class_details.date) }} · {{ payment.class_details.start_time }}–{{ payment.class_details.end_time }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ payment.class_details.sport || '—' }} · {{ payment.class_details.trainer || 'Trainer belum ditentukan' }}</p>
                    </div>

                    <div v-if="payment.payment_method === 'qris' && payment.can_cancel" class="mt-5 border-t border-slate-100 pt-5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-sm font-bold text-slate-900">Pembayaran QRIS</p>
                                <p class="mt-0.5 text-xs text-slate-500">Pindai kode dengan mobile banking atau dompet digital.</p>
                            </div>
                            <span v-if="payment.qris_expiry_at" class="text-xs text-slate-400">Berlaku sampai {{ dateLabel(payment.qris_expiry_at) }}</span>
                        </div>
                        <div v-if="payment.qris_url" class="mt-4 flex flex-col items-center gap-3 rounded-xl bg-slate-50 p-4">
                            <img :src="payment.qris_url" :alt="'QRIS pembayaran invoice ' + (payment.invoice_number || payment.id)" class="aspect-square w-56 max-w-full object-contain sm:w-64" />
                            <a :href="payment.qris_url" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-emerald-700 underline underline-offset-4">Buka gambar QRIS</a>
                        </div>
                        <p v-else class="mt-3 rounded-lg bg-amber-50 p-3 text-sm leading-5 text-amber-800">
                            {{ payment.payment_error || 'QRIS belum tersedia. Silakan muat ulang halaman beberapa saat lagi.' }}
                        </p>
                    </div>
                </section>

                <section class="min-w-0 bg-slate-50/60 p-5 sm:p-7">
                    <div class="flex items-center gap-2">
                        <FileText class="size-4 text-emerald-700" />
                        <h2 class="text-sm font-bold text-slate-900">Informasi transaksi</h2>
                    </div>
                    <dl class="mt-4 space-y-4">
                        <div class="flex items-start justify-between gap-4"><dt class="text-sm text-slate-500">Invoice</dt><dd class="max-w-[65%] break-all text-right text-sm font-semibold text-slate-800">{{ payment.invoice_number || 'TRX-' + payment.id }}</dd></div>
                        <div class="flex items-center justify-between gap-4"><dt class="text-sm text-slate-500">ID transaksi</dt><dd class="text-sm font-semibold text-slate-800">#{{ payment.id }}</dd></div>
                        <div class="flex items-center justify-between gap-4"><dt class="text-sm text-slate-500">Jenis transaksi</dt><dd class="max-w-[65%] text-right text-sm font-semibold text-slate-800">{{ typeLabel(payment.transaction_type) }}</dd></div>
                        <div class="flex items-center justify-between gap-4"><dt class="text-sm text-slate-500">Metode pembayaran</dt><dd class="text-right text-sm font-semibold text-slate-800">{{ methodLabel(payment.payment_method) }}</dd></div>
                        <div class="flex items-start justify-between gap-4"><dt class="text-sm text-slate-500">Tanggal transaksi</dt><dd class="max-w-[65%] text-right text-sm font-semibold text-slate-800">{{ dateLabel(payment.created_at) }}</dd></div>
                        <div class="flex items-center justify-between gap-4"><dt class="text-sm text-slate-500">Nama pelanggan</dt><dd class="max-w-[65%] text-right text-sm font-semibold text-slate-800">{{ payment.customer_name || '—' }}</dd></div>
                        <div v-if="payment.booking_status" class="flex items-center justify-between gap-4"><dt class="text-sm text-slate-500">Status pesanan</dt><dd class="text-right text-sm font-semibold text-slate-800">{{ statusLabel(payment.booking_status) }}</dd></div>
                    </dl>
                    <div class="mt-5 border-t border-slate-200 pt-4">
                        <p class="text-xs text-slate-500">Total tagihan</p>
                        <p class="mt-1 text-2xl font-extrabold text-slate-900">{{ currency(payment.amount) }}</p>
                    </div>
                    <div v-if="payment.can_cancel" class="mt-5 border-t border-slate-200 pt-5">
                        <p class="text-sm font-bold text-slate-900">Batalkan transaksi</p>
                        <p class="mt-1 text-xs leading-5 text-slate-500">Transaksi dan pendaftaran terkait akan ikut dibatalkan.</p>
                        <Button type="button" variant="destructive" class="mt-3 w-full" @click="cancelDialogOpen = true">
                            <XCircle class="size-4" /> Batalkan pembayaran
                        </Button>

                        <Dialog v-model:open="cancelDialogOpen">
                            <DialogContent class="sm:max-w-md">
                                <DialogHeader>
                                    <DialogTitle>Batalkan pembayaran?</DialogTitle>
                                    <DialogDescription>
                                        Transaksi ini beserta pendaftaran kelas atau paket yang terkait akan ikut dibatalkan. Tindakan ini tidak dapat dibatalkan kembali.
                                    </DialogDescription>
                                </DialogHeader>
                                <DialogFooter class="gap-2">
                                    <DialogClose as-child>
                                        <Button type="button" variant="outline" :disabled="cancelling">Kembali</Button>
                                    </DialogClose>
                                    <Button type="button" variant="destructive" :disabled="cancelling" @click="cancelPayment">
                                        {{ cancelling ? "Memproses..." : "Ya, batalkan" }}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    </div>
                </section>
            </div>
        </article>
    </div>
</template>
