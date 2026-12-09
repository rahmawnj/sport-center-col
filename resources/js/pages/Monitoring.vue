<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Activity, CalendarDays, CheckCircle2, Clock3, MapPin, Receipt, RefreshCw } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';

type Court = {
    id: number; name: string; sport: string | null; status: string;
    in_use: boolean; current: { customer: string; start_time: string; end_time: string } | null;
};
type Booking = { id: number; court: string | null; customer: string; start_time: string; end_time: string; status: string };
type TransactionItem = {
    id: number; invoice_number: string | null; customer: string; amount: number;
    payment_status: string; created_at: string | null;
};
type ClassItem = {
    id: number; class_name: string; sport: string | null; trainer: string | null;
    customer: string; start_time: string; end_time: string; status: string;
    payment_status: string | null; invoice_number: string | null;
};
const props = defineProps<{
    generatedAt: string;
    courtMonitor: Court[];
    bookings: Booking[];
    todaysClasses: ClassItem[];
    recentTransactions: TransactionItem[];
}>();

const refreshing = ref(false);
let poller: ReturnType<typeof setInterval> | undefined;
const usedCourts = computed(() => props.courtMonitor.filter(item => item.in_use).length);
const availableCourts = computed(() => props.courtMonitor.filter(item => item.status === 'available' && !item.in_use).length);
const unitsBySport = computed(() => {
    const groups = new Map<string, Court[]>();
    for (const unit of props.courtMonitor) {
        const sportName = unit.sport?.trim() || 'Olahraga lainnya';
        const items = groups.get(sportName) ?? [];
        items.push(unit);
        groups.set(sportName, items);
    }

    return Array.from(groups, ([sport, units]) => ({
        sport,
        units,
        inUse: units.filter(unit => unit.in_use).length,
        available: units.filter(unit => unit.status === 'available' && !unit.in_use).length,
    })).sort((a, b) => a.sport.localeCompare(b.sport, 'id'));
});
const currentDateLabel = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date());
const paymentLabel = (status: string | null) => ({
    fully_paid: 'Lunas', dp_paid: 'DP dibayar', unpaid: 'Belum dibayar',
}[status ?? ''] ?? status ?? '—');
const statusLabel = (status: string) => ({
    pending: 'Menunggu', confirmed: 'Terkonfirmasi', completed: 'Selesai',
    cancelled: 'Dibatalkan', attended: 'Hadir',
}[status] ?? status);
const statusClass = (status: string) => ({
    pending: 'bg-amber-500/10 text-amber-600',
    confirmed: 'bg-emerald-500/10 text-emerald-600',
    completed: 'bg-sky-500/10 text-sky-600',
    cancelled: 'bg-rose-500/10 text-rose-600',
    fully_paid: 'bg-emerald-500/10 text-emerald-600',
    unpaid: 'bg-amber-500/10 text-amber-600',
    dp_paid: 'bg-sky-500/10 text-sky-600',
}[status] ?? 'bg-muted text-muted-foreground');

function refresh() {
    if (refreshing.value) return;
    refreshing.value = true;
    router.reload({
        only: ['generatedAt', 'courtMonitor', 'bookings', 'todaysClasses', 'recentTransactions'],
        onFinish: () => { refreshing.value = false; },
    });
}

onMounted(() => { poller = setInterval(refresh, 10000); });
onUnmounted(() => { if (poller) clearInterval(poller); });
</script>

<template>
    <Head title="Monitoring" />
    <div class="space-y-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-emerald-600">
                    <span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-500 opacity-50"></span><span class="relative inline-flex size-2 rounded-full bg-emerald-500"></span></span>
                    MONITORING OPERASIONAL
                </div>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight">Monitoring</h1>
                <p class="mt-1 text-sm text-muted-foreground">Pantau kondisi unit dan aktivitas operasional hari ini secara langsung.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="rounded-xl border bg-card px-4 py-2.5">
                    <p class="text-[11px] text-muted-foreground">Hari operasional</p>
                    <p class="text-sm font-semibold capitalize">{{ currentDateLabel }}</p>
                </div>
                <div class="flex items-center gap-3 rounded-xl border bg-card px-3 py-2.5">
                    <div class="text-right">
                        <p class="text-[11px] text-muted-foreground">Update terakhir</p>
                        <p class="font-mono text-sm font-semibold">{{ generatedAt }}</p>
                    </div>
                    <button type="button" @click="refresh" class="inline-flex size-9 items-center justify-center rounded-lg border hover:bg-muted" :disabled="refreshing" title="Perbarui sekarang">
                        <RefreshCw class="size-4" :class="{ 'animate-spin': refreshing }" />
                    </button>
                </div>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border bg-card p-4">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Unit sedang digunakan</span><Activity class="size-4 text-emerald-600" /></div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">{{ usedCourts }}<span class="text-base font-normal text-muted-foreground"> / {{ courtMonitor.length }}</span></p>
                <p class="mt-1 text-xs text-muted-foreground">{{ availableCourts }} unit tersedia saat ini</p>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Booking hari ini</span><Clock3 class="size-4" /></div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">{{ bookings.length }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Jadwal pemesanan aktif hari ini</p>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Peserta kelas hari ini</span><CalendarDays class="size-4" /></div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">{{ todaysClasses.length }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Peserta terdaftar pada seluruh sesi</p>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Transaksi terbaru</span><Receipt class="size-4" /></div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">{{ recentTransactions.length }}</p>
                <p class="mt-1 text-xs text-muted-foreground">8 aktivitas transaksi terakhir hari ini</p>
            </div>
        </div>

        <section class="rounded-2xl border bg-card p-5 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <div><h2 class="font-semibold">Status unit saat ini</h2><p class="text-xs text-muted-foreground">Pantau unit yang sedang digunakan, tersedia, atau tidak tersedia.</p></div>
                <span class="rounded-full bg-emerald-500/10 px-3 py-1 text-xs font-medium text-emerald-600">{{ usedCourts }} unit sedang digunakan</span>
            </div>
            <div v-if="unitsBySport.length" class="mt-5 space-y-5">
                <section v-for="group in unitsBySport" :key="group.sport" class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-2">
                        <h3 class="font-semibold">{{ group.sport }}</h3>
                        <div class="flex items-center gap-3 text-xs text-muted-foreground">
                            <span>{{ group.units.length }} unit</span>
                            <span class="text-emerald-600">{{ group.inUse }} digunakan</span>
                            <span>{{ group.available }} tersedia</span>
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        <article v-for="court in group.units" :key="court.id" class="rounded-xl border p-4" :class="court.in_use ? 'border-emerald-500/40 bg-emerald-500/[0.04]' : ''">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0"><p class="truncate font-semibold">{{ court.name }}</p></div>
                                <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold" :class="court.in_use ? 'bg-emerald-500/10 text-emerald-600' : (court.status === 'available' ? 'bg-muted text-muted-foreground' : 'bg-rose-500/10 text-rose-600')">{{ court.in_use ? 'Sedang dipakai' : (court.status === 'available' ? 'Tersedia' : court.status) }}</span>
                            </div>
                            <div v-if="court.current" class="mt-4 border-t pt-3">
                                <p class="text-sm font-medium">{{ court.current.customer }}</p>
                                <p class="mt-1 font-mono text-xs text-muted-foreground">{{ court.current.start_time }} – {{ court.current.end_time }}</p>
                            </div>
                        </article>
                    </div>
                </section>
            </div>
            <p v-else class="py-8 text-center text-sm text-muted-foreground">Belum ada data unit.</p>
</section>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="mb-4"><h2 class="font-semibold">Jadwal booking hari ini</h2><p class="text-xs text-muted-foreground">Urutan jadwal pemesanan dari paling awal.</p></div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b text-left text-muted-foreground"><tr><th class="pb-3 pr-3 font-medium">Waktu</th><th class="pb-3 pr-3 font-medium">Unit</th><th class="pb-3 pr-3 font-medium">Pelanggan</th><th class="pb-3 font-medium">Status</th></tr></thead>
                        <tbody class="divide-y">
                            <tr v-for="booking in bookings" :key="booking.id"><td class="whitespace-nowrap py-3 pr-3 font-mono text-xs">{{ booking.start_time }}–{{ booking.end_time }}</td><td class="py-3 pr-3">{{ booking.court || '—' }}</td><td class="py-3 pr-3">{{ booking.customer }}</td><td class="py-3"><span class="rounded-full px-2 py-1 text-xs" :class="statusClass(booking.status)">{{ statusLabel(booking.status) }}</span></td></tr>
                            <tr v-if="!bookings.length"><td colspan="4" class="py-8 text-center text-muted-foreground">Belum ada jadwal booking hari ini.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="mb-4"><h2 class="font-semibold">Jadwal kelas hari ini</h2><p class="text-xs text-muted-foreground">Peserta dan sesi kelas yang berlangsung hari ini.</p></div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b text-left text-muted-foreground"><tr><th class="pb-3 pr-3 font-medium">Waktu</th><th class="pb-3 pr-3 font-medium">Kelas / peserta</th><th class="pb-3 font-medium">Status</th></tr></thead>
                        <tbody class="divide-y">
                            <tr v-for="item in todaysClasses" :key="item.id"><td class="whitespace-nowrap py-3 pr-3 font-mono text-xs">{{ item.start_time }}–{{ item.end_time }}</td><td class="py-3 pr-3"><p class="font-medium">{{ item.class_name }} · {{ item.customer }}</p><p class="text-xs text-muted-foreground">{{ item.sport || '—' }} · {{ item.trainer || 'Trainer belum ditentukan' }}</p></td><td class="py-3"><span class="rounded-full px-2 py-1 text-xs" :class="statusClass(item.status)">{{ statusLabel(item.status) }}</span></td></tr>
                            <tr v-if="!todaysClasses.length"><td colspan="3" class="py-8 text-center text-muted-foreground">Belum ada jadwal kelas hari ini.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        
        <section class="rounded-2xl border bg-card p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div><h2 class="font-semibold">Aktivitas transaksi terbaru</h2><p class="text-xs text-muted-foreground">8 transaksi terakhir yang tercatat hari ini.</p></div>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-3 py-1 text-xs font-medium text-primary"><Receipt class="size-3.5" /> {{ recentTransactions.length }} transaksi</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="pb-3 pr-3 font-medium">Waktu</th><th class="pb-3 pr-3 font-medium">Invoice</th><th class="pb-3 pr-3 font-medium">Pelanggan</th><th class="pb-3 pr-3 text-right font-medium">Total</th><th class="pb-3 font-medium">Pembayaran</th></tr></thead>
                    <tbody class="divide-y">
                        <tr v-for="transaction in recentTransactions" :key="transaction.id">
                            <td class="whitespace-nowrap py-3 pr-3 font-mono text-xs">{{ transaction.created_at || '—' }}</td>
                            <td class="whitespace-nowrap py-3 pr-3 text-xs font-medium">{{ transaction.invoice_number || ('#' + transaction.id) }}</td>
                            <td class="py-3 pr-3">{{ transaction.customer }}</td>
                            <td class="whitespace-nowrap py-3 pr-3 text-right font-semibold tabular-nums">{{ new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(transaction.amount) }}</td>
                            <td class="py-3"><span class="rounded-full px-2 py-1 text-xs" :class="statusClass(transaction.payment_status)">{{ paymentLabel(transaction.payment_status) }}</span></td>
                        </tr>
                        <tr v-if="!recentTransactions.length"><td colspan="5" class="py-8 text-center text-muted-foreground">Belum ada transaksi hari ini.</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <p class="flex items-center justify-center gap-2 text-center text-xs text-muted-foreground"><CheckCircle2 class="size-3.5 text-emerald-600" /> Data diperbarui otomatis setiap 10 detik. Pembaruan terakhir {{ generatedAt }}.</p>
    </div>
</template>
