<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { CalendarDays, Wallet, TrendingUp, Dumbbell, RotateCcw, CalendarRange } from '@lucide/vue';
import TrainerDashboardLayout from '@/layouts/trainer/TrainerDashboardLayout.vue';

defineOptions({ layout: TrainerDashboardLayout });

type IncomeItem = {
    id: number;
    date: string;
    start_time: string;
    end_time: string;
    member: string;
    package: string;
    facility: string | null;
    share_percentage: number;
    earned_amount: number;
};

const props = defineProps<{
    items: IncomeItem[];
    summary: { total_income: number; completed_sessions: number; average_per_session: number };
    filters: { from: string | null; to: string | null };
}>();

const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');
const rangeOpen = ref(false);
const rangeStart = ref(from.value);
const rangeEnd = ref(to.value);
const datePresets = [
    { value: 'today', label: 'Hari ini' },
    { value: '7days', label: '7 hari terakhir' },
    { value: '30days', label: '30 hari terakhir' },
    { value: 'month', label: 'Bulan ini' },
] as const;

function parseDate(value: string) {
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day);
}
function toISO(value: Date) {
    return `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`;
}
const viewMonth = ref(new Date((from.value || to.value || toISO(new Date())).slice(0, 7) + '-01T00:00:00'));
const monthViews = computed(() => [0, 1].map((offset) => {
    const month = new Date(viewMonth.value.getFullYear(), viewMonth.value.getMonth() + offset, 1);
    const first = new Date(month.getFullYear(), month.getMonth(), 1);
    const gridStart = new Date(first);
    gridStart.setDate(first.getDate() - ((first.getDay() + 6) % 7));
    return {
        key: `${month.getFullYear()}-${month.getMonth()}`,
        title: new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(month),
        days: Array.from({ length: 42 }, (_, index) => {
            const day = new Date(gridStart);
            day.setDate(gridStart.getDate() + index);
            return { value: toISO(day), day: day.getDate(), inMonth: day.getMonth() === month.getMonth() };
        }),
    };
}));
const rangeLabel = computed(() => !from.value && !to.value
    ? 'Semua tanggal'
    : `${from.value ? formatShort(from.value) : 'Tanggal awal'} – ${to.value ? formatShort(to.value) : 'Tanggal akhir'}`);
function formatShort(value: string) {
    return value ? new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }).format(parseDate(value)) : 'Pilih tanggal';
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
    router.get('/trainer/income', {
        from: from.value || undefined,
        to: to.value || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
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
function applyPreset(preset: 'today' | '7days' | '30days' | 'month') {
    const end = new Date();
    const start = new Date(end);
    if (preset === '7days') start.setDate(end.getDate() - 6);
    if (preset === '30days') start.setDate(end.getDate() - 29);
    if (preset === 'month') start.setDate(1);
    from.value = toISO(start);
    to.value = toISO(end);
    rangeStart.value = from.value;
    rangeEnd.value = to.value;
    viewMonth.value = new Date(from.value.slice(0, 7) + '-01T00:00:00');
    rangeOpen.value = false;
    applyFilter();
}
function resetFilter() {
    from.value = '';
    to.value = '';
    rangeStart.value = '';
    rangeEnd.value = '';
    rangeOpen.value = false;
    applyFilter();
}
const money = (value: number) => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
}).format(value || 0);
const date = (value: string) => new Date(value + 'T00:00:00').toLocaleDateString('id-ID', {
    day: '2-digit', month: 'short', year: 'numeric',
});
</script>

<template>
    <Head title="Pendapatan Trainer" />
    <div class="space-y-7">
        <header>
            <p class="text-xs font-bold uppercase tracking-[.18em] text-lime-700">Keuangan personal</p>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">Pendapatan</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-500">Rincian bagian pendapatanmu dari setiap sesi latihan yang telah diselesaikan dan ditandai berhasil oleh admin.</p>
        </header>

        <section class="grid gap-4 sm:grid-cols-3">
            <article class="rounded-2xl border border-emerald-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between"><p class="text-sm font-medium text-slate-500">Total pendapatan</p><Wallet class="size-5 text-emerald-700" /></div>
                <p class="mt-3 text-2xl font-bold text-emerald-700">{{ money(props.summary.total_income) }}</p>
                <p class="mt-1 text-xs text-slate-500">Akumulasi sesuai periode filter</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between"><p class="text-sm font-medium text-slate-500">Sesi berhasil</p><Dumbbell class="size-5 text-lime-700" /></div>
                <p class="mt-3 text-3xl font-bold text-slate-900">{{ props.summary.completed_sessions }}</p>
                <p class="mt-1 text-xs text-slate-500">Sesi yang masuk perhitungan pendapatan</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between"><p class="text-sm font-medium text-slate-500">Rata-rata per sesi</p><TrendingUp class="size-5 text-lime-700" /></div>
                <p class="mt-3 text-2xl font-bold text-slate-900">{{ money(props.summary.average_per_session) }}</p>
                <p class="mt-1 text-xs text-slate-500">Rata-rata bagian trainer tiap sesi</p>
            </article>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2"><CalendarRange class="size-4 text-slate-500" /><h2 class="text-sm font-semibold text-slate-900">Filter rentang tanggal</h2></div>
                    <p class="mt-1 text-xs text-slate-500">Periode: {{ rangeLabel }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <div class="relative">
                        <button type="button" class="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-sm hover:bg-slate-50" :aria-expanded="rangeOpen" @click="rangeOpen = !rangeOpen">
                            <CalendarRange class="size-4" /> {{ rangeLabel }}
                        </button>
                        <div v-if="rangeOpen" class="absolute right-0 z-30 mt-2 w-[min(680px,calc(100vw-2.5rem))] rounded-xl border border-slate-200 bg-white p-4 text-slate-900 shadow-xl">
                            <div class="mb-3 flex items-center justify-between gap-3">
                                <p class="text-sm font-semibold">{{ rangeLabel }}</p>
                                <button type="button" class="text-xs font-semibold text-lime-700 hover:underline" @click="resetFilter">Hapus rentang</button>
                            </div>
                            <div class="mb-4 flex flex-wrap gap-2">
                                <button v-for="preset in datePresets" :key="preset.value" type="button" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs hover:bg-slate-50" @click="applyPreset(preset.value)">{{ preset.label }}</button>
                            </div>
                            <div class="mb-3 flex items-center justify-between">
                                <button type="button" class="rounded-lg border px-3 py-1 text-sm hover:bg-slate-50" aria-label="Bulan sebelumnya" @click="shiftMonths(-1)">‹</button>
                                <p class="text-xs text-slate-500">Pilih tanggal awal, lalu tanggal akhir</p>
                                <button type="button" class="rounded-lg border px-3 py-1 text-sm hover:bg-slate-50" aria-label="Bulan berikutnya" @click="shiftMonths(1)">›</button>
                            </div>
                            <div class="grid gap-5 sm:grid-cols-2">
                                <div v-for="month in monthViews" :key="month.key" class="min-w-0">
                                    <p class="mb-3 text-center text-sm font-semibold capitalize">{{ month.title }}</p>
                                    <div class="mb-1 grid grid-cols-7 text-center text-xs text-slate-500">
                                        <span v-for="day in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="day" class="py-1">{{ day }}</span>
                                    </div>
                                    <div class="grid grid-cols-7 gap-y-1">
                                        <button v-for="day in month.days" :key="day.value" type="button" class="mx-auto flex size-8 items-center justify-center rounded-full text-xs transition-colors" :class="[!day.inMonth ? 'text-slate-300' : 'hover:bg-slate-100', isInRange(day.value) ? 'rounded-none bg-lime-100 text-lime-800' : '', isRangeEdge(day.value) ? 'rounded-full bg-lime-600 text-white hover:bg-lime-600' : '']" @click="chooseDay(day.value)">{{ day.day }}</button>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-4 border-t border-slate-100 pt-3 text-xs text-slate-500">{{ rangeStart ? formatShort(rangeStart) : 'Tanggal awal' }} – {{ rangeEnd ? formatShort(rangeEnd) : 'Tanggal akhir' }}</div>
                        </div>
                    </div>
                    <button type="button" class="inline-flex size-10 items-center justify-center rounded-xl border border-slate-200 hover:bg-slate-50" title="Reset filter" @click="resetFilter"><RotateCcw class="size-4" /></button>
                </div>
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 p-5">
                <h2 class="font-bold text-slate-900">Riwayat pendapatan</h2>
                <p class="mt-1 text-sm text-slate-500">Pendapatan dihitung dari persentase bagian trainer pada harga paket, dibagi rata sesuai jumlah sesi paket.</p>
            </div>
            <div v-if="props.items.length" class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Tanggal sesi</th>
                            <th class="px-5 py-3 font-semibold">Member / Paket</th>
                            <th class="px-5 py-3 font-semibold">Waktu</th>
                            <th class="px-5 py-3 text-right font-semibold">Bagian trainer</th>
                            <th class="px-5 py-3 text-right font-semibold">Pendapatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in props.items" :key="item.id" class="transition hover:bg-lime-50/30">
                            <td class="whitespace-nowrap px-5 py-4 font-medium text-slate-700">{{ date(item.date) }}</td>
                            <td class="px-5 py-4">
                                <p class="font-semibold text-slate-900">{{ item.member }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ item.package }}<span v-if="item.facility"> · {{ item.facility }}</span></p>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ item.start_time }}–{{ item.end_time }}</td>
                            <td class="px-5 py-4 text-right text-slate-600">{{ item.share_percentage }}%</td>
                            <td class="whitespace-nowrap px-5 py-4 text-right font-bold text-emerald-700">{{ money(item.earned_amount) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="p-12 text-center">
                <Wallet class="mx-auto size-9 text-slate-300" />
                <p class="mt-3 font-semibold text-slate-800">Belum ada pendapatan</p>
                <p class="mt-1 text-sm text-slate-500">Pendapatan akan muncul setelah sesi latihan ditandai berhasil oleh admin.</p>
            </div>
        </section>
    </div>
</template>
