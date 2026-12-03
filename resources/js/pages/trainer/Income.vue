<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { CalendarDays, Wallet, TrendingUp, Dumbbell, RotateCcw } from '@lucide/vue';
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
const money = (value: number) => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
}).format(value || 0);
const date = (value: string) => new Date(value + 'T00:00:00').toLocaleDateString('id-ID', {
    day: '2-digit', month: 'short', year: 'numeric',
});
const rangeLabel = computed(() => from.value || to.value
    ? `${from.value ? date(from.value) : 'Awal'} – ${to.value ? date(to.value) : 'Sekarang'}`
    : 'Semua periode');

function applyFilter() {
    router.get('/trainer/income', {
        from: from.value || undefined,
        to: to.value || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}
function resetFilter() {
    from.value = '';
    to.value = '';
    router.get('/trainer/income', {}, { preserveState: true, preserveScroll: true, replace: true });
}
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
            <article class="rounded-2xl border border-emerald-200 bg-white p-5 shadow-sm sm:col-span-1">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-slate-500">Total pendapatan</p>
                    <Wallet class="size-5 text-emerald-700" />
                </div>
                <p class="mt-3 text-2xl font-bold text-emerald-700">{{ money(props.summary.total_income) }}</p>
                <p class="mt-1 text-xs text-slate-500">Akumulasi sesuai periode filter</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-slate-500">Sesi berhasil</p>
                    <Dumbbell class="size-5 text-lime-700" />
                </div>
                <p class="mt-3 text-3xl font-bold text-slate-900">{{ props.summary.completed_sessions }}</p>
                <p class="mt-1 text-xs text-slate-500">Sesi yang masuk perhitungan pendapatan</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-slate-500">Rata-rata per sesi</p>
                    <TrendingUp class="size-5 text-lime-700" />
                </div>
                <p class="mt-3 text-2xl font-bold text-slate-900">{{ money(props.summary.average_per_session) }}</p>
                <p class="mt-1 text-xs text-slate-500">Rata-rata bagian trainer tiap sesi</p>
            </article>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <CalendarDays class="size-4 text-slate-500" />
                        <h2 class="text-sm font-semibold text-slate-900">Filter periode</h2>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">Periode: {{ rangeLabel }}</p>
                </div>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <label class="space-y-1.5 text-xs font-medium text-slate-600">
                        Dari tanggal
                        <input v-model="from" type="date" :max="to || undefined" class="block h-10 rounded-xl border border-slate-200 px-3 text-sm text-slate-800" />
                    </label>
                    <label class="space-y-1.5 text-xs font-medium text-slate-600">
                        Sampai tanggal
                        <input v-model="to" type="date" :min="from || undefined" class="block h-10 rounded-xl border border-slate-200 px-3 text-sm text-slate-800" />
                    </label>
                    <div class="flex gap-2">
                        <button type="button" class="h-10 rounded-xl bg-lime-600 px-4 text-sm font-semibold text-white transition hover:bg-lime-700" @click="applyFilter">Terapkan</button>
                        <button type="button" class="inline-flex size-10 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50" title="Reset filter" @click="resetFilter"><RotateCcw class="size-4" /></button>
                    </div>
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
