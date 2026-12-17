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
type ClassItem = {
    id: number; class_name: string; sport: string | null; trainer: string | null;
    customer: string; participant_count: number; capacity: number; start_time: string; end_time: string; status: string;
    payment_status: string | null; invoice_number: string | null;
};
type TrainerScheduleItem = { id: number; member: string; sport: string; package: string | null; start_time: string; end_time: string; status: 'upcoming' | 'in_progress' | 'completed'; member_attended: boolean; trainer_attended: boolean };
type TrainerToday = { id: number; trainer_name: string; image_profile_url: string | null; session_count: number; schedules: TrainerScheduleItem[] };
const props = defineProps<{
    generatedAt: string;
    courtMonitor: Court[];
    bookings: Booking[];
    todaysClasses: ClassItem[];
    todayMembershipAccesses: { id: number; user_id: number; member_name: string; image_profile_url: string | null; sport: string; sport_icon: string | null; device: string; accessed_at: string | null }[];
    todayTrainerSchedules: TrainerToday[];
    recentTransactions: { id: number; invoice_number: string; customer: string; amount: number; payment_status: string; created_at: string | null }[];
}>();

const state = reactive({
    generatedAt: props.generatedAt,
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

const activityTab = ref<'access' | 'trainer' | 'booking' | 'class'>('access');
</script>

<template>
<template>
    <Head title="Monitoring" />
    <div class="space-y-6 p-4 md:p-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-emerald-600">
                    <span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-500 opacity-50"></span><span class="relative inline-flex size-2 rounded-full bg-emerald-500"></span></span>
                    MONITORING OPERASIONAL
                </div>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight">Monitoring</h1>
                <p class="mt-1 text-sm text-muted-foreground">Pantau kondisi unit dan aktivitas operasional hari ini.</p>
            </div>
            <div class="flex items-center gap-3">
                <div class="text-right">
                    <p class="text-xs text-muted-foreground capitalize">{{ currentDateLabel }}</p>
                    <p class="mt-0.5 font-mono text-xs text-muted-foreground">Diperbarui {{ state.generatedAt }}</p>
                </div>
                <button type="button" @click="refresh" class="inline-flex size-9 items-center justify-center rounded-lg border hover:bg-muted" :disabled="refreshing" title="Perbarui sekarang">
                    <RefreshCw class="size-4" :class="{ 'animate-spin': refreshing }" />
                </button>
            </div>
        </header>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Unit digunakan</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ usedCourts }}<span class="text-sm font-normal text-muted-foreground"> / {{ state.courtMonitor.length }}</span></p>
                <p class="mt-1 text-xs text-muted-foreground">{{ availableCourts }} tersedia · {{ unavailableCourts }} tidak tersedia</p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Booking hari ini</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ state.bookings.length }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Jadwal pemesanan</p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Sesi kelas hari ini</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ state.todaysClasses.length }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Sesi kelas terjadwal</p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Member mengakses membership</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ new Set(state.todayMembershipAccesses.map(item => item.user_id)).size }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Member unik hari ini</p>
            </article>
        </section>

        <section class="overflow-hidden rounded-xl border bg-card">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-4 md:px-5">
                <div>
                    <h2 class="font-semibold">Kondisi unit</h2>
                    <p class="mt-1 text-xs text-muted-foreground">Status penggunaan dan jadwal berikutnya berdasarkan olahraga.</p>
                </div>
                <div class="flex flex-wrap gap-1.5 text-xs">
                    <span class="rounded-md bg-emerald-500/10 px-2.5 py-1.5 text-emerald-700 dark:text-emerald-400">{{ usedCourts }} digunakan</span>
                    <span class="rounded-md bg-muted px-2.5 py-1.5 text-muted-foreground">{{ availableCourts }} tersedia</span>
                    <span class="rounded-md bg-sky-500/10 px-2.5 py-1.5 text-sky-700 dark:text-sky-400">{{ incomingCourts }} incoming</span>
                </div>
            </div>
            <div class="flex flex-wrap gap-2 border-b px-4 py-3 md:px-5">
                <button v-for="option in unitStatusOptions" :key="option.value" type="button" @click="selectedUnitStatus = option.value" class="rounded-lg px-3 py-1.5 text-xs font-medium transition-colors" :class="selectedUnitStatus === option.value ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground hover:bg-muted/70'">
                    {{ option.label }} <span class="ml-1 opacity-75">{{ unitStatusCounts[option.value] }}</span>
                </button>
            </div>
            <div v-if="filteredUnitsBySport.length" class="divide-y">
                <section v-for="group in filteredUnitsBySport" :key="group.sport">
                    <button type="button" class="flex w-full flex-wrap items-center justify-between gap-3 px-4 py-3 text-left hover:bg-muted/40 md:px-5" :aria-expanded="isSportExpanded(group.sport)" @click="toggleSport(group.sport)">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-primary/10 text-primary"><span v-if="group.sportIcon" class="text-xl leading-none">{{ group.sportIcon }}</span><Activity v-else class="size-4" /></span>
                            <div class="min-w-0"><p class="truncate text-sm font-semibold">{{ group.sport }}</p><p class="text-xs text-muted-foreground">{{ group.units.length }} {{ unitTypeLabel(group.unitType) }}</p></div>
                        </div>
                        <div class="flex items-center gap-3 text-xs">
                            <span class="text-emerald-600">{{ group.inUse }} digunakan</span>
                            <span class="hidden text-muted-foreground sm:inline">{{ group.available }} tersedia</span>
                            <span class="text-muted-foreground">{{ isSportExpanded(group.sport) ? 'Tutup −' : 'Lihat +' }}</span>
                        </div>
                    </button>
                    <div v-if="isSportExpanded(group.sport)" class="bg-muted/20">
                        <article v-for="unit in group.units" :key="unit.id" class="grid gap-2 border-t px-4 py-3 first:border-t-0 md:grid-cols-[minmax(150px,1fr)_minmax(180px,1.2fr)_minmax(180px,1.2fr)] md:items-center md:px-5">
                            <div class="flex items-center justify-between gap-3 md:block">
                                <p class="text-sm font-medium">{{ unit.name }}</p>
                                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-md px-2 py-1 text-[11px] font-semibold"
                                    :class="unit.in_use ? 'bg-emerald-600/10 text-emerald-700 dark:text-emerald-400' : unit.status === 'available' ? 'bg-muted text-muted-foreground' : 'bg-rose-500/10 text-rose-700 dark:text-rose-400'">
                                    <span class="size-1.5 rounded-full" :class="unit.in_use ? 'bg-emerald-500' : unit.status === 'available' ? 'bg-slate-400' : 'bg-rose-500'"></span>
                                    {{ unitStatusLabel(unit) }}
                                </span>
                            </div>
                            <div class="min-w-0 text-xs">
                                <template v-if="unit.current">
                                    <p class="font-medium text-foreground">{{ unit.current.customer }} <span class="font-normal text-muted-foreground">· {{ unit.current.type === 'walkin' ? 'Walk-in' : 'Booking' }}</span></p>
                                    <p class="mt-0.5 font-mono text-muted-foreground">{{ unit.current.start_time }}–{{ unit.current.end_time }} · {{ unit.current.state === 'in_use' ? 'Sedang berlangsung' : 'Jadwal sekarang' }}</p>
                                </template>
                                <p v-else-if="unit.status === 'available'" class="text-muted-foreground">Belum ada penggunaan saat ini</p>
                                <p v-else class="text-rose-600">Perlu pemeriksaan / tidak dapat digunakan</p>
                            </div>
                            <div class="min-w-0 text-xs">
                                <template v-if="unit.upcoming.length">
                                    <p class="font-medium text-sky-700 dark:text-sky-400">Berikutnya · {{ unit.upcoming[0].customer }}</p>
                                    <p class="mt-0.5 font-mono text-muted-foreground">{{ unit.upcoming[0].start_time }}–{{ unit.upcoming[0].end_time }} · {{ unit.upcoming[0].type === 'walkin' ? 'Walk-in' : 'Booking' }}</p>
                                    <p v-if="unit.upcoming.length > 1" class="mt-0.5 text-muted-foreground">+{{ unit.upcoming.length - 1 }} jadwal berikutnya</p>
                                </template>
                                <p v-else class="text-muted-foreground">Tidak ada jadwal berikutnya</p>
                            </div>
                        </article>
                    </div>
                </section>
            </div>
            <div v-else class="px-5 py-10 text-center text-sm text-muted-foreground">Tidak ada unit pada status ini.</div>
        </section>

        <section class="overflow-hidden rounded-xl border bg-card">
            <div class="border-b px-4 py-4 md:px-5">
                <h2 class="font-semibold">Aktivitas hari ini</h2>
                <p class="mt-1 text-xs text-muted-foreground">Pilih aktivitas untuk melihat rincian tanpa memenuhi halaman sekaligus.</p>
                <div class="mt-4 flex flex-wrap gap-1.5">
                    <button type="button" @click="activityTab = 'access'" class="rounded-lg px-3 py-2 text-xs font-medium" :class="activityTab === 'access' ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground hover:bg-muted/70'">Akses membership <span class="ml-1 opacity-75">{{ state.todayMembershipAccesses.length }}</span></button>
                    <button type="button" @click="activityTab = 'trainer'" class="rounded-lg px-3 py-2 text-xs font-medium" :class="activityTab === 'trainer' ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground hover:bg-muted/70'">Trainer <span class="ml-1 opacity-75">{{ state.todayTrainerSchedules.length }}</span></button>
                    <button type="button" @click="activityTab = 'booking'" class="rounded-lg px-3 py-2 text-xs font-medium" :class="activityTab === 'booking' ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground hover:bg-muted/70'">Booking <span class="ml-1 opacity-75">{{ state.bookings.length }}</span></button>
                    <button type="button" @click="activityTab = 'class'" class="rounded-lg px-3 py-2 text-xs font-medium" :class="activityTab === 'class' ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground hover:bg-muted/70'">Kelas <span class="ml-1 opacity-75">{{ state.todaysClasses.length }}</span></button>
                </div>
            </div>

            <div v-if="activityTab === 'access'">
                <div v-if="state.todayMembershipAccesses.length" class="divide-y">
                    <div v-for="item in state.todayMembershipAccesses" :key="item.id" class="flex items-center gap-3 px-4 py-3 md:px-5">
                        <img v-if="item.image_profile_url" :src="item.image_profile_url" :alt="'Foto ' + item.member_name" class="size-10 rounded-full object-cover" />
                        <div v-else class="grid size-10 shrink-0 place-items-center rounded-full bg-muted text-xs font-semibold text-muted-foreground">{{ item.member_name.split(' ').map(part => part[0]).slice(0, 2).join('').toUpperCase() }}</div>
                        <div class="min-w-0 flex-1"><p class="truncate text-sm font-medium">{{ item.member_name }}</p><p class="truncate text-xs text-muted-foreground">{{ item.sport }} · {{ item.device }}</p></div>
                        <p class="shrink-0 text-right font-mono text-xs text-muted-foreground">{{ item.accessed_at || '—' }}</p>
                    </div>
                </div>
                <p v-else class="px-5 py-10 text-center text-sm text-muted-foreground">Belum ada akses membership hari ini.</p>
            </div>

            <div v-else-if="activityTab === 'trainer'">
                <div v-if="state.todayTrainerSchedules.length" class="divide-y">
                    <div v-for="trainer in state.todayTrainerSchedules" :key="trainer.id" class="px-4 py-4 md:px-5">
                        <div class="flex items-center gap-3">
                            <img v-if="trainer.image_profile_url" :src="trainer.image_profile_url" :alt="'Foto ' + trainer.trainer_name" class="size-9 rounded-full object-cover" />
                            <div v-else class="grid size-9 shrink-0 place-items-center rounded-full bg-muted text-xs font-semibold">{{ trainer.trainer_name.split(' ').map(part => part[0]).slice(0, 2).join('').toUpperCase() }}</div>
                            <div><p class="text-sm font-semibold">{{ trainer.trainer_name }}</p><p class="text-xs text-muted-foreground">{{ trainer.session_count }} sesi hari ini</p></div>
                        </div>
                        <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            <div v-for="schedule in trainer.schedules" :key="schedule.id" class="rounded-lg bg-muted/50 px-3 py-2.5 text-xs">
                                <p class="font-mono font-semibold">{{ schedule.start_time }}–{{ schedule.end_time }}</p>
                                <p class="mt-1 font-medium">{{ schedule.member }}</p>
                                <p class="mt-0.5 text-muted-foreground">{{ schedule.sport }}<span v-if="schedule.package"> · {{ schedule.package }}</span></p>
                                <p class="mt-1 text-muted-foreground">Member {{ schedule.member_attended ? 'hadir' : 'belum hadir' }} · Trainer {{ schedule.trainer_attended ? 'hadir' : 'belum hadir' }}</p>
                            </div>
                        </div>
                    </div>
                </div>
                <p v-else class="px-5 py-10 text-center text-sm text-muted-foreground">Belum ada jadwal trainer hari ini.</p>
            </div>

            <div v-else-if="activityTab === 'booking'" class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b bg-muted/30 text-left text-xs text-muted-foreground"><tr><th class="px-4 py-3 font-medium md:px-5">Waktu</th><th class="px-4 py-3 font-medium">Unit</th><th class="px-4 py-3 font-medium">Pelanggan</th><th class="px-4 py-3 font-medium">Status</th></tr></thead>
                    <tbody class="divide-y">
                        <tr v-for="booking in state.bookings" :key="booking.id"><td class="whitespace-nowrap px-4 py-3 font-mono text-xs md:px-5">{{ booking.start_time }}–{{ booking.end_time }}</td><td class="px-4 py-3">{{ booking.court || '—' }}</td><td class="px-4 py-3">{{ booking.customer }}</td><td class="px-4 py-3"><span class="rounded-md px-2 py-1 text-xs" :class="statusClass(booking.status)">{{ statusLabel(booking.status) }}</span></td></tr>
                        <tr v-if="!state.bookings.length"><td colspan="4" class="px-4 py-10 text-center text-muted-foreground">Belum ada booking hari ini.</td></tr>
                    </tbody>
                </table>
            </div>

            <div v-else-if="activityTab === 'class'" class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b bg-muted/30 text-left text-xs text-muted-foreground"><tr><th class="px-4 py-3 font-medium md:px-5">Waktu</th><th class="px-4 py-3 font-medium">Kelas / peserta</th><th class="px-4 py-3 font-medium">Status</th></tr></thead>
                    <tbody class="divide-y">
                        <tr v-for="item in state.todaysClasses" :key="item.id"><td class="whitespace-nowrap px-4 py-3 font-mono text-xs md:px-5">{{ item.start_time }}–{{ item.end_time }}</td><td class="px-4 py-3"><p class="font-medium">{{ item.class_name }} · {{ item.participant_count }} / {{ item.capacity || '∞' }} peserta</p><p class="text-xs text-muted-foreground">{{ item.sport || '—' }} · {{ item.trainer || 'Trainer belum ditentukan' }}</p><p v-if="item.customer" class="mt-1 truncate text-xs text-muted-foreground">{{ item.customer }}</p></td><td class="px-4 py-3"><span class="rounded-md px-2 py-1 text-xs" :class="statusClass(item.status)">{{ statusLabel(item.status) }}</span></td></tr>
                        <tr v-if="!state.todaysClasses.length"><td colspan="3" class="px-4 py-10 text-center text-muted-foreground">Belum ada kelas hari ini.</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
        <p class="flex items-center justify-center gap-2 text-center text-xs text-muted-foreground"><CheckCircle2 class="size-3.5 text-emerald-600" /> Data diperbarui otomatis setiap 30 detik. Pembaruan terakhir {{ state.generatedAt }}.</p>
    </div>
</template>
