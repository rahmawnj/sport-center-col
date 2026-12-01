<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Court = { id: number; name: string; price_adjustment: number };
type PricingRule = { day_of_week: string; start_time: string; end_time: string; pricing_type: 'regular' | 'promo'; min_duration_minutes: number };
type Facility = { id: number; name: string; slug: string; courts: Court[]; has_pricing: boolean; pricing_rules: PricingRule[] };
type Quote = {
    start_time: string;
    end_time: string;
    total: number;
    min_duration_minutes: number;
    breakdown: { label: string; minutes?: number; amount: number }[];
    courts: (Court & { is_available: boolean })[];
    requires_court: boolean;
};

const props = defineProps<{
    facilities: Facility[];
    initialFacilityId: number | null;
    currentUser: { name: string; email: string } | null;
}>();

const todayDate = new Date();
const dateValue = (date: Date) => date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
const today = dateValue(todayDate);
const maxDate = dateValue(new Date(todayDate.getFullYear(), todayDate.getMonth(), todayDate.getDate() + 7));
const roundedMinutes = Math.ceil((todayDate.getHours() * 60 + todayDate.getMinutes() + 1) / 30) * 30;
const initialTime = String(Math.floor(roundedMinutes / 60) % 24).padStart(2, '0') + ':' + String(roundedMinutes % 60).padStart(2, '0');

const facility = ref<Facility | null>(props.facilities.find((item) => item.id === props.initialFacilityId) ?? null);
const date = ref(today);
const startTime = ref(initialTime);
const duration = ref(60);
const minimumDuration = computed(() => {
    if (!facility.value) return 60;
    const selectedDate = new Date(date.value + 'T12:00:00');
    const dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    const day = dayNames[selectedDate.getDay()];
    const [hours, minutes] = startTime.value.split(':').map(Number);
    const minuteOfDay = hours * 60 + minutes;
    const matchingRules = facility.value.pricing_rules
        .filter((rule) => rule.day_of_week === day)
        .filter((rule) => {
            const [startHour, startMinute] = rule.start_time.split(':').map(Number);
            const [endHour, endMinute] = rule.end_time.split(':').map(Number);
            return minuteOfDay >= startHour * 60 + startMinute && minuteOfDay < endHour * 60 + endMinute;
        })
        .sort((a, b) => (a.pricing_type === 'promo' ? 0 : 1) - (b.pricing_type === 'promo' ? 0 : 1));
    return matchingRules[0]?.min_duration_minutes ?? 60;
});
const durationOptions = computed(() => {
    const options: number[] = [];
    for (let minutes = minimumDuration.value; minutes <= 1440; minutes += 30) {
        options.push(minutes);
    }
    return options;
});
const quote = ref<Quote | null>(null);
const loading = ref(false);
const quoteError = ref('');
const selectedCourtId = ref<number | null>(null);
const paymentMethod = ref<'bank_transfer' | 'cash'>('bank_transfer');
const termsAccepted = ref(false);

const form = useForm({
    facility_id: facility.value?.id ?? null,
    court_id: null as number | null,
    date: today,
    start_time: initialTime,
    duration_minutes: 60,
    guest_name: props.currentUser?.name ?? '',
    guest_email: props.currentUser?.email ?? '',
    guest_phone: '',
    payment_method: paymentMethod.value,
    terms_accepted: false,
});

const availableCourts = computed(() => quote.value?.courts.filter((court) => court.is_available) ?? []);
const selectedCourt = computed(() => availableCourts.value.find((court) => court.id === selectedCourtId.value) ?? null);
const total = computed(() => quote.value ? Math.max(0, quote.value.total + (selectedCourt.value?.price_adjustment ?? 0)) : 0);
watch(minimumDuration, (value) => {
    duration.value = value;
}, { immediate: true });
watch([date, startTime, duration], () => {
    quote.value = null;
    selectedCourtId.value = null;
    quoteError.value = '';
});

const canSubmit = computed(() => !!facility.value && !!quote.value
    && (!quote.value.requires_court || !!selectedCourt.value)
    && !!form.guest_name.trim() && !!form.guest_email.trim() && form.guest_email.includes('@')
    && !!form.guest_phone.trim() && termsAccepted.value && !form.processing);

function selectFacility(item: Facility) {
    facility.value = item;
    quote.value = null;
    selectedCourtId.value = null;
    quoteError.value = '';
}

async function checkPrice() {
    quote.value = null;
    selectedCourtId.value = null;
    quoteError.value = '';
    if (!facility.value) {
        quoteError.value = 'Pilih fasilitas Walk-in terlebih dahulu.';
        return;
    }
    loading.value = true;
    try {
        const params = new URLSearchParams({
            facility_id: String(facility.value.id),
            date: date.value,
            start_time: startTime.value,
            duration_minutes: String(duration.value),
        });
        const response = await fetch('/walk-in/availability?' + params.toString(), {
            headers: { Accept: 'application/json' },
        });
        const data = await response.json();
        if (!response.ok) {
            const errors = data.errors ? Object.values(data.errors).flat() : [];
            throw new Error(String(errors[0] ?? data.message ?? 'Tarif atau ketersediaan tidak dapat dihitung.'));
        }
        quote.value = data;
        if (data.requires_court && !data.courts.some((court: Quote['courts'][number]) => court.is_available)) {
            quoteError.value = 'Tidak ada lapangan yang tersedia pada rentang waktu tersebut.';
        }
    } catch (error) {
        quoteError.value = error instanceof Error ? error.message : 'Gagal memeriksa tarif Walk-in.';
    } finally {
        loading.value = false;
    }
}

function submit() {
    if (!canSubmit.value || !facility.value) return;
    form.facility_id = facility.value.id;
    form.court_id = selectedCourt.value?.id ?? null;
    form.date = date.value;
    form.start_time = startTime.value;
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
                    <h1 class="mt-3 text-3xl font-black sm:text-4xl">Beli Walk-in</h1>
                    <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-300">Tentukan kapan mulai dan berapa lama ingin menggunakan fasilitas. Tarif dihitung sesuai jam penggunaan, termasuk tarif promo yang berlaku.</p>
                </header>

                <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(300px,.8fr)]">
                    <section class="space-y-6 rounded-3xl bg-white p-5 shadow-sm sm:p-7">
                        <div>
                            <h2 class="text-lg font-extrabold">1. Pilih fasilitas</h2>
                            <div v-if="facilities.length" class="mt-3 grid gap-3 sm:grid-cols-2">
                                <button v-for="item in facilities" :key="item.id" type="button"
                                    class="rounded-2xl border p-4 text-left transition"
                                    :class="facility?.id === item.id ? 'border-[#a4da01] bg-lime-50 ring-1 ring-[#a4da01]' : 'border-slate-200 hover:border-slate-300'"
                                    @click="selectFacility(item)">
                                    <span class="block font-bold">{{ item.name }}</span>
                                    <span class="mt-1 block text-xs text-slate-500">{{ item.has_pricing ? 'Tarif Walk-in tersedia' : 'Tarif belum dikonfigurasi' }}</span>
                                </button>
                            </div>
                            <p v-else class="mt-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Belum ada fasilitas yang membuka layanan Walk-in.</p>
                        </div>

                        <div class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">2. Tentukan waktu penggunaan</h2>
                            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                                <label class="block text-sm font-semibold">Tanggal
                                    <input v-model="date" type="date" :min="today" :max="maxDate" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-normal" />
                                </label>
                                <label class="block text-sm font-semibold">Jam mulai
                                    <input v-model="startTime" type="time" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-normal" />
                                </label>
                                <label class="block text-sm font-semibold">Durasi
                                    <select v-model.number="duration" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 font-normal">
                                        <option v-for="minutes in durationOptions" :key="minutes" :value="minutes">{{ durationLabel(minutes) }}</option>
                                    </select>
                                </label>
                            </div>
                            <p class="mt-2 text-xs text-slate-500">Pilihan durasi bertambah setiap 30 menit. Minimum saat ini {{ durationLabel(minimumDuration) }} mengikuti tarif pada jam mulai.</p>
                            <button type="button" :disabled="loading || !facility || !facility.has_pricing || duration < 1 || duration > 1440"
                                class="mt-4 min-h-12 rounded-xl bg-[#a4da01] px-6 py-3 text-sm font-extrabold text-[#001428] disabled:cursor-not-allowed disabled:opacity-50"
                                @click="checkPrice">{{ loading ? 'Memeriksa tarif...' : 'Periksa tarif & ketersediaan' }}</button>
                            <p v-if="quoteError" role="alert" class="mt-3 rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{{ quoteError }}</p>
                        </div>

                        <div v-if="quote?.requires_court" class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">3. Pilih lapangan</h2>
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

                        <div class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">{{ quote?.requires_court ? '4' : '3' }}. Data pemesan</h2>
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

                        <div class="border-t border-slate-100 pt-5">
                            <h2 class="text-lg font-extrabold">{{ quote?.requires_court ? '5' : '4' }}. Metode pembayaran</h2>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <button type="button" class="rounded-xl border p-4 text-left" :class="paymentMethod === 'bank_transfer' ? 'border-[#a4da01] bg-lime-50' : 'border-slate-200'" @click="paymentMethod = 'bank_transfer'">
                                    <span class="block font-bold">Transfer bank</span><span class="mt-1 block text-xs text-slate-500">Transfer dan konfirmasi ke pengelola.</span>
                                </button>
                                <button type="button" class="rounded-xl border p-4 text-left" :class="paymentMethod === 'cash' ? 'border-[#a4da01] bg-lime-50' : 'border-slate-200'" @click="paymentMethod = 'cash'">
                                    <span class="block font-bold">Bayar di tempat</span><span class="mt-1 block text-xs text-slate-500">Selesaikan pembayaran langsung di kasir.</span>
                                </button>
                            </div>
                        </div>
                    </section>

                    <aside class="h-fit rounded-3xl bg-white p-5 shadow-sm sm:p-6 lg:sticky lg:top-6">
                        <h2 class="text-lg font-extrabold">Ringkasan pembelian</h2>
                        <div class="mt-4 space-y-3 text-sm">
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Fasilitas</span><span class="text-right font-semibold">{{ facility?.name ?? 'Belum dipilih' }}</span></div>
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Tanggal</span><span class="font-semibold">{{ date }}</span></div>
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Waktu</span><span class="font-semibold">{{ quote ? quote.start_time + '–' + quote.end_time : startTime }}</span></div>
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Durasi</span><span class="font-semibold">{{ durationLabel(duration) }}</span></div>
                            <div v-if="selectedCourt" class="flex justify-between gap-4"><span class="text-slate-500">Lapangan</span><span class="font-semibold">{{ selectedCourt.name }}</span></div>
                        </div>
                        <div v-if="quote" class="mt-5 border-t border-dashed border-slate-200 pt-4">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Rincian tarif</p>
                            <div v-for="(item, index) in quote.breakdown" :key="index" class="mt-3 flex justify-between gap-3 text-sm">
                                <span class="text-slate-600">{{ item.label }}<small v-if="item.minutes" class="block text-xs text-slate-400">{{ item.minutes }} menit</small></span>
                                <span class="shrink-0 font-semibold" :class="item.amount < 0 ? 'text-emerald-700' : ''">{{ money(item.amount) }}</span>
                            </div>
                            <div class="mt-4 flex justify-between border-t border-slate-100 pt-3 text-sm"><span class="text-slate-500">Penyesuaian lapangan</span><span class="font-semibold">{{ money(selectedCourt?.price_adjustment ?? 0) }}</span></div>
                            <div class="mt-4 flex items-end justify-between border-t border-slate-100 pt-4"><span class="font-bold">Total</span><strong class="text-2xl font-black text-[#001428]">{{ money(total) }}</strong></div>
                        </div>
                        <p v-else class="mt-4 rounded-xl bg-slate-50 p-4 text-sm leading-6 text-slate-500">Pilih fasilitas, waktu, dan durasi, lalu periksa tarif untuk melihat total pembayaran.</p>

                        <label class="mt-5 flex items-start gap-3 text-xs leading-5 text-slate-600">
                            <input v-model="termsAccepted" type="checkbox" class="mt-1 rounded border-slate-300 text-lime-600 focus:ring-lime-500" />
                            Saya menyetujui detail waktu, durasi, dan total biaya Walk-in.
                        </label>
                        <div v-if="Object.keys(form.errors).length" class="mt-3 rounded-xl bg-rose-50 p-3 text-xs text-rose-700">
                            <p v-for="(message, key) in form.errors" :key="key">{{ message }}</p>
                        </div>
                        <button type="button" :disabled="!canSubmit" class="mt-5 w-full rounded-xl bg-[#a4da01] px-5 py-4 text-sm font-extrabold text-[#001428] disabled:cursor-not-allowed disabled:opacity-50" @click="submit">
                            {{ form.processing ? 'Menyimpan...' : 'Buat pembelian Walk-in' }}
                        </button>
                        <p class="mt-3 text-center text-xs leading-5 text-slate-500">Status transaksi belum dibayar sampai pembayaran diverifikasi.</p>
                    </aside>
                </div>
            </div>
        </main>
    </PublicLayout>
</template>
