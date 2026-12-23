<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Building2, CalendarDays, Check, Loader2, MapPin } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import CheckoutBreadcrumbs from '@/components/CheckoutBreadcrumbs.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Sport = { id: number; name: string; slug: string; unit_type: string; image?: string | null };
type Unit = {
    id: number;
    name: string;
    image?: string | null;
    capacity?: number | null;
    amenities?: string[];
    price_adjustment?: number;
    is_available: boolean;
};
type Slot = {
    window_id: number;
    start_time: string;
    end_time: string;
    price: number;
    units: Unit[];
};

const props = defineProps<{
    sports: Sport[];
    initialSportId: number | null;
    currentUser: { id: number; name: string; email: string } | null;
    canPurchase: boolean;
    success?: string | null;
}>();

const now = new Date();
const currentClock = ref(new Date());
let clockInterval: ReturnType<typeof setInterval> | null = null;
onMounted(() => {
    clockInterval = setInterval(() => { currentClock.value = new Date(); }, 15000);
});
onUnmounted(() => {
    if (clockInterval) clearInterval(clockInterval);
});
const toDateInputValue = (value: Date) => `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`;
const today = toDateInputValue(now);
const maxBookingDate = toDateInputValue(new Date(now.getFullYear(), now.getMonth(), now.getDate() + 7));
const initialSport = props.sports.find((item) => item.id === props.initialSportId) ?? null;
const step = ref(initialSport ? 2 : 1);
const sport = ref<Sport | null>(initialSport);
const date = ref(today);
const calendarOpen = ref(false);
const calendarMonth = ref(new Date(now.getFullYear(), now.getMonth(), 1));
const calendarWeekdays = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const weekDates = computed(() => Array.from({ length: 7 }, (_, index) => {
    const value = new Date(now.getFullYear(), now.getMonth(), now.getDate() + index);
    return { value: toDateInputValue(value), day: calendarWeekdays[(value.getDay() + 6) % 7], number: value.getDate() };
}));
const calendarMonths = computed(() => [0].map((offset) => {
    const first = new Date(calendarMonth.value.getFullYear(), calendarMonth.value.getMonth() + offset, 1);
    const startOffset = (first.getDay() + 6) % 7;
    const days = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    return {
        title: new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(first),
        cells: [
            ...Array.from({ length: startOffset }, () => null),
            ...Array.from({ length: days }, (_, index) => {
                const value = new Date(first.getFullYear(), first.getMonth(), index + 1);
                return { value: toDateInputValue(value), number: index + 1 };
            }),
        ],
    };
}));
const slots = ref<Slot[]>([]);
const units = ref<Unit[]>([]);
const loadingSlots = ref(false);
const hasOperationalSchedule = ref(false);
const availabilityError = ref(false);
const slot = ref<Slot | null>(null);
const selectedSlots = ref<string[]>([]);
const unitId = ref<number | null>(null);
const termsAccepted = ref(false);

const form = useForm({
    sport_id: (sport.value?.id ?? null) as number | null,
    unit_id: null as number | null,
    date: '',
    start_time: '',
    duration_hours: 1,
    guest_name: props.currentUser?.name ?? '',
    guest_email: props.currentUser?.email ?? '',
    guest_phone: '',
    payment_method: 'qris',
    terms_accepted: false,
    selected_slots: [] as { start_time: string; end_time: string }[],
});

const steps = [
    { id: 1, label: 'Olahraga' },
    { id: 2, label: 'Jadwal & lapangan' },
    { id: 3, label: 'Data pemesan' },
    { id: 4, label: 'Konfirmasi & pembayaran' },
];

const unitLabel = computed(() => ({ court: 'lapangan', table: 'meja', area: 'area', rink: 'arena', room: 'ruangan', bike: 'sepeda spinning' }[sport.value?.unit_type ?? ''] ?? 'unit'));
const selectedDurationHours = computed(() => selectedSlots.value.length);
const selectedDurationLabel = computed(() => selectedDurationHours.value === 1 ? '1 jam' : `${selectedDurationHours.value} jam`);
const displayUnits = computed(() => units.value.map((unit) => ({
    ...unit,
    is_available: !!slot.value && !!slot.value.units.find((option) => option.id === unit.id)?.is_available,
})));
const selectedUnit = computed(() => displayUnits.value.find((unit) => unit.id === unitId.value) ?? null);
const displayPrice = computed(() => slot.value
    ? slot.value.price + (selectedUnit.value?.price_adjustment ?? 0)
    : null);

const canNext = computed(() => {
    switch (step.value) {
        case 1: return !!sport.value;
        case 2: return !!date.value && !!slot.value && selectedSlots.value.length > 0 && selectedSlots.value.every((time) => {
            const selected = slots.value.find((item) => item.start_time === time);
            return !!selected && !isSlotPast(selected);
        }) && !!unitId.value;
        case 3:
            return !!form.guest_phone.trim() && (props.currentUser !== null || (
                !!form.guest_name.trim()
                && !!form.guest_email.trim()
                && form.guest_email.includes('@')
                && form.guest_email.includes('.')
            ));
        case 4: return termsAccepted.value;
        default: return false;
    }
});

function chooseDate(value: string) {
    if (value < today || value > maxBookingDate) return;
    date.value = value;
    calendarOpen.value = false;
}

function shiftCalendarMonth(amount: number) {
    const next = new Date(calendarMonth.value.getFullYear(), calendarMonth.value.getMonth() + amount, 1);
    const lastAllowed = new Date(now.getFullYear(), now.getMonth() + 7, 1);
    if (next <= lastAllowed) calendarMonth.value = next;
}

function isDateDisabled(value: string) {
    return value < today || value > maxBookingDate;
}

function isSlotPast(item: Slot) {
    if (date.value !== today) return false;

    const [hours, minutes] = item.end_time.split(':').map(Number);
    const endMinutes = hours * 60 + minutes;
    const currentMinutes = currentClock.value.getHours() * 60 + currentClock.value.getMinutes();

    return endMinutes <= currentMinutes;
}

function isSlotAvailable(item: Slot) {
    return !isSlotPast(item) && item.units.some((unit) => unit.is_available);
}

function loadAvailability() {
    slot.value = null;
    hasOperationalSchedule.value = false;
    availabilityError.value = false;
    selectedSlots.value = [];
    unitId.value = null;
    slots.value = [];
    units.value = [];

    if (!sport.value || !date.value) return;

    loadingSlots.value = true;
    fetch(`/book/availability?sport_id=${sport.value.id}&date=${date.value}`, {
        headers: { Accept: 'application/json' },
    })
        .then((response) => {
            if (!response.ok) throw new Error('Gagal memuat jadwal booking.');
            return response.json();
        })
        .then((data) => {
            slots.value = data.slots ?? [];
            units.value = data.units ?? [];
            hasOperationalSchedule.value = !!data.has_operational_schedule;
        })
        .catch(() => {
            slots.value = [];
            units.value = [];
            availabilityError.value = true;
        })
        .finally(() => { loadingSlots.value = false; });
}

watch(date, loadAvailability, { immediate: true });

function chooseSport(item: Sport) {
    sport.value = item;
    form.sport_id = item.id;
    date.value = today;
    slots.value = [];
    units.value = [];
    slot.value = null;
    selectedSlots.value = [];
    unitId.value = null;
    step.value = 2;
    loadAvailability();
}

function toMinutes(time: string) {
    const [hours, minutes] = time.split(':').map(Number);
    return hours * 60 + minutes;
}

function chooseSlot(item: Slot) {
    if (isSlotPast(item) || !isSlotAvailable(item)) return;

    const selected = new Set(selectedSlots.value);
    const clickedIndex = slots.value.findIndex((entry) => entry.start_time === item.start_time);

    if (selected.has(item.start_time)) {
        const indices = [...selected]
            .map((time) => slots.value.findIndex((entry) => entry.start_time === time))
            .filter((index) => index >= 0)
            .sort((a, b) => a - b);
        const first = indices[0];
        const last = indices[indices.length - 1];

        if (clickedIndex === first || clickedIndex === last) {
            selected.delete(item.start_time);
        } else {
            indices.filter((index) => index >= clickedIndex)
                .forEach((index) => selected.delete(slots.value[index].start_time));
        }
    } else {
        const indices = [...selected]
            .map((time) => slots.value.findIndex((entry) => entry.start_time === time))
            .filter((index) => index >= 0);
        const first = indices.length ? Math.min(...indices, clickedIndex) : clickedIndex;
        const last = indices.length ? Math.max(...indices, clickedIndex) : clickedIndex;

        for (let index = first; index <= last; index++) {
            const candidate = slots.value[index];
            if (!isSlotPast(candidate)) selected.add(candidate.start_time);
        }
    }

    const chosen = [...selected]
        .map((time) => slots.value.find((entry) => entry.start_time === time))
        .filter((entry): entry is Slot => !!entry)
        .sort((a, b) => a.start_time.localeCompare(b.start_time));

    const commonUnits = chosen.length
        ? chosen[0].units
            .filter((unit) => unit.is_available)
            .filter((unit) => chosen.every((entry) =>
                entry.units.some((option) => option.id === unit.id && option.is_available)
            ))
        : [];

    selectedSlots.value = chosen.map((entry) => entry.start_time);
    unitId.value = null;

    if (!chosen.length) {
        slot.value = null;
        return;
    }

    slot.value = {
        window_id: chosen[0].window_id,
        start_time: chosen[0].start_time,
        end_time: chosen[chosen.length - 1].end_time,
        price: chosen.reduce((total, entry) => total + entry.price, 0),
        units: chosen[0].units.map((unit) => ({
            ...unit,
            is_available: commonUnits.some((available) => available.id === unit.id),
        })),
    };
}

function chooseUnit(id: number) {
    unitId.value = id;
}

function next() {
    if (step.value === 2) {
        form.sport_id = sport.value?.id ?? null;
        form.date = date.value;
        form.start_time = slot.value?.start_time ?? '';
        form.duration_hours = selectedSlots.value.length;
        form.selected_slots = selectedSlots.value.map((time) => {
            const item = slots.value.find((entry) => entry.start_time === time)!;
            return { start_time: item.start_time, end_time: item.end_time };
        });
        form.unit_id = unitId.value;
    }
    step.value = Math.min(4, step.value + 1);
}

function back() {
    step.value = Math.max(1, step.value - 1);
}

function submit() {
    form.terms_accepted = termsAccepted.value;
    form.sport_id = sport.value?.id ?? null;
    form.date = date.value;
    form.start_time = slot.value?.start_time ?? '';
    form.duration_hours = selectedSlots.value.length;
    form.selected_slots = selectedSlots.value.map((time) => {
        const item = slots.value.find((entry) => entry.start_time === time)!;
        return { start_time: item.start_time, end_time: item.end_time };
    });
    form.unit_id = unitId.value;
    form.post('/book', { preserveScroll: true });
}

function formatIDR(value: number) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}
</script>

<template>
    <Head title="Booking" />
    <PublicLayout>
        <div class="min-h-screen bg-slate-50 text-slate-900">
            <header v-if="!props.success" class="relative overflow-hidden [background-image:linear-gradient(rgba(0,4,11,0.82),rgba(0,4,11,0.82)),url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=2000&q=90')] bg-cover bg-center px-4 py-8 text-white sm:px-6 sm:py-10 lg:px-8 lg:py-12">
                <div class="mx-auto w-full max-w-7xl">
                    <h1 class="mb-3 text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">Booking olahraga</h1>
                    <CheckoutBreadcrumbs href="/" parent="Beranda" current="Booking olahraga" />
                </div>
            </header>

            <div v-if="!canPurchase" class="mx-auto mt-6 w-full max-w-7xl px-4 sm:px-6 lg:px-8"><div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm font-medium text-amber-900">Akun admin dan trainer hanya dapat melihat informasi booking. Fitur pemilihan dan pemesanan dinonaktifkan.</div></div>
            <main :inert="!canPurchase" :class="!canPurchase ? 'opacity-60' : ''" class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <section v-if="props.success" class="flex min-h-[75vh] items-center justify-center py-10">
                    <div class="w-full max-w-3xl rounded-3xl bg-white p-8 text-center shadow-xl sm:p-12">
                        <div class="mx-auto flex size-20 items-center justify-center rounded-full bg-[color-mix(in_srgb,var(--sport-primary)_10%,white)] text-[var(--sport-primary)]"><Check class="size-10" /></div>
                        <p class="mt-6 text-sm font-semibold uppercase tracking-widest text-[var(--sport-primary)]">Konfirmasi berhasil</p>
                        <h1 class="mt-2 text-3xl font-bold">Booking berhasil!</h1>
                        <p class="mt-3 text-slate-600">{{ props.success }}</p>
                        <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                            <a href="/" class="rounded-xl border px-6 py-3 text-sm font-semibold">Kembali ke beranda</a>
                            <a href="/book" class="rounded-xl bg-[var(--sport-primary)] px-6 py-3 text-sm font-bold text-[#001428]">Booking olahraga lain</a>
                        </div>
                    </div>
                </section>

                <template v-else>
                    <div class="flex flex-wrap items-center gap-2">
                        <template v-for="(item, index) in steps" :key="item.id">
                            <div class="flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-semibold"
                                :class="step === item.id ? 'bg-[var(--sport-primary)] text-[#001428]' : step > item.id ? 'bg-slate-200 text-slate-700' : 'bg-white text-slate-400'">
                                <span class="flex size-5 items-center justify-center rounded-full text-xs"
                                    :class="step >= item.id ? 'bg-white/70' : 'bg-slate-100'">
                                    <Check v-if="step > item.id" class="size-3" />
                                    <template v-else>{{ index + 1 }}</template>
                                </span>
                                {{ item.label }}
                            </div>
                            <ArrowRight v-if="index < steps.length - 1" class="size-4 text-muted-foreground/50" />
                        </template>
                    </div>

                    <div class="mt-6 rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] md:p-6">
                        <section v-if="step === 1" class="space-y-6">
                            <div class="flex flex-wrap items-end justify-between gap-3">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-[var(--sport-primary)]">Mulai booking</p>
                                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Pilih olahraga</h2>
                                    <p class="mt-2 text-sm text-slate-500"></p>
                                </div>
                                <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600">{{ props.sports.length }} olahraga</span>
                            </div>
                            <div v-if="props.sports.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                <button v-for="item in props.sports" :key="item.id" type="button"
                                    class="group flex h-full flex-col overflow-hidden rounded-2xl border-0 bg-[color-mix(in_srgb,var(--sport-primary)_4%,white)] p-0 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-[color-mix(in_srgb,var(--sport-primary)_8%,white)] hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--sport-primary)]"
                                    :class="sport?.id === item.id ? 'bg-[color-mix(in_srgb,var(--sport-primary)_18%,white)]' : ''"
                                    @click="chooseSport(item)">
                                    <img v-if="item.image" :src="item.image" :alt="item.name" class="h-40 w-full object-cover sm:h-44" />
                                    <span v-else class="flex h-40 w-full items-end bg-gradient-to-br from-[color-mix(in_srgb,var(--sport-primary)_18%,white)] via-[color-mix(in_srgb,var(--sport-primary)_9%,white)] to-[color-mix(in_srgb,var(--sport-primary)_24%,white)] p-5 text-[var(--sport-primary)] sm:h-44"><Building2 class="size-9" /></span>
                                    <span class="flex min-h-28 flex-1 items-center justify-between gap-4 p-4" :class="sport?.id === item.id ? 'bg-[color-mix(in_srgb,var(--sport-primary)_18%,white)]' : ''">
                                        <span class="min-w-0">
                                            <span class="block text-xs font-bold uppercase tracking-wider text-[var(--sport-primary)]">Olahraga</span>
                                            <span class="mt-1 block text-lg font-bold text-slate-900">{{ item.name }}</span>
                                        </span>
                                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-[color-mix(in_srgb,var(--sport-primary)_10%,white)] text-[var(--sport-primary)] transition-colors group-hover:bg-[var(--sport-primary)] group-hover:text-[#001428]">
                                            <Check v-if="sport?.id === item.id" class="size-5" />
                                            <ArrowRight v-else class="size-4" />
                                        </span>
                                    </span>
                                </button>
                            </div>
                            <div v-else class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-6 py-12 text-center">
                                <Building2 class="mx-auto size-9 text-slate-400" />
                                <p class="mt-3 font-semibold text-slate-700">Belum ada olahraga tersedia</p>
                                <p class="mt-1 text-sm text-slate-500">Olahraga yang bisa dibooking online akan muncul di sini.</p>
                            </div>
                        </section>

                        <section v-else-if="step === 2" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                            <div class="space-y-5">
                                <div class="relative isolate flex min-h-44 items-end overflow-hidden rounded-2xl bg-[#001428] p-6 text-white shadow-lg sm:min-h-52 sm:p-8">
                                    <img v-if="sport?.image" :src="sport.image" :alt="sport.name" class="absolute inset-0 -z-20 h-full w-full object-cover" />
                                    <div class="absolute inset-0 -z-10 bg-gradient-to-r from-[#001428]/95 via-[#001428]/75 to-[#001428]/20"></div>
                                    <div>
                                        <span class="inline-flex rounded-full bg-[var(--sport-primary)] px-3 py-1 text-xs font-bold uppercase tracking-wider text-[#001428]">Booking olahraga</span>
                                        <h2 class="mt-3 text-2xl font-bold sm:text-3xl">{{ sport?.name }}</h2>
                                        <p class="mt-1 text-sm text-white/80">Pilih tanggal, waktu, dan {{ unitLabel }} untuk booking.</p>
                                    </div>
                                </div>
                                <div class="space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-100 bg-white p-3 shadow-sm">
                                        <div class="flex min-w-0 flex-1 items-center gap-2 overflow-x-auto">
                                            <button v-for="item in weekDates" :key="item.value" type="button"
                                                class="min-w-[72px] rounded-[15px] px-3 py-3 text-center transition-colors"
                                                :class="date === item.value ? 'bg-[var(--sport-primary)] font-semibold text-[#001428] shadow-sm' : 'text-slate-600 hover:bg-[color-mix(in_srgb,var(--sport-primary)_7%,white)]'"
                                                @click="chooseDate(item.value)">
                                                <span class="block text-xs" :class="date === item.value ? 'text-white/80' : 'text-slate-400'">{{ item.day }}</span>
                                                <span class="mt-1 block text-sm font-bold">{{ item.number }} {{ new Intl.DateTimeFormat('id-ID', { month: 'short' }).format(new Date(item.value + 'T00:00:00')) }}</span>
                                            </button>
                                        </div>
                                        <button type="button" class="flex size-12 shrink-0 items-center justify-center rounded-[10px] border border-slate-200 text-[#001428] hover:bg-[color-mix(in_srgb,var(--sport-primary)_7%,white)]"
                                            aria-label="Buka kalender" @click="calendarOpen = !calendarOpen">
                                            <CalendarDays class="size-5" />
                                        </button>
                                    </div>
                                    <div v-if="calendarOpen" class="rounded-2xl border border-slate-100 bg-white p-4 shadow-xl">
                                        <div class="mb-4 flex items-center justify-between">
                                            <button type="button" class="rounded-lg p-2 hover:bg-slate-100" aria-label="Bulan sebelumnya" @click="shiftCalendarMonth(-1)"><ArrowLeft class="size-4" /></button>
                                            <span class="text-sm font-semibold text-slate-700">Pilih tanggal booking</span>
                                            <button type="button" class="rounded-lg p-2 hover:bg-slate-100" aria-label="Bulan berikutnya" @click="shiftCalendarMonth(1)"><ArrowRight class="size-4" /></button>
                                        </div>
                                        <div class="grid gap-6">
                                            <div v-for="month in calendarMonths" :key="month.title" class="min-w-0">
                                                <h3 class="mb-3 text-center font-semibold capitalize">{{ month.title }}</h3>
                                                <div class="mb-2 grid grid-cols-7 text-center text-xs font-medium text-slate-400">
                                                    <span v-for="day in calendarWeekdays" :key="day">{{ day }}</span>
                                                </div>
                                                <div class="grid grid-cols-7 gap-y-1">
                                                    <span v-for="(cell, index) in month.cells" :key="index" class="flex min-h-11 items-center justify-center">
                                                        <button v-if="cell" type="button" :disabled="isDateDisabled(cell.value)"
                                                            class="flex size-10 items-center justify-center rounded-full text-sm transition-colors"
                                                            :class="date === cell.value ? 'bg-[var(--sport-primary)] font-bold text-[#001428]' : isDateDisabled(cell.value) ? 'cursor-not-allowed text-slate-300' : 'text-slate-700 hover:bg-[color-mix(in_srgb,var(--sport-primary)_7%,white)]'"
                                                            @click="chooseDate(cell.value)">{{ cell.number }}</button>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div v-if="loadingSlots" class="flex items-center gap-2 text-sm text-muted-foreground"><Loader2 class="size-4 animate-spin" /> Memuat jadwal...</div>
                                <template v-else-if="date">
                                    <div v-if="availabilityError" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
                                        Gagal memuat ketersediaan. Silakan coba pilih tanggal kembali.
                                    </div>
                                    <div v-else-if="!hasOperationalSchedule" class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                                        <div class="flex items-start gap-3">
                                            <span class="mt-0.5 size-2.5 shrink-0 rounded-full bg-slate-400"></span>
                                            <div>
                                                <p class="font-semibold text-slate-800">Belum ada jadwal operasional</p>
                                                <p class="mt-1 text-sm text-slate-500">Olahraga ini belum memiliki jam booking aktif pada hari tersebut.</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div v-else-if="!slots.length" class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                                        Tidak ada jam booking tersisa pada tanggal ini.
                                    </div>
                                    <div v-else class="space-y-3">
                                        
                                        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                            <label v-for="item in slots" :key="item.start_time"
                                                class="group flex cursor-pointer items-start gap-3 rounded-2xl border-0 p-4 shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-[var(--sport-primary)]"
                                                :class="isSlotAvailable(item)
                                                    ? selectedSlots.includes(item.start_time) ? 'bg-[color-mix(in_srgb,var(--sport-primary)_18%,white)]' : 'bg-[color-mix(in_srgb,var(--sport-primary)_4%,white)] hover:bg-[color-mix(in_srgb,var(--sport-primary)_8%,white)]'
                                                    : 'cursor-not-allowed bg-slate-100 opacity-60'">
                                                <input type="checkbox" :checked="selectedSlots.includes(item.start_time)" :disabled="!isSlotAvailable(item)"
                                                    class="mt-1 size-4 accent-[var(--sport-primary)] disabled:cursor-not-allowed" @change="chooseSlot(item)" />
                                                <span class="min-w-0 flex-1">
                                                    <span class="block font-semibold text-slate-800">{{ item.start_time }}–{{ item.end_time }}</span>
                                                    <span class="block text-sm font-medium text-slate-700">{{ formatIDR(item.price) }}</span>
                                                    <span class="mt-1 inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-xs font-semibold"
                                                        :class="isSlotPast(item) ? 'bg-slate-200 text-slate-600' : isSlotAvailable(item) ? 'bg-[color-mix(in_srgb,var(--sport-primary)_10%,white)] text-[var(--sport-primary)]' : 'bg-rose-100 text-rose-700'">
                                                        <span class="size-1.5 rounded-full" :class="isSlotPast(item) ? 'bg-slate-400' : isSlotAvailable(item) ? 'bg-[var(--sport-primary)]' : 'bg-rose-500'"></span>
                                                        {{ isSlotPast(item) ? 'Waktu terlewat' : isSlotAvailable(item) ? `${item.units.filter((unit) => unit.is_available).length} ${unitLabel} tersedia` : 'Penuh' }}
                                                    </span>
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                </template>

                                <div class="space-y-3 border-t border-slate-100 pt-5">
                                    <div><h3 class="font-semibold">Pilih {{ unitLabel }}</h3><p v-if="slot" class="mt-1 text-sm text-slate-500">{{ slot.start_time }}–{{ slot.end_time }}</p></div>
                                    <div v-if="displayUnits.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        <button v-for="item in displayUnits" :key="item.id" type="button" :disabled="!item.is_available"
                                            class="group flex min-h-24 items-center justify-between gap-3 rounded-2xl border-0 p-4 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-[color-mix(in_srgb,var(--sport-primary)_8%,white)] hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--sport-primary)] disabled:cursor-not-allowed"
                                            :class="unitId === item.id ? 'bg-[color-mix(in_srgb,var(--sport-primary)_18%,white)]' : item.is_available ? 'bg-[color-mix(in_srgb,var(--sport-primary)_4%,white)]' : 'cursor-not-allowed bg-slate-100 opacity-60'"
                                            @click="chooseUnit(item.id)">
                                            <span class="flex min-w-0 flex-col">
                                                <span class="text-xs font-bold tracking-wider text-[var(--sport-primary)] uppercase">{{ unitLabel }}</span>
                                                <span class="mt-1 font-bold" :class="item.is_available ? 'text-slate-900' : 'text-slate-500'">{{ item.name }}</span>
                                                <span class="mt-1 block text-xs text-slate-600">Kapasitas: {{ item.capacity ? `${item.capacity} orang` : 'Tidak dibatasi' }}</span>
                                                <span v-if="item.amenities?.length" class="mt-0.5 block text-xs text-slate-500">{{ item.amenities.join(' · ') }}</span>
                                                <span v-if="item.price_adjustment" class="mt-0.5 block text-xs font-medium text-[var(--sport-primary)]">+{{ formatIDR(item.price_adjustment) }}</span>
                                                <span v-if="slot && !item.is_available" class="mt-1 block text-xs font-semibold text-rose-600">Sudah dibooking pada jam ini</span>
                                                <span v-else-if="slot && item.is_available" class="mt-1 block text-xs font-semibold text-[var(--sport-primary)]">Tersedia</span>
                                            </span>
                                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-[color-mix(in_srgb,var(--sport-primary)_10%,white)] text-[var(--sport-primary)] transition-colors group-hover:bg-[var(--sport-primary)] group-hover:text-[#001428]">
                                                <Check v-if="unitId === item.id" class="size-5" />
                                                <ArrowRight v-else class="size-4" />
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <aside class="h-fit rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] lg:sticky lg:top-24">
                                <p class="text-xs font-bold uppercase tracking-[0.16em] text-slate-500">Booking detail</p>
                                <h3 class="mt-2 text-lg font-bold text-slate-900">Ringkasan pesanan</h3>
                                <div class="mt-5 space-y-4 text-sm">
                                    <div><p class="text-slate-500">Olahraga</p><p class="mt-1 font-semibold">{{ sport?.name || 'Belum dipilih' }}</p></div>
                                    <div><p class="text-slate-500">Tanggal</p><p class="mt-1 font-semibold">{{ date || 'Belum dipilih' }}</p></div>
                                    <div><p class="text-slate-500">Jam mulai – selesai</p><p class="mt-1 font-semibold">{{ slot ? slot.start_time + '–' + slot.end_time : 'Belum dipilih' }}</p></div>
                                    <div><p class="text-slate-500">Durasi</p><p class="mt-1 font-semibold">{{ slot && selectedDurationHours ? selectedDurationLabel : 'Belum dipilih' }}</p></div>
                                    <div><p class="text-slate-500">{{ unitLabel.charAt(0).toUpperCase() + unitLabel.slice(1) }}</p><p class="mt-1 font-semibold">{{ selectedUnit?.name || 'Belum dipilih' }}</p></div>
                                    <div class="border-t border-slate-200 pt-4"><p class="text-slate-500">Total</p><p class="mt-1 text-2xl font-bold text-slate-900">{{ displayPrice !== null ? formatIDR(displayPrice) : '—' }}</p></div>
                                </div>
                            </aside>
                        </section>

                        <section v-else-if="step === 3" class="space-y-4">
                            <h2 class="text-lg font-semibold">Data pemesan</h2>
                            <p class="text-sm text-slate-500">Masukkan detail kontak untuk konfirmasi booking.</p>
                            <div class="rounded-xl bg-slate-50 p-4 text-sm">
                                <div class="flex justify-between gap-2"><span class="text-muted-foreground">Olahraga</span><span class="font-medium">{{ sport?.name }}</span></div>
                                <div class="mt-1 flex justify-between gap-2"><span class="text-muted-foreground">Jadwal</span><span class="font-medium">{{ date }} · {{ slot?.start_time }}–{{ slot?.end_time }}</span></div>
                                <div class="mt-1 flex justify-between gap-2"><span class="text-muted-foreground">{{ unitLabel.charAt(0).toUpperCase() + unitLabel.slice(1) }}</span><span class="font-medium">{{ selectedUnit?.name }}</span></div>
                                <div class="mt-2 flex justify-between gap-2 border-t pt-2"><span class="text-muted-foreground">Total</span><span class="font-semibold text-primary">{{ displayPrice !== null ? formatIDR(displayPrice) : '—' }}</span></div>
                            </div>
                            <div v-if="props.currentUser" class="rounded-2xl border border-[color-mix(in_srgb,var(--sport-primary)_30%,white)] bg-[color-mix(in_srgb,var(--sport-primary)_7%,white)] p-5">
                                <div class="mb-4 flex items-center gap-3"><div class="flex size-11 items-center justify-center rounded-xl bg-[var(--sport-primary)] text-[#001428]"><Check class="size-5" /></div><div><p class="font-semibold text-slate-900">Data member terisi otomatis</p></div></div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div class="grid gap-2"><Label for="guest-name">Nama</Label><Input id="guest-name" v-model="form.guest_name" readonly class="h-14 rounded-2xl border-0 bg-white px-4 text-base shadow-none" /></div>
                                    <div class="grid gap-2"><Label for="guest-email">Email</Label><Input id="guest-email" v-model="form.guest_email" type="email" readonly class="h-14 rounded-2xl border-0 bg-white px-4 text-base shadow-none" /></div>
                                    <div class="grid gap-2 sm:col-span-2"><Label for="guest-phone">No. HP</Label><Input id="guest-phone" v-model="form.guest_phone" type="tel" placeholder="08xxxxxxxxxx" class="h-14 rounded-2xl border-0 bg-white px-4 text-base shadow-none" /><p v-if="form.errors.guest_phone" class="text-xs text-destructive">{{ form.errors.guest_phone }}</p></div>
                                </div>
                            </div>
                            <div v-else class="grid gap-4 sm:grid-cols-2">
                                <div class="grid gap-2 sm:col-span-2"><Label for="guest-name">Nama</Label><Input id="guest-name" v-model="form.guest_name" placeholder="Nama lengkap" class="h-14 rounded-2xl border-0 bg-slate-50 px-4 text-base shadow-none" /><p v-if="form.errors.guest_name" class="text-xs text-destructive">{{ form.errors.guest_name }}</p></div>
                                <div class="grid gap-2"><Label for="guest-email">Email</Label><Input id="guest-email" v-model="form.guest_email" type="email" placeholder="email@contoh.com" class="h-14 rounded-2xl border-0 bg-slate-50 px-4 text-base shadow-none" /><p v-if="form.errors.guest_email" class="text-xs text-destructive">{{ form.errors.guest_email }}</p></div>
                                <div class="grid gap-2"><Label for="guest-phone">No. HP</Label><Input id="guest-phone" v-model="form.guest_phone" type="tel" placeholder="08xxxxxxxxxx" class="h-14 rounded-2xl border-0 bg-slate-50 px-4 text-base shadow-none" /><p v-if="form.errors.guest_phone" class="text-xs text-destructive">{{ form.errors.guest_phone }}</p></div>
                            </div>
                        </section>

                        <section v-else-if="step === 4" class="space-y-5">
                            <h2 class="text-xl font-bold">Konfirmasi pesanan</h2>
                            <div class="rounded-2xl border border-slate-200 p-5">
                                <div class="border-b border-slate-100 pb-4"><p class="font-semibold">{{ sport?.name }}</p><p class="mt-1 text-sm text-slate-500">{{ date }} · {{ slot?.start_time }}–{{ slot?.end_time }}</p></div>
                                <div class="grid gap-4 py-4 sm:grid-cols-2">
                                    <div><p class="text-sm text-slate-500">Nama pemesan</p><p class="mt-1 font-semibold">{{ props.currentUser?.name || form.guest_name }}</p></div>
                                    <div><p class="text-sm text-slate-500">Email</p><p class="mt-1 break-all font-semibold">{{ props.currentUser?.email || form.guest_email }}</p></div>
                                    <div><p class="text-sm text-slate-500">Nomor HP</p><p class="mt-1 font-semibold">{{ form.guest_phone || '—' }}</p></div>
                                    <div><p class="text-sm text-slate-500">{{ unitLabel.charAt(0).toUpperCase() + unitLabel.slice(1) }}</p><p class="mt-1 font-semibold">{{ selectedUnit?.name }}</p></div>
                                    <div><p class="text-sm text-slate-500">Durasi</p><p class="mt-1 font-semibold">{{ selectedDurationLabel }}</p></div>
                                </div>
                                <div class="flex items-center justify-between border-t border-slate-200 pt-4"><div><p class="font-semibold">Total pesanan</p></div><p class="text-2xl font-bold">{{ displayPrice !== null ? formatIDR(displayPrice) : '—' }}</p></div>
                            </div>
                            <div class="rounded-2xl bg-[#001428] p-5 text-white">
                                <div class="flex items-center gap-3">
                                    <div class="flex size-11 items-center justify-center rounded-full bg-[var(--sport-primary)] text-[#001428]"><Check class="size-5" :stroke-width="3" /></div>
                                    <div><p class="font-bold">Pembayaran melalui QRIS</p><p class="mt-1 text-sm text-slate-300">Kode QR akan ditampilkan setelah konfirmasi.</p></div>
                                </div>
                                <p class="mt-3 text-sm leading-6 text-slate-300">Booking berstatus menunggu pembayaran dan baru dikonfirmasi setelah pembayaran berhasil.</p>
                            </div>
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border-0 bg-[color-mix(in_srgb,var(--sport-primary)_4%,white)] p-4 transition hover:bg-[color-mix(in_srgb,var(--sport-primary)_8%,white)]" :class="termsAccepted ? 'bg-[color-mix(in_srgb,var(--sport-primary)_18%,white)]' : ''">
                                <input v-model="termsAccepted" type="checkbox" class="mt-1 size-4 accent-[var(--sport-primary)]" />
                                <span class="text-sm leading-6 text-slate-700">Saya telah memeriksa detail pesanan dan menyetujui syarat serta ketentuan booking olahraga.</span>
                            </label>
                            <p v-if="form.errors.start_time || form.errors.unit_id || form.errors.sport_id" class="text-sm text-destructive">{{ form.errors.start_time || form.errors.unit_id || form.errors.sport_id }}</p>
                        </section>

                        <div class="mt-6 flex items-center justify-between border-t border-slate-100 pt-4">
                            <Button
                                type="button"
                                variant="ghost"
                                :disabled="step === 1"
                                aria-label="Kembali"
                                title="Kembali"
                                class="size-11 rounded-xl !bg-[var(--sport-primary)] !p-0 !text-[#001428] shadow-sm transition-colors hover:!bg-[color-mix(in_srgb,var(--sport-primary)_82%,white)] disabled:!bg-slate-200 disabled:!text-slate-400 disabled:opacity-100"
                                @click="back"
                            >
                                <ArrowLeft class="size-5" />
                            </Button>
                            <Button
                                v-if="step < 4"
                                type="button"
                                :disabled="!canNext"
                                aria-label="Lanjut"
                                title="Lanjut"
                                class="size-11 rounded-xl !bg-[var(--sport-primary)] !p-0 !text-[#001428] shadow-sm transition-colors hover:!bg-[color-mix(in_srgb,var(--sport-primary)_82%,white)] disabled:!bg-slate-200 disabled:!text-slate-400 disabled:opacity-100"
                                @click="next"
                            >
                                <ArrowRight class="size-5" />
                            </Button>
                            <Button
                                v-else
                                type="button"
                                :disabled="!canNext || form.processing"
                                aria-label="Konfirmasi booking dan lanjut ke pembayaran"
                                :title="form.processing ? 'Memproses booking' : 'Konfirmasi dan lanjut ke pembayaran'"
                                class="size-11 rounded-xl !bg-[var(--sport-primary)] !p-0 !text-[#001428] shadow-sm transition-colors hover:!bg-[color-mix(in_srgb,var(--sport-primary)_82%,white)] disabled:!bg-slate-200 disabled:!text-slate-400 disabled:opacity-100"
                                @click="submit"
                            >
                                <Loader2 v-if="form.processing" class="size-5 animate-spin" />
                                <Check v-else class="size-5" />
                            </Button>
                        </div>
                    </div>
                </template>
            </main>
        </div>
    </PublicLayout>
</template>
