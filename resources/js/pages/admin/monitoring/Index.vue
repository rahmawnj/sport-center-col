<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Activity, CalendarDays, CheckCircle2, Clock3, RefreshCw } from '@lucide/vue';
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';

type Court = {
    id: number; name: string; capacity: number | null; sport: string | null; sport_icon: string | null; sport_unit_type: string | null; sport_id: number | null; status: string;
    in_use: boolean; current: { type: string; state: string; customer: string; start_time: string; end_time: string } | null;
    upcoming: { type: string; customer: string; start_time: string; end_time: string; status: string }[];
};
type Booking = { id: number; court: string | null; customer: string; start_time: string; end_time: string; status: string };
type DeviceItem = { id: number; name: string; device_code: string | null; type: string | null; connection_type: string | null; status: string; sport: string | null; unit: string | null; last_seen_at: string | null };
type ClassItem = {
    id: number; class_name: string; sport: string | null; trainer: string | null;
    customer: string; participant_count: number; capacity: number; start_time: string; end_time: string; status: string;
    payment_status: string | null; invoice_number: string | null;
};
type TrainerScheduleItem = { id: number; member: string; sport: string; package: string | null; start_time: string; end_time: string; status: 'upcoming' | 'in_progress' | 'completed'; member_attended: boolean; trainer_attended: boolean };
type TrainerToday = { id: number; trainer_name: string; image_profile_url: string | null; session_count: number; schedules: TrainerScheduleItem[] };
const props = defineProps<{
    generatedAt: string;
    devices: DeviceItem[];
    courtMonitor: Court[];
    bookings: Booking[];
    todaysClasses: ClassItem[];
    todayMembershipAccesses: { id: number; user_id: number; member_name: string; image_profile_url: string | null; sport: string; sport_icon: string | null; device: string; accessed_at: string | null }[];
    todayTrainerSchedules: TrainerToday[];
    recentTransactions: { id: number; invoice_number: string; customer: string; amount: number; payment_status: string; created_at: string | null }[];
}>();

const state = reactive({
    generatedAt: props.generatedAt,
    devices: props.devices,
    courtMonitor: props.courtMonitor,
    bookings: props.bookings,
    todaysClasses: props.todaysClasses,
    recentTransactions: props.recentTransactions,
    todayMembershipAccesses: props.todayMembershipAccesses,
    todayTrainerSchedules: props.todayTrainerSchedules,
});

const refreshing = ref(false);
let poller: ReturnType<typeof setInterval> | undefined;
const usedCourts = computed(() => state.courtMonitor.filter(item => item.in_use).length);
const availableCourts = computed(() => state.courtMonitor.filter(item => item.status === 'available' && !item.in_use).length);
const unavailableCourts = computed(() => state.courtMonitor.filter(item => !item.in_use && item.status !== 'available').length);
const incomingCourts = computed(() => state.courtMonitor.filter(item => item.upcoming.length > 0).length);
const selectedUnitStatus = ref<'all' | 'in_use' | 'available' | 'unavailable'>('all');
const expandedSports = ref<string[]>([...new Set(state.courtMonitor.map(unit => unit.sport?.trim() || 'Olahraga lainnya'))]);
function toggleSport(sport: string) {
    expandedSports.value = expandedSports.value.includes(sport)
        ? expandedSports.value.filter(item => item !== sport)
        : [...expandedSports.value, sport];
}
function isSportExpanded(sport: string) {
    return expandedSports.value.includes(sport);
}
const unitStatusOptions: { value: 'all' | 'in_use' | 'available' | 'unavailable'; label: string }[] = [
    { value: 'all', label: 'Semua tipe unit' },
    { value: 'in_use', label: 'Sedang digunakan' },
    { value: 'available', label: 'Tersedia' },
    { value: 'unavailable', label: 'Tidak tersedia' },
];
const unitStatusCounts = computed(() => ({
    all: state.courtMonitor.length,
    in_use: usedCourts.value,
    available: availableCourts.value,
    unavailable: unavailableCourts.value,
}));
const filteredUnitsBySport = computed(() => {
    const filtered = state.courtMonitor.filter(unit => {
        if (selectedUnitStatus.value === 'all') return true;
        if (selectedUnitStatus.value === 'in_use') return unit.in_use;
        if (selectedUnitStatus.value === 'available') return unit.status === 'available' && !unit.in_use;
        return !unit.in_use && unit.status !== 'available';
    });
    const groups = new Map<string, Court[]>();
    for (const unit of filtered) {
        const sportName = unit.sport?.trim() || 'Olahraga lainnya';
        const items = groups.get(sportName) ?? [];
        items.push(unit);
        groups.set(sportName, items);
    }

    return Array.from(groups, ([sport, units]) => ({
        sport,
        sportIcon: units[0]?.sport_icon ?? null,
        unitType: units[0]?.sport_unit_type ?? null,
        units,
        inUse: units.filter(unit => unit.in_use).length,
        available: units.filter(unit => unit.status === 'available' && !unit.in_use).length,
        unavailable: units.filter(unit => !unit.in_use && unit.status !== 'available').length,
        incoming: units.filter(unit => unit.upcoming.length > 0).length,
    })).sort((a, b) => a.sport.localeCompare(b.sport, 'id'));
});
const unitTypeLabel = (type: string | null) => ({
    court: 'lapangan',
    table: 'meja',
    area: 'area',
    rink: 'arena',
    room: 'ruangan',
    bike: 'sepeda spinning',
}[type ?? ''] ?? 'tipe unit');
const unitStatusLabel = (unit: Court) => unit.in_use ? 'Sedang digunakan' : unit.status === 'available' ? 'Tersedia' : 'Tidak tersedia';
const unitStatusClass = (unit: Court) => unit.in_use
    ? 'border-emerald-500/30 bg-emerald-500/[0.06] text-emerald-700 dark:text-emerald-400'
    : unit.status === 'available'
        ? 'border-slate-200 bg-card text-muted-foreground dark:border-slate-700'
        : 'border-rose-500/30 bg-rose-500/[0.05] text-rose-700 dark:text-rose-400';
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

async function refresh() {
    if (refreshing.value) return;
    refreshing.value = true;

    try {
        const response = await fetch('/admin/monitoring/data', {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });

        if (!response.ok) throw new Error('Gagal mengambil data monitoring.');
        const data = await response.json();
        Object.assign(state, data);
    } catch (error) {
        console.error('Monitoring refresh failed:', error);
    } finally {
        refreshing.value = false;
    }
}

onMounted(() => {
    poller = setInterval(refresh, 30000);
});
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
                <p class="mt-1 text-sm text-muted-foreground">Pantau kondisi tipe unit dan aktivitas operasional hari ini secara langsung.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="rounded-xl border bg-card px-4 py-2.5">
                    <p class="text-[11px] text-muted-foreground">Hari operasional</p>
                    <p class="text-sm font-semibold capitalize">{{ currentDateLabel }}</p>
                </div>
                <div class="flex items-center gap-3 rounded-xl border bg-card px-3 py-2.5">
                    <div class="text-right">
                        <p class="text-[11px] text-muted-foreground">Update terakhir</p>
                        <p class="font-mono text-sm font-semibold">{{ state.generatedAt }}</p>
                    </div>
                    <button type="button" @click="refresh" class="inline-flex size-9 items-center justify-center rounded-lg border hover:bg-muted" :disabled="refreshing" title="Perbarui sekarang">
                        <RefreshCw class="size-4" :class="{ 'animate-spin': refreshing }" />
                    </button>
                </div>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border bg-card p-4">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Tipe unit sedang digunakan</span><Activity class="size-4 text-emerald-600" /></div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">{{ usedCourts }}<span class="text-base font-normal text-muted-foreground"> / {{ state.courtMonitor.length }}</span></p>
                <p class="mt-1 text-xs text-muted-foreground">{{ availableCourts }} tipe unit tersedia saat ini</p>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Booking hari ini</span><Clock3 class="size-4" /></div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">{{ state.bookings.length }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Jadwal pemesanan aktif hari ini</p>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Peserta kelas hari ini</span><CalendarDays class="size-4" /></div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">{{ state.todaysClasses.length }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Peserta terdaftar pada seluruh sesi</p>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="flex items-center justify-between text-sm text-muted-foreground"><span>Member scan hari ini</span><Activity class="size-4 text-emerald-600" /></div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">{{ new Set(state.todayMembershipAccesses.map(item => item.user_id)).size }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Member unik dengan akses membership berhasil</p>
            </div>
        </div>

        <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-4 md:px-6">
                <div>
                    <h2 class="font-semibold tracking-tight">Komunikasi perangkat</h2>
                    <p class="mt-1 text-xs text-muted-foreground">Waktu terakhir server menerima request dari masing-masing device.</p>
                </div>
                <span class="rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground">{{ state.devices.length }} perangkat</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead class="border-b bg-muted/30 text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 font-medium">Perangkat</th>
                            <th class="px-5 py-3 font-medium">Fasilitas</th>
                            <th class="px-5 py-3 font-medium">Metode komunikasi</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 font-medium">Terakhir mengirim data</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="device in state.devices" :key="device.id">
                            <td class="px-5 py-3">
                                <p class="font-medium">{{ device.name }}</p>
                                <p class="mt-0.5 font-mono text-xs text-muted-foreground">{{ device.device_code || '—' }}</p>
                            </td>
                            <td class="px-5 py-3">
                                <p>{{ device.unit || device.sport || '—' }}</p>
                                <p v-if="device.unit && device.sport" class="mt-0.5 text-xs text-muted-foreground">{{ device.sport }}</p>
                            </td>
                            <td class="px-5 py-3"><span v-if="device.connection_type" class="inline-flex rounded-md px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide" :class="device.connection_type.toLowerCase() === 'mqtt' ? 'bg-sky-500/10 text-sky-700 dark:text-sky-400' : device.connection_type.toLowerCase() === 'api' ? 'bg-violet-500/10 text-violet-700 dark:text-violet-400' : 'bg-muted text-muted-foreground'">{{ device.connection_type }}</span><span v-else class="text-xs text-muted-foreground">—</span></td>
                            <td class="px-5 py-3">
                                <span class="rounded-full px-2 py-1 text-xs font-medium"
                                    :class="device.status === 'active' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : device.status === 'maintenance' ? 'bg-amber-500/10 text-amber-700 dark:text-amber-400' : 'bg-muted text-muted-foreground'">
                                    {{ device.status === 'active' ? 'Aktif' : device.status === 'maintenance' ? 'Maintenance' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-5 py-3">
                                <span v-if="device.last_seen_at" class="font-mono text-xs tabular-nums">{{ device.last_seen_at }}</span>
                                <span v-else class="text-xs text-muted-foreground">Belum pernah mengirim data</span>
                            </td>
                        </tr>
                        <tr v-if="!state.devices.length">
                            <td colspan="5" class="px-5 py-8 text-center text-muted-foreground">Belum ada perangkat terdaftar.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <Activity class="size-5 text-emerald-600" />
                        <h2 class="text-lg font-semibold tracking-tight">Status tipe unit saat ini</h2>
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-2 sm:min-w-[360px]">
                    <div class="rounded-xl bg-emerald-500/10 px-3 py-2.5">
                        <p class="text-xs text-emerald-700 dark:text-emerald-400">Digunakan</p>
                        <p class="mt-1 text-xl font-semibold tabular-nums text-emerald-700 dark:text-emerald-400">{{ usedCourts }}</p>
                    </div>
                    <div class="rounded-xl bg-muted px-3 py-2.5">
                        <p class="text-xs text-muted-foreground">Tersedia</p>
                        <p class="mt-1 text-xl font-semibold tabular-nums">{{ availableCourts }}</p>
                    </div>
                    <div class="rounded-xl bg-rose-500/10 px-3 py-2.5">
                        <p class="text-xs text-sky-700 dark:text-sky-400">Incoming</p>
                        <p class="mt-1 text-xl font-semibold tabular-nums text-sky-700 dark:text-sky-400">{{ incomingCourts }}</p>
                    </div>
                </div>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-2 border-b pb-4">
                <button v-for="option in unitStatusOptions" :key="option.value" type="button" @click="selectedUnitStatus = option.value" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors" :class="selectedUnitStatus === option.value ? 'bg-primary text-primary-foreground' : 'bg-muted/60 text-muted-foreground hover:bg-muted'">
                    {{ option.label }} <span class="ml-1 opacity-75">{{ unitStatusCounts[option.value] }}</span>
                </button>
            </div>

            <div v-if="filteredUnitsBySport.length" class="mt-5 space-y-7">
                <section v-for="group in filteredUnitsBySport" :key="group.sport" class="overflow-hidden rounded-xl border">
                    <button type="button" class="flex w-full flex-wrap items-center justify-between gap-3 px-4 py-3.5 text-left transition-colors hover:bg-muted/50" :aria-expanded="isSportExpanded(group.sport)" @click="toggleSport(group.sport)">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-primary/10 text-primary"><span v-if="group.sportIcon" class="text-2xl leading-none" :aria-label="'Ikon ' + group.sport">{{ group.sportIcon }}</span><Activity v-else class="size-4" /></span>
                            <div class="min-w-0">
                                <h3 class="truncate font-semibold">{{ group.sport }}</h3>
                                <p class="mt-0.5 text-xs text-muted-foreground">{{ group.units.length }} {{ unitTypeLabel(group.unitType) }} dipantau</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="hidden items-center gap-3 text-xs sm:flex">
                                <span class="text-emerald-600">{{ group.inUse }} digunakan</span>
                                <span class="text-muted-foreground">{{ group.available }} tersedia</span>
                                <span class="text-sky-600">{{ group.incoming }} incoming</span>
                            </div>
                            <span class="text-xs font-medium text-muted-foreground sm:hidden">{{ group.inUse }} digunakan</span>
                            <span class="text-muted-foreground">{{ isSportExpanded(group.sport) ? '−' : '+' }}</span>
                        </div>
                    </button>
                    <div v-if="isSportExpanded(group.sport)" class="border-t bg-muted/20 p-3 sm:p-4">
                        <div class="mb-3 flex flex-wrap items-center gap-3 text-xs sm:hidden">
                            <span class="text-emerald-600">{{ group.inUse }} digunakan</span>
                            <span class="text-muted-foreground">{{ group.available }} tersedia</span>
                            <span class="text-sky-600">{{ group.incoming }} incoming</span>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                            <article v-for="unit in group.units" :key="unit.id" class="group relative flex min-h-36 flex-col justify-between overflow-hidden rounded-2xl border p-4 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md"
                                :class="unit.in_use
                                    ? 'border-emerald-500/50 bg-gradient-to-br from-emerald-500/[0.13] via-emerald-500/[0.06] to-card ring-1 ring-emerald-500/15'
                                    : unit.status === 'available'
                                        ? 'border-border/80 bg-card hover:border-emerald-500/30'
                                        : 'border-rose-500/30 bg-gradient-to-br from-rose-500/[0.08] to-card' ">
                                <div v-if="unit.in_use" class="pointer-events-none absolute -right-8 -top-8 size-24 rounded-full bg-emerald-500/10 blur-xl"></div>
                                <div class="relative flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-semibold leading-snug">{{ unit.name }}</p>
                                        <p class="mt-1 text-xs font-medium text-muted-foreground">Kapasitas maksimal: {{ unit.capacity !== null ? `${unit.capacity} orang` : 'Belum ditentukan' }}</p>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                                        </div>
                                    </div>
                                    <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold shadow-sm"
                                :class="unit.in_use ? 'bg-emerald-600 text-white' : unit.status === 'available' ? 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-400'">
                                <span class="size-1.5 rounded-full" :class="unit.in_use ? 'animate-pulse bg-white' : unit.status === 'available' ? 'bg-slate-400' : 'bg-rose-500'"></span>
                                {{ unitStatusLabel(unit) }}
                            </span>
                                </div>
                                <div v-if="unit.current" class="relative mt-4 rounded-xl border border-emerald-500/20 bg-emerald-500/[0.08] p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-400">
                                            <span class="size-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                                            {{ unit.current.state === 'in_use' ? 'Sedang berlangsung' : 'Jadwal sekarang' }}
                                        </p>
                                        <span class="rounded-md bg-emerald-600/10 px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-400">{{ unit.current.type === 'walkin' ? 'Walk-in' : 'Booking' }}</span>
                                    </div>
                                    <p class="mt-2 truncate text-sm font-semibold text-foreground">{{ unit.current.customer }}</p>
                                    <p class="mt-1 font-mono text-xs font-medium text-muted-foreground">{{ unit.current.start_time }}–{{ unit.current.end_time }}</p>
                                </div>
                                <div v-else-if="unit.status === 'available'" class="relative mt-4 flex items-center gap-2 rounded-xl bg-muted/60 px-3 py-2.5">
                                    <CheckCircle2 class="size-4 text-emerald-600" />
                                    <p class="text-xs font-medium text-muted-foreground">Siap digunakan</p>
                                </div>
                                <div v-else class="relative mt-4 flex items-center gap-2 rounded-xl bg-rose-500/[0.07] px-3 py-2.5">
                                    <span class="size-2 rounded-full bg-rose-500"></span>
                                    <p class="text-xs font-medium text-rose-700 dark:text-rose-400">Perlu pemeriksaan / tidak dapat digunakan</p>
                                </div>
                                <div v-if="unit.upcoming.length" class="relative mt-3 rounded-xl border border-sky-500/20 bg-sky-500/[0.06] px-3 py-2.5">
                                    <div class="mb-2 flex items-center justify-between gap-2">
                                        <p class="text-[11px] font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-400">Jadwal incoming</p>
                                        <span class="rounded-full bg-sky-500/10 px-2 py-0.5 text-[10px] font-semibold text-sky-700 dark:text-sky-400">{{ unit.upcoming.length }} jadwal</span>
                                    </div>
                                    <div class="space-y-2">
                                        <div v-for="(schedule, index) in unit.upcoming" :key="index" class="border-t border-sky-500/15 pt-2 first:border-0 first:pt-0">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="text-[10px] font-medium uppercase tracking-wide text-sky-700 dark:text-sky-400">{{ schedule.type === 'walkin' ? 'Walk-in' : 'Booking' }} · {{ statusLabel(schedule.status) }}</span>
                                                <span class="shrink-0 font-mono text-xs font-semibold text-sky-700 dark:text-sky-400">{{ schedule.start_time }}–{{ schedule.end_time }}</span>
                                            </div>
                                            <p class="mt-1 truncate text-sm font-medium">{{ schedule.customer }}</p>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </div>
                </section>
            </div>
            <div v-else class="mt-6 rounded-xl border border-dashed py-10 text-center">
                <p class="font-medium">Tidak ada tipe unit pada status ini</p>
                <p class="mt-1 text-sm text-muted-foreground">Coba pilih kategori status yang lain.</p>
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-4 md:px-6">
                <div>
                    <h2 class="font-semibold tracking-tight">Member membership yang scan hari ini</h2>
                    <p class="mt-1 text-xs text-muted-foreground">Daftar member unik berdasarkan scan membership terakhir hari ini.</p>
                </div>
                <div class="flex items-baseline gap-2 rounded-lg bg-emerald-500/10 px-3 py-2">
                    <span class="text-xl font-semibold tabular-nums text-emerald-700 dark:text-emerald-400">{{ state.todayMembershipAccesses.length }}</span>
                    <span class="text-xs font-medium text-emerald-700 dark:text-emerald-400">member</span>
                </div>
            </div>
            <div v-if="state.todayMembershipAccesses.length" class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5">
                <article v-for="item in state.todayMembershipAccesses" :key="item.id" class="flex min-w-0 flex-col items-center rounded-xl border bg-card px-3 py-4 text-center transition-all hover:-translate-y-0.5 hover:border-primary/30 hover:shadow-md">
                    <img v-if="item.image_profile_url" :src="item.image_profile_url" :alt="'Foto ' + item.member_name" class="size-14 rounded-full border-2 border-background object-cover shadow-sm" />
                    <div v-else class="flex size-14 items-center justify-center rounded-full bg-muted text-sm font-semibold text-muted-foreground">{{ item.member_name.split(' ').map(part => part[0]).slice(0, 2).join('').toUpperCase() }}</div>
                    <p class="mt-2.5 w-full truncate text-sm font-semibold">{{ item.member_name }}</p>
                    <p class="mt-1 w-full truncate text-[11px] text-muted-foreground">{{ item.sport }} · {{ item.device }}</p>
                    <div class="mt-3 w-full rounded-lg bg-muted/60 px-2 py-2">
                        <p class="font-mono text-sm font-semibold tabular-nums">{{ item.accessed_at || '—' }}</p>
                        <p class="mt-0.5 text-[10px] text-muted-foreground">Scan terakhir</p>
                    </div>
                </article>
            </div>
            <div v-else class="px-5 py-10 text-center">
                <div class="mx-auto flex size-11 items-center justify-center rounded-full bg-muted text-muted-foreground"><Activity class="size-5" /></div>
                <p class="mt-3 text-sm font-medium">Belum ada scan membership hari ini</p>
                <p class="mt-1 text-xs text-muted-foreground">Member yang berhasil melakukan scan akan muncul di sini.</p>
            </div>
        </section>

        <section class="rounded-2xl border bg-card p-5 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="font-semibold tracking-tight">Trainer bertugas hari ini</h2></div>
                <div class="flex items-baseline gap-2 rounded-lg bg-sky-500/10 px-3 py-2"><span class="text-xl font-semibold tabular-nums text-sky-700 dark:text-sky-400">{{ state.todayTrainerSchedules.length }}</span><span class="text-xs font-medium text-sky-700 dark:text-sky-400">trainer</span></div>
            </div>
            <div v-if="state.todayTrainerSchedules.length" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <article v-for="trainer in state.todayTrainerSchedules" :key="trainer.id" class="min-w-0 rounded-xl border bg-card p-4">
                    <div class="flex items-center gap-3 border-b pb-3">
                        <img v-if="trainer.image_profile_url" :src="trainer.image_profile_url" :alt="'Foto ' + trainer.trainer_name" class="size-11 rounded-full border object-cover" />
                        <div v-else class="grid size-11 shrink-0 place-items-center rounded-full bg-muted text-sm font-semibold text-muted-foreground">{{ trainer.trainer_name.split(' ').map(part => part[0]).slice(0, 2).join('').toUpperCase() }}</div>
                        <div class="min-w-0 flex-1"><p class="truncate text-sm font-semibold">{{ trainer.trainer_name }}</p><p class="mt-0.5 text-xs text-muted-foreground">{{ trainer.session_count }} sesi hari ini</p></div>
                    </div>
                    <div class="mt-3 space-y-3">
                        <div v-for="schedule in trainer.schedules" :key="schedule.id" class="rounded-lg bg-muted/50 p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-mono text-xs font-semibold tabular-nums">{{ schedule.start_time }}–{{ schedule.end_time }}</span>
                                <span class="rounded-full px-2 py-1 text-[10px] font-semibold" :class="schedule.status === 'in_progress' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : schedule.status === 'completed' ? 'bg-slate-500/10 text-muted-foreground' : 'bg-sky-500/10 text-sky-700 dark:text-sky-400'">{{ schedule.status === 'in_progress' ? 'Sedang berlangsung' : schedule.status === 'completed' ? 'Selesai' : 'Akan datang' }}</span>
                            </div>
                            <p class="mt-2 text-sm font-medium">{{ schedule.member }}</p>
                            <p class="mt-0.5 text-xs text-muted-foreground">{{ schedule.sport }}<span v-if="schedule.package"> · {{ schedule.package }}</span></p>
                            <p class="mt-1 text-[11px] text-muted-foreground">Kehadiran: Member {{ schedule.member_attended ? 'hadir' : 'belum' }} · Trainer {{ schedule.trainer_attended ? 'hadir' : 'belum' }}</p>
                        </div>
                    </div>
                </article>
            </div>
            <div v-else class="rounded-xl border border-dashed px-5 py-10 text-center">
                <CalendarDays class="mx-auto size-6 text-muted-foreground" />
                <p class="mt-3 text-sm font-medium">Belum ada jadwal personal trainer hari ini</p>
                <p class="mt-1 text-xs text-muted-foreground">Jadwal sesi personal training yang terdaftar hari ini akan muncul di sini.</p>
            </div>
        </section>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="mb-4"><h2 class="font-semibold">Jadwal booking hari ini</h2><p class="text-xs text-muted-foreground">Urutan jadwal pemesanan dari paling awal.</p></div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b text-left text-muted-foreground"><tr><th class="pb-3 pr-3 font-medium">Waktu</th><th class="pb-3 pr-3 font-medium">Tipe unit</th><th class="pb-3 pr-3 font-medium">Pelanggan</th><th class="pb-3 font-medium">Status</th></tr></thead>
                        <tbody class="divide-y">
                            <tr v-for="booking in state.bookings" :key="booking.id"><td class="whitespace-nowrap py-3 pr-3 font-mono text-xs">{{ booking.start_time }}–{{ booking.end_time }}</td><td class="py-3 pr-3">{{ booking.court || '—' }}</td><td class="py-3 pr-3">{{ booking.customer }}</td><td class="py-3"><span class="rounded-full px-2 py-1 text-xs" :class="statusClass(booking.status)">{{ statusLabel(booking.status) }}</span></td></tr>
                            <tr v-if="!state.bookings.length"><td colspan="4" class="py-8 text-center text-muted-foreground">Belum ada jadwal booking hari ini.</td></tr>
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
                            <tr v-for="item in state.todaysClasses" :key="item.id"><td class="whitespace-nowrap py-3 pr-3 font-mono text-xs">{{ item.start_time }}–{{ item.end_time }}</td><td class="py-3 pr-3"><p class="font-medium">{{ item.class_name }} · {{ item.participant_count }} / {{ item.capacity || '∞' }} peserta</p><p class="text-xs text-muted-foreground">{{ item.sport || '—' }} · {{ item.trainer || 'Trainer belum ditentukan' }}</p><p v-if="item.customer" class="mt-1 truncate text-xs text-muted-foreground">{{ item.customer }}</p></td><td class="py-3"><span class="rounded-full px-2 py-1 text-xs" :class="statusClass(item.status)">{{ statusLabel(item.status) }}</span></td></tr>
                            <tr v-if="!state.todaysClasses.length"><td colspan="3" class="py-8 text-center text-muted-foreground">Belum ada jadwal kelas hari ini.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        
        <p class="flex items-center justify-center gap-2 text-center text-xs text-muted-foreground"><CheckCircle2 class="size-3.5 text-emerald-600" /> Data diperbarui otomatis setiap 10 detik. Pembaruan terakhir {{ state.generatedAt }}.</p>
    </div>
</template>
