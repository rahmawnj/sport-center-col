<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, Clock, Loader2, MapPin } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import CheckoutBreadcrumbs from '@/components/CheckoutBreadcrumbs.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

defineOptions({ layout: null });

type Session = {
    id: number;
    session_date: string;
    day: string;
    start_time: string;
    end_time: string;
    trainer: string | null;
    trainer_specialty: string | null;
    capacity: number;
    registered_count: number;
    available_count: number;
    is_past: boolean;
    price: number;
};
type SportClass = {
    id: number;
    name: string;
    description: string | null;
    duration_minutes: number;
    schedules: Session[];
};
type Sport = {
    id: number;
    name: string;
    slug: string;
    image?: string | null;
    classes: SportClass[];
};

const props = defineProps<{
    sports: Sport[];
    currentUser: { name: string; email: string } | null;
    canPurchase: boolean;
    success?: string | null;
    selectedScheduleId?: number | null;
}>();

const steps = [
    { id: 1, label: 'Pilih olahraga' },
    { id: 2, label: 'Pilih kelas' },
    { id: 3, label: 'Pilih jadwal & tanggal' },
    { id: 5, label: 'Data peserta' },
    { id: 6, label: 'Konfirmasi' },
    { id: 7, label: 'Pembayaran' },
];

const toDateValue = (date: Date) => {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};
const todayDate = toDateValue(new Date());

const step = ref(1);
const selectedSport = ref<Sport | null>(null);
const selectedClass = ref<SportClass | null>(null);
const selectedSchedule = ref<Session | null>(null);
const selectedDate = ref<string | null>(todayDate);
const selected = ref<Session | null>(null);
const form = useForm({
    session_date: '',
    payment_method: 'bank_transfer' as 'bank_transfer' | 'cash',
    guest_name: props.currentUser?.name ?? '',
    guest_email: props.currentUser?.email ?? '',
    guest_phone: '',
});

const isGuest = computed(() => !props.currentUser);
const sessions = computed(() => selectedClass.value?.schedules ?? []);
const weekDates = computed(() => Array.from({ length: 7 }, (_, index) => {
    const date = new Date();
    date.setHours(0, 0, 0, 0);
    date.setDate(date.getDate() + index);
    return {
        value: toDateValue(date),
        day: ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'][date.getDay()],
        number: date.getDate(),
        month: new Intl.DateTimeFormat('id-ID', { month: 'short' }).format(date),
    };
}));
const schedulesForSelectedDate = computed(() => sessions.value
    .filter((session) => session.session_date === selectedDate.value)
    .sort((a, b) => a.start_time.localeCompare(b.start_time)));
const scheduleError = computed(() => form.errors.schedule ?? '');
const contactIsValid = computed(() => !isGuest.value || (
    !!form.guest_name.trim()
    && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.guest_email.trim())
    && !!form.guest_phone.trim()
));
const canContinue = computed(() => {
    if (step.value === 1) return !!selectedSport.value;
    if (step.value === 2) return !!selectedClass.value;
    if (step.value === 3) return !!selectedSchedule.value;
    if (step.value === 4) return !!selected.value && selected.value.available_count > 0;
    if (step.value === 5) return contactIsValid.value;
    if (step.value === 6) return true;
    return true;
});

const money = (value: number) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
}).format(value);

const dateLabel = (value: string) => new Date(value + 'T00:00:00').toLocaleDateString('id-ID', {
    weekday: 'long',
    day: '2-digit',
    month: 'long',
    year: 'numeric',
});
const dayLabel = (value: string) => ({
    monday: 'Senin',
    tuesday: 'Selasa',
    wednesday: 'Rabu',
    thursday: 'Kamis',
    friday: 'Jumat',
    saturday: 'Sabtu',
    sunday: 'Minggu',
}[value.toLowerCase()] ?? value);

function chooseSport(sport: Sport) {
    selectedSport.value = sport;
    selectedClass.value = null;
    selectedSchedule.value = null;
    selectedDate.value = todayDate;
    selected.value = null;
    form.clearErrors();
}
function chooseClass(sportClass: SportClass) {
    selectedClass.value = sportClass;
    selectedSchedule.value = null;
    selectedDate.value = todayDate;
    selected.value = null;
    form.clearErrors();
}
function chooseSchedule(schedule: Session) {
    if (schedule.available_count < 1 || schedule.is_past) return;
    selectedSchedule.value = schedule;
    selected.value = schedule;
    form.session_date = schedule.session_date;
    form.clearErrors();
    step.value = 5;
}
function chooseDate(date: string) {
    selectedDate.value = date;
    selectedSchedule.value = null;
    selected.value = null;
    form.session_date = date;
    form.clearErrors();
}
function goBack() {
    if (step.value === 5) {
        step.value = 3;
        return;
    }
    step.value = Math.max(1, step.value - 1);
}
function goNext() {
    if (!canContinue.value) return;
    step.value = Math.min(7, step.value + 1);
}
function submit() {
    if (!selected.value || selected.value.available_count < 1) return;
    form.session_date = selected.value.session_date;
    form.post(`/kelas/${selected.value.id}/register`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedSport.value = null;
            selectedClass.value = null;
            selectedSchedule.value = null;
            selectedDate.value = null;
            selected.value = null;
            step.value = 1;
            form.reset('guest_phone');
        },
        onError: (errors) => {
            const fields = Object.keys(errors);
            if (fields.includes('schedule')) step.value = 3;
            else if (fields.includes('payment_method')) step.value = 7;
            else if (fields.some((field) => ['guest_name', 'guest_email', 'guest_phone'].includes(field))) step.value = 5;
        },
    });
}

onMounted(() => {
    if (!props.selectedScheduleId) return;
    for (const sport of props.sports) {
        for (const sportClass of sport.classes) {
            const session = sportClass.schedules.find((item) => item.id === props.selectedScheduleId && item.available_count > 0);
            if (session) {
                selectedSport.value = sport;
                selectedClass.value = sportClass;
                selectedSchedule.value = session;
                selected.value = session;
                form.session_date = session.session_date;
                selectedDate.value = session.session_date;
                step.value = 5;
                return;
            }
        }
    }
});
</script>

<template>
    <Head title="Pendaftaran Kelas" />
    <PublicLayout>
        <div class="min-h-screen bg-[#f6f8f3] text-slate-900">
            <header class="relative overflow-hidden [background-image:linear-gradient(rgba(0,4,11,0.82),rgba(0,4,11,0.82)),url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=2000&q=90')] bg-cover bg-center px-4 py-8 text-white sm:px-6 sm:py-10 lg:px-8 lg:py-12">
                <div class="mx-auto w-full max-w-7xl">
                    <h1 class="mb-3 text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">Pendaftaran kelas</h1>
                    <CheckoutBreadcrumbs href="/" parent="Beranda" current="Kelas" />
                </div>
            </header>

            <div v-if="!canPurchase" class="mx-auto mt-6 max-w-7xl px-4 sm:px-6 lg:px-8"><div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm font-medium text-amber-900">Akun admin dan trainer hanya dapat melihat informasi kelas. Fitur pemilihan dan pendaftaran dinonaktifkan.</div></div>
            <main :inert="!canPurchase" :class="!canPurchase ? 'opacity-60' : ''" class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <section v-if="props.success" class="overflow-hidden rounded-3xl bg-white shadow-[0_20px_80px_rgba(15,23,42,0.12)]">
                    <div class="bg-[#001428] px-6 py-12 text-center text-white sm:px-12 sm:py-16">
                        <div class="mx-auto flex size-24 items-center justify-center rounded-full bg-[#a4da01] text-[#001428]">
                            <Check class="size-12" :stroke-width="3" />
                        </div>
                        <p class="mt-7 text-sm font-semibold tracking-[0.22em] text-[#c9f36a] uppercase">Konfirmasi berhasil</p>
                        <h2 class="mt-3 text-3xl font-bold sm:text-4xl">Pendaftaran kelas berhasil!</h2>
                        <p class="mx-auto mt-4 max-w-xl text-base leading-7 text-slate-200">{{ props.success }}</p>
                    </div>
                    <div class="flex flex-col gap-3 px-6 py-8 sm:flex-row sm:justify-center">
                        <a href="/" class="inline-flex min-h-12 items-center justify-center rounded-xl border border-slate-200 px-6 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">Kembali ke beranda</a>
                        <a href="/kelas" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-[#a4da01] px-6 py-3 text-sm font-bold text-[#001428] hover:bg-lime-300">Daftar kelas lainnya <ArrowRight class="ml-2 size-4" /></a>
                    </div>
                </section>

                <template v-else>
                    <nav aria-label="Langkah pendaftaran" class="flex flex-wrap items-center gap-2">
                        <template v-for="(item, index) in steps" :key="item.id">
                            <div class="flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-semibold transition-colors"
                                :class="step === item.id ? 'bg-[#a4da01] text-[#001428]' : step > item.id ? 'bg-slate-200 text-slate-700' : 'bg-white text-slate-400'"
                                :aria-current="step === item.id ? 'step' : undefined">
                                <span class="flex size-5 items-center justify-center rounded-full text-xs"
                                    :class="step > item.id ? 'bg-[#001428] text-white' : step === item.id ? 'bg-white/70' : 'bg-slate-100'">
                                    <Check v-if="step > item.id" class="size-3" />
                                    <template v-else>{{ index + 1 }}</template>
                                </span>
                                {{ item.label }}
                            </div>
                            <ArrowRight v-if="index < steps.length - 1" class="size-4 text-slate-400" />
                        </template>
                    </nav>

                    <section v-if="step === 1" class="mt-6 rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] md:p-6">
                        <div class="mb-5">
                            <h2 class="font-semibold">Pilih olahraga</h2>
                            <p class="mt-1 text-xs text-slate-500">Pilih fasilitas olahraga yang menyediakan kelas.</p>
                        </div>
                        <div v-if="sports.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <button v-for="sport in sports" :key="sport.id" type="button"
                                class="group flex h-full flex-col overflow-hidden rounded-2xl border-0 bg-[#f5f7f0] p-0 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-[#eff5e2] hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]"
                                :class="selectedSport?.id === sport.id ? 'bg-[#e8f3c9]' : ''"
                                @click="chooseSport(sport)">
                                <img v-if="sport.image" :src="sport.image" :alt="sport.name" class="h-40 w-full object-cover sm:h-44" />
                                <span v-else class="flex h-40 w-full items-end bg-gradient-to-br from-[#e7f2c8] via-[#f1f7e4] to-[#dce9b9] p-5 text-sm font-bold tracking-widest text-[#587600] sm:h-44"><span class="rounded-full bg-white/70 px-3 py-1">SPORT</span></span>
                                <span class="flex min-h-28 flex-1 items-center justify-between gap-4 p-4" :class="selectedSport?.id === sport.id ? 'bg-[#e8f3c9]' : ''">
                                    <span class="min-w-0">
                                        <span class="block text-xs font-bold tracking-wider text-[#587600] uppercase">Olahraga</span>
                                        <span class="mt-1 block text-lg font-bold text-slate-900">{{ sport.name }}</span>
                                        <span class="mt-1 block text-sm text-slate-500">{{ sport.classes.length }} kelas tersedia</span>
                                    </span>
                                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-[#f1f9d8] text-[#587600] transition-colors group-hover:bg-[#a4da01] group-hover:text-[#001428]"><Check v-if="selectedSport?.id === sport.id" class="size-5" /><ArrowRight v-else class="size-4" /></span>
                                </span>
                            </button>
                        </div>
                        <div v-else class="rounded-xl bg-slate-50 px-5 py-12 text-center">
                            <h3 class="font-semibold text-slate-800">Belum ada olahraga yang tersedia</h3>
                            <p class="mt-1 text-sm text-slate-500">Kelas online akan muncul di sini setelah jadwal tersedia.</p>
                        </div>
                        <div class="mt-6 flex justify-end border-t border-slate-100 pt-5">
                            <button type="button" :disabled="!canContinue" aria-label="Lanjut" title="Lanjut" class="size-11 rounded-xl bg-[#a4da01] p-0 text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a] disabled:bg-slate-200 disabled:text-slate-400" @click="goNext"><ArrowRight class="mx-auto size-5" /></button>
                        </div>
                    </section>

                    <section v-else-if="step === 2" class="mt-6 rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] md:p-6">
                        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="font-semibold">Pilih kelas</h2>
                                <p class="mt-1 text-xs text-slate-500">Kelas yang tersedia untuk {{ selectedSport?.name }}.</p>
                            </div>
                            <button type="button" class="text-sm font-semibold text-lime-800 hover:text-lime-950" @click="step = 1">Ganti olahraga</button>
                        </div>
                        <div v-if="selectedSport?.classes.length" class="grid gap-3 sm:grid-cols-2">
                            <button v-for="sportClass in selectedSport.classes" :key="sportClass.id" type="button" :aria-pressed="selectedClass?.id === sportClass.id"
                                class="group flex h-full cursor-pointer flex-col rounded-2xl border-0 p-5 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]"
                                :class="selectedClass?.id === sportClass.id ? 'bg-[#e8f3c9]' : 'bg-[#f5f7f0]'"
                                @click="chooseClass(sportClass)">
                                <p class="text-xs font-bold tracking-wider text-[#587600] uppercase">{{ selectedSport.name }}</p>
                                <h3 class="mt-2 text-xl font-bold">{{ sportClass.name }}</h3>
                                <p v-if="sportClass.description" class="mt-2 line-clamp-2 text-sm leading-5 text-slate-500">{{ sportClass.description }}</p>
                                <span class="mt-4 flex items-center justify-between gap-3">
                                    <span>
                                        <span class="block text-xs text-slate-500">{{ new Set(sportClass.schedules.map((schedule) => schedule.id)).size }} jadwal mingguan tersedia</span>
                                        <span class="mt-2 inline-flex rounded-full bg-white/75 px-3 py-1 text-xs font-bold text-[#587600]">{{ selectedClass?.id === sportClass.id ? 'Kelas dipilih' : 'Pilih kelas' }}</span>
                                    </span>
                                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-[#e8f3c9] text-[#587600] transition-colors group-hover:bg-[#a4da01] group-hover:text-[#001428]">
                                        <Check v-if="selectedClass?.id === sportClass.id" class="size-5" />
                                        <ArrowRight v-else class="size-4" />
                                    </span>
                                </span>
                            </button>
                        </div>
                        <div class="mt-6 flex flex-col-reverse items-center justify-between gap-3 border-t border-slate-100 pt-5 sm:flex-row">
                            <button type="button" aria-label="Kembali" title="Kembali" class="size-11 rounded-xl bg-[#a4da01] p-0 text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a]" @click="goBack"><ArrowLeft class="mx-auto size-5" /></button>
                            <button type="button" :disabled="!canContinue" aria-label="Lanjut" title="Lanjut" class="size-11 rounded-xl bg-[#a4da01] p-0 text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a] disabled:bg-slate-200 disabled:text-slate-400" @click="goNext"><ArrowRight class="mx-auto size-5" /></button>
                        </div>
                    </section>

                    <section v-else-if="step === 3" class="mt-6 rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] md:p-6">
                        <div class="mb-5">
                            <h2 class="font-semibold">Pilih jadwal & tanggal</h2>
                            <div v-if="selectedClass" class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-[#f0f6df] px-4 py-3">
                                <div class="min-w-0">
                                    <p class="text-[11px] font-bold tracking-wider text-[#587600] uppercase">{{ selectedSport?.name }}</p>
                                    <p class="mt-1 truncate text-base font-bold text-slate-900">{{ selectedClass.name }}</p>
                                </div>
                                <span class="shrink-0 rounded-full bg-white px-3 py-1.5 text-xs font-semibold text-[#587600]">{{ selectedClass.duration_minutes }} menit</span>
                            </div>
                        </div>

                        <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                            <button v-for="date in weekDates" :key="date.value" type="button"
                                class="flex min-h-20 flex-col items-center justify-center rounded-xl px-2 py-3 transition"
                                :class="selectedDate === date.value ? 'bg-[#a4da01] text-[#001428] shadow-sm' : 'bg-[#f5f7f0] text-slate-700 hover:bg-[#eff5e2]'"
                                @click="chooseDate(date.value)">
                                <span class="text-xs font-semibold">{{ date.day }}</span>
                                <span class="mt-1 text-xl font-extrabold">{{ date.number }}</span>
                                <span class="text-[11px] font-medium">{{ date.month }}</span>
                            </button>
                        </div>

                        <div class="mt-6">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-slate-800">{{ selectedDate ? dateLabel(selectedDate) : 'Pilih tanggal' }}</h3>
                                <span class="text-xs text-slate-500">{{ schedulesForSelectedDate.length }} jadwal tersedia</span>
                            </div>
                            <div v-if="schedulesForSelectedDate.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                <button v-for="schedule in schedulesForSelectedDate" :key="schedule.id" type="button"
                                    :disabled="schedule.available_count < 1 || schedule.is_past"
                                    class="group flex min-h-52 flex-col rounded-2xl p-4 text-left shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md disabled:cursor-not-allowed disabled:opacity-55 disabled:hover:translate-y-0 disabled:hover:shadow-sm"
                                    :class="selectedSchedule?.id === schedule.id ? 'bg-[#e8f3c9] ring-2 ring-[#a4da01]' : 'bg-[#f5f7f0] hover:bg-[#eff5e2]'"
                                    @click="chooseSchedule(schedule)">
                                    <div class="flex w-full items-start justify-between gap-2">
                                        <span class="text-[11px] font-bold tracking-wider text-[#587600] uppercase">Jadwal kelas</span>
                                        <span v-if="schedule.is_past" class="rounded-full bg-slate-200 px-2.5 py-1 text-[10px] font-bold text-slate-600">Selesai</span>
                                        <span v-else-if="schedule.available_count < 1" class="rounded-full bg-rose-100 px-2.5 py-1 text-[10px] font-bold text-rose-700">Penuh</span>
                                        <span v-else-if="selectedSchedule?.id === schedule.id" class="rounded-full bg-[#a4da01] px-2.5 py-1 text-[10px] font-bold text-[#001428]">Dipilih</span>
                                        <span v-else class="rounded-full bg-white px-2.5 py-1 text-[10px] font-bold text-[#587600]">Tersedia</span>
                                    </div>
                                    <p class="mt-3 text-2xl font-extrabold tracking-tight text-slate-900">{{ schedule.start_time }} <span class="text-base font-semibold text-slate-400">- {{ schedule.end_time }}</span></p>
                                    <p class="mt-1 text-sm font-semibold text-slate-700">{{ selectedClass?.name }}</p>
                                    <div class="mt-3 flex items-center gap-2 text-xs text-slate-500">
                                        <span class="grid size-6 shrink-0 place-items-center rounded-full bg-white"><MapPin class="size-3.5" /></span>
                                        <span class="truncate">{{ schedule.trainer || 'Trainer akan diumumkan' }}</span>
                                    </div>
                                    <div class="mt-auto w-full pt-4">
                                        <div class="flex items-end justify-between gap-2">
                                            <span class="text-[11px] font-medium text-slate-500">{{ schedule.is_past ? 'Waktu kelas sudah lewat' : schedule.available_count > 0 ? schedule.available_count + ' slot tersisa' : 'Kuota penuh' }}</span>
                                            <span class="text-sm font-extrabold text-slate-900">{{ money(schedule.price) }}</span>
                                        </div>
                                        <div class="mt-2 flex items-center justify-between text-[11px] text-slate-500">
                                            <span>{{ schedule.registered_count }}/{{ schedule.capacity }} peserta</span>
                                            <span>{{ schedule.capacity > 0 ? Math.round((schedule.registered_count / schedule.capacity) * 100) : 0 }}%</span>
                                        </div>
                                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-200">
                                            <div class="h-full rounded-full bg-[#a4da01] transition-all" :class="schedule.available_count < 1 ? 'bg-rose-500' : ''" :style="{ width: Math.min(100, schedule.capacity > 0 ? (schedule.registered_count / schedule.capacity) * 100 : 0) + '%' }"></div>
                                        </div>
                                    </div>
                                </button>
                            </div>
                            <div v-else class="rounded-xl bg-slate-50 px-5 py-10 text-center">
                                <h3 class="font-semibold text-slate-800">Tidak ada jadwal pada tanggal ini</h3>
                                <p class="mt-1 text-sm text-slate-500">Pilih tanggal lain dalam tujuh hari ke depan.</p>
                            </div>
                        </div>

                        <div class="mt-6 flex border-t border-slate-100 pt-5">
                            <button type="button" aria-label="Kembali" title="Kembali" class="size-11 rounded-xl bg-[#a4da01] p-0 text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a]" @click="goBack"><ArrowLeft class="mx-auto size-5" /></button>
                        </div>
                    </section>

                    <div v-else class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                        <section class="rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] md:p-6">
                            <div v-if="step === 5" class="space-y-5">
                                <div>
                                    <h2 class="font-semibold">Data peserta</h2>
                                    <p class="mt-1 text-sm text-slate-500">Masukkan data peserta untuk pendaftaran kelas.</p>
                                </div>
                                <div v-if="isGuest" class="rounded-xl border border-sky-100 bg-sky-50 p-4 text-sm leading-6 text-sky-900">Kamu mendaftar sebagai tamu. Tidak perlu login atau membuat akun untuk mengikuti kelas.</div>
                                <div v-else class="rounded-xl border border-lime-200 bg-lime-50/70 p-4 text-sm leading-6 text-lime-950">Pendaftaran akan ditautkan ke akun {{ props.currentUser?.email }}.</div>
                                <div class="space-y-4">
                                    <div>
                                        <label for="guest-name" class="mb-1.5 block text-sm font-semibold text-slate-700">Nama lengkap</label>
                                        <input id="guest-name" v-model="form.guest_name" type="text" maxlength="255" required :readonly="!isGuest" autocomplete="name" class="w-full rounded-xl border border-slate-200 px-3 py-3 outline-none read-only:bg-slate-50 focus:border-lime-500 focus:ring-2 focus:ring-lime-100" placeholder="Nama peserta" />
                                        <p v-if="form.errors.guest_name" class="mt-1 text-xs text-red-600">{{ form.errors.guest_name }}</p>
                                    </div>
                                    <div>
                                        <label for="guest-email" class="mb-1.5 block text-sm font-semibold text-slate-700">Email</label>
                                        <input id="guest-email" v-model="form.guest_email" type="email" maxlength="255" required :readonly="!isGuest" autocomplete="email" class="w-full rounded-xl border border-slate-200 px-3 py-3 outline-none read-only:bg-slate-50 focus:border-lime-500 focus:ring-2 focus:ring-lime-100" placeholder="nama@email.com" />
                                        <p v-if="form.errors.guest_email" class="mt-1 text-xs text-red-600">{{ form.errors.guest_email }}</p>
                                    </div>
                                    <div>
                                        <label for="guest-phone" class="mb-1.5 block text-sm font-semibold text-slate-700">Nomor HP</label>
                                        <input id="guest-phone" v-model="form.guest_phone" type="tel" maxlength="50" :required="isGuest" autocomplete="tel" class="w-full rounded-xl border border-slate-200 px-3 py-3 outline-none focus:border-lime-500 focus:ring-2 focus:ring-lime-100" placeholder="08xxxxxxxxxx" />
                                        <p v-if="form.errors.guest_phone" class="mt-1 text-xs text-red-600">{{ form.errors.guest_phone }}</p>
                                    </div>
                                </div>
                            </div>

                            <div v-else-if="step === 6" class="space-y-5">
                                <div>
                                    <h2 class="font-semibold">Konfirmasi pendaftaran</h2>
                                    <p class="mt-1 text-sm text-slate-500">Pastikan semua detail kelas dan data peserta sudah benar sebelum memilih pembayaran.</p>
                                </div>
                                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Detail kelas</p>
                                    <div class="mt-3 space-y-3 text-sm">
                                        <div class="flex justify-between gap-4"><span class="text-slate-500">Olahraga</span><strong class="text-right">{{ selectedSport?.name }}</strong></div>
                                        <div class="flex justify-between gap-4"><span class="text-slate-500">Kelas</span><strong class="text-right">{{ selectedClass?.name }}</strong></div>
                                        <div class="flex justify-between gap-4"><span class="text-slate-500">Tanggal</span><strong class="text-right">{{ selected ? dateLabel(selected.session_date) : '—' }}</strong></div>
                                        <div class="flex justify-between gap-4"><span class="text-slate-500">Waktu</span><strong class="text-right">{{ selected?.start_time }}–{{ selected?.end_time }}</strong></div>
                                        <div class="flex justify-between gap-4"><span class="text-slate-500">Instruktur</span><strong class="text-right">{{ selected?.trainer || 'Akan diumumkan' }}</strong></div>
                                    </div>
                                </div>
                                <div class="rounded-2xl border border-slate-200 p-4">
                                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Data peserta</p>
                                    <div class="mt-3 space-y-3 text-sm">
                                        <div class="flex justify-between gap-4"><span class="text-slate-500">Nama</span><strong class="text-right">{{ form.guest_name || '—' }}</strong></div>
                                        <div class="flex justify-between gap-4"><span class="text-slate-500">Email</span><strong class="break-all text-right">{{ form.guest_email || '—' }}</strong></div>
                                        <div class="flex justify-between gap-4"><span class="text-slate-500">Nomor HP</span><strong class="text-right">{{ form.guest_phone || '—' }}</strong></div>
                                    </div>
                                </div>
                                <div class="rounded-2xl border border-lime-200 bg-lime-50 p-4">
                                    <p class="text-sm font-semibold text-lime-900">Total pendaftaran</p>
                                    <p class="mt-1 text-2xl font-bold text-lime-900">{{ selected ? money(selected.price) : '—' }}</p>
                                    <p class="mt-1 text-xs text-lime-800">Harga untuk satu peserta. Metode pembayaran dipilih pada langkah berikutnya.</p>
                                </div>
                            </div>

                            <form v-else class="space-y-6" @submit.prevent="submit">
                                <div>
                                    <h2 class="font-semibold">Metode pembayaran</h2>
                                    <p class="mt-1 text-sm text-slate-500">Pilih cara pembayaran untuk pendaftaran ini.</p>
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <button type="button" :aria-pressed="form.payment_method === 'bank_transfer'" class="rounded-2xl border-0 p-4 text-left shadow-sm transition hover:bg-[#eff5e2] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]" :class="form.payment_method === 'bank_transfer' ? 'bg-[#e8f3c9]' : 'bg-[#f5f7f0]'" @click="form.payment_method = 'bank_transfer'">
                                        <span class="grid size-10 place-items-center rounded-xl bg-white shadow-sm">🏦</span>
                                        <span class="mt-3 block font-semibold">Transfer bank</span>
                                        <span class="mt-1 block text-sm text-slate-500">Lanjutkan pembayaran melalui transfer.</span>
                                    </button>
                                    <button type="button" :aria-pressed="form.payment_method === 'cash'" class="rounded-2xl border-0 p-4 text-left shadow-sm transition hover:bg-[#eff5e2] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]" :class="form.payment_method === 'cash' ? 'bg-[#e8f3c9]' : 'bg-[#f5f7f0]'" @click="form.payment_method = 'cash'">
                                        <span class="grid size-10 place-items-center rounded-xl bg-white shadow-sm">💵</span>
                                        <span class="mt-3 block font-semibold">Tunai di tempat</span>
                                        <span class="mt-1 block text-sm text-slate-500">Bayar langsung di kasir Sport Center.</span>
                                    </button>
                                </div>
                                <div class="rounded-xl border border-amber-100 bg-amber-50 p-4 text-sm leading-6 text-amber-900">Pendaftaran akan dicatat setelah dikirim. Simpan bukti transaksi dan tunggu konfirmasi dari pengelola.</div>
                                <p v-if="form.errors.payment_method" role="alert" class="text-sm text-red-600">{{ form.errors.payment_method }}</p>
                            </form>

                            <div class="mt-6 flex flex-col-reverse items-center justify-between gap-3 border-t border-slate-100 pt-5 sm:flex-row">
                                <button type="button" aria-label="Kembali" title="Kembali" class="size-11 rounded-xl bg-[#a4da01] p-0 text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a]" @click="goBack"><ArrowLeft class="mx-auto size-5" /></button>
                                <button v-if="step === 5 || step === 6" type="button" :disabled="step === 5 && !canContinue" aria-label="Lanjut" title="Lanjut" class="size-11 rounded-xl bg-[#a4da01] p-0 text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a] disabled:bg-slate-200 disabled:text-slate-400" @click="goNext"><ArrowRight class="mx-auto size-5" /></button>
                                <button v-else type="button" :disabled="form.processing" :aria-label="form.processing ? 'Memproses pendaftaran' : 'Konfirmasi pendaftaran'" :title="form.processing ? 'Memproses pendaftaran' : 'Konfirmasi pendaftaran'" class="size-11 rounded-xl bg-[#a4da01] p-0 text-[#001428] shadow-sm transition-colors hover:bg-[#c9f36a] disabled:bg-slate-200 disabled:text-slate-400" @click="submit">
                                    <Loader2 v-if="form.processing" class="mx-auto size-5 animate-spin" />
                                    <Check v-else class="mx-auto size-5" />
                                </button>
                            </div>
                        </section>

                        <aside class="h-fit rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] lg:sticky lg:top-24">
                            <p class="text-xs font-bold tracking-[0.16em] text-slate-500 uppercase">Ringkasan pendaftaran</p>
                            <h2 class="mt-2 text-lg font-bold">Detail sesi</h2>
                            <div v-if="selected" class="mt-5 space-y-4 text-sm">
                                <div><p class="text-slate-500">Olahraga</p><p class="mt-1 font-semibold">{{ selectedSport?.name }}</p></div>
                                <div><p class="text-slate-500">Kelas</p><p class="mt-1 font-semibold">{{ selectedClass?.name }}</p></div>
                                <div><p class="text-slate-500">Tanggal & waktu</p><p class="mt-1 font-semibold">{{ dateLabel(selected.session_date) }}</p><p class="mt-0.5 text-slate-500">{{ dayLabel(selected.day) }} · {{ selected.start_time }}–{{ selected.end_time }}</p></div>
                                <div><p class="text-slate-500">Instruktur</p><p class="mt-1 font-semibold">{{ selected.trainer || 'Trainer akan diumumkan' }}</p></div>
                                <div v-if="step >= 6"><p class="text-slate-500">Peserta</p><p class="mt-1 font-semibold">{{ form.guest_name || 'Belum diisi' }}</p><p class="mt-0.5 text-slate-500">{{ form.guest_email || 'Email belum diisi' }}</p></div>
                                <div class="border-t border-slate-200 pt-4"><p class="text-slate-500">Total pembayaran</p><p class="mt-1 text-2xl font-bold">{{ money(selected.price) }}</p><p class="mt-1 text-xs text-slate-500">Harga untuk satu peserta</p></div>
                            </div>
                            <p v-else class="mt-4 text-sm text-slate-500">Pilih olahraga, kelas, dan sesi terlebih dahulu.</p>
                        </aside>
                    </div>
                </template>
            </main>
        </div>
    </PublicLayout>
</template>
