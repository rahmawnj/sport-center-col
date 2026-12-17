<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Activity, CalendarRange, CheckCircle2, CircleDollarSign, Clock3, CreditCard, Receipt, RotateCcw, TrendingUp } from '@lucide/vue';
import { computed, ref } from 'vue';

type Summary = { transaction_count: number; revenue: number; average_transaction: number };
type CategoryRow = { type: string; label: string; transaction_count: number; revenue: number };
type DailyRow = { date: string; transaction_count: number; revenue: number };
type PaymentMethod = { method: string; label: string; transaction_count: number; revenue: number };
const props = defineProps<{
    summary: Summary;
    categoryRows: CategoryRow[];
    dailyRows: DailyRow[];
    paymentMethods: PaymentMethod[];
    filters: { from: string | null; to: string | null; group_by: 'day' | 'month' };
}>();

const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');
const groupBy = ref<'day' | 'month'>(props.filters.group_by ?? 'day');
const hoveredTransactionIndex = ref<number | null>(null);
const hoveredRevenueIndex = ref<number | null>(null);
const rangeOpen = ref(false);
const rangeStart = ref(from.value);
const rangeEnd = ref(to.value);
const datePresets = [
    { value: 'today', label: 'Hari ini' },
    { value: '7days', label: '7 hari terakhir' },
    { value: '30days', label: '30 hari terakhir' },
    { value: 'month', label: 'Bulan ini' },
    { value: 'year', label: 'Tahun ini' },
] as const;

function parseDate(value: string) {
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day);
}
function toISO(date: Date) {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}
function monthStart(value: string | Date) {
    const date = typeof value === 'string' ? parseDate(value) : value;
    return new Date(date.getFullYear(), date.getMonth(), 1);
}
const viewMonth = ref(monthStart(from.value || to.value || new Date()));
const monthViews = computed(() => [0, 1].map((offset) => {
    const month = new Date(viewMonth.value.getFullYear(), viewMonth.value.getMonth() + offset, 1);
    const firstDay = new Date(month.getFullYear(), month.getMonth(), 1);
    const mondayOffset = (firstDay.getDay() + 6) % 7;
    const gridStart = new Date(firstDay);
    gridStart.setDate(firstDay.getDate() - mondayOffset);
    const days = Array.from({ length: 42 }, (_, index) => {
        const date = new Date(gridStart);
        date.setDate(gridStart.getDate() + index);
        return { value: toISO(date), day: date.getDate(), inMonth: date.getMonth() === month.getMonth() };
    });
    return {
        key: `${month.getFullYear()}-${month.getMonth()}`,
        title: new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(month),
        days,
    };
}));
const rangeLabel = computed(() => {
    if (!from.value && !to.value) return 'Semua riwayat';
    return `${formatDate(from.value)} – ${formatDate(to.value)}`;
});
function formatDate(value: string) {
    if (!value) return 'Pilih tanggal';
    return new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }).format(parseDate(value));
}
function shiftMonths(amount: number) {
    viewMonth.value = new Date(viewMonth.value.getFullYear(), viewMonth.value.getMonth() + amount, 1);
}
function isInRange(value: string) {
    return !!rangeStart.value && !!rangeEnd.value && value >= rangeStart.value && value <= rangeEnd.value;
}
function isRangeEdge(value: string) {
    return value === rangeStart.value || value === rangeEnd.value;
}
function applyFilter() {
    router.get('/admin', { from: from.value || undefined, to: to.value || undefined, group_by: groupBy.value }, {
        preserveState: true, preserveScroll: true, replace: true,
    });
}
function chooseDay(value: string) {
    if (!rangeStart.value || rangeEnd.value) {
        rangeStart.value = value;
        rangeEnd.value = '';
        return;
    }
    if (value < rangeStart.value) {
        rangeStart.value = value;
        rangeEnd.value = '';
        return;
    }
    rangeEnd.value = value;
    from.value = rangeStart.value;
    to.value = rangeEnd.value;
    rangeOpen.value = false;
    applyFilter();
}
function applyPreset(preset: 'today' | '7days' | '30days' | 'month' | 'year') {
    const end = new Date();
    const start = new Date(end);
    if (preset === '7days') start.setDate(end.getDate() - 6);
    if (preset === '30days') start.setDate(end.getDate() - 29);
    if (preset === 'month') start.setDate(1);
    if (preset === 'year') {
        start.setMonth(0, 1);
    }
    from.value = toISO(start);
    to.value = toISO(end);
    rangeStart.value = from.value;
    rangeEnd.value = to.value;
    viewMonth.value = monthStart(from.value);
    rangeOpen.value = false;
    applyFilter();
}
function resetFilter() {
    const end = new Date();
    const start = new Date(end);
    start.setDate(end.getDate() - 6);
    from.value = toISO(start);
    to.value = toISO(end);
    rangeStart.value = from.value;
    rangeEnd.value = to.value;
    viewMonth.value = monthStart(from.value);
    rangeOpen.value = false;
    groupBy.value = 'day';
    router.get('/admin', { from: from.value, to: to.value, group_by: 'day' }, {
        preserveState: true, preserveScroll: true, replace: true,
    });
}

const formatBucket = (value: string) => groupBy.value === 'month'
    ? new Intl.DateTimeFormat('id-ID', { month: 'short', year: 'numeric' }).format(parseDate(value))
    : new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short' }).format(parseDate(value));
const formatIDR = (value: number) => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
}).format(value);
const peakRevenueRow = computed(() => props.dailyRows.reduce<DailyRow | null>((peak, row) => {
    if (!peak || row.revenue > peak.revenue) return row;
    return peak;
}, null));
const peakRevenuePeriod = computed(() => {
    if (!peakRevenueRow.value) return '';
    return groupBy.value === 'day'
        ? new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }).format(parseDate(peakRevenueRow.value.date))
        : new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(parseDate(peakRevenueRow.value.date));
});
const maxRevenue = computed(() => Math.max(1, ...props.dailyRows.map(row => row.revenue)));
const maxCount = computed(() => Math.max(1, ...props.dailyRows.map(row => row.transaction_count)));
const maxCategoryRevenue = computed(() => Math.max(1, ...props.categoryRows.map(row => row.revenue)));
const totalCategoryCount = computed(() => props.categoryRows.reduce((sum, row) => sum + row.transaction_count, 0));
const totalMethodRevenue = computed(() => props.paymentMethods.reduce((sum, row) => sum + row.revenue, 0));
const methodColors = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#64748b'];
const paymentDonutStyle = computed(() => {
    if (!totalMethodRevenue.value) return { background: 'conic-gradient(#e5e7eb 0deg 360deg)' };
    let cursor = 0;
    const stops = props.paymentMethods.map((method, index) => {
        const start = cursor;
        cursor += method.revenue / totalMethodRevenue.value * 360;
        return methodColors[index % methodColors.length] + ' ' + start + 'deg ' + cursor + 'deg';
    });
    return { background: 'conic-gradient(' + stops.join(', ') + ')' };
});
const paymentMethodDetails = computed(() => props.paymentMethods.map((method, index) => ({
    ...method,
    color: methodColors[index % methodColors.length],
    percentage: totalMethodRevenue.value ? method.revenue / totalMethodRevenue.value * 100 : 0,
})));
const periodLabel = computed(() => from.value || to.value ? `${formatDate(from.value)} – ${formatDate(to.value)}` : 'Seluruh periode');
</script>

<template>
    <Head title="Dashboard" />
    <div class="space-y-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-primary">
                    <span class="size-2 rounded-full bg-primary"></span> Laporan penjualan
                </div>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight">Dashboard</h1>
                <p class="mt-1 text-sm text-muted-foreground">Analisis pemasukan, transaksi, dan performa setiap layanan.</p>
            </div>
            <span class="inline-flex items-center gap-2 rounded-full bg-emerald-500/10 px-3 py-1.5 text-xs font-medium text-emerald-600">
                <CheckCircle2 class="size-3.5" /> Hanya transaksi lunas & terverifikasi
            </span>
        </div>

        <section class="rounded-2xl border bg-card p-4 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2"><CalendarRange class="size-4 text-muted-foreground" /><h2 class="text-sm font-semibold">Rentang laporan</h2></div>
                    <div class="mt-2 inline-flex rounded-lg border bg-muted/40 p-1">
                        <button type="button" class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors" :class="groupBy === 'day' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="groupBy = 'day'; applyFilter()">Per hari</button>
                        <button type="button" class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors" :class="groupBy === 'month' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="groupBy = 'month'; applyFilter()">Per bulan</button>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <div class="relative">
                        <button type="button" class="inline-flex h-10 items-center gap-2 rounded-lg border bg-background px-3 text-sm hover:bg-muted" :aria-expanded="rangeOpen" @click="rangeOpen = !rangeOpen">
                            <CalendarRange class="size-4" /> {{ rangeLabel }}
                        </button>
                        <div v-if="rangeOpen" class="absolute right-0 z-30 mt-2 w-[min(680px,calc(100vw-2.5rem))] rounded-xl border bg-popover p-4 text-popover-foreground shadow-xl">
                            <div class="mb-3 flex items-center justify-between gap-3">
                                <p class="text-sm font-medium">{{ rangeLabel }}</p>
                                <button type="button" class="text-xs font-medium text-primary hover:underline" @click="resetFilter">Hapus rentang</button>
                            </div>
                            <div class="mb-4 flex flex-wrap gap-2">
                                <button v-for="preset in datePresets" :key="preset.value" type="button" class="rounded-md border px-3 py-1.5 text-xs hover:bg-muted" @click="applyPreset(preset.value)">{{ preset.label }}</button>
                            </div>
                            <div class="mb-3 flex items-center justify-between">
                                <button type="button" class="rounded-md border px-2.5 py-1 text-sm hover:bg-muted" aria-label="Bulan sebelumnya" @click="shiftMonths(-1)">‹</button>
                                <p class="text-xs text-muted-foreground">Pilih tanggal awal, lalu tanggal akhir</p>
                                <button type="button" class="rounded-md border px-2.5 py-1 text-sm hover:bg-muted" aria-label="Bulan berikutnya" @click="shiftMonths(1)">›</button>
                            </div>
                            <div class="grid gap-5 sm:grid-cols-2">
                                <div v-for="month in monthViews" :key="month.key" class="min-w-0">
                                    <p class="mb-3 text-center text-sm font-semibold capitalize">{{ month.title }}</p>
                                    <div class="mb-1 grid grid-cols-7 text-center text-xs text-muted-foreground">
                                        <span v-for="day in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="day" class="py-1">{{ day }}</span>
                                    </div>
                                    <div class="grid grid-cols-7 gap-y-1">
                                        <button v-for="day in month.days" :key="day.value" type="button" class="mx-auto flex size-8 items-center justify-center rounded-full text-xs transition-colors" :class="[!day.inMonth ? 'text-muted-foreground/40' : 'hover:bg-muted', isInRange(day.value) ? 'rounded-none bg-primary/10 text-primary' : '', isRangeEdge(day.value) ? 'rounded-full bg-primary text-primary-foreground hover:bg-primary' : '']" @click="chooseDay(day.value)">{{ day.day }}</button>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-4 border-t pt-3 text-xs text-muted-foreground">{{ rangeStart ? formatDate(rangeStart) : 'Tanggal awal' }} – {{ rangeEnd ? formatDate(rangeEnd) : 'Tanggal akhir' }}</div>
                        </div>
                    </div>
                    <button type="button" class="inline-flex size-10 items-center justify-center rounded-lg border hover:bg-muted" title="Reset filter" @click="resetFilter"><RotateCcw class="size-4" /></button>
                </div>
            </div>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-2xl border bg-card p-4 shadow-sm">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Total pemasukan</span><CircleDollarSign class="size-4 text-emerald-600" /></div>
                <p class="mt-3 text-2xl font-semibold tabular-nums">{{ formatIDR(summary.revenue) }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Dari transaksi yang sudah lunas</p>
            </article>
            <article class="rounded-2xl border bg-card p-4 shadow-sm">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Jumlah transaksi</span><Receipt class="size-4 text-sky-600" /></div>
                <p class="mt-3 text-2xl font-semibold tabular-nums">{{ summary.transaction_count.toLocaleString('id-ID') }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Transaksi berhasil terverifikasi</p>
            </article>
            <article class="rounded-2xl border bg-card p-4 shadow-sm">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Rata-rata transaksi</span><TrendingUp class="size-4 text-violet-600" /></div>
                <p class="mt-3 text-2xl font-semibold tabular-nums">{{ formatIDR(summary.average_transaction) }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Rata-rata nilai per transaksi</p>
            </article>
            <article class="rounded-2xl border bg-card p-4 shadow-sm">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Kategori terjual</span><Activity class="size-4 text-amber-600" /></div>
                <p class="mt-3 text-2xl font-semibold tabular-nums">{{ categoryRows.filter(row => row.transaction_count > 0).length }} <span class="text-sm font-normal text-muted-foreground">/ 4 kategori</span></p>
                <p class="mt-1 text-xs text-muted-foreground">{{ totalCategoryCount.toLocaleString('id-ID') }} transaksi dari semua layanan</p>
            </article>
        </section>

        <section class="grid gap-4 xl:grid-cols-2">
            <article class="min-w-0 rounded-2xl border bg-card p-5 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">Jumlah transaksi</h2>
                        <p class="mt-1 text-xs text-muted-foreground">Total transaksi lunas {{ groupBy === 'day' ? 'per hari' : 'per bulan' }}.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary">
                        <i class="size-2 rounded-sm bg-primary"></i> Transaksi
                    </span>
                </div>
                <div v-if="dailyRows.length" class="mt-5 overflow-x-auto" @mouseleave="hoveredTransactionIndex = null">
                    <div class="relative flex min-w-max items-end gap-3 border-b pb-3" style="height: 230px">
                        <div v-for="(row, index) in dailyRows" :key="row.date"
                            class="group relative flex h-full w-16 cursor-crosshair flex-col items-center justify-end gap-2"
                            @mouseenter="hoveredTransactionIndex = index">
                            <div class="relative flex h-[178px] w-full items-end justify-center">
                                <div v-if="hoveredTransactionIndex === index" class="pointer-events-none absolute inset-y-0 left-1/2 z-0 -translate-x-1/2 border-l border-dashed border-primary/70"></div>
                                <div class="relative z-10 w-7 rounded-t-md transition-all duration-150"
                                    :class="hoveredTransactionIndex === index ? 'bg-primary shadow-[0_0_0_3px] shadow-primary/15' : 'bg-primary/75 group-hover:bg-primary'"
                                    :style="{ height: Math.max(3, row.transaction_count / maxCount * 170) + 'px' }"></div>
                            </div>
                            <span class="text-[10px] transition-colors" :class="hoveredTransactionIndex === index ? 'font-semibold text-primary' : 'text-muted-foreground'">{{ formatBucket(row.date) }}</span>
                        </div>
                        <div v-if="hoveredTransactionIndex !== null && dailyRows[hoveredTransactionIndex]" class="pointer-events-none absolute top-1 z-20 w-52 -translate-x-1/2 rounded-xl border bg-popover p-3 text-popover-foreground shadow-xl" :style="{ left: Math.min(88, Math.max(12, (hoveredTransactionIndex + 0.5) / dailyRows.length * 100)) + '%' }">
                            <p class="text-xs font-semibold">{{ formatDate(dailyRows[hoveredTransactionIndex].date) }}</p>
                            <div class="mt-2 flex items-center justify-between gap-3 text-xs">
                                <span class="text-muted-foreground">Jumlah transaksi</span>
                                <strong class="tabular-nums">{{ dailyRows[hoveredTransactionIndex].transaction_count.toLocaleString('id-ID') }}</strong>
                            </div>
                            <div class="mt-1 flex items-center justify-between gap-3 text-xs">
                                <span class="text-muted-foreground">Pemasukan</span>
                                <strong class="tabular-nums">{{ formatIDR(dailyRows[hoveredTransactionIndex].revenue) }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <div v-else class="py-12 text-center text-sm text-muted-foreground">
                    <Receipt class="mx-auto mb-2 size-8 opacity-40" />Belum ada transaksi pada periode ini.
                </div>
                <div v-if="dailyRows.length" class="mt-4 rounded-xl bg-muted/40 p-3">
                    <p class="text-xs text-muted-foreground">{{ groupBy === 'day' ? 'Transaksi terbanyak dalam satu hari' : 'Transaksi terbanyak dalam satu bulan' }}</p>
                    <p class="mt-1 font-semibold">{{ Math.max(...dailyRows.map(row => row.transaction_count)) }} transaksi</p>
                </div>
            </article>

            <article class="min-w-0 rounded-2xl border bg-card p-5 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">Pemasukan</h2>
                        <p class="mt-1 text-xs text-muted-foreground">Pergerakan nominal pemasukan {{ groupBy === 'day' ? 'per hari' : 'per bulan' }}.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-medium text-emerald-600">
                        <i class="size-2 rounded-full bg-emerald-500"></i> Rupiah
                    </span>
                </div>
                <div v-if="dailyRows.length" class="mt-5 overflow-x-auto">
                    <div class="min-w-[560px]">
                        <div class="relative h-[178px] border-b" @mouseleave="hoveredRevenueIndex = null">
                            <div class="absolute inset-x-0 top-0 border-t border-dashed"></div>
                            <div class="absolute inset-x-0 top-1/2 border-t border-dashed"></div>
                            <div v-if="hoveredRevenueIndex !== null && dailyRows[hoveredRevenueIndex]" class="pointer-events-none absolute top-0 z-20 w-56 -translate-x-1/2 rounded-xl border bg-popover p-3 text-popover-foreground shadow-xl"
                                :style="{ left: Math.min(84, Math.max(16, dailyRows.length === 1 ? 50 : hoveredRevenueIndex / (dailyRows.length - 1) * 100)) + '%' }">
                                <p class="text-xs font-semibold">{{ formatDate(dailyRows[hoveredRevenueIndex].date) }}</p>
                                <p class="mt-1 text-base font-bold tabular-nums text-emerald-600">{{ formatIDR(dailyRows[hoveredRevenueIndex].revenue) }}</p>
                                <p class="mt-1 text-xs text-muted-foreground">{{ dailyRows[hoveredRevenueIndex].transaction_count.toLocaleString('id-ID') }} transaksi berhasil</p>
                            </div>
                            <svg viewBox="0 0 900 178" preserveAspectRatio="none" class="h-full w-full overflow-visible">
                                <polyline
                                    :points="dailyRows.map((row, index) => {
                                        const x = dailyRows.length === 1 ? 450 : 24 + index * (852 / (dailyRows.length - 1));
                                        const y = 158 - (row.revenue / maxRevenue) * 140;
                                        return x + ',' + y;
                                    }).join(' ')"
                                    fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"
                                    class="text-emerald-500"
                                />
                                <line v-if="hoveredRevenueIndex !== null"
                                    :x1="dailyRows.length === 1 ? 450 : 24 + hoveredRevenueIndex * (852 / (dailyRows.length - 1))"
                                    :x2="dailyRows.length === 1 ? 450 : 24 + hoveredRevenueIndex * (852 / (dailyRows.length - 1))"
                                    y1="0" y2="178" stroke="currentColor" stroke-width="1.5" stroke-dasharray="5 5"
                                    class="text-emerald-500" />
                                <circle v-for="(row, index) in dailyRows" :key="row.date"
                                    :cx="dailyRows.length === 1 ? 450 : 24 + index * (852 / (dailyRows.length - 1))"
                                    :cy="158 - (row.revenue / maxRevenue) * 140"
                                    :r="hoveredRevenueIndex === index ? 7 : 4"
                                    fill="currentColor" stroke="var(--card)" :stroke-width="hoveredRevenueIndex === index ? 3 : 2"
                                    class="cursor-crosshair text-emerald-500 transition-all"
                                    @mouseenter="hoveredRevenueIndex = index">
                                    <title>{{ formatDate(row.date) }}: {{ formatIDR(row.revenue) }}</title>
                                </circle>
                            </svg>
                        </div>
                        <div class="mt-3 flex justify-between gap-2">
                            <span v-for="row in dailyRows" :key="row.date" class="min-w-0 text-[10px] text-muted-foreground">
                                {{ formatDate(row.date).split(' ').slice(0, 2).join(' ') }}
                            </span>
                        </div>
                    </div>
                </div>
                <div v-else class="py-12 text-center text-sm text-muted-foreground">
                    <CircleDollarSign class="mx-auto mb-2 size-8 opacity-40" />Belum ada pemasukan pada periode ini.
                </div>
                <div v-if="peakRevenueRow" class="mt-4 rounded-xl bg-muted/40 p-3">
                    <p class="text-xs text-muted-foreground">{{ groupBy === 'day' ? 'Pemasukan tertinggi dalam satu hari' : 'Pemasukan tertinggi dalam satu bulan' }}</p>
                    <p class="mt-1 font-semibold">{{ formatIDR(peakRevenueRow.revenue) }}</p>
                    <p class="mt-1 text-xs text-muted-foreground">Terjadi pada {{ peakRevenuePeriod }}</p>
                </div>
            </article>
        </section>

        <section class="space-y-3">
            <div><h2 class="font-semibold">Performa per kategori layanan</h2><p class="text-xs text-muted-foreground">Pemasukan dan jumlah transaksi dipisahkan agar tiap layanan bisa dibandingkan.</p></div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <article v-for="item in categoryRows" :key="item.type" class="rounded-2xl border bg-card p-4 shadow-sm">
                    <div class="flex items-center justify-between gap-2"><p class="text-sm font-semibold">{{ item.label }}</p><span class="rounded-full bg-muted px-2 py-1 text-[10px] font-medium">{{ item.transaction_count }} transaksi</span></div>
                    <p class="mt-4 text-xl font-semibold tabular-nums">{{ formatIDR(item.revenue) }}</p>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-muted"><div class="h-full rounded-full bg-primary" :style="{ width: (item.revenue / maxCategoryRevenue * 100) + '%' }"></div></div>
                    <p class="mt-2 text-xs text-muted-foreground">{{ summary.revenue ? (item.revenue / summary.revenue * 100).toFixed(1) : '0.0' }}% dari total pemasukan</p>
                </article>
            </div>
        </section>

        <section class="grid gap-4 xl:grid-cols-2">
            <div class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="flex items-center gap-2"><CreditCard class="size-4 text-primary" /><div><h2 class="font-semibold">Pemasukan berdasarkan metode</h2><p class="text-xs text-muted-foreground">Kontribusi metode pembayaran yang sudah lunas.</p></div></div>
                <div v-if="paymentMethods.length" class="mt-5 grid items-center gap-6 sm:grid-cols-[minmax(180px,220px)_1fr]">
                    <div class="relative mx-auto aspect-square w-full max-w-[220px] rounded-full" :style="paymentDonutStyle">
                        <div class="absolute inset-[22%] flex flex-col items-center justify-center rounded-full bg-card text-center">
                            <span class="text-xs text-muted-foreground">Total pemasukan</span>
                            <strong class="mt-1 text-sm font-bold tabular-nums">{{ formatIDR(totalMethodRevenue) }}</strong>
                        </div>
                    </div>
                    <div class="space-y-4">
                        <div v-for="method in paymentMethodDetails" :key="method.method" class="flex items-start justify-between gap-3 text-sm">
                            <div class="flex min-w-0 items-start gap-2.5">
                                <span class="mt-1.5 size-3 shrink-0 rounded-sm" :style="{ backgroundColor: method.color }"></span>
                                <div class="min-w-0"><p class="font-medium">{{ method.label }}</p><p class="mt-0.5 text-xs text-muted-foreground">{{ method.transaction_count }} transaksi · {{ method.percentage.toFixed(1) }}%</p></div>
                            </div>
                            <strong class="shrink-0 text-right tabular-nums">{{ formatIDR(method.revenue) }}</strong>
                        </div>
                    </div>
                </div>
                <p v-else class="py-8 text-center text-sm text-muted-foreground">Belum ada data metode pembayaran.</p>
            </div>
            <div class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="flex items-center gap-2"><Clock3 class="size-4 text-primary" /><div><h2 class="font-semibold">Ringkasan periode</h2><p class="text-xs text-muted-foreground">Angka utama dari rentang laporan yang dipilih.</p></div></div>
                <div class="mt-5 space-y-3 text-sm">
                    <div class="flex items-center justify-between border-b pb-3"><span class="text-muted-foreground">Periode</span><span class="text-right font-medium">{{ periodLabel }}</span></div>
                    <div class="flex items-center justify-between border-b pb-3"><span class="text-muted-foreground">Total pemasukan</span><span class="font-semibold">{{ formatIDR(summary.revenue) }}</span></div>
                    <div class="flex items-center justify-between border-b pb-3"><span class="text-muted-foreground">Total transaksi berhasil</span><span class="font-semibold">{{ summary.transaction_count.toLocaleString('id-ID') }}</span></div>
                    <div class="flex items-center justify-between"><span class="text-muted-foreground">Rata-rata transaksi</span><span class="font-semibold">{{ formatIDR(summary.average_transaction) }}</span></div>
                </div>
            </div>
        </section>

    </div>
</template>
