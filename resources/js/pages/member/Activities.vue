<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import MemberDashboardLayout from '@/layouts/member/MemberDashboardLayout.vue';

defineOptions({ layout: MemberDashboardLayout });

type Activity = {
    id: number;
    type: 'booking' | 'class' | 'walkin';
    transaction_id: number | null;
    title: string;
    subtitle: string | null;
    date: string | null;
    start_time?: string | null;
    end_time?: string | null;
    status?: string | null;
    payment_status?: string | null;
    amount?: number;
    trainer?: string | null;
    invoice_number?: string | null;
    duration_minutes?: number;
    scan_count?: number;
};

const props = defineProps<{
    bookings: Activity[];
    classes: Activity[];
    walkIns: Activity[];
}>();

const activeTab = ref<'all' | 'booking' | 'class' | 'walkin'>('all');
const tabs = computed(() => [
    { key: 'all' as const, label: 'Semua', count: activities.value.length },
    { key: 'booking' as const, label: 'Booking', count: props.bookings.length },
    { key: 'class' as const, label: 'Kelas', count: props.classes.length },
    { key: 'walkin' as const, label: 'Walk-in', count: props.walkIns.length },
]);

const activities = computed(() => [
    ...props.bookings,
    ...props.classes,
    ...props.walkIns,
].sort((a, b) => {
    const dateA = (a.date || '') + ' ' + (a.start_time || '');
    const dateB = (b.date || '') + ' ' + (b.start_time || '');
    return dateB.localeCompare(dateA);
}));

const filteredActivities = computed(() => activeTab.value === 'all'
    ? activities.value
    : activities.value.filter((item) => item.type === activeTab.value));

const dateLabel = (value: string | null) => value
    ? new Date(value + 'T00:00:00').toLocaleDateString('id-ID', {
        weekday: 'long', day: '2-digit', month: 'long', year: 'numeric',
    })
    : 'Tanggal tidak tersedia';

const money = (value: number) => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
}).format(value);

const typeLabel = (type: Activity['type']) => ({
    booking: 'Booking',
    class: 'Kelas',
    walkin: 'Walk-in',
}[type]);

const statusLabel = (item: Activity) => {
    if (item.payment_status === 'unpaid') return 'Menunggu pembayaran';
    if (item.payment_status === 'failed') return 'Pembayaran gagal';
    if (item.payment_status === 'fully_paid') {
        if (item.status === 'completed' || item.status === 'attended') return 'Selesai';
        if (item.status === 'active') return 'Sedang digunakan';
        return 'Lunas';
    }
    return ({
        pending: 'Menunggu konfirmasi',
        confirmed: 'Dikonfirmasi',
        completed: 'Selesai',
        cancelled: 'Dibatalkan',
        attended: 'Sudah diikuti',
        no_show: 'Tidak hadir',
        active: 'Sedang digunakan',
    } as Record<string, string>)[item.status || ''] || item.status || 'Diproses';
};

const statusClass = (item: Activity) => {
    if (item.payment_status === 'unpaid' || item.status === 'pending') return 'bg-amber-50 text-amber-700';
    if (item.payment_status === 'failed' || item.status === 'cancelled' || item.status === 'no_show') return 'bg-rose-50 text-rose-700';
    if (item.status === 'active') return 'bg-sky-50 text-sky-700';
    return 'bg-emerald-50 text-emerald-700';
};
</script>

<template>
    <Head title="Aktivitas Saya" />

    <div class="space-y-6">
        <header>
            <p class="text-xs font-bold uppercase tracking-[.18em] text-lime-700">Aktivitas olahraga</p>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">Aktivitas Saya</h1>
        </header>

        <div class="border-b border-slate-200">
            <div class="-mb-px flex overflow-x-auto" role="tablist" aria-label="Filter aktivitas">
                <button
                    v-for="(tab, index) in tabs"
                    :key="tab.key"
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === tab.key"
                    class="relative inline-flex shrink-0 items-center px-4 py-3 text-sm font-semibold transition-colors sm:px-5"
                    :class="[
                        activeTab === tab.key
                            ? 'border-b-2 border-[#83b400] text-[#385400]'
                            : 'border-b-2 border-transparent text-slate-500 hover:text-slate-800',
                        index > 0 ? 'before:absolute before:left-0 before:top-1/2 before:h-4 before:-translate-y-1/2 before:border-l before:border-slate-200' : '',
                    ]"
                    @click="activeTab = tab.key"
                >
                    <span>{{ tab.label }}</span>
                    <span class="ml-2 text-xs font-medium tabular-nums" :class="activeTab === tab.key ? 'text-[#6b9200]' : 'text-slate-400'">
                        {{ tab.count }}
                    </span>
                </button>
            </div>
        </div>

        <div v-if="filteredActivities.length" class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
            <article
                v-for="item in filteredActivities"
                :key="item.type + '-' + item.id"
                class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 p-5 last:border-b-0"
            >
                <div class="flex min-w-0 items-start gap-4">
                    <div
                        class="grid size-11 shrink-0 place-items-center rounded-xl text-sm font-black"
                        :class="item.type === 'booking' ? 'bg-lime-50 text-lime-800' : item.type === 'class' ? 'bg-sky-50 text-sky-700' : 'bg-orange-50 text-orange-700'"
                    >
                        {{ item.type === 'booking' ? 'B' : item.type === 'class' ? 'K' : 'W' }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-semibold text-slate-900">{{ item.title }}</h2>
                            <span class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-slate-500">{{ typeLabel(item.type) }}</span>
                        </div>
                        <p v-if="item.subtitle" class="mt-1 text-sm text-slate-500">{{ item.subtitle }}</p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ dateLabel(item.date) }}
                            <span v-if="item.start_time"> · {{ item.start_time }}<span v-if="item.end_time">–{{ item.end_time }}</span></span>
                        </p>
                        <p v-if="item.trainer" class="mt-1 text-xs text-slate-500">Trainer: {{ item.trainer }}</p>
                        <p v-if="item.duration_minutes" class="mt-1 text-xs text-slate-500">{{ item.duration_minutes }} menit</p>
                        <p v-if="item.invoice_number" class="mt-1 text-xs text-slate-400">Invoice {{ item.invoice_number }}</p>
                        <p v-if="item.amount !== undefined && item.amount > 0" class="mt-2 text-sm font-bold text-slate-900">{{ money(item.amount) }}</p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-3">
                    <span class="rounded-full px-3 py-1.5 text-xs font-bold" :class="statusClass(item)">{{ statusLabel(item) }}</span>
                    <Link
                        v-if="item.transaction_id"
                        :href="'/member/payments/' + item.transaction_id"
                        class="text-sm font-semibold text-lime-800 transition hover:text-lime-950"
                    >Detail</Link>
                </div>
            </article>
        </div>

        <div v-else class="rounded-2xl border border-slate-200 bg-white px-6 py-16 text-center">
            <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-slate-50 text-2xl">📋</div>
            <h2 class="mt-4 font-bold text-slate-900">
                {{ activeTab === 'all' ? 'Belum ada aktivitas' : activeTab === 'booking' ? 'Belum ada booking' : activeTab === 'class' ? 'Belum ada kelas' : 'Belum ada walk-in' }}
            </h2>
            <p class="mt-1 text-sm text-slate-500">Aktivitas kamu akan muncul di sini setelah tersedia.</p>
            <div class="mt-5 flex flex-wrap justify-center gap-3">
                <a href="/book" class="inline-flex rounded-xl bg-[#a4da01] px-4 py-3 text-sm font-bold text-[#001428]">Buat booking</a>
                <a href="/kelas" class="inline-flex rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">Beli kelas</a>
                <a href="/walk-in" class="inline-flex rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">Walk-in</a>
            </div>
        </div>
    </div>
</template>
