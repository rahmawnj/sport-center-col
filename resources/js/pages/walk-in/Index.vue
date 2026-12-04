<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Court = { id: number; name: string; price_adjustment: number };
type PricingRule = { day_of_week: string; start_time: string; end_time: string; pricing_type: 'regular' | 'promo'; min_duration_minutes: number };
type Sport = { id: number; name: string; slug: string; courts: Court[]; has_pricing: boolean; pricing_rules: PricingRule[] };
type Quote = {
    server_now: string;
    start_time: string;
    end_time: string;
    total: number;
    min_duration_minutes: number;
    breakdown: { label: string; minutes?: number; amount: number }[];
    courts: (Court & { is_available: boolean })[];
    requires_court: boolean;
    bookings?: { start_time: string; end_time: string; status: string }[];
};

const props = defineProps<{
    sports: Sport[];
    initialSportId: number | null;
    initialCourtId: number | null;
    initialSelectionLabel: string | null;
    initialSelectionWarning: string | null;
    currentUser: { name: string; email: string } | null;
    serverNow: string;
    todayBookings: { start_time: string; end_time: string; status: string }[];
    step: 'select' | 'form';
}>();

const serverClock = ref({ serverMs: new Date(props.serverNow).getTime(), clientMs: Date.now() });
const clockTick = ref(0);
let clockTimer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    clockTimer = setInterval(() => { clockTick.value++; }, 1000);
});
onUnmounted(() => {
    if (clockTimer) clearInterval(clockTimer);
});
const liveNow = computed(() => {
    void clockTick.value;
    return new Date(serverClock.value.serverMs + Date.now() - serverClock.value.clientMs);
});
const dateValue = (value: Date) => value.getFullYear() + '-' + String(value.getMonth() + 1).padStart(2, '0') + '-' + String(value.getDate()).padStart(2, '0');
const liveDate = computed(() => dateValue(liveNow.value));
const clockLabel = computed(() => new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
}).format(liveNow.value));
const liveDateLabel = computed(() => new Intl.DateTimeFormat('id-ID', {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
}).format(liveNow.value));
const minuteKey = computed(() => {
    const value = liveNow.value;
    return dateValue(value) + '-' + value.getHours() + '-' + value.getMinutes();
});

const isFormStep = computed(() => props.step === 'form');
const sport = ref<Sport | null>(props.sports.find((item) => item.id === props.initialSportId) ?? null);
function getMinimumDuration(item: Sport | null): number {
    if (!item) return 60;
    const value = liveNow.value;
    const dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    const day = dayNames[value.getDay()];
    const minuteOfDay = value.getHours() * 60 + value.getMinutes();
    const matchingRules = item.pricing_rules
        .filter((rule) => rule.day_of_week === day)
        .filter((rule) => {
            const [startHour, startMinute] = rule.start_time.split(':').map(Number);
            const [endHour, endMinute] = rule.end_time.split(':').map(Number);
            return minuteOfDay >= startHour * 60 + startMinute && minuteOfDay < endHour * 60 + endMinute;
        })
        .sort((a, b) => (a.pricing_type === 'promo' ? 0 : 1) - (b.pricing_type === 'promo' ? 0 : 1));
    return matchingRules[0]?.min_duration_minutes ?? 60;
}
// Minimum duration is captured when a sport is selected. It must not change
// while the customer is choosing a duration, otherwise the selection can jump.
const minimumDuration = ref(getMinimumDuration(sport.value));
const duration = ref(minimumDuration.value);
const durationOptions = computed(() => {
    const options: number[] = [];
    for (let minutes = minimumDuration.value; minutes <= 300; minutes += 30) options.push(minutes);
    if (duration.value >= minimumDuration.value && duration.value <= 300 && !options.includes(duration.value)) options.push(duration.value);
    return options.sort((a, b) => a - b);
});
const quote = ref<Quote | null>(null);
const loading = ref(false);
const quoteError = ref('');
const selectedCourtId = ref<number | null>(props.initialCourtId);

const paymentMethod = ref<'qris' | 'cash'>('qris');
const startMode = ref<'now' | 'scheduled'>('now');
const scheduledStartTime = ref('');
const termsAccepted = ref(false);
let quoteRequest = 0;

const form = useForm({
    sport_id: sport.value?.id ?? null,
    court_id: null as number | null,
    duration_minutes: duration.value,
    start_mode: 'now' as 'now' | 'scheduled',
    scheduled_start_time: null as string | null,
    guest_name: props.currentUser?.name ?? '',
    guest_email: props.currentUser?.email ?? '',
    guest_phone: '',
    payment_method: paymentMethod.value,
    terms_accepted: false,
});

const availableCourts = computed(() => quote.value?.courts.filter((court) => court.is_available) ?? []);
const selectedCourt = computed(() => quote.value?.courts.find((court) => court.id === selectedCourtId.value) ?? null);
const selectedCourtInfo = computed(() => sport.value?.courts.find((court) => court.id === selectedCourtId.value) ?? selectedCourt.value ?? null);
const total = computed(() => quote.value ? Math.max(0, quote.value.total + (selectedCourtInfo.value?.price_adjustment ?? 0)) : 0);
const bookingSchedule = computed(() => props.todayBookings ?? []);
const timeLabel = (value: string) => {
    const [hour, minute] = value.split(':').map(Number);
    return new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false })
        .format(new Date(2000, 0, 1, hour, minute));
};
const scheduledTimeOptions = computed(() => {
    const now = liveNow.value;
    const currentMinutes = now.getHours() * 60 + now.getMinutes();
    const firstOption = Math.ceil((currentMinutes + 1) / 15) * 15;
    const options: string[] = [];
    for (let minutes = firstOption; minutes < 24 * 60; minutes += 15) {
        options.push(String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0'));
    }
    return options;
});

watch([() => sport.value?.id, duration, minuteKey, isFormStep, startMode, scheduledStartTime], () => {
    if (isFormStep.value && sport.value) {
        void checkPrice();
    } else {
        quoteRequest++;
        loading.value = false;
        quote.value = null;
        quoteError.value = '';
    }
}, { immediate: true });

const canSubmit = computed(() => !!sport.value && !!selectedCourt.value?.is_available && !!quote.value
    && (startMode.value === 'now' || !!scheduledStartTime.value)
    && termsAccepted.value && !form.processing && !loading.value);

function navigateToStep(step: 'select' | 'form') {
    if (step === 'form' && (!sport.value || selectedCourtId.value === null)) return;
    const url = new URL('/walk-in' + (step === 'form' ? '/form' : ''), window.location.origin);
    if (sport.value) url.searchParams.set('sport', String(sport.value.id));
    if (selectedCourtId.value !== null) url.searchParams.set('court', String(selectedCourtId.value));
    window.location.href = url.toString();
}

function selectSport(item: Sport) {
    sport.value = item;
    minimumDuration.value = Math.min(getMinimumDuration(item), 300);
    duration.value = minimumDuration.value;
    quote.value = null;
    selectedCourtId.value = null;
    quoteError.value = '';
}

async function checkPrice() {
    if (!sport.value) return;
    if (startMode.value === 'scheduled' && !scheduledStartTime.value) {
        quoteRequest++;
        loading.value = false;
        quote.value = null;
        quoteError.value = 'Pilih jam mulai untuk menghitung tarif dan ketersediaan.';
        return;
    }
    const requestId = ++quoteRequest;
    const previousCourtId = selectedCourtId.value;
    loading.value = true;
    quoteError.value = '';
    try {
        const params = new URLSearchParams({
            sport_id: String(sport.value.id),
            duration_minutes: String(duration.value),
            start_mode: startMode.value,
        });
        if (startMode.value === 'scheduled' && scheduledStartTime.value) params.set('scheduled_start_time', scheduledStartTime.value);
        if (selectedCourtId.value !== null) params.set('court_id', String(selectedCourtId.value));
        const response = await fetch('/walk-in/availability?' + params.toString(), {
            headers: { Accept: 'application/json' },
        });
        const data = await response.json();
        if (requestId !== quoteRequest) return;
        if (!response.ok) {
            const errors = data.errors ? Object.values(data.errors).flat() : [];
            throw new Error(String(errors[0] ?? data.message ?? 'Tarif atau ketersediaan tidak dapat dihitung.'));
        }
        if (data.server_now) {
            serverClock.value = { serverMs: new Date(data.server_now).getTime(), clientMs: Date.now() };
        }
        quote.value = data;
        selectedCourtId.value = data.courts?.some((court: Quote['courts'][number]) => court.id === previousCourtId)
            ? previousCourtId
            : null;
        if (data.requires_court && !data.courts.some((court: Quote['courts'][number]) => court.is_available)) {
            quoteError.value = 'Tidak ada lapangan yang tersedia pada rentang waktu tersebut.';
        }
    } catch (error) {
        if (requestId === quoteRequest) {
            quote.value = null;
            quoteError.value = error instanceof Error ? error.message : 'Gagal menghitung tarif Walk-in.';
        }
    } finally {
        if (requestId === quoteRequest) loading.value = false;
    }
}

function submit() {
    if (!canSubmit.value || !sport.value) return;
    form.sport_id = sport.value.id;
    form.court_id = selectedCourt.value?.id ?? null;
    form.duration_minutes = duration.value;
    form.start_mode = startMode.value;
    form.scheduled_start_time = startMode.value === 'scheduled' ? scheduledStartTime.value : null;
    form.payment_method = paymentMethod.value;
    form.terms_accepted = termsAccepted.value;
    form.post('/walk-in', { preserveScroll: true });
}

function money(value: number) {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}
function durationLabel(value: number) {
    const hours = Math.floor(value / 60);
    const minutes = value % 60;
    return (hours ? hours + ' jam ' : '') + (minutes ? minutes + ' menit' : '');
}
</script>

<template>
    <Head title="Beli Walk-in" />
    <PublicLayout>
        <main class="min-h-screen bg-slate-50 px-4 py-10 text-slate-900">
            <div class="mx-auto max-w-5xl">
                <header class="mb-6">
                    <h1 class="text-2xl font-black text-slate-900 sm:text-3xl">{{ isFormStep ? 'Pembelian Walk-in' : 'Pilih Sport & Lapangan' }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ isFormStep ? 'Atur durasi dan selesaikan pembayaran.' : 'Pilih sport dan lapangan untuk melanjutkan.' }}</p>
                </header>

                <div v-if="!isFormStep && (props.initialSelectionLabel || props.initialSelectionWarning)" class="mt-4 rounded-2xl border px-4 py-3 text-sm" :class="props.initialSelectionLabel ? 'border-lime-200 bg-lime-50 text-lime-900' : 'border-amber-200 bg-amber-50 text-amber-900'">
                    <p v-if="props.initialSelectionLabel" class="font-bold">QR meja terdeteksi: {{ props.initialSelectionLabel }}</p>
                    <p v-if="props.initialSelectionWarning">{{ props.initialSelectionWarning }}</p>
                    <p v-if="props.initialSelectionLabel" class="mt-1 text-xs font-normal">Fasilitas dan meja sudah dipilih otomatis. Pastikan meja sesuai sebelum melanjutkan.</p>
                </div>

                <div v-if="isFormStep" class="mb-5 rounded-2xl border border-lime-200 bg-lime-50 p-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-lime-800">Pilihan sport dan lapangan</p>
                    <div class="mt-2 grid grid-cols-2 gap-3">
                        <div><p class="text-xs text-slate-500">Sport</p><p class="font-extrabold text-slate-900">{{ sport?.name ?? 'Belum dipilih' }}</p></div>
                        <div><p class="text-xs text-slate-500">Meja / Lapangan</p><p class="font-extrabold text-slate-900">{{ selectedCourtInfo?.name ?? 'Belum dipilih' }}</p></div>
                    </div>
                </div>

                <div class="grid gap-5" :class="isFormStep ? 'lg:grid-cols-[minmax(0,1.4fr)_minmax(300px,.8fr)]' : 'max-w-3xl'">
                    <section class="space-y-6 rounded-3xl bg-white p-5 shadow-sm sm:p-7">
                        <div v-if="!isFormStep">
                            <h2 class="text-lg font-extrabold">1. Pilih sport</h2>
                            <div v-if="sports.length" class="mt-3 grid gap-3 sm:grid-cols-2">
                                <button v-for="item in sports" :key="item.id" type="button"
                                    class="rounded-2xl border p-4 text-left transition"
                                    :class="sport?.id === item.id ? 'border-[#a4da01] bg-lime-50 ring-1 ring-[#a4da01]' : 'border-slate-200 hover:border-slate-300'"
                                    @click="selectSport(item)">
                                    <span class="font-bold">{{ item.name }}</span>
                                </button>
                            </div>
                            <p v-else class="mt-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Belum ada fasilitas yang membuka layanan Walk-in.</p>
                        </div>

                        <div v-if="!isFormStep && sport && sport.courts.length > 0" class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">2. Pilih lapangan</h2>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <button v-for="court in sport.courts" :key="court.id" type="button"
                                    class="rounded-xl border p-4 text-left transition"
                                    :class="selectedCourtId === court.id ? 'border-[#a4da01] bg-lime-50 ring-1 ring-[#a4da01]' : 'border-slate-200 hover:border-slate-300'"
                                    @click="selectedCourtId = court.id">
                                    <span class="font-bold">{{ court.name }}</span>
                                </button>
                            </div>
                        </div>

                        <div v-if="isFormStep" class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">Waktu mulai</h2>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <button type="button" class="rounded-xl border px-4 py-3 text-sm font-bold" :class="startMode === 'now' ? 'border-[#a4da01] bg-lime-50 text-[#001428]' : 'border-slate-200 text-slate-600'" @click="startMode = 'now'">Sekarang (Now)</button>
                                <button type="button" class="rounded-xl border px-4 py-3 text-sm font-bold" :class="startMode === 'scheduled' ? 'border-[#a4da01] bg-lime-50 text-[#001428]' : 'border-slate-200 text-slate-600'" @click="startMode = 'scheduled'">Pilih waktu</button>
                            </div>
                            <div v-if="startMode === 'scheduled'" class="mt-3 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                                <label for="scheduled-start-time" class="block text-sm font-bold text-slate-800">Pilih jam mulai hari ini</label>
                                <select id="scheduled-start-time" v-model="scheduledStartTime" :disabled="scheduledTimeOptions.length === 0"
                                    class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base font-semibold text-slate-800 shadow-sm outline-none transition focus:border-lime-500 focus:ring-2 focus:ring-lime-200 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400">
                                    <option value="" disabled>{{ scheduledTimeOptions.length ? 'Pilih jam mulai' : 'Tidak ada jadwal tersisa hari ini' }}</option>
                                    <option v-for="time in scheduledTimeOptions" :key="time" :value="time">{{ timeLabel(time) }} WIB</option>
                                </select>
                                <p class="mt-2 text-xs text-slate-500">Jam yang sudah lewat otomatis tidak ditampilkan. Pilihan tersedia setiap 15 menit.</p>
                            </div>
                            <p v-else class="mt-2 text-xs text-slate-500">Waktu mulai mengikuti waktu server saat transaksi dibuat. Kolom jadwal mulai dan selesai disimpan kosong.</p>
                            <div v-if="selectedCourtId !== null && bookingSchedule.length" class="mt-4 rounded-2xl border border-slate-200 p-4">
                                <h3 class="text-sm font-extrabold">Jadwal booking hari ini</h3>
                                <div v-for="(booking, index) in bookingSchedule" :key="index" class="mt-2 flex items-center justify-between gap-3 text-sm">
                                    <span class="font-semibold">{{ booking.start_time }} - {{ booking.end_time }}</span>
                                    <span class="text-xs capitalize text-slate-500">{{ booking.status }}</span>
                                </div>
                            </div>
                            <p v-else-if="selectedCourtId !== null" class="mt-3 text-xs text-slate-500">Belum ada booking pada lapangan ini hari ini.</p>
                        </div>

                        <div v-if="isFormStep" class="border-t border-slate-100 pt-5">
                            <div class="flex items-center justify-between gap-3">
                                <h2 class="text-lg font-extrabold">{{ quote?.requires_court ? '3' : '2' }}. Durasi penggunaan</h2>
                                <span class="rounded-full bg-lime-100 px-3 py-1 text-xs font-bold text-lime-800">{{ durationLabel(duration) }}</span>
                            </div>
                            <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <button v-for="minutes in durationOptions" :key="minutes" type="button"
                                    class="rounded-xl border px-3 py-3 text-sm font-semibold transition"
                                    :class="duration === minutes ? 'border-[#a4da01] bg-lime-50 text-[#001428] ring-1 ring-[#a4da01]' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'"
                                    @click="duration = minutes">
                                    {{ durationLabel(minutes) }}
                                </button>
                            </div>
                            <div v-if="sport" class="mt-4 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                                <div class="flex items-center justify-between gap-3">
                                    <h3 class="text-sm font-extrabold text-slate-800">Kalkulasi harga</h3>
                                    <span v-if="loading" class="text-xs font-medium text-slate-500">Menghitung...</span>
                                </div>
                                <template v-if="quote">
                                    <div class="mt-3 flex justify-between gap-3 text-sm"><span class="text-slate-500">Durasi</span><span class="font-semibold">{{ durationLabel(duration) }}</span></div>
                                    <div v-for="(item, index) in quote.breakdown" :key="index" class="mt-2 flex justify-between gap-3 text-sm"><span class="text-slate-600">{{ item.label }}</span><span class="shrink-0 font-semibold">{{ money(item.amount) }}</span></div>
                                    <div class="mt-3 flex justify-between border-t border-slate-200 pt-3"><span class="font-bold">Estimasi total</span><strong class="text-xl font-black text-[#001428]">{{ money(quote.total) }}</strong></div>
                                </template>
                                <p v-if="quoteError" role="alert" class="mt-3 rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{{ quoteError }}</p>
                            </div>
                        </div>

                        <div v-if="isFormStep" class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">2. Data pemesan <span class="text-sm font-medium text-slate-400">(opsional)</span></h2>
                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                <label class="block text-sm font-semibold">Nama (opsional)
                                    <input v-model="form.guest_name" type="text" autocomplete="name" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-normal" />
                                    <span v-if="form.errors.guest_name" class="mt-1 block text-xs text-rose-600">{{ form.errors.guest_name }}</span>
                                </label>
                                <label class="block text-sm font-semibold">Email (opsional)
                                    <input v-model="form.guest_email" type="email" autocomplete="email" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-normal" />
                                    <span v-if="form.errors.guest_email" class="mt-1 block text-xs text-rose-600">{{ form.errors.guest_email }}</span>
                                </label>
                                <label class="block text-sm font-semibold sm:col-span-2">Nomor HP (opsional)
                                    <input v-model="form.guest_phone" type="tel" autocomplete="tel" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-normal" />
                                    <span v-if="form.errors.guest_phone" class="mt-1 block text-xs text-rose-600">{{ form.errors.guest_phone }}</span>
                                </label>
                            </div>
                        </div>

                        <div v-if="isFormStep" class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">3. Metode pembayaran</h2>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <button type="button" class="rounded-xl border p-4 text-left" :class="paymentMethod === 'qris' ? 'border-[#a4da01] bg-lime-50' : 'border-slate-200'" @click="paymentMethod = 'qris'">
                                    <span class="block font-bold">Generate QRIS</span><span class="mt-1 block text-xs text-slate-500">Buat QRIS otomatis dan bayar melalui aplikasi pembayaran.</span>
                                </button>
                                <button type="button" class="rounded-xl border p-4 text-left" :class="paymentMethod === 'cash' ? 'border-[#a4da01] bg-lime-50' : 'border-slate-200'" @click="paymentMethod = 'cash'">
                                    <span class="block font-bold">Bayar di tempat</span><span class="mt-1 block text-xs text-slate-500">Selesaikan pembayaran langsung di kasir.</span>
                                </button>
                            </div>
                        </div>
                        <div v-if="!isFormStep" class="border-t border-slate-100 pt-5">
                            <button type="button" :disabled="!sport || selectedCourtId === null"
                                class="w-full rounded-xl bg-[#a4da01] px-5 py-4 text-sm font-extrabold text-[#001428] disabled:cursor-not-allowed disabled:opacity-50"
                                @click="navigateToStep('form')">
                                Lanjut pilih durasi dan pembayaran
                            </button>
                        </div>
                    </section>

                    <aside v-if="isFormStep" class="h-fit rounded-3xl bg-white p-5 shadow-sm sm:p-6 lg:sticky lg:top-6">
                        <div class="flex items-center justify-between gap-3"><h2 class="text-lg font-extrabold">Ringkasan pembelian</h2><button v-if="isFormStep" type="button" class="text-xs font-bold text-emerald-700 hover:underline" @click="navigateToStep('select')">Ubah sport/meja</button></div>
                        <div class="mt-4 space-y-3 text-sm">
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Fasilitas</span><span class="text-right font-semibold">{{ sport?.name ?? 'Belum dipilih' }}</span></div>
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Tanggal</span><span class="font-semibold">{{ liveDate }}</span></div>
                            <div v-if="isFormStep" class="flex justify-between gap-4"><span class="text-slate-500">Durasi</span><span class="font-semibold">{{ durationLabel(duration) }}</span></div>
                            <div v-if="selectedCourtInfo" class="flex justify-between gap-4"><span class="text-slate-500">Meja / Lapangan</span><span class="font-semibold">{{ selectedCourtInfo.name }}</span></div>
                        </div>
                        <div v-if="isFormStep && quote" class="mt-5 border-t border-dashed border-slate-200 pt-4">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Rincian tarif</p>
                            <div v-for="(item, index) in quote.breakdown" :key="index" class="mt-3 flex justify-between gap-3 text-sm">
                                <span class="text-slate-600">{{ item.label }}<small v-if="item.minutes" class="block text-xs text-slate-400">{{ item.minutes }} menit</small></span>
                                <span class="shrink-0 font-semibold" :class="item.amount < 0 ? 'text-emerald-700' : ''">{{ money(item.amount) }}</span>
                            </div>
                            <div class="mt-4 flex justify-between border-t border-slate-100 pt-3 text-sm"><span class="text-slate-500">Penyesuaian lapangan</span><span class="font-semibold">{{ money(selectedCourtInfo?.price_adjustment ?? 0) }}</span></div>
                            <div class="mt-4 flex items-end justify-between border-t border-slate-100 pt-4"><span class="font-bold">Total</span><strong class="text-2xl font-black text-[#001428]">{{ money(total) }}</strong></div>
                        </div>

                        <label v-if="isFormStep" class="mt-5 flex items-start gap-3 text-xs leading-5 text-slate-600">
                            <input v-model="termsAccepted" type="checkbox" class="mt-1 rounded border-slate-300 text-lime-600 focus:ring-lime-500" />
                            Saya menyetujui detail waktu, durasi, dan total biaya Walk-in.
                        </label>
                        <div v-if="isFormStep && Object.keys(form.errors).length" class="mt-3 rounded-xl bg-rose-50 p-3 text-xs text-rose-700">
                            <p v-for="(message, key) in form.errors" :key="key">{{ message }}</p>
                        </div>
                        <button v-if="isFormStep" type="button" :disabled="!canSubmit" class="mt-5 w-full rounded-xl bg-[#a4da01] px-5 py-4 text-sm font-extrabold text-[#001428] disabled:cursor-not-allowed disabled:opacity-50" @click="submit">
                            {{ form.processing ? 'Menyimpan...' : 'Buat pembelian Walk-in' }}
                        </button>
                        <p v-if="isFormStep" class="mt-3 text-center text-xs leading-5 text-slate-500">Status transaksi belum dibayar sampai pembayaran diverifikasi.</p>
                    </aside>
                </div>
            </div>
        </main>
    </PublicLayout>
</template>
