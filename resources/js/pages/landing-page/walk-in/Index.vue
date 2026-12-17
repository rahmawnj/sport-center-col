<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import CheckoutBreadcrumbs from '@/components/CheckoutBreadcrumbs.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { ArrowLeft, ArrowRight, Check, Loader2, X } from '@lucide/vue';

type Unit = { id: number; name: string; price_adjustment: number };
type PricingRule = { day_of_week: string; start_time: string | null; end_time: string | null; pricing_type: 'regular' | 'promo' | 'duration_promo'; price: number | null; min_duration_minutes: number; duration_threshold_minutes: number | null; max_duration_minutes: number | null; discount_type: 'percentage' | 'fixed' | null; discount_value: number | null };
type Sport = { id: number; name: string; slug: string; unit_type?: string | null; image?: string | null; units: Unit[]; has_pricing: boolean; pricing_rules: PricingRule[] };
type Quote = {
    server_now: string;
    start_time: string;
    end_time: string;
    total: number;
    min_duration_minutes: number;
    breakdown: { label: string; minutes?: number; amount: number }[];
    units: (Unit & { is_available: boolean; next_start_time?: string; booked_times?: { start_time: string; end_time: string; date?: string; type?: string }[] })[];
    requires_unit: boolean;
    bookings?: { start_time: string; end_time: string; status: string }[];
};

const props = defineProps<{
    sports: Sport[];
    initialSportId: number | null;
    initialUnitId: number | null;
    initialSelectionLabel: string | null;
    initialSelectionWarning: string | null;
    currentUser: { name: string; email: string } | null;
    canPurchase: boolean;
    serverNow: string;
    todayBookings: { start_time: string; end_time: string; status: string }[];
    activeUsageSessions: { unit_name: string; start_time: string; end_time: string }[];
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
const todayPricingRules = computed(() => {
    const dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    const day = dayNames[liveNow.value.getDay()];
    return (sport.value?.pricing_rules ?? []).filter((rule) => rule.day_of_week === day)
        .sort((a, b) => {
            const order = (type: PricingRule['pricing_type']) => type === 'promo' ? 0 : type === 'regular' ? 1 : 2;
            return order(a.pricing_type) - order(b.pricing_type) || (a.start_time ?? '').localeCompare(b.start_time ?? '');
        });
});
const todayLabel = computed(() => new Intl.DateTimeFormat('id-ID', { weekday: 'long' }).format(liveNow.value));
const minuteKey = computed(() => {
    const value = liveNow.value;
    return dateValue(value) + '-' + value.getHours() + '-' + value.getMinutes();
});

const isFormStep = computed(() => props.step === 'form');
const unitLabel = computed(() => {
    const type = (sport.value?.unit_type ?? '').toLowerCase();
    const labels: Record<string, string> = {
        table: 'Meja',
        court: 'Lapangan',
        field: 'Lapangan',
        room: 'Ruangan',
        lane: 'Lintasan',
        bike: 'Sepeda',
    };
    return labels[type] ?? 'Unit';
});
const sport = ref<Sport | null>(props.sports.find((item) => item.id === props.initialSportId) ?? null);
function getMinimumDuration(item: Sport | null): number {
    if (!item) return 60;
    const value = liveNow.value;
    const dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    const day = dayNames[value.getDay()];
    const minuteOfDay = value.getHours() * 60 + value.getMinutes();
    const matchingRules = item.pricing_rules
        .filter((rule) => rule.day_of_week === day && rule.pricing_type !== 'duration_promo')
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
const duration = ref(Math.max(60, minimumDuration.value));
const durationOptions = computed(() => {
    const options: number[] = [];
    for (let minutes = minimumDuration.value; minutes <= 300; minutes += 30) options.push(minutes);
    if (duration.value >= minimumDuration.value && duration.value <= 300 && !options.includes(duration.value)) options.push(duration.value);
    return options.sort((a, b) => a - b);
});
const quote = ref<Quote | null>(null);
const loading = ref(false);
const quoteError = ref('');
const selectedUnitId = ref<number | null>(props.initialUnitId);

const startMode = ref<'now' | 'scheduled'>('now');
const scheduledStartTime = ref('');
const termsAccepted = ref(false);
let quoteRequest = 0;
let quoteAbortController: AbortController | null = null;

const form = useForm({
    sport_id: sport.value?.id ?? null,
    unit_id: null as number | null,
    duration_minutes: duration.value,
    start_mode: 'now' as 'now' | 'scheduled',
    scheduled_start_time: null as string | null,
    guest_name: props.currentUser?.name ?? '',
    guest_email: props.currentUser?.email ?? '',
    guest_phone: '',
    payment_method: 'qris',
    terms_accepted: false,
});

const availableUnits = computed(() => quote.value?.units.filter((unit) => unit.is_available) ?? []);
const selectedUnit = computed(() => quote.value?.units.find((unit) => unit.id === selectedUnitId.value) ?? null);
const selectedUnitInfo = computed(() => sport.value?.units.find((unit) => unit.id === selectedUnitId.value) ?? selectedUnit.value ?? null);
const total = computed(() => quote.value ? Math.max(0, quote.value.total + (selectedUnitInfo.value?.price_adjustment ?? 0)) : 0);
const bookingSchedule = computed(() => props.todayBookings ?? []);
const showActiveSessionModal = ref(false);
onMounted(() => { showActiveSessionModal.value = isFormStep.value && (props.activeUsageSessions?.length ?? 0) > 0; });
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

watch([() => sport.value?.id, selectedUnitId, duration, minuteKey, isFormStep, startMode, scheduledStartTime], () => {
    if (isFormStep.value && sport.value) {
        void checkPrice();
    } else {
        quoteRequest++;
        quoteAbortController?.abort();
        quoteAbortController = null;
        loading.value = false;
        quote.value = null;
        quoteError.value = '';
    }
}, { immediate: true });

const canSubmit = computed(() => !!sport.value && !!selectedUnit.value?.is_available && !!quote.value
    && (startMode.value === 'now' || !!scheduledStartTime.value)
    && termsAccepted.value && !form.processing && !loading.value);

function navigateToStep(step: 'select' | 'form') {
    if (step === 'form' && (!sport.value || selectedUnitId.value === null)) return;
    const url = new URL('/walk-in' + (step === 'form' ? '/form' : ''), window.location.origin);
    if (sport.value) url.searchParams.set('sport', String(sport.value.id));
    if (selectedUnitId.value !== null) url.searchParams.set('unit', String(selectedUnitId.value));
    window.location.href = url.toString();
}

function selectSport(item: Sport) {
    sport.value = item;
    minimumDuration.value = Math.min(getMinimumDuration(item), 300);
    duration.value = Math.max(60, minimumDuration.value);
    quote.value = null;
    selectedUnitId.value = null;
    quoteError.value = '';
}

async function checkPrice() {
    if (!sport.value) return;
    if (startMode.value === 'scheduled' && !scheduledStartTime.value) {
        quoteRequest++;
        quoteAbortController?.abort();
        quoteAbortController = null;
        loading.value = false;
        quote.value = null;
        quoteError.value = 'Pilih jam mulai untuk menghitung tarif dan ketersediaan.';
        return;
    }
    const requestId = ++quoteRequest;
    quoteAbortController?.abort();
    const controller = new AbortController();
    quoteAbortController = controller;
    let requestTimedOut = false;
    const timeoutId = setTimeout(() => {
        requestTimedOut = true;
        controller.abort();
    }, 15000);
    const previousUnitId = selectedUnitId.value;
    loading.value = true;
    quoteError.value = '';
    try {
        const params = new URLSearchParams({
            sport_id: String(sport.value.id),
            duration_minutes: String(duration.value),
            start_mode: startMode.value,
        });
        if (startMode.value === 'scheduled' && scheduledStartTime.value) params.set('scheduled_start_time', scheduledStartTime.value);
        if (selectedUnitId.value !== null) params.set('unit_id', String(selectedUnitId.value));
        const response = await fetch('/walk-in/availability?' + params.toString(), {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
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
        selectedUnitId.value = data.units?.some((unit: Quote['units'][number]) => unit.id === previousUnitId)
            ? previousUnitId
            : null;
        if (data.requires_unit && !data.units.some((unit: Quote['units'][number]) => unit.is_available)) {
            quoteError.value = 'Tidak ada unit yang tersedia pada rentang waktu tersebut.';
        } else if (previousUnitId !== null && !data.units.find((unit: Quote['units'][number]) => unit.id === previousUnitId)?.is_available) {
            quoteError.value = 'Unit sedang digunakan atau sudah memiliki jadwal pada waktu tersebut. Checkout tidak dapat dilanjutkan.';
        }
    } catch (error) {
        if (requestId === quoteRequest) {
            quote.value = null;
            const message = requestTimedOut
                ? 'Kalkulasi melewati 15 detik. Periksa log Laravel dan coba lagi.'
                : error instanceof Error ? error.message : 'Gagal menghitung tarif Walk-in.';
            quoteError.value = message;
            if (!controller.signal.aborted || requestTimedOut) {
                console.error('[Walk-in] Gagal menghitung harga/ketersediaan:', error);
            }
        }
    } finally {
        clearTimeout(timeoutId);
        if (requestId === quoteRequest) {
            loading.value = false;
            quoteAbortController = null;
        }
    }
}

function submit() {
    if (!canSubmit.value || !sport.value) return;
    form.sport_id = sport.value.id;
    form.unit_id = selectedUnit.value?.id ?? null;
    form.duration_minutes = duration.value;
    form.start_mode = startMode.value;
    form.scheduled_start_time = startMode.value === 'scheduled' ? scheduledStartTime.value : null;
    form.terms_accepted = termsAccepted.value;
    form.post('/walk-in', { preserveScroll: true });
}

function pricingRuleLabel(rule: PricingRule) {
    if (rule.pricing_type === 'duration_promo') {
        const discount = rule.discount_type === 'percentage'
            ? String(rule.discount_value ?? 0) + '%'
            : money(rule.discount_value ?? 0);
        return 'Diskon durasi ' + (rule.duration_threshold_minutes ?? 0) + ' menit ke atas · ' + discount;
    }
    return (rule.pricing_type === 'promo' ? 'Promo' : 'Regular') + ' · ' + (rule.start_time ?? '--:--') + '–' + (rule.end_time ?? '--:--');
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
        <div class="min-h-screen bg-[#f6f8f3] text-slate-900">
            <header class="relative overflow-hidden [background-image:linear-gradient(rgba(0,4,11,0.82),rgba(0,4,11,0.82)),url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=2000&q=90')] bg-cover bg-center px-4 py-8 text-white sm:px-6 sm:py-10 lg:px-8 lg:py-12">
                <div v-if="showActiveSessionModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 px-4 py-6 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="active-session-title">
            <div class="relative w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl">
                <button type="button" aria-label="Tutup peringatan" class="absolute right-4 top-4 grid size-9 place-items-center rounded-full bg-slate-100 text-slate-600 transition hover:bg-slate-200" @click="showActiveSessionModal = false"><X class="size-4" /></button>
                <div class="mx-auto flex size-12 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-amber-700"><span class="block text-xl font-black leading-none">!</span></div>
                <h2 id="active-session-title" class="mt-4 text-xl font-black text-slate-900">Unit sedang digunakan</h2>
                <p class="mt-1 text-sm leading-6 text-slate-600">Ada pengguna yang masih bermain di unit ini. Perhatikan waktu selesai sebelum melanjutkan pemesanan.</p>
                <p class="mt-3 rounded-xl bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-700">Unit ini belum tersedia untuk Walk-in sekarang. Checkout akan dinonaktifkan sampai unit benar-benar kosong.</p>
                <div class="mt-4 space-y-3">
                    <div v-for="(session, index) in activeUsageSessions" :key="index" class="rounded-2xl bg-amber-50 p-4">
                        <p class="font-extrabold text-slate-900">{{ session.unit_name }}</p>
                        <p class="mt-1 text-sm text-slate-700">Sedang digunakan sampai pukul <strong>{{ session.end_time }} WIB</strong></p>
                        <p class="mt-1 text-xs text-slate-500">Mulai {{ session.start_time }} WIB</p>
                    </div>
                </div>
                <button type="button" class="mt-5 w-full rounded-xl bg-[#a4da01] px-4 py-3 text-sm font-extrabold text-[#001428] transition hover:bg-[#c9f36a]" @click="showActiveSessionModal = false">Saya mengerti</button>
            </div>
        </div>
        <div class="mx-auto w-full max-w-7xl">
                    <h1 class="mb-3 text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">Pembelian walk-in</h1>
                    <CheckoutBreadcrumbs href="/" parent="Beranda" current="Walk-in" />
                </div>
            </header>

            <div v-if="!canPurchase" class="mx-auto mt-6 w-full max-w-7xl px-4 sm:px-6 lg:px-8"><div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm font-medium text-amber-900">Akun admin dan trainer hanya dapat melihat informasi Walk-in. Fitur pemilihan dan pembelian dinonaktifkan.</div></div>
            <main :inert="!canPurchase" :class="!canPurchase ? 'opacity-60' : ''" class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <nav v-if="!props.success" aria-label="Langkah pembelian walk-in" class="mb-6 flex flex-wrap items-center gap-2">
                    <template v-for="(item, index) in [{ id: 1, label: 'Pilih olahraga & unit' }, { id: 2, label: 'Atur penggunaan' }, { id: 3, label: 'Data & pembayaran' }]" :key="item.id">
                        <div class="flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-semibold transition-colors"
                            :class="(isFormStep ? 3 : 1) === item.id ? 'bg-[#a4da01] text-[#001428]' : (isFormStep && item.id < 3) ? 'bg-slate-200 text-slate-700' : 'bg-white text-slate-400'">
                            <span class="flex size-5 items-center justify-center rounded-full text-xs"
                                :class="(isFormStep && item.id < 3) ? 'bg-[#001428] text-white' : 'bg-white/70'">
                                <Check v-if="isFormStep && item.id < 3" class="size-3" />
                                <template v-else>{{ item.id }}</template>
                            </span>
                            {{ item.label }}
                        </div>
                        <ArrowRight v-if="index < 2" class="size-4 text-slate-400" />
                    </template>
                </nav>

                <div v-if="isFormStep && sport" class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="min-w-0">
                            <p class="text-xs text-slate-500">Sport</p>
                            <p class="truncate font-extrabold text-slate-900">{{ sport.name }}</p>
                        </div>
                        <div class="min-w-0">
                            <p class="text-xs text-slate-500">{{ unitLabel }}</p>
                            <p class="truncate font-extrabold text-slate-900">{{ selectedUnitInfo?.name ?? 'Belum dipilih' }}</p>
                        </div>
                    </div>
                    <div class="mt-4 border-t border-slate-100 pt-4">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="font-extrabold text-slate-900">Pricelist {{ todayLabel }}</h2>
                            <span class="text-xs text-slate-500">{{ liveDate }}</span>
                        </div>
                        <div v-if="todayPricingRules.length" class="mt-2 divide-y divide-slate-100">
                            <div v-for="(rule, index) in todayPricingRules" :key="index" class="flex items-center justify-between gap-3 py-3 first:pt-2 last:pb-0">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-800">{{ pricingRuleLabel(rule) }}</p>
                                    <p v-if="rule.pricing_type !== 'duration_promo'" class="text-xs text-slate-500">Per jam</p>
                                </div>
                                <strong v-if="rule.price !== null" class="shrink-0 text-sm text-slate-900">{{ money(rule.price) }}<span class="font-normal text-slate-500"> / jam</span></strong>
                            </div>
                        </div>
                        <p v-else class="mt-3 text-sm text-slate-500">Belum ada tarif untuk hari ini.</p>
                    </div>
                </div>

                <div class="grid gap-6" :class="isFormStep ? 'lg:grid-cols-[minmax(0,1fr)_320px]' : 'max-w-7xl'">
                    <section class="space-y-6 rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] md:p-6">
                        <div v-if="!isFormStep">
                            <h2 class="text-lg font-extrabold">1. Pilih sport</h2>
                            <div v-if="sports.length" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                <button v-for="item in sports" :key="item.id" type="button"
                                    class="group flex h-full flex-col overflow-hidden rounded-2xl border-0 bg-[#f5f7f0] p-0 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-[#eff5e2] hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]"
                                    :class="sport?.id === item.id ? 'bg-[#e8f3c9]' : ''"
                                    @click="selectSport(item)">
                                    <img v-if="item.image" :src="item.image" :alt="item.name" class="h-40 w-full object-cover sm:h-44" />
                                    <span v-else class="flex h-40 w-full items-end bg-gradient-to-br from-[#e7f2c8] via-[#f1f7e4] to-[#dce9b9] p-5 text-sm font-bold tracking-widest text-[#587600] sm:h-44"><span class="rounded-full bg-white/70 px-3 py-1">SPORT</span></span>
                                    <span class="flex min-h-20 flex-1 items-center justify-between gap-4 p-4" :class="sport?.id === item.id ? 'bg-[#e8f3c9]' : ''">
                                        <span class="min-w-0 truncate font-bold text-slate-900">{{ item.name }}</span>
                                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-[#f1f9d8] text-[#587600] transition-colors group-hover:bg-[#a4da01] group-hover:text-[#001428]">
                                            <Check v-if="sport?.id === item.id" class="size-5" />
                                            <ArrowRight v-else class="size-4" />
                                        </span>
                                    </span>
                                </button>
                            </div>
                            <p v-else class="mt-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Belum ada fasilitas yang membuka layanan Walk-in.</p>
                        </div>

                        <div v-if="!isFormStep && sport && sport.units.length > 0" class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">2. Pilih {{ unitLabel.toLowerCase() }}</h2>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                <button v-for="unit in sport.units" :key="unit.id" type="button"
                                    class="group flex min-h-24 items-center justify-between gap-3 rounded-2xl border-0 bg-[#f5f7f0] p-4 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-[#eff5e2] hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]"
                                    :class="selectedUnitId === unit.id ? 'bg-[#e8f3c9]' : ''"
                                    @click="selectedUnitId = unit.id">
                                    <span class="flex min-w-0 flex-col">
                                        <span class="text-xs font-bold tracking-wider text-[#587600] uppercase">{{ unitLabel }}</span>
                                        <span class="mt-1 font-bold text-slate-900">{{ unit.name }}</span>
                                    </span>
                                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-[#f1f9d8] text-[#587600] transition-colors group-hover:bg-[#a4da01] group-hover:text-[#001428]"><Check v-if="selectedUnitId === unit.id" class="size-5" /><ArrowRight v-else class="size-4" /></span>
                                </button>
                            </div>
                        </div>

                        <div v-if="isFormStep" class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">Waktu mulai</h2>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <button type="button" class="rounded-xl border-0 px-4 py-3 text-sm font-bold transition hover:bg-[#eff5e2] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]" :class="startMode === 'now' ? 'bg-[#e8f3c9] text-[#001428]' : 'bg-[#f5f7f0] text-slate-600'" @click="startMode = 'now'">Sekarang (Now)</button>
                                <button type="button" class="hidden rounded-xl border-0 px-4 py-3 text-sm font-bold transition hover:bg-[#eff5e2] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]" :class="startMode === 'scheduled' ? 'bg-[#e8f3c9] text-[#001428]' : 'bg-[#f5f7f0] text-slate-600'" @click="startMode = 'scheduled'">Pilih waktu</button>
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
                            <div v-if="selectedUnitId !== null && bookingSchedule.length" class="mt-4 rounded-2xl border border-slate-200 p-4">
                                <h3 class="text-sm font-extrabold">Jadwal booking hari ini</h3>
                                <div v-for="(booking, index) in bookingSchedule" :key="index" class="mt-2 flex items-center justify-between gap-3 text-sm">
                                    <span class="font-semibold">{{ booking.start_time }} - {{ booking.end_time }}</span>
                                    <span class="text-xs capitalize text-slate-500">{{ booking.status }}</span>
                                </div>
                            </div>
                            <p v-else-if="selectedUnitId !== null" class="mt-3 text-xs text-slate-500">Belum ada booking pada {{ unitLabel.toLowerCase() }} ini hari ini.</p>
                        </div>

                        <div v-if="isFormStep" class="border-t border-slate-100 pt-5">
                            <div class="flex items-center justify-between gap-3">
                                <h2 class="text-lg font-extrabold">{{ quote?.requires_unit ? '3' : '2' }}. Durasi penggunaan</h2>
                                <span class="rounded-full bg-lime-100 px-3 py-1 text-xs font-bold text-lime-800">{{ durationLabel(duration) }}</span>
                            </div>
                            <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <button v-for="minutes in durationOptions" :key="minutes" type="button"
                                    class="rounded-xl border-0 px-3 py-3 text-sm font-semibold transition hover:bg-[#eff5e2] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]"
                                    :class="duration === minutes ? 'bg-[#e8f3c9] text-[#001428]' : 'bg-[#f5f7f0] text-slate-600'"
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
                                    <p v-if="selectedUnit && !selectedUnit.is_available" role="alert" class="mt-3 rounded-xl bg-rose-50 p-3 text-sm font-semibold text-rose-700">Unit sedang penuh atau memiliki jadwal yang bentrok. Silakan kembali dan pilih unit lain.</p>
                                    <div class="mt-3 flex justify-between gap-3 text-sm"><span class="text-slate-500">Durasi</span><span class="font-semibold">{{ durationLabel(duration) }}</span></div>
                                    <div class="mt-2 flex justify-between gap-3 text-sm"><span class="text-slate-500">Estimasi waktu penggunaan</span><span class="text-right font-semibold">{{ quote.start_time }}–{{ quote.end_time }} WIB</span></div>
                                    <div class="mt-3 rounded-xl border border-slate-200 bg-white p-3">
                                        <div class="flex items-center justify-between gap-3">
                                            <p class="text-xs font-extrabold uppercase tracking-wide text-slate-600">Antrean unit</p>
                                            <span class="text-xs text-slate-500">{{ selectedUnit?.booked_times?.length ?? 0 }} jadwal</span>
                                        </div>
                                        <div v-if="selectedUnit?.booked_times?.length" class="mt-2 max-h-36 space-y-2 overflow-y-auto">
                                            <div v-for="(slot, index) in selectedUnit.booked_times" :key="index" class="flex items-center justify-between gap-3 text-xs">
                                                <div class="min-w-0">
                                                    <p class="font-semibold text-slate-800">{{ slot.type ?? 'Booking' }}</p>
                                                    <p class="text-slate-500">{{ slot.date ?? liveDate }}</p>
                                                </div>
                                                <span class="shrink-0 font-bold text-slate-700">{{ slot.start_time }}–{{ slot.end_time }}</span>
                                            </div>
                                        </div>
                                        <p v-else class="mt-2 text-xs text-slate-500">Belum ada booking atau antrean pada unit ini.</p>
                                    </div>
                                    <div v-for="(item, index) in quote.breakdown" :key="index" class="mt-2 flex justify-between gap-3 text-sm"><span class="text-slate-600">{{ item.label }}</span><span class="shrink-0 font-semibold">{{ money(item.amount) }}</span></div>
                                    <div class="mt-3 flex justify-between border-t border-slate-200 pt-3"><span class="font-bold">Estimasi total</span><strong class="text-xl font-black text-[#001428]">{{ money(quote.total) }}</strong></div>
                                </template>
                                <p v-if="quoteError" role="alert" class="mt-3 rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{{ quoteError }}</p>
                            </div>
                        </div>

                        <div v-if="isFormStep" class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">2. Data pemesan</h2>
                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                <label class="block text-sm font-semibold">Nama
                                    <input v-model="form.guest_name" type="text" autocomplete="name" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-normal" />
                                    <span v-if="form.errors.guest_name" class="mt-1 block text-xs text-rose-600">{{ form.errors.guest_name }}</span>
                                </label>
                                <label class="block text-sm font-semibold">Email
                                    <input v-model="form.guest_email" type="email" autocomplete="email" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-normal" />
                                    <span v-if="form.errors.guest_email" class="mt-1 block text-xs text-rose-600">{{ form.errors.guest_email }}</span>
                                </label>
                                <label class="block text-sm font-semibold sm:col-span-2">Nomor HP
                                    <input v-model="form.guest_phone" type="tel" autocomplete="tel" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-normal" />
                                    <span v-if="form.errors.guest_phone" class="mt-1 block text-xs text-rose-600">{{ form.errors.guest_phone }}</span>
                                </label>
                            </div>
                        </div>

                        <div v-if="!isFormStep" class="flex justify-end border-t border-slate-100 pt-5">
                            <button type="button" :disabled="!sport || selectedUnitId === null" aria-label="Lanjut" title="Lanjut"
                                class="size-11 rounded-xl bg-[#a4da01] p-0 text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a] disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-400"
                                @click="navigateToStep('form')">
                                <ArrowRight class="mx-auto size-5" />
                            </button>
                        </div>
                        <div v-else class="flex justify-start border-t border-slate-100 pt-5">
                            <button type="button" aria-label="Kembali ke pilihan olahraga dan unit" title="Kembali ke pilihan olahraga dan unit" class="size-11 rounded-xl bg-[#a4da01] p-0 text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a]" @click="navigateToStep('select')">
                                <ArrowLeft class="mx-auto size-5" />
                            </button>
                        </div>
                    </section>

                    <aside v-if="isFormStep" class="h-fit rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] sm:p-6 lg:sticky lg:top-24">
                        <div class="flex items-center justify-between gap-3"><h2 class="text-lg font-extrabold">Ringkasan pembelian</h2><button v-if="isFormStep" type="button" class="text-xs font-bold text-lime-800 hover:underline" @click="navigateToStep('select')">Ubah olahraga/{{ unitLabel.toLowerCase() }}</button></div>
                        <div class="mt-4 space-y-3 text-sm">
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Fasilitas</span><span class="text-right font-semibold">{{ sport?.name ?? 'Belum dipilih' }}</span></div>
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Tanggal</span><span class="font-semibold">{{ liveDate }}</span></div>
                            <div v-if="isFormStep" class="flex justify-between gap-4"><span class="text-slate-500">Durasi</span><span class="font-semibold">{{ durationLabel(duration) }}</span></div>
                            <div v-if="selectedUnitInfo" class="flex justify-between gap-4"><span class="text-slate-500">{{ unitLabel }}</span><span class="font-semibold">{{ selectedUnitInfo.name }}</span></div>
                        </div>
                        <div v-if="isFormStep && quote" class="mt-5 border-t border-dashed border-slate-200 pt-4">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Rincian tarif</p>
                            <div v-for="(item, index) in quote.breakdown" :key="index" class="mt-3 flex justify-between gap-3 text-sm">
                                <span class="text-slate-600">{{ item.label }}<small v-if="item.minutes" class="block text-xs text-slate-400">{{ item.minutes }} menit</small></span>
                                <span class="shrink-0 font-semibold" :class="item.amount < 0 ? 'text-lime-800' : ''">{{ money(item.amount) }}</span>
                            </div>
                            <div class="mt-4 flex justify-between border-t border-slate-100 pt-3 text-sm"><span class="text-slate-500">Penyesuaian {{ unitLabel.toLowerCase() }}</span><span class="font-semibold">{{ money(selectedUnitInfo?.price_adjustment ?? 0) }}</span></div>
                            <div class="mt-4 flex items-end justify-between border-t border-slate-100 pt-4"><span class="font-bold">Total</span><strong class="text-2xl font-black text-[#001428]">{{ money(total) }}</strong></div>
                        </div>

                        <label v-if="isFormStep" class="mt-5 flex items-start gap-3 text-xs leading-5 text-slate-600">
                            <input v-model="termsAccepted" type="checkbox" class="mt-1 rounded border-slate-300 text-lime-600 focus:ring-lime-500" />
                            Saya menyetujui detail waktu, durasi, dan total biaya Walk-in.
                        </label>
                        <div v-if="isFormStep && Object.keys(form.errors).length" class="mt-3 rounded-xl bg-rose-50 p-3 text-xs text-rose-700">
                            <p v-for="(message, key) in form.errors" :key="key">{{ message }}</p>
                        </div>
                        <button v-if="isFormStep" type="button" :disabled="!canSubmit" aria-label="Bayar sekarang" :title="form.processing ? 'Memproses...' : 'Bayar sekarang'" class="mt-5 ml-auto flex items-center justify-center gap-2 rounded-xl bg-[#a4da01] px-5 py-3 text-sm font-extrabold text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a] disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-400" @click="submit">
                            <Loader2 v-if="form.processing" class="size-5 animate-spin" />
                            <template v-else><span>Bayar sekarang</span><ArrowRight class="size-4" /></template>
                        </button>
                    </aside>
                </div>
            </main>
        </div>
    </PublicLayout>
</template>
