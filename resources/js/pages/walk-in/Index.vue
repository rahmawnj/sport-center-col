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
};

const props = defineProps<{
    sports: Sport[];
    initialSportId: number | null;
    initialCourtId: number | null;
    initialSelectionLabel: string | null;
    initialSelectionWarning: string | null;
    currentUser: { name: string; email: string } | null;
    serverNow: string;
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

function syncSelectionToUrl() {
    const url = new URL(window.location.href);
    if (sport.value) url.searchParams.set('sport', String(sport.value.id));
    else url.searchParams.delete('sport');

    if (selectedCourtId.value !== null) url.searchParams.set('court', String(selectedCourtId.value));
    else url.searchParams.delete('court');

    // Keep unrelated query parameters, but use the stable court ID instead of a table name.
    url.searchParams.delete('table');
    window.history.replaceState(window.history.state, '', url.toString());
}

watch([() => sport.value?.id, selectedCourtId], syncSelectionToUrl, { flush: 'sync' });
const paymentMethod = ref<'qris' | 'cash'>('qris');
const termsAccepted = ref(false);
let quoteRequest = 0;

const form = useForm({
    sport_id: sport.value?.id ?? null,
    court_id: null as number | null,
    duration_minutes: duration.value,
    guest_name: props.currentUser?.name ?? '',
    guest_email: props.currentUser?.email ?? '',
    guest_phone: '',
    payment_method: paymentMethod.value,
    terms_accepted: false,
});

const availableCourts = computed(() => quote.value?.courts.filter((court) => court.is_available) ?? []);
const selectedCourt = computed(() => availableCourts.value.find((court) => court.id === selectedCourtId.value) ?? null);
const total = computed(() => quote.value ? Math.max(0, quote.value.total + (selectedCourt.value?.price_adjustment ?? 0)) : 0);

watch([() => sport.value?.id, duration, minuteKey], () => {
    if (sport.value) void checkPrice();
    else {
        quote.value = null;
        quoteError.value = '';
    }
}, { immediate: true });

const canSubmit = computed(() => !!sport.value && !!quote.value
    && (!quote.value.requires_court || !!selectedCourt.value)
    && termsAccepted.value && !form.processing && !loading.value);

function navigateToStep(step: 'select' | 'form') {
    if (step === 'form' && (!sport.value || (quote.value?.requires_court && !selectedCourt.value))) return;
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
    const requestId = ++quoteRequest;
    const previousCourtId = selectedCourtId.value;
    loading.value = true;
    quoteError.value = '';
    try {
        const params = new URLSearchParams({
            sport_id: String(sport.value.id),
            duration_minutes: String(duration.value),
        });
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
        selectedCourtId.value = data.courts?.some((court: Quote['courts'][number]) => court.id === previousCourtId && court.is_available)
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
                <header class="rounded-3xl bg-[#001428] px-6 py-8 text-white sm:px-9">
                    <p class="text-xs font-bold uppercase tracking-[.2em] text-[#a4da01]">Akses fleksibel</p>
                    <h1 class="mt-3 text-3xl font-black sm:text-4xl">{{ isFormStep ? 'Detail Pembelian Walk-in' : 'Pilih Sport & Lapangan' }}</h1>
                    <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-300">{{ isFormStep ? 'Tentukan durasi penggunaan, lengkapi data pemesan, lalu pilih metode pembayaran.' : 'Pilih sport dan meja/lapangan terlebih dahulu. Durasi dan perhitungan harga ada di langkah berikutnya.' }}</p>
                </header>

                <div v-if="!isFormStep && (props.initialSelectionLabel || props.initialSelectionWarning)" class="mt-4 rounded-2xl border px-4 py-3 text-sm" :class="props.initialSelectionLabel ? 'border-lime-200 bg-lime-50 text-lime-900' : 'border-amber-200 bg-amber-50 text-amber-900'">
                    <p v-if="props.initialSelectionLabel" class="font-bold">QR meja terdeteksi: {{ props.initialSelectionLabel }}</p>
                    <p v-if="props.initialSelectionWarning">{{ props.initialSelectionWarning }}</p>
                    <p v-if="props.initialSelectionLabel" class="mt-1 text-xs font-normal">Fasilitas dan meja sudah dipilih otomatis. Pastikan meja sesuai sebelum melanjutkan.</p>
                </div>

                <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(300px,.8fr)]">
                    <section class="space-y-6 rounded-3xl bg-white p-5 shadow-sm sm:p-7">
                        <div v-if="!isFormStep">
                            <h2 class="text-lg font-extrabold">1. Pilih sport</h2>
                            <div v-if="sports.length" class="mt-3 grid gap-3 sm:grid-cols-2">
                                <button v-for="item in sports" :key="item.id" type="button"
                                    class="rounded-2xl border p-4 text-left transition"
                                    :class="sport?.id === item.id ? 'border-[#a4da01] bg-lime-50 ring-1 ring-[#a4da01]' : 'border-slate-200 hover:border-slate-300'"
                                    @click="selectSport(item)">
                                    <span class="block font-bold">{{ item.name }}</span>
                                    <span class="mt-1 block text-xs text-slate-500">{{ item.has_pricing ? 'Tarif Walk-in tersedia' : 'Tarif belum dikonfigurasi' }}</span>
                                </button>
                            </div>
                            <p v-else class="mt-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Belum ada fasilitas yang membuka layanan Walk-in.</p>
                        </div>

                        <div v-if="!isFormStep && quote?.requires_court" class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">2. Pilih lapangan</h2>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <button v-for="court in quote.courts" :key="court.id" type="button" :disabled="!court.is_available"
                                    class="rounded-xl border p-4 text-left disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400"
                                    :class="selectedCourtId === court.id ? 'border-[#a4da01] bg-lime-50 ring-1 ring-[#a4da01]' : 'border-slate-200'"
                                    @click="selectedCourtId = court.id">
                                    <span class="block font-bold">{{ court.name }}</span>
                                    <span class="mt-1 block text-xs" :class="court.is_available ? 'text-emerald-700' : 'text-slate-400'">{{ court.is_available ? 'Tersedia' : 'Tidak tersedia' }}</span>
                                    <span v-if="court.price_adjustment" class="mt-1 block text-xs text-slate-500">Penyesuaian {{ money(court.price_adjustment) }}</span>
                                </button>
                            </div>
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
                            <button type="button" :disabled="!sport || loading || !quote || (quote.requires_court && !selectedCourt)"
                                class="w-full rounded-xl bg-[#a4da01] px-5 py-4 text-sm font-extrabold text-[#001428] disabled:cursor-not-allowed disabled:opacity-50"
                                @click="navigateToStep('form')">
                                Lanjut pilih durasi dan pembayaran
                            </button>
                        </div>
                    </section>

                    <aside class="h-fit rounded-3xl bg-white p-5 shadow-sm sm:p-6 lg:sticky lg:top-6">
                        <div class="flex items-center justify-between gap-3"><h2 class="text-lg font-extrabold">Ringkasan pembelian</h2><button v-if="isFormStep" type="button" class="text-xs font-bold text-emerald-700 hover:underline" @click="navigateToStep('select')">Ubah sport/meja</button></div>
                        <div class="mt-4 space-y-3 text-sm">
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Fasilitas</span><span class="text-right font-semibold">{{ sport?.name ?? 'Belum dipilih' }}</span></div>
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Tanggal</span><span class="font-semibold">{{ liveDate }}</span></div>
                            <div v-if="isFormStep" class="flex justify-between gap-4"><span class="text-slate-500">Durasi</span><span class="font-semibold">{{ durationLabel(duration) }}</span></div>
                            <div v-if="selectedCourt" class="flex justify-between gap-4"><span class="text-slate-500">Lapangan</span><span class="font-semibold">{{ selectedCourt.name }}</span></div>
                        </div>
                        <div v-if="isFormStep && quote" class="mt-5 border-t border-dashed border-slate-200 pt-4">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Rincian tarif</p>
                            <div v-for="(item, index) in quote.breakdown" :key="index" class="mt-3 flex justify-between gap-3 text-sm">
                                <span class="text-slate-600">{{ item.label }}<small v-if="item.minutes" class="block text-xs text-slate-400">{{ item.minutes }} menit</small></span>
                                <span class="shrink-0 font-semibold" :class="item.amount < 0 ? 'text-emerald-700' : ''">{{ money(item.amount) }}</span>
                            </div>
                            <div class="mt-4 flex justify-between border-t border-slate-100 pt-3 text-sm"><span class="text-slate-500">Penyesuaian lapangan</span><span class="font-semibold">{{ money(selectedCourt?.price_adjustment ?? 0) }}</span></div>
                            <div class="mt-4 flex items-end justify-between border-t border-slate-100 pt-4"><span class="font-bold">Total</span><strong class="text-2xl font-black text-[#001428]">{{ money(total) }}</strong></div>
                        </div>
                        <p v-if="!isFormStep" class="mt-4 rounded-xl bg-slate-50 p-4 text-sm leading-6 text-slate-500">Sport dan lapangan akan ditampilkan di sini setelah dipilih. Lanjutkan untuk menentukan durasi dan melihat harga.</p>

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
