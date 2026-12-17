<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    Check,
    Clock,
    Loader2,
    Lock,
    MapPin,
    Users,
    Package as PackageIcon,
    ShoppingCart,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import FormSelect from '@/components/FormSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type PricingRule = { id: number; label: string; price: number };
type SellPackage = {
    id: number;
    name: string;
    type: 'session' | 'membership' | 'entry';
    duration_minutes: number;
    duration_days: number | null;
    price: number | null;
    pricing_rules: PricingRule[];
};
type Sport = {
    id: number;
    name: string;
    icon: string | null;
    unit_type: string;
    has_booking: boolean;
    has_session: boolean;
    has_membership: boolean;
    has_walk_in: boolean;
    walk_in_pricing_rules: { id: number; day_of_week: string; start_time: string; end_time: string; pricing_type: 'regular' | 'promo'; price: number; min_duration_minutes: number }[];
    units: { id: number; name: string; image?: string | null; amenities?: string[]; capacity: number | null; price_adjustment: number; booking_mode?: 'exclusive' | 'shared' }[];
    packages: SellPackage[];
};
type Member = { id: number; name: string; email: string; phone: string | null };
type CashierTrainerPackage = { id: number; sport_id: number; name: string; price: number; total_sessions: number; duration_days: number };
type CashierTrainer = { id: number; name: string; sport_ids: number[] };
type CashierClassSchedule = { id: number; class_id: number; class_name: string; sport_id: number; day: string; start_time: string; end_time: string; trainer: string | null; capacity: number; registered_count: number; registered_by_date: Record<string, number>; price: number };
type Slot = {
    window_id?: number;
    start_time: string;
    end_time: string;
    price: number;
    units: { id: number; name: string; image?: string | null; amenities?: string[]; price_adjustment?: number; booking_mode?: 'exclusive' | 'shared'; is_available?: boolean }[];
};
type ExistingBooking = {
    unit_id: number;
    unit_name: string | null;
    start_time: string;
    end_time: string;
    status: string;
    customer_name: string | null;
};

const props = withDefaults(defineProps<{ sports: Sport[]; members: Member[]; trainerPackages?: CashierTrainerPackage[]; trainers?: CashierTrainer[]; classSchedules?: CashierClassSchedule[] }>(), { trainerPackages: () => [], trainers: () => [], classSchedules: () => [] });

const page = usePage();
const flash = computed(() => (page.props.flash ?? {}) as { success?: string | null; error?: string | null });
const showSuccessModal = ref(Boolean(flash.value.success));
watch(() => flash.value.success, (message) => {
    showSuccessModal.value = Boolean(message);
});
const validationErrors = computed(() => Object.entries(form.errors)
    .filter(([, message]) => Boolean(message))
    .map(([field, message]) => ({ field: field.replaceAll('_', ' '), message })));

const now = new Date();
const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

const clock = ref(new Date());
let timer: ReturnType<typeof setInterval> | undefined;

let walkInStartTimeManuallyChanged = false;
let isUpdatingWalkInStartTimeAutomatically = false;

function formatLocalTime(date: Date) {
    return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
}

onMounted(() => {
    timer = setInterval(() => {
        const currentTime = new Date();
        clock.value = currentTime;

        // Keep the default cashier start time current without triggering
        // availability/price requests. Once edited manually, leave it alone.
        const latestTime = formatLocalTime(currentTime);
        if (!walkInStartTimeManuallyChanged && walkInStartTime.value !== latestTime) {
            isUpdatingWalkInStartTimeAutomatically = true;
            walkInStartTime.value = latestTime;
            isUpdatingWalkInStartTimeAutomatically = false;
        }
    }, 30_000);
});

onBeforeUnmount(() => {
    if (timer) {
        clearInterval(timer);
    }
});

function isSlotPast(slot: Slot) {
    if (date.value !== today) {
        return false;
    }

    const [hours, minutes] = slot.end_time.split(':').map(Number);

    return (
        hours * 60 + minutes <=
        clock.value.getHours() * 60 + clock.value.getMinutes()
    );
}


const sportId = ref<number | null>(props.sports[0]?.id ?? null);
const selected = ref<SellPackage | null>(null);
const ruleId = ref<string>('');
const memberId = ref<string>('');
const membershipMemberType = ref<'existing' | 'new'>('existing');
const trainerPackageId = ref<number | null>(null);
const trainerId = ref<string>('');
const activeService = ref<'booking' | 'session' | 'membership' | 'walk_in'>(props.sports[0]?.has_booking ? 'booking' : props.sports[0]?.has_session ? 'session' : props.sports[0]?.has_walk_in ? 'walk_in' : 'membership');
const walkInDuration = ref(60);
const walkInDurationOptions = [{"value":30,"label":"30 menit"},{"value":60,"label":"1 jam"},{"value":90,"label":"1 jam 30 menit"},{"value":120,"label":"2 jam"},{"value":150,"label":"2 jam 30 menit"},{"value":180,"label":"3 jam"},{"value":210,"label":"3 jam 30 menit"},{"value":240,"label":"4 jam"},{"value":270,"label":"4 jam 30 menit"},{"value":300,"label":"5 jam"}];
function getWalkInInitialTime() {
    const initial = new Date();
    return `${String(initial.getHours()).padStart(2, '0')}:${String(initial.getMinutes()).padStart(2, '0')}`;
}
const walkInStartTime = ref(getWalkInInitialTime());
const walkInStartTimeError = computed(() => {
    if (!/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(walkInStartTime.value)) return '';
    const [hours, minutes] = walkInStartTime.value.split(':').map(Number);
    const selectedMinutes = hours * 60 + minutes;
    const currentMinutes = clock.value.getHours() * 60 + clock.value.getMinutes();

    return selectedMinutes < currentMinutes
        ? 'Jam mulai tidak boleh lebih awal dari waktu sekarang.'
        : '';
});
const walkInQuote = ref<{ start_time: string; end_time: string; total: number; subtotal: number; breakdown: { label: string; amount: number }[]; units: { id: number; name: string; image?: string | null; amenities?: string[]; capacity: number | null; price_adjustment: number; is_available: boolean; booked_times: { start_time: string; end_time: string; date: string; type: string }[] }[]; requires_unit: boolean } | null>(null);
const walkInAvailability = ref<{ start_time: string; end_time: string; units: { id: number; is_available: boolean; booked_times: { start_time: string; end_time: string; date: string; type: string }[] }[] } | null>(null);
const loadingWalkInQuote = ref(false);
const walkInQuoteError = ref('');
let walkInQuoteRequest = 0;
let walkInAvailabilityRequest = 0;
const walkInUnits = computed(() => (activeSport.value?.units ?? []).map((unit) => {
    const availability = walkInAvailability.value?.units.find((item) => item.id === unit.id);
    return { ...unit, ...availability, is_available: availability?.is_available ?? false, booked_times: availability?.booked_times ?? [] };
}));
const classDate = ref(today);
const classScheduleId = ref<number | null>(null);
const selectedClassId = ref<number | null>(null);

const date = ref(today);
const bookingDateOptions = computed(() => Array.from({ length: 7 }, (_, offset) => {
    const optionDate = new Date(`${today}T12:00:00`);
    optionDate.setDate(optionDate.getDate() + offset);
    const value = `${optionDate.getFullYear()}-${String(optionDate.getMonth() + 1).padStart(2, '0')}-${String(optionDate.getDate()).padStart(2, '0')}`;

    return {
        value,
        label: new Intl.DateTimeFormat('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(optionDate),
        weekday: new Intl.DateTimeFormat('id-ID', { weekday: 'short' }).format(optionDate),
        day: optionDate.getDate(),
        month: new Intl.DateTimeFormat('id-ID', { month: 'short' }).format(optionDate),
    };
}));
const slots = ref<Slot[]>([]);
const existingBookings = ref<ExistingBooking[]>([]);
const loadingSlots = ref(false);
const selectedSlot = ref<Slot | null>(null);
const selectedSlots = ref<Slot[]>([]);
const slotSelectionError = ref('');
const unitId = ref<number | null>(null);

const form = useForm({
    package_id: null as number | null,
    trainer_package_id: null as number | null,
    trainer_id: null as number | null,
    sport_id: null as number | null,
    quantity: 1,
    pricing_rule_id: null as number | null,
    customer_name: '',
    guest_email: '',
    guest_phone: '',
    payment_method: 'cash',
    payment_status: 'paid',
    is_free: false,
    free_reason: '',
    amount: 0,
    unit_id: null as number | null,
    date: '',
    membership_start_date: '',
    start_time: '',
    end_time: '',
    selected_slots: [] as { start_time: string; end_time: string }[],
    user_id: null as number | null,
    membership_member_type: 'existing' as 'existing' | 'new',
    new_member_name: '',
    new_member_email: '',
    new_member_phone: '',
    new_member_password: '',
    class_schedule_id: null as number | null,
    participants: [] as string[],
    guest_name: '',
    guest_phone: '',
    duration_minutes: 60,
    start_mode: 'scheduled' as 'now' | 'scheduled',
    scheduled_start_time: '',
    source: 'cashier',
    terms_accepted: true,
});

const methodOptions = [
    { value: 'cash', label: 'Tunai' },
    { value: 'bank_transfer', label: 'Transfer Bank' },
];
const statusOptions = [
    { value: 'paid', label: 'Lunas' },
    { value: 'pending', label: 'Belum bayar (pending)' },
];
const packageTypeLabel: Record<string, string> = {
    session: 'Sesi',
    membership: 'Keanggotaan',
    entry: 'Harian',
};

const activeSport = computed(
    () => props.sports.find((item) => item.id === sportId.value) ?? null,
);
const isClassSport = computed(() => Boolean(activeSport.value?.has_session));
const isWalkIn = computed(() => activeService.value === 'walk_in');
const unitTypeLabels: Record<string, { singular: string; plural: string }> = {
    court: { singular: 'lapangan', plural: 'lapangan' },
    table: { singular: 'meja', plural: 'meja' },
    room: { singular: 'ruangan', plural: 'ruangan' },
    area: { singular: 'area', plural: 'area' },
    rink: { singular: 'arena', plural: 'arena' },
    bike: { singular: 'sepeda spinning', plural: 'sepeda spinning' },
};
const unitLabel = computed(() => unitTypeLabels[activeSport.value?.unit_type ?? ''] ?? { singular: 'unit', plural: 'unit' });
const isTrainerPurchase = computed(() => activeService.value === 'membership' && !selected.value && !!trainerPackageId.value);
const visibleTrainerPackages = computed(() => props.trainerPackages.filter((item) => item.sport_id === sportId.value));
const visibleTrainers = computed(() => props.trainers.filter((item) => item.sport_ids.includes(sportId.value ?? -1)));
const activeServices = computed(() => {
    if (!activeSport.value) return [];
    return [
        ...(activeSport.value.has_booking ? [{ value: 'booking' as const, label: 'Booking' }] : []),
        ...(activeSport.value.has_session ? [{ value: 'session' as const, label: 'Sesi' }] : []),
        ...(activeSport.value.has_membership ? [{ value: 'membership' as const, label: 'Membership' }] : []),
        ...(activeSport.value.has_walk_in ? [{ value: 'walk_in' as const, label: 'Walk-in' }] : []),
    ];
});
const visiblePackages = computed(() => {
    // Paket hanya ditampilkan untuk transaksi Membership.
    // Sesi/Kelas menggunakan pilihan kelas dan jadwal, bukan kartu paket.
    if (activeService.value !== 'membership') return [];

    return activeSport.value?.packages.filter((item) => item.type === 'membership') ?? [];
});
const selectedTrainerPackage = computed(() => props.trainerPackages.find((item) => item.id === trainerPackageId.value) ?? null);
const participantNames = computed(() => [form.customer_name.trim() || 'Umum']);
const classOptions = computed(() => {
    if (!activeSport.value) return [];
    const grouped = new Map<number, {
        id: number;
        name: string;
        days: string[];
        scheduleCount: number;
        trainers: string[];
        startingPrice: number;
    }>();

    props.classSchedules
        .filter((item) => item.sport_id === activeSport.value?.id)
        .forEach((item) => {
            const current = grouped.get(item.class_id) ?? {
                id: item.class_id,
                name: item.class_name,
                days: [],
                scheduleCount: 0,
                trainers: [],
                startingPrice: item.price,
            };

            if (!current.days.includes(item.day)) current.days.push(item.day);
            current.scheduleCount += 1;
            if (item.trainer && !current.trainers.includes(item.trainer)) current.trainers.push(item.trainer);
            current.startingPrice = Math.min(current.startingPrice, item.price);
            grouped.set(item.class_id, current);
        });

    return [...grouped.values()];
});
const dayLabels: Record<string, string> = {
    monday: 'Sen', tuesday: 'Sel', wednesday: 'Rab', thursday: 'Kam',
    friday: 'Jum', saturday: 'Sab', sunday: 'Min',
};
const selectedClassDays = computed(() => new Set(
    props.classSchedules
        .filter((item) => item.sport_id === sportId.value && item.class_id === selectedClassId.value)
        .map((item) => item.day),
));
const classDateMax = computed(() => {
    const maxDate = new Date(`${today}T12:00:00`);
    maxDate.setDate(maxDate.getDate() + 6);
    return `${maxDate.getFullYear()}-${String(maxDate.getMonth() + 1).padStart(2, '0')}-${String(maxDate.getDate()).padStart(2, '0')}`;
});
const classDates = computed(() => {
    if (!selectedClassId.value) return [];

    const dates: { value: string; day: string; label: string; shortDate: string }[] = [];
    const start = new Date(`${today}T12:00:00`);

    for (let offset = 0; offset < 7; offset++) {
        const dateValue = new Date(start);
        dateValue.setDate(start.getDate() + offset);
        const day = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'][dateValue.getDay()];
        if (!selectedClassDays.value.has(day)) continue;

        const value = `${dateValue.getFullYear()}-${String(dateValue.getMonth() + 1).padStart(2, '0')}-${String(dateValue.getDate()).padStart(2, '0')}`;
        dates.push({
            value,
            day,
            label: new Intl.DateTimeFormat('id-ID', { weekday: 'short' }).format(dateValue),
            shortDate: new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' }).format(dateValue),
        });
    }

    return dates;
});
const visibleClassSchedules = computed(() => {
    if (!activeSport.value || !selectedClassId.value || !classDate.value) return [];
    const dateDay = new Intl.DateTimeFormat('en-US', { weekday: 'long' })
        .format(new Date(`${classDate.value}T12:00:00`)).toLowerCase();

    return props.classSchedules.filter((item) =>
        item.sport_id === activeSport.value?.id
        && item.class_id === selectedClassId.value
        && item.day === dateDay
    );
});
function isClassSchedulePast(item: CashierClassSchedule) {
    if (classDate.value !== today) return false;

    const [hours, minutes] = item.end_time.split(':').map(Number);
    return hours * 60 + minutes <= clock.value.getHours() * 60 + clock.value.getMinutes();
}

const selectedClassSchedule = computed(() => props.classSchedules.find((item) => item.id === classScheduleId.value) ?? null);
const classRemaining = computed(() => selectedClassSchedule.value
    ? Math.max(0, selectedClassSchedule.value.capacity - (selectedClassSchedule.value.registered_by_date?.[classDate.value] ?? 0))
    : 0);
const activeRule = computed(
    () =>
        selected.value?.pricing_rules.find(
            (rule) => String(rule.id) === ruleId.value,
        ) ?? null,
);
const isBooking = computed(() => activeService.value === 'booking');
const isSession = computed(() => selected.value?.type === 'session');
const isMembership = computed(() => selected.value?.type === 'membership');
const memberOptions = computed(() =>
    props.members.map((member) => ({
        value: String(member.id),
        label: member.name,
    })),
);
const membershipPeriod = computed(() => {
    if (!isMembership.value || !selected.value) {
        return null;
    }

    if (!form.membership_start_date) {
        return { start: 'Otomatis mengikuti antrean member', end: 'Dihitung otomatis' };
    }

    const days = selected.value.duration_days ?? 30;
    const start = new Date(`${form.membership_start_date}T12:00:00`);
    const end = new Date(start);
    end.setDate(end.getDate() + days - 1);

    return { start: formatDate(start), end: formatDate(end) };
});
const unitPrice = computed(() => {
    if (isBooking.value) return selectedSlots.value.reduce((sum, slot) => sum + slot.price, 0) + (selectedSlots.value[0]?.units.find((unit) => unit.id === unitId.value)?.price_adjustment ?? 0);
    if (activeService.value === 'session' && isClassSport.value) return selectedClassSchedule.value?.price ?? 0;
    if (isSession.value) return (selectedSlot.value?.price ?? 0) + (selectedSlot.value?.units.find((unit) => unit.id === unitId.value)?.price_adjustment ?? 0);
    if (isMembership.value) return (selected.value?.price ?? 0) + (selectedTrainerPackage.value?.price ?? 0);
    return activeRule.value?.price ?? 0;
});
const total = computed(() => activeService.value === 'session' && isClassSport.value
    ? unitPrice.value * participantNames.value.length
    : unitPrice.value,
);
const checkoutTotal = computed(() => {
    if (form.is_free) return 0;
    if (isWalkIn.value) {
        const unitAdjustment = walkInQuote.value?.units.find((unit) => unit.id === unitId.value)?.price_adjustment ?? 0;
        return (walkInQuote.value?.total ?? 0) + unitAdjustment;
    }
    if (isTrainerPurchase.value) return selectedTrainerPackage.value?.price ?? 0;
    return total.value;
});
const isEntryPackage = computed(() => selected.value?.type === 'entry');
const isClassRegistration = computed(() => activeService.value === 'session' && isClassSport.value && !isEntryPackage.value);
const canSubmit = computed(() => {
    if (isWalkIn.value) return !!walkInQuote.value && !!unitId.value && walkInAvailability.value?.units.some((unit) => unit.id === unitId.value && unit.is_available) === true && walkInQuote.value.units.some((unit) => unit.id === unitId.value && unit.is_available) && !loadingWalkInQuote.value;
    if (isBooking.value) return !!date.value && selectedSlots.value.length > 0 && selectedSlots.value.every((slot) => !isSlotPast(slot)) && !!unitId.value;
    if (isClassRegistration.value) return !!classScheduleId.value && !!classDate.value && classRemaining.value >= 1 && !!selectedClassSchedule.value && !isClassSchedulePast(selectedClassSchedule.value);
    if (isTrainerPurchase.value) return !!trainerPackageId.value && !!trainerId.value && !!memberId.value;
    if (!selected.value) return false;

    if (isSession.value) {
        return !!selectedSlot.value && !!unitId.value;
    }

    if (isMembership.value) {
        const memberReady = membershipMemberType.value === 'existing'
            ? !!memberId.value
            : !!form.new_member_name.trim()
                && !!form.new_member_email.trim()
                && !!form.new_member_phone.trim()
                && form.new_member_password.length >= 8;
        return memberReady && (!trainerPackageId.value || !!trainerId.value);
    }

    return !!activeRule.value;
});

watch(sportId, () => {
    const sport = activeSport.value;
    activeService.value = sport?.has_booking ? 'booking' : sport?.has_session ? 'session' : sport?.has_walk_in ? 'walk_in' : 'membership';
    selected.value = null;
    date.value = today
    slots.value = [];
    existingBookings.value = [];
    selectedSlot.value = null;
    selectedSlots.value = [];
    slotSelectionError.value = '';
    unitId.value = null;
    classScheduleId.value = null;
    selectedClassId.value = null;
    classDate.value = today
    ruleId.value = '';
    memberId.value = '';
    membershipMemberType.value = 'existing';
    trainerPackageId.value = null;
    trainerId.value = '';
    form.trainer_package_id = null;
    form.trainer_id = null;
    form.membership_member_type = 'existing';
    form.new_member_name = '';
    form.new_member_email = '';
    form.new_member_phone = '';
    form.new_member_password = '';
    form.membership_start_date = '';
});

watch(unitPrice, () => {
    form.amount = total.value;
});

watch(activeService, () => {
    form.is_free = false;
    form.free_reason = '';
    selected.value = null;
    date.value = today
    slots.value = [];
    selectedSlot.value = null;
    selectedSlots.value = [];
    unitId.value = null;
    ruleId.value = '';
    memberId.value = '';
    membershipMemberType.value = 'existing';
    form.membership_member_type = 'existing';
    form.new_member_name = '';
    form.new_member_email = '';
    form.new_member_phone = '';
    form.new_member_password = '';
    form.membership_start_date = '';
    classScheduleId.value = null;
    selectedClassId.value = null;
    classDate.value = today;
    walkInQuote.value = null;
});

function chooseClass(id: number) {
    selectedClassId.value = id;
    classScheduleId.value = null;
    const firstDate = classDates.value[0];
    classDate.value = firstDate?.value ?? '';
}

function chooseClassDate(value: string) {
    classDate.value = value;
    classScheduleId.value = null;
}

watch(selected, () => {
    if (selected.value?.type !== 'entry') {
        form.is_free = false;
        form.free_reason = '';
    }
    date.value = today
    slots.value = [];
    existingBookings.value = [];
    selectedSlot.value = null;
    selectedSlots.value = [];
    unitId.value = null;
    memberId.value = '';
});

watch(membershipMemberType, (value) => {
    form.membership_member_type = value;
    memberId.value = '';
    if (value === 'new') form.customer_name = form.new_member_name;
});

watch(() => form.new_member_name, (value) => {
    if (membershipMemberType.value === 'new') form.customer_name = value;
});

watch(memberId, (value) => {
    const member = props.members.find((item) => String(item.id) === value);

    if (isMembership.value && membershipMemberType.value === 'existing') {
        form.customer_name = member?.name ?? '';
        form.guest_email = member?.email ?? '';
        form.guest_phone = member?.phone ?? '';
    } else if (member) {
        form.customer_name = member.name;
    }
});

watch([sportId, walkInStartTime, walkInDuration, activeService], async () => {
    if (isUpdatingWalkInStartTimeAutomatically) return;
    if (typeof window === 'undefined') return;
    const requestId = ++walkInAvailabilityRequest;
    walkInQuote.value = null;
    walkInQuoteError.value = '';
    unitId.value = null;
    loadingWalkInQuote.value = false;
    if (!isWalkIn.value || !activeSport.value || !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(walkInStartTime.value)) return;

    if (walkInStartTimeError.value) {
        walkInAvailability.value = null;
        return;
    }

    try {
        const response = await fetch(`/walk-in/availability?sport_id=${sportId.value}&duration_minutes=${walkInDuration.value}&start_mode=scheduled&scheduled_start_time=${encodeURIComponent(walkInStartTime.value)}&check_only=1`, {
            headers: { Accept: 'application/json' },
        });
        const data = await response.json();
        if (requestId !== walkInAvailabilityRequest) return;
        if (!response.ok) throw new Error(data.message || `Gagal memuat ketersediaan (${response.status})`);
        walkInAvailability.value = data;
    } catch (error: unknown) {
        if (requestId !== walkInAvailabilityRequest) return;
        console.error('[KASIR] Gagal memuat ketersediaan unit Walk-in:', error);
        walkInQuoteError.value = error instanceof Error ? error.message : 'Gagal memuat ketersediaan unit.';
    }
}, { immediate: true });

watch(unitId, async (selectedUnitId) => {
    if (typeof window === 'undefined') return;
    const requestId = ++walkInQuoteRequest;
    walkInQuote.value = null;
    walkInQuoteError.value = '';
    if (!isWalkIn.value || !activeSport.value || !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(walkInStartTime.value) || !selectedUnitId) {
        loadingWalkInQuote.value = false;
        return;
    }

    loadingWalkInQuote.value = true;
    try {
        const response = await fetch(`/walk-in/availability?sport_id=${sportId.value}&unit_id=${selectedUnitId}&duration_minutes=${walkInDuration.value}&start_mode=scheduled&scheduled_start_time=${encodeURIComponent(walkInStartTime.value)}`, {
            headers: { Accept: 'application/json' },
        });
        const data = await response.json();
        if (requestId !== walkInQuoteRequest) return;
        if (!response.ok) {
            const validationMessage = data.errors
                ? Object.values(data.errors).flat().find((message) => typeof message === 'string')
                : null;
            throw new Error(validationMessage || data.message || `Gagal menghitung Walk-in (${response.status})`);
        }
        walkInQuote.value = data;
    } catch (error: unknown) {
        if (requestId !== walkInQuoteRequest) return;
        console.error('[KASIR] Gagal memuat tarif Walk-in:', error);
        walkInQuoteError.value = error instanceof Error ? error.message : 'Gagal menghitung tarif Walk-in.';
    } finally {
        if (requestId === walkInQuoteRequest) loadingWalkInQuote.value = false;
    }
});
watch([date, sportId, activeService], () => {
    // This watcher also runs during Inertia SSR. Relative fetch URLs only work
    // in the browser, so defer availability requests until client hydration.
    if (typeof window === 'undefined') {
        return;
    }

    selectedSlot.value = null;
    selectedSlots.value = [];
    unitId.value = null;
    slots.value = [];
    existingBookings.value = [];

    if ((!isBooking.value && (!isSession.value || !selected.value)) || !date.value) {
        return;
    }

    loadingSlots.value = true;
    const availabilityQuery = isBooking.value
        ? `sport_id=${sportId.value}&duration_hours=1`
        : `package_id=${selected.value?.id}`;
    fetch(
        `/book/availability?${availabilityQuery}&date=${date.value}`,
        { headers: { Accept: 'application/json' } },
    )
        .then((response) => {
            if (!response.ok) {
                throw new Error(`Gagal memuat ketersediaan (${response.status})`);
            }

            return response.json();
        })
        .then((data) => {
            slots.value = data.slots ?? [];
            existingBookings.value = data.bookings ?? [];
        })
        .catch((error: unknown) => {
            console.error('[KASIR] Gagal memuat ketersediaan:', error);
            slots.value = [];
            existingBookings.value = [];
        })
        .finally(() => {
            loadingSlots.value = false;
        });
}, { immediate: true });

function choosePackage(item: SellPackage) {
    selected.value = item;
    ruleId.value = item.type === 'membership' ? '' : String(item.pricing_rules[0]?.id ?? '');
}

function isSlotSelected(slot: Slot) {
    return selectedSlots.value.some((item) => item.start_time === slot.start_time);
}

function isSharedUnit(id: number) {
    return activeSport.value?.units.some((unit) => unit.id === id && unit.booking_mode === 'shared') ?? false;
}

function isSlotAvailable(slot: Slot) {
    return slot.units.some((unit) => unit.is_available !== false || isSharedUnit(unit.id));
}

function chooseSlot(slot: Slot) {
    if (isSlotPast(slot) || !isSlotAvailable(slot)) return;
    slotSelectionError.value = '';
    const selected = new Set(selectedSlots.value.map((item) => item.start_time));
    const clickedIndex = slots.value.findIndex((item) => item.start_time === slot.start_time);

    if (selected.has(slot.start_time)) {
        const indexes = [...selected]
            .map((time) => slots.value.findIndex((item) => item.start_time === time))
            .filter((index) => index >= 0)
            .sort((a, b) => a - b);
        const first = indexes[0];
        const last = indexes[indexes.length - 1];

        if (clickedIndex === first || clickedIndex === last) {
            selected.delete(slot.start_time);
        } else {
            indexes.filter((index) => index >= clickedIndex)
                .forEach((index) => selected.delete(slots.value[index].start_time));
        }
    } else {
        const indexes = [...selected]
            .map((time) => slots.value.findIndex((item) => item.start_time === time))
            .filter((index) => index >= 0);
        const first = indexes.length ? Math.min(...indexes, clickedIndex) : clickedIndex;
        const last = indexes.length ? Math.max(...indexes, clickedIndex) : clickedIndex;

        for (let index = first; index <= last; index++) {
            selected.add(slots.value[index].start_time);
        }
    }

    const chosen = [...selected]
        .map((time) => slots.value.find((item) => item.start_time === time))
        .filter((item): item is Slot => !!item)
        .sort((a, b) => a.start_time.localeCompare(b.start_time));

    const commonUnitIds = chosen.length
        ? chosen[0].units
             .filter((unit) => unit.is_available !== false || isSharedUnit(unit.id))
            .filter((unit) => chosen.every((item) =>
                item.units.some((option) => option.id === unit.id && (option.is_available !== false || isSharedUnit(unit.id)))
            ))
            .map((unit) => unit.id)
        : [];

    selectedSlots.value = chosen.filter((item) =>
        item.units.some((unit) => commonUnitIds.includes(unit.id) && (unit.is_available !== false || isSharedUnit(unit.id)))
    );
    selectedSlot.value = selectedSlots.value[0] ?? null;
    unitId.value = null;
}

const bookingUnits = computed(() => selectedSlots.value[0]?.units ?? []);

function isUnitAvailable(id: number) {
    if (isBooking.value) {
        return selectedSlots.value.length > 0 && selectedSlots.value.every((slot) =>
            slot.units.some((unit) => unit.id === id && (unit.is_available !== false || isSharedUnit(id)))
        );
    }

    return selectedSlot.value?.units.some((unit) => unit.id === id && (unit.is_available !== false || isSharedUnit(id))) ?? false;
}
const bookingStartTime = computed(() => selectedSlots.value[0]?.start_time ?? '');
const bookingEndTime = computed(() => selectedSlots.value[selectedSlots.value.length - 1]?.end_time ?? '');


function chooseUnit(id: number) {
    unitId.value = id;
}

const showPaymentConfirm = ref(false);

function submit() {
    if (!canSubmit.value || form.processing) return;
    showPaymentConfirm.value = true;
}

function confirmPayment() {
    showPaymentConfirm.value = false;
    processSubmit();
}

function processSubmit() {
    if (isWalkIn.value) {
        form.package_id = null;
        form.sport_id = sportId.value;
        form.class_schedule_id = null;
        form.unit_id = walkInQuote.value?.requires_unit ? unitId.value : null;
        form.duration_minutes = walkInDuration.value;
        form.start_mode = 'scheduled';
        form.scheduled_start_time = walkInStartTime.value;
        form.guest_name = form.customer_name.trim();
        form.guest_email = form.guest_email.trim();
        form.guest_phone = form.guest_phone.trim();
        form.payment_status = form.payment_status === 'paid' ? 'paid' : 'pending';
        form.terms_accepted = true;
        form.post('/walk-in', { onError: (errors) => console.error('[KASIR] Walk-in gagal disimpan:', errors) });
        return;
    }
    if (isBooking.value) {
        form.package_id = null;
        form.sport_id = sportId.value;
        form.end_time = bookingEndTime.value;
        form.selected_slots = selectedSlots.value.map(({ start_time, end_time }) => ({ start_time, end_time }));
        form.class_schedule_id = null;
        form.participants = [];
        form.quantity = 1;
        form.pricing_rule_id = null;
        form.unit_id = unitId.value;
        form.date = date.value;
        form.start_time = bookingStartTime.value;
        form.user_id = null;
        form.amount = checkoutTotal.value;
        console.group('[KASIR] Submit booking');
        console.log('Payload:', form.data());
        console.groupEnd();
        form.post('/admin/transactions', {
            onError: (errors) => {
                console.error('[KASIR] Submit booking gagal:', errors);
                console.error('[KASIR] Payload gagal:', form.data());
            },
            onSuccess: () => console.info('[KASIR] Booking berhasil disimpan.'),
        });
        return;
    }
    if (isClassRegistration.value) {
        form.package_id = null;
        form.sport_id = null;
        form.class_schedule_id = classScheduleId.value;
        form.participants = [form.customer_name.trim() || 'Umum'];
        form.date = classDate.value;
        form.quantity = 1;
        form.amount = checkoutTotal.value;
        form.pricing_rule_id = null;
        form.unit_id = null;
        form.start_time = '';
        form.user_id = null;
        form.post('/admin/transactions');
        return;
    }
    if (isTrainerPurchase.value) {
        form.package_id = null;
        form.sport_id = sportId.value;
        form.trainer_package_id = trainerPackageId.value;
        form.trainer_id = trainerId.value ? Number(trainerId.value) : null;
        form.user_id = memberId.value ? Number(memberId.value) : null;
        form.customer_name = props.members.find((member) => String(member.id) === memberId.value)?.name ?? '';
        form.amount = selectedTrainerPackage.value?.price ?? 0;
        form.class_schedule_id = null;
        form.post('/admin/transactions', { onError: (errors) => console.error('[KASIR] Pembelian paket trainer gagal:', errors) });
        return;
    }
    if (!selected.value) return;
    form.trainer_package_id = null;
    form.trainer_id = null;
    form.sport_id = null;
    form.class_schedule_id = null;
    form.participants = [];
    form.package_id = selected.value.id;
    form.pricing_rule_id = !isSession.value && !isMembership.value && ruleId.value
        ? Number(ruleId.value)
        : null;
    form.quantity = 1;
    form.unit_id = isSession.value ? unitId.value : null;
    form.date = isSession.value ? date.value : '';
    form.start_time = isSession.value
        ? (selectedSlot.value?.start_time ?? '')
        : '';
    form.membership_member_type = membershipMemberType.value;
    form.trainer_package_id = isMembership.value && trainerPackageId.value ? trainerPackageId.value : null;
    form.trainer_id = isMembership.value && trainerPackageId.value && trainerId.value ? Number(trainerId.value) : null;
    form.user_id = isMembership.value && membershipMemberType.value === 'existing' && memberId.value
        ? Number(memberId.value)
        : null;
    if (isMembership.value && membershipMemberType.value === 'new') {
        form.customer_name = form.new_member_name.trim();
    }
    form.membership_start_date = isMembership.value ? form.membership_start_date : '';
    form.amount = checkoutTotal.value;
    form.post('/admin/transactions');
}

function packageMinPrice(item: SellPackage) {
    if (item.type === 'membership') return item.price === null ? '—' : formatIDR(item.price);
    if (!item.pricing_rules.length) return '—';
    return formatIDR(Math.min(...item.pricing_rules.map((rule) => rule.price)));
}

function formatIDR(value: number) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

function formatDate(value: Date) {
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(value);
}
</script>

<template>
    <Head title="Kasir" />
    <div class="space-y-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Transaksi OTS"
            title="Kasir"
            description="Catat penjualan langsung (on the spot) di counter."
        />

        <div v-if="flash.error || validationErrors.length" class="space-y-2" aria-live="polite">
            <div v-if="flash.error" class="rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive">
                {{ flash.error }}
            </div>
            <div v-if="validationErrors.length" class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm">
                <p class="mb-2 font-semibold text-amber-700 dark:text-amber-300">Periksa kembali data kasir:</p>
                <ul class="list-inside list-disc space-y-1 text-foreground">
                    <li v-for="item in validationErrors" :key="item.field">
                        <span class="font-medium capitalize">{{ item.field }}:</span> {{ item.message }}
                    </li>
                </ul>
            </div>
        </div>

        <div
            v-if="showPaymentConfirm"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="payment-confirm-title"
            @click.self="showPaymentConfirm = false"
        >
            <div class="w-full max-w-md rounded-2xl bg-background p-6 shadow-xl">
                <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary">
                    <ShoppingCart class="size-6" />
                </div>
                <h2 id="payment-confirm-title" class="mt-4 text-center text-lg font-semibold">Konfirmasi pembayaran</h2>
                <p class="mt-2 text-center text-sm text-muted-foreground">Pastikan detail transaksi sudah benar sebelum melanjutkan.</p>
                <div class="mt-5 space-y-2 rounded-xl bg-muted/50 p-4 text-sm">
                    <div class="flex justify-between gap-3">
                        <span class="text-muted-foreground">Layanan</span>
                        <span class="text-right font-medium">{{ activeService === 'walk_in' ? 'Walk-in' : activeService === 'booking' ? 'Booking' : activeService === 'session' ? 'Kelas / Sesi' : 'Membership' }}</span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-muted-foreground">Olahraga</span>
                        <span class="text-right font-medium">{{ activeSport?.name ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between gap-3 border-t pt-2">
                        <span class="font-medium">Total pembayaran</span>
                        <span class="font-semibold text-primary">{{ formatIDR(checkoutTotal) }}</span>
                    </div>
                </div>
                <div class="mt-6 flex gap-2">
                    <Button type="button" variant="outline" class="flex-1" @click="showPaymentConfirm = false">Kembali</Button>
                    <Button type="button" class="flex-1" :disabled="form.processing" @click="confirmPayment">
                        {{ form.processing ? 'Memproses...' : 'Ya, bayar' }}
                    </Button>
                </div>
            </div>
        </div>

        <div
            v-if="showSuccessModal && flash.success"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="transaction-success-title"
            @click.self="showSuccessModal = false"
        >
            <div class="w-full max-w-sm rounded-2xl bg-background p-6 text-center shadow-xl">
                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-600">
                    <Check class="size-7" />
                </div>
                <h2 id="transaction-success-title" class="mt-4 text-lg font-semibold">Transaksi berhasil</h2>
                <p class="mt-2 text-sm text-muted-foreground">{{ flash.success }}</p>
                <Button class="mt-6 w-full" @click="showSuccessModal = false">
                    Tutup
                </Button>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <!-- Catalog + schedule -->
            <div class="space-y-4 lg:col-span-2">
                <section class="space-y-4 rounded-2xl border bg-card p-4 shadow-sm">
                    <div class="space-y-2">
                        <div class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Pilih olahraga</div>
                        <div class="inline-flex max-w-full flex-wrap items-center gap-1 rounded-xl border bg-muted/50 p-1">
                            <button v-for="item in props.sports" :key="item.id" type="button"
                                class="inline-flex min-w-24 items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition-all"
                                :class="sportId === item.id ? 'bg-background text-foreground shadow-sm ring-1 ring-border' : 'text-muted-foreground hover:bg-background/60 hover:text-foreground'"
                                @click="sportId = item.id">
                                <span v-if="item.icon" class="shrink-0 text-base leading-none">{{ item.icon }}</span>
                                <span>{{ item.name }}</span>
                                <span class="ml-1 inline-flex items-center gap-1.5" :aria-label="item.units.some((unit) => unit.booking_mode === 'shared') ? 'Shared' : 'Exclusive'">
                                    <span v-if="item.units.some((unit) => unit.booking_mode === 'shared')" title="Shared: dapat digunakan bersamaan" class="inline-flex size-6 items-center justify-center rounded-md bg-sky-500/10 text-sky-600">
                                        <Users class="size-3.5" />
                                    </span>
                                    <span v-if="item.units.some((unit) => (unit.booking_mode ?? 'exclusive') === 'exclusive')" title="Exclusive: satu pemesanan dalam satu waktu" class="inline-flex size-6 items-center justify-center rounded-md bg-amber-500/10 text-amber-600">
                                        <Lock class="size-3.5" />
                                    </span>
                                </span>
                            </button>
                        </div>
                    </div>
                    <div v-if="activeServices.length" class="space-y-2 border-t pt-4">
                        <div class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Jenis transaksi</div>
                        <div class="grid gap-2 sm:grid-cols-4">
                            <button v-for="service in activeServices" :key="service.value" type="button"
                                class="group flex min-h-16 items-center gap-3 rounded-xl border p-3 text-left transition-all"
                                :class="activeService === service.value ? 'border-primary bg-primary/[0.07] shadow-sm ring-1 ring-primary/30' : 'border-border bg-background hover:border-primary/50 hover:bg-muted/40'"
                                @click="activeService = service.value">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-lg transition-colors"
                                    :class="activeService === service.value ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground group-hover:text-primary'">
                                    <Clock v-if="service.value === 'booking'" class="size-5" />
                                    <PackageIcon v-else-if="service.value === 'session'" class="size-5" />
                                    <Check v-else class="size-5" />
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold">{{ service.label }}</span>
                                    <span class="block text-[11px] text-muted-foreground">{{ service.value === 'booking' ? 'Pilih ' + unitLabel.plural : service.value === 'session' ? 'Tiket atau kelas' : service.value === 'walk_in' ? 'Penggunaan langsung' : 'Paket member' }}</span>
                                </span>
                                <Check v-if="activeService === service.value" class="ml-auto size-4 shrink-0 text-primary" />
                            </button>
                        </div>
                    </div>
                </section>

                <div
                    v-if="!isWalkIn && visiblePackages.length"
                    class="grid gap-3 sm:grid-cols-2"
                >
                    <button
                        v-for="item in visiblePackages"
                        :key="item.id"
                        type="button"
                        class="flex items-start gap-3 rounded-xl border bg-card p-4 text-left transition-all hover:border-primary hover:shadow-sm"
                        :class="
                            selected?.id === item.id
                                ? 'border-primary ring-2 ring-primary/30'
                                : ''
                        "
                        @click="choosePackage(item)"
                    >
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <PackageIcon class="size-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="truncate font-medium">
                                    {{ item.name }}
                                </span>
                                <span
                                    v-if="selected?.id === item.id"
                                    class="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"
                                >
                                    <Check class="size-3" />
                                </span>
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ packageTypeLabel[item.type] }} ·
                                <template v-if="item.type === 'membership'">
                                    {{ item.duration_days ?? 30 }} hari
                                </template>
                                <template v-else>
                                    {{ item.duration_minutes }} menit
                                </template>
                            </div>
                            <div class="mt-1.5 text-sm font-semibold">
                                {{ packageMinPrice(item) }}
                            </div>
                        </div>
                    </button>
                </div>
                <p v-else-if="activeService === 'membership'" class="text-sm text-muted-foreground">
                    Belum ada paket untuk layanan ini.
                </p>
                <section v-if="activeService === 'membership'" class="space-y-3 rounded-2xl border bg-card p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div><h3 class="font-semibold">Paket Trainer</h3><p class="text-xs text-muted-foreground">Bisa ditambahkan ke membership atau dibeli secara terpisah.</p></div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <button v-for="item in visibleTrainerPackages" :key="item.id" type="button" class="rounded-xl border p-3 text-left transition-all hover:border-primary" :class="trainerPackageId === item.id ? 'border-primary bg-primary/5 ring-1 ring-primary/30' : ''" @click="trainerPackageId = trainerPackageId === item.id ? null : item.id; trainerId = ''">
                            <div class="font-semibold">{{ item.name }}</div><div class="mt-1 text-xs text-muted-foreground">{{ item.total_sessions }} sesi · {{ item.duration_days }} hari</div><div class="mt-2 text-sm font-semibold">{{ formatIDR(item.price) }}</div>
                        </button>
                        <p v-if="!visibleTrainerPackages.length" class="text-sm text-muted-foreground">Belum ada paket trainer aktif untuk olahraga ini.</p>
                    </div>
                </section>

                <section v-if="isWalkIn" class="space-y-4 rounded-2xl border bg-card p-4 shadow-sm">
                    <div class="flex items-center gap-2">
                        <Clock class="size-4 text-primary" />
                        <h2 class="font-semibold">Penggunaan fasilitas Walk-in</h2>
                    </div>
                    <div class="space-y-2 rounded-xl border bg-muted/20 p-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="text-sm font-semibold">Daftar harga hari ini</div>
                            <span class="text-xs text-muted-foreground">{{ new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date()) }}</span>
                        </div>
                        <div v-if="!activeSport?.walk_in_pricing_rules?.length" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">
                            Tidak ada jadwal harga Walk-in hari ini.
                        </div>
                        <div v-else class="overflow-hidden rounded-lg border bg-background">
                            <div v-for="rule in activeSport.walk_in_pricing_rules" :key="rule.id" class="flex flex-wrap items-center justify-between gap-3 border-b px-3 py-2.5 last:border-b-0">
                                <div class="min-w-0">
                                    <div class="text-sm font-medium tabular-nums">{{ rule.start_time }}–{{ rule.end_time }}</div>
                                    <div class="text-xs text-muted-foreground">{{ rule.pricing_type === 'promo' ? 'Harga promo' : 'Harga reguler' }} · Min. {{ rule.min_duration_minutes }} menit</div>
                                </div>
                                <div class="text-sm font-semibold tabular-nums">{{ formatIDR(rule.price) }}<span class="font-normal text-muted-foreground"> / jam</span></div>
                            </div>
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="cashier-walkin-start">Jam mulai</Label>
                            <Input id="cashier-walkin-start" v-model="walkInStartTime" type="time" step="60" required @input="walkInStartTimeManuallyChanged = true" />
                            <p class="text-xs text-muted-foreground">Format 24 jam, contoh 14:30.</p>
                            <p v-if="walkInStartTimeError" class="text-xs text-destructive">{{ walkInStartTimeError }}</p>
                            <p v-if="form.errors.scheduled_start_time" class="text-xs text-destructive">{{ form.errors.scheduled_start_time }}</p>
                        </div>
                        <div class="grid gap-2">
                            <Label for="cashier-walkin-duration">Durasi penggunaan</Label>
                            <select id="cashier-walkin-duration" v-model.number="walkInDuration" required class="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2">
                                <option v-for="option in walkInDurationOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                            <p v-if="form.errors.duration_minutes" class="text-xs text-destructive">{{ form.errors.duration_minutes }}</p>
                        </div>
                    </div>
                    <div v-if="loadingWalkInQuote" class="flex items-center gap-2 text-sm text-muted-foreground">
                        <Loader2 class="size-4 animate-spin" /> Menghitung tarif untuk unit yang dipilih...
                    </div>
                    <template v-if="activeSport.units.length">
                        <div v-if="walkInQuote" class="grid gap-2 sm:grid-cols-2">
                            <div class="rounded-xl bg-muted/40 p-3">
                                <div class="text-xs text-muted-foreground">Jam mulai</div>
                                <div class="font-semibold">{{ walkInQuote.start_time }}</div>
                            </div>
                            <div class="rounded-xl bg-muted/40 p-3">
                                <div class="text-xs text-muted-foreground">Jam selesai</div>
                                <div class="font-semibold">{{ walkInQuote.end_time }}</div>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <Label>Pilih {{ unitLabel.singular }}</Label>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <div v-for="unit in walkInUnits" :key="unit.id" class="rounded-lg border p-3 text-sm transition-all"
                                    :class="[
                                        unitId === unit.id ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'border-border',
                                        unit.is_available ? 'cursor-pointer hover:border-primary hover:bg-primary/5' : 'cursor-not-allowed opacity-60',
                                    ]"
                                    @click="unit.is_available && (unitId = unit.id)">
                                    <button type="button" :disabled="!unit.is_available"
                                        class="w-full text-left disabled:cursor-not-allowed disabled:opacity-50"
                                        @click="unitId = unit.id">
                                        <img v-if="unit.image" :src="unit.image" :alt="unit.name" class="mb-2 h-28 w-full rounded-md object-cover" />
                                        <div v-else class="mb-2 flex h-28 items-center justify-center rounded-md bg-muted text-xs text-muted-foreground">Foto belum tersedia</div>
                                        <span class="block font-medium">{{ unit.name }}</span>
                                        <span class="mt-1 block text-xs font-semibold text-muted-foreground">Maks. kapasitas: {{ unit.capacity ?? 'Tidak dibatasi' }}{{ unit.capacity ? ' orang' : '' }}</span>
                                        <span v-if="unit.amenities?.length" class="mt-1 block text-xs text-muted-foreground">{{ unit.amenities.join(' · ') }}</span>
                                        <span v-else class="mt-1 block text-xs text-muted-foreground">Tanpa fasilitas tambahan</span>
                                        <span class="text-xs" :class="unit.is_available ? 'text-emerald-600' : 'text-destructive'">
                                            {{ !walkInAvailability ? 'Memuat ketersediaan...' : unit.is_available ? 'Tersedia pada jam yang dipilih' : 'Bentrok dengan jadwal penggunaan' }}
                                        </span>
                                        <span v-if="unit.price_adjustment" class="mt-1 block text-xs text-muted-foreground">Penyesuaian {{ formatIDR(unit.price_adjustment) }}</span>
                                    </button>
                                    <div class="mt-2 border-t pt-2">
                                        <p class="text-xs font-medium text-muted-foreground">Jadwal yang sudah dipesan</p>
                                        <div v-if="unit.booked_times.length" class="mt-1 space-y-1">
                                            <div v-for="(booking, index) in unit.booked_times" :key="booking.date + '-' + booking.start_time + '-' + index"
                                                class="flex flex-wrap justify-between gap-x-3 text-xs">
                                                <span>{{ booking.date === today ? 'Hari ini' : booking.date }} · {{ booking.type }}</span>
                                                <span class="font-medium tabular-nums">{{ booking.start_time }}–{{ booking.end_time }}</span>
                                            </div>
                                        </div>
                                        <p v-else class="mt-1 text-xs text-muted-foreground">{{ walkInAvailability ? 'Belum ada pesanan.' : 'Memuat jadwal antrean...' }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-if="walkInQuote" class="space-y-1 rounded-xl bg-muted/40 p-3 text-sm">
                            <div v-for="(line, index) in walkInQuote.breakdown" :key="index" class="flex justify-between gap-3">
                                <span class="text-muted-foreground">{{ line.label }}</span>
                                <span>{{ formatIDR(line.amount) }}</span>
                            </div>
                            <div v-if="walkInQuote.units.find((unit) => unit.id === unitId)?.price_adjustment" class="flex justify-between gap-3">
                                <span class="text-muted-foreground">Penyesuaian {{ unitLabel.singular }}</span>
                                <span>{{ formatIDR(walkInQuote.units.find((unit) => unit.id === unitId)?.price_adjustment ?? 0) }}</span>
                            </div>
                            <div class="flex justify-between border-t pt-2 font-semibold">
                                <span>Total</span>
                                <span class="text-primary">{{ formatIDR(walkInQuote.total + (walkInQuote.units.find((unit) => unit.id === unitId)?.price_adjustment ?? 0)) }}</span>
                            </div>
                        </div>
                    </template>
                    <p v-if="walkInQuoteError" class="text-sm text-destructive">{{ walkInQuoteError }}</p>
                    <p v-else-if="!unitId" class="text-sm text-muted-foreground">Pilih {{ unitLabel.singular }} untuk menghitung tarif dan mengecek ketersediaan.</p>
                    <p v-else-if="!walkInQuote && !loadingWalkInQuote" class="text-sm text-muted-foreground">Tarif akan dihitung setelah unit dipilih.</p>
                </section>

                <div v-if="isClassRegistration" class="space-y-4 rounded-2xl border bg-card p-4">
                    <div class="space-y-2">
                        <Label>Pilih kelas</Label>
                        <p v-if="!classOptions.length" class="text-sm text-muted-foreground">Belum ada kelas terjadwal untuk olahraga ini.</p>
                        <div v-else class="grid gap-3 sm:grid-cols-2">
                            <button v-for="item in classOptions" :key="item.id" type="button"
                                class="group rounded-xl border p-4 text-left transition-all hover:border-primary hover:shadow-sm"
                                :class="selectedClassId === item.id ? 'border-primary bg-primary/5 ring-1 ring-primary shadow-sm' : 'bg-background'"
                                @click="chooseClass(item.id)">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="font-semibold leading-tight">{{ item.name }}</div>
                                        <div class="mt-1 text-xs text-muted-foreground">
                                            {{ item.scheduleCount }} jadwal tersedia dalam seminggu
                                        </div>
                                    </div>
                                    <span v-if="selectedClassId === item.id" class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground">
                                        <Check class="size-4" />
                                    </span>
                                    <span v-else class="size-6 shrink-0 rounded-full border border-border group-hover:border-primary"></span>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-1.5">
                                    <span v-for="day in item.days" :key="day" class="rounded-md bg-muted px-2 py-1 text-[11px] font-medium">
                                        {{ dayLabels[day] ?? day }}
                                    </span>
                                </div>
                                <div class="mt-3 space-y-1.5 border-t pt-3 text-xs text-muted-foreground">
                                    <div class="flex items-center gap-2">
                                        <Clock class="size-3.5 shrink-0" />
                                        <span>{{ item.trainers.length ? item.trainers.join(', ') : 'Tanpa trainer' }}</span>
                                    </div>
                                    <div class="flex items-center justify-between gap-2">
                                        <span>Harga mulai</span>
                                        <span class="text-sm font-semibold text-foreground">{{ formatIDR(item.startingPrice) }}</span>
                                    </div>
                                </div>
                            </button>
                        </div>
                    </div>
                    <div v-if="selectedClassId" class="space-y-3 border-t pt-3">
                        <div class="grid gap-2">
                            <Label>Tanggal kelas</Label>
                            <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                                <label
                                    v-for="option in classDates"
                                    :key="option.value"
                                    class="cursor-pointer rounded-xl border p-2 text-center transition-colors"
                                    :class="classDate === option.value ? 'border-primary bg-primary/10 text-primary ring-1 ring-primary' : 'border-border bg-card hover:bg-muted/60'"
                                >
                                    <input
                                        v-model="classDate"
                                        type="radio"
                                        name="cashier-class-date"
                                        :value="option.value"
                                        class="sr-only"
                                        @change="classScheduleId = null"
                                    />
                                    <span class="block text-xs font-medium">{{ option.label }}</span>
                                    <span class="my-1 block text-xl font-semibold">{{ Number(option.shortDate.split(' ')[0]) }}</span>
                                    <span class="block text-xs text-muted-foreground">{{ option.shortDate.split(' ').slice(1).join(' ') }}</span>
                                </label>
                            </div>
                        </div>
                        <p v-if="!classDates.length" class="text-xs text-muted-foreground">
                            Tidak ada jadwal kelas dalam 7 hari ke depan.
                        </p>
                    </div>
                    <div v-if="classDate && selectedClassId" class="space-y-2 border-t pt-3">
                        <Label>Pilih jam kelas · {{ new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(`${classDate}T12:00:00`)) }}</Label>
                    </div>
                    <div v-if="classDate && selectedClassId" class="grid gap-2 sm:grid-cols-2">
                        <button v-for="item in visibleClassSchedules" :key="item.id" type="button"
                            :disabled="isClassSchedulePast(item) || item.capacity - (item.registered_by_date?.[classDate] ?? 0) <= 0"
                            class="rounded-xl border p-3 text-left transition-colors disabled:cursor-not-allowed disabled:border-dashed disabled:bg-muted/50 disabled:opacity-60"
                            :class="[
                                classScheduleId === item.id ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'hover:border-primary',
                            ]"
                            @click="classScheduleId = item.id">
                            <div class="flex items-center justify-between gap-2">
                                <div class="font-semibold">{{ item.start_time }}–{{ item.end_time }}</div>
                                <span v-if="isClassSchedulePast(item)" class="rounded-full bg-rose-500/10 px-2 py-0.5 text-[11px] font-semibold text-rose-600">Berakhir</span>
                                <span v-else-if="item.capacity - (item.registered_by_date?.[classDate] ?? 0) <= 0" class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground">Penuh</span>
                            </div>
                            <div class="text-xs text-muted-foreground">{{ item.trainer || 'Tanpa trainer' }}</div>
                            <div class="mt-1 text-sm font-semibold">{{ formatIDR(item.price) }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{ item.registered_by_date?.[classDate] ?? 0 }}/{{ item.capacity }} peserta terdaftar
                            </div>
                        </button>
                    </div>
                    <p v-if="classDate && selectedClassId && !visibleClassSchedules.length" class="text-sm text-muted-foreground">Tidak ada sesi kelas pada tanggal ini.</p>
                </div>

                <!-- Booking without package: choose date, multiple time slots and unit -->
                <div
                    v-if="!isWalkIn && (isBooking || (selected && isSession))"
                    class="space-y-4 rounded-2xl border bg-card p-4 shadow-sm"
                >
                    <div class="flex items-center gap-2">
                        <Clock class="size-4 text-primary" />
                        <h2 class="font-semibold">{{ isBooking ? 'Jadwal booking' : `Jadwal & ${unitLabel.plural}` }}</h2>
                    </div>

                    <div class="grid gap-2">
                        <Label>Tanggal booking</Label>
                        <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                            <label
                                v-for="option in bookingDateOptions"
                                :key="option.value"
                                class="cursor-pointer rounded-xl border p-2 text-center transition-colors"
                                :class="date === option.value ? 'border-primary bg-primary/10 text-primary ring-1 ring-primary' : 'border-border bg-card hover:bg-muted/60'"
                            >
                                <input v-model="date" type="radio" name="booking-date" :value="option.value" class="sr-only" />
                                <span class="block text-xs font-medium">{{ option.weekday }}</span>
                                <span class="my-1 block text-xl font-semibold">{{ option.day }}</span>
                                <span class="block text-xs text-muted-foreground">{{ option.month }}</span>
                            </label>
                        </div>
                    </div>

                    <div
                        v-if="loadingSlots"
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <Loader2 class="size-4 animate-spin" />
                        Memuat jadwal...
                    </div>

                    <template v-else-if="date">
                        <div v-if="slots.length" class="space-y-3">
                            <p class="text-sm text-muted-foreground">Pilih jam. Jam di antaranya otomatis ikut dipilih.</p>
                            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                <label
                                    v-for="item in slots"
                                    :key="item.start_time"
                                    class="flex items-start gap-3 rounded-xl border p-3 transition-colors"
                                    :class="[
                                        !isSlotAvailable(item) || isSlotPast(item)
                                            ? 'cursor-not-allowed border-dashed border-slate-200 bg-slate-100/70 opacity-60'
                                            : 'cursor-pointer border-transparent bg-muted/30 hover:bg-primary/5 has-[:checked]:bg-primary/10',
                                        isSlotSelected(item) ? 'ring-2 ring-inset ring-primary' : '',
                                    ]"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="isSlotSelected(item)"
                                        :disabled="!isSlotAvailable(item) || isSlotPast(item)"
                                        class="mt-1 size-4 accent-primary disabled:cursor-not-allowed"
                                        @change="chooseSlot(item)"
                                    />
                                    <span class="min-w-0">
                                        <span class="block font-semibold">{{ item.start_time }}–{{ item.end_time }}</span>
                                        <span
                                            class="block text-sm font-medium"
                                            :class="!isSlotAvailable(item) ? 'text-slate-500' : 'text-foreground'"
                                        >{{ formatIDR(item.price) }}</span>
                                        <span
                                            class="block text-xs"
                                            :class="!isSlotAvailable(item) ? 'text-slate-400' : 'text-muted-foreground'"
                                        >{{ item.units.filter((unit) => unit.is_available !== false || isSharedUnit(unit.id)).length }} {{ unitLabel.plural }} tersedia</span>
                                    </span>
                                </label>
                            </div>
                            <p v-if="slotSelectionError" class="text-xs text-destructive">{{ slotSelectionError }}</p>
                        </div>
                        <p v-else class="text-sm text-muted-foreground">
                            Tidak ada jadwal tersedia pada tanggal ini.
                        </p>
                        <p v-if="isBooking && selectedSlots.length" class="text-xs text-muted-foreground">
                            {{ selectedSlots.length }} slot dipilih · {{ bookingStartTime }}–{{ bookingEndTime }}. Pilih slot berikutnya untuk menambah durasi.
                        </p>

                        <div
                            v-if="isBooking ? selectedSlots.length > 0 : !!selectedSlot"
                            class="space-y-3 rounded-xl border-2 p-4 transition-colors"
                            :class="
                                unitId === null
                                    ? 'border-primary/60 bg-primary/5'
                                    : 'border-primary/30 bg-card'
                            "
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <div class="flex items-center gap-2">
                                    <div
                                        class="flex size-7 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                    >
                                        <MapPin class="size-4" />
                                    </div>
                                    <span class="font-semibold"
                                        >Pilih {{ unitLabel.singular }}</span
                                    >
                                    <span
                                        v-if="unitId === null"
                                        class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-600"
                                    >
                                        Wajib dipilih
                                    </span>
                                </div>
                                <span class="text-xs text-muted-foreground">
                                    {{ isBooking ? bookingUnits.filter((unit) => isUnitAvailable(unit.id)).length : (selectedSlot?.units ?? []).filter((unit) => isUnitAvailable(unit.id)).length }} tersedia
                                </span>
                            </div>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <button
                                    v-for="unit in (isBooking ? bookingUnits : (selectedSlot?.units ?? []))"
                                    :key="unit.id"
                                    type="button"
                                    class="flex w-full flex-col rounded-xl border-2 p-2 text-left text-sm transition-all"
                                    :disabled="!isUnitAvailable(unit.id)"
                                    :class="[
                                        unitId === unit.id
                                            ? 'border-primary bg-primary/5 shadow-sm'
                                            : isUnitAvailable(unit.id)
                                                ? 'border-border bg-background hover:border-primary hover:bg-primary/5'
                                                : 'cursor-not-allowed border-dashed border-slate-200 bg-slate-100/70 text-slate-400 opacity-60',
                                    ]"
                                    @click="chooseUnit(unit.id)"
                                >
                                    <img v-if="unit.image" :src="unit.image" :alt="unit.name" class="mb-2 h-24 w-full rounded-md object-cover" />
                                    <div v-else class="mb-2 flex h-24 items-center justify-center rounded-md bg-muted text-xs text-muted-foreground">Foto belum tersedia</div>
                                    <span class="flex items-center justify-between gap-1 font-medium">
                                        <span class="inline-flex items-center gap-1"><MapPin class="size-3.5" />{{ unit.name }}</span>
                                        <Check v-if="unitId === unit.id" class="size-4 shrink-0 text-primary" />
                                    </span>
                                    <span v-if="unit.amenities?.length" class="mt-1 block text-xs text-muted-foreground">{{ unit.amenities.join(' · ') }}</span>
                                    <span v-else class="mt-1 block text-xs text-muted-foreground">Tanpa fasilitas tambahan</span>
                                </button>
                            </div>
                        </div>

                        <div class="rounded-xl border bg-muted/30 p-3">
                            <div
                                class="flex items-center justify-between text-xs font-medium text-muted-foreground"
                            >
                                <span>Jadwal terisi</span>
                                <span>{{ existingBookings.length }}</span>
                            </div>
                            <div
                                v-if="existingBookings.length"
                                class="mt-2 space-y-1.5"
                            >
                                <div
                                    v-for="booking in existingBookings"
                                    :key="`${booking.unit_id}-${booking.start_time}`"
                                    class="flex items-center justify-between gap-2 text-xs"
                                >
                                    <span class="truncate">
                                        {{ booking.unit_name }} ·
                                        {{ booking.start_time }}–{{
                                            booking.end_time
                                        }}
                                    </span>
                                    <span
                                        class="shrink-0 text-muted-foreground"
                                    >
                                        {{ booking.customer_name || 'Umum' }}
                                    </span>
                                </div>
                            </div>
                            <p
                                v-else
                                class="mt-2 text-xs text-muted-foreground"
                            >
                                Belum ada jadwal terisi pada tanggal ini.
                            </p>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Checkout -->
            <div
                class="h-fit rounded-2xl border bg-card p-4 shadow-sm lg:sticky lg:top-6"
            >
                <div class="flex items-center gap-2 border-b pb-3">
                    <ShoppingCart class="size-5 text-primary" />
                    <h2 class="font-semibold">Ringkasan</h2>
                </div>

                <div v-if="isClassRegistration" class="space-y-4 pt-4">
                    <div class="font-medium">{{ selectedClassSchedule?.class_name || 'Pendaftaran kelas' }}</div>
                    <div class="text-xs text-muted-foreground">{{ classDate || '—' }} · {{ selectedClassSchedule?.registered_by_date?.[classDate] ?? 0 }}/{{ selectedClassSchedule?.capacity ?? 0 }} peserta terdaftar</div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-email-extra" class="text-xs">Email (opsional)</Label>
                        <Input id="cashier-customer-email-extra" v-model="form.guest_email" type="email" placeholder="nama@email.com" />
                        <p v-if="form.errors.guest_email" class="text-xs text-destructive">{{ form.errors.guest_email }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-phone-extra" class="text-xs">Nomor telepon (opsional)</Label>
                        <Input id="cashier-customer-phone-extra" v-model="form.guest_phone" type="tel" placeholder="08xxxxxxxxxx" />
                        <p v-if="form.errors.guest_phone" class="text-xs text-destructive">{{ form.errors.guest_phone }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="class-participant-name" class="text-xs">Nama peserta</Label>
                        <Input id="class-participant-name" v-model="form.customer_name" placeholder="Nama peserta / Umum" />
                    </div>
                    <div class="flex justify-between text-sm"><span>Harga / peserta</span><span>{{ formatIDR(unitPrice) }}</span></div>
                    <div class="grid gap-2">
                        <Label class="text-xs">Jenis transaksi</Label>
                        <div class="grid grid-cols-2 gap-2 rounded-xl bg-muted/40 p-1">
                            <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors" :class="!form.is_free ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground'" @click="form.is_free = false; form.free_reason = ''">Berbayar</button>
                            <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors" :class="form.is_free ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground'" @click="form.is_free = true; form.payment_status = 'paid'; form.payment_method = 'cash'">FREE</button>
                        </div>
                    </div>
                    <div v-if="form.is_free" class="grid gap-2">
                        <Label for="class-free-reason" class="text-xs">Alasan kelas FREE</Label>
                        <textarea id="class-free-reason" v-model="form.free_reason" rows="3" maxlength="1000" required class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" placeholder="Contoh: kelas promosi, kompensasi, event, atau kebijakan manajemen." />
                        <p v-if="form.errors.free_reason" class="text-xs text-destructive">{{ form.errors.free_reason }}</p>
                        <p class="text-xs text-muted-foreground">Peserta langsung dikonfirmasi dan transaksi tercatat Rp0.</p>
                    </div>
                    <template v-else>
                        <div class="grid gap-2">
                            <Label class="text-xs">Metode pembayaran</Label>
                            <FormSelect v-model="form.payment_method" :options="methodOptions" />
                        </div>
                        <div class="grid gap-2">
                            <Label class="text-xs">Status pembayaran</Label>
                            <FormSelect v-model="form.payment_status" :options="statusOptions" />
                        </div>
                    </template>
                    <div class="flex justify-between border-t pt-2 font-semibold"><span>Total</span><span :class="form.is_free ? 'text-emerald-600' : ''">{{ formatIDR(checkoutTotal) }}</span></div>
                    <Button class="w-full" :disabled="form.processing || !canSubmit" @click="submit">{{ form.processing ? 'Menyimpan...' : 'Simpan transaksi' }}</Button>
                </div>

                <div v-else-if="isTrainerPurchase" class="space-y-4 pt-4">
                    <div class="font-semibold">{{ selectedTrainerPackage?.name ?? 'Paket Trainer' }}</div>
                    <div class="grid gap-2"><Label class="text-xs">Member</Label><FormSelect v-model="memberId" placeholder="Pilih member" :options="memberOptions" /><p v-if="form.errors.user_id" class="text-xs text-destructive">{{ form.errors.user_id }}</p></div>
                    <div class="grid gap-2"><Label class="text-xs">Pelatih</Label><FormSelect v-model="trainerId" placeholder="Pilih pelatih" :options="visibleTrainers.map((trainer) => ({ value: String(trainer.id), label: trainer.name }))" /><p v-if="form.errors.trainer_id" class="text-xs text-destructive">{{ form.errors.trainer_id }}</p></div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-email-extra" class="text-xs">Email (opsional)</Label>
                        <Input id="cashier-customer-email-extra" v-model="form.guest_email" type="email" placeholder="nama@email.com" />
                        <p v-if="form.errors.guest_email" class="text-xs text-destructive">{{ form.errors.guest_email }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-phone-extra" class="text-xs">Nomor telepon (opsional)</Label>
                        <Input id="cashier-customer-phone-extra" v-model="form.guest_phone" type="tel" placeholder="08xxxxxxxxxx" />
                        <p v-if="form.errors.guest_phone" class="text-xs text-destructive">{{ form.errors.guest_phone }}</p>
                    </div>
                    <div class="grid gap-2"><Label class="text-xs">Metode pembayaran</Label><FormSelect v-model="form.payment_method" :options="methodOptions" /></div>
                    <div class="grid gap-2"><Label class="text-xs">Status pembayaran</Label><FormSelect v-model="form.payment_status" :options="statusOptions" /></div>
                    <div class="flex justify-between border-t pt-2 font-semibold"><span>Total</span><span>{{ formatIDR(selectedTrainerPackage?.price ?? 0) }}</span></div>
                    <Button class="w-full" :disabled="form.processing || !canSubmit" @click="submit">{{ form.processing ? 'Menyimpan...' : 'Simpan pembelian trainer' }}</Button>
                </div>

                <div v-else-if="isWalkIn" class="space-y-4 pt-4">
                    <div>
                        <div class="font-semibold">{{ activeSport?.name }} · Walk-in</div>
                        <div class="text-xs text-muted-foreground">{{ walkInQuote ? `${walkInQuote.start_time}–${walkInQuote.end_time} · ${walkInDuration} menit` : 'Menunggu kalkulasi tarif' }}</div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="cashier-walkin-customer" class="text-xs">Nama pelanggan (opsional)</Label>
                        <Input id="cashier-walkin-customer" v-model="form.customer_name" placeholder="Umum / Walk-in" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-email" class="text-xs">Email (opsional)</Label>
                        <Input id="cashier-customer-email" v-model="form.guest_email" type="email" :readonly="isMembership && membershipMemberType === 'existing'" :class="isMembership && membershipMemberType === 'existing' ? 'cursor-not-allowed bg-muted text-muted-foreground' : ''" placeholder="nama@email.com" />
                        <p v-if="form.errors.guest_email" class="text-xs text-destructive">{{ form.errors.guest_email }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-phone" class="text-xs">Nomor telepon (opsional)</Label>
                        <Input id="cashier-customer-phone" v-model="form.guest_phone" type="tel" :readonly="isMembership && membershipMemberType === 'existing'" :class="isMembership && membershipMemberType === 'existing' ? 'cursor-not-allowed bg-muted text-muted-foreground' : ''" placeholder="08xxxxxxxxxx" />
                        <p v-if="form.errors.guest_phone" class="text-xs text-destructive">{{ form.errors.guest_phone }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label class="text-xs">Metode pembayaran</Label>
                        <FormSelect v-model="form.payment_method" :options="methodOptions" />
                    </div>
                    <div class="grid gap-2">
                        <Label class="text-xs">Status pembayaran</Label>
                        <FormSelect v-model="form.payment_status" :options="statusOptions" />
                    </div>
                    <div class="flex justify-between border-t pt-2 font-semibold">
                        <span>Total</span>
                        <span class="text-primary">{{ formatIDR(walkInQuote ? walkInQuote.total + (walkInQuote.units.find((unit) => unit.id === unitId)?.price_adjustment ?? 0) : 0) }}</span>
                    </div>
                    <Button class="w-full" :disabled="form.processing || !canSubmit" @click="submit">
                        {{ form.processing ? 'Menyimpan...' : 'Simpan transaksi Walk-in' }}
                    </Button>
                </div>

                <div v-else-if="activeService === 'booking'" class="space-y-4 pt-4">
                    <div>
                        <div class="font-semibold">{{ activeSport?.name }} · Booking</div>
                        <div class="text-xs text-muted-foreground">{{ date || 'Pilih tanggal' }}</div>
                    </div>
                    <div class="space-y-1 rounded-xl bg-muted/40 p-3 text-sm">
                        <div class="flex justify-between gap-2"><span class="text-muted-foreground">Jam</span><span class="font-medium">{{ isBooking ? (selectedSlots.length ? `${bookingStartTime}–${bookingEndTime}` : '—') : (selectedSlot ? `${selectedSlot.start_time}–${selectedSlot.end_time}` : '—') }}</span></div>
                        <div class="flex justify-between gap-2"><span class="text-muted-foreground">Tipe unit</span><span class="font-medium">{{ (isBooking ? bookingUnits : (selectedSlot?.units ?? [])).find((unit) => unit.id === unitId)?.name ?? '—' }}</span></div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="pos-customer-booking" class="text-xs">Nama pelanggan (opsional)</Label>
                        <Input id="pos-customer-booking" v-model="form.customer_name" placeholder="Umum / walk-in" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-email" class="text-xs">Email (opsional)</Label>
                        <Input id="cashier-customer-email" v-model="form.guest_email" type="email" placeholder="nama@email.com" />
                        <p v-if="form.errors.guest_email" class="text-xs text-destructive">{{ form.errors.guest_email }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-phone" class="text-xs">Nomor telepon (opsional)</Label>
                        <Input id="cashier-customer-phone" v-model="form.guest_phone" type="tel" placeholder="08xxxxxxxxxx" />
                        <p v-if="form.errors.guest_phone" class="text-xs text-destructive">{{ form.errors.guest_phone }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label class="text-xs">Jenis transaksi</Label>
                        <div class="grid grid-cols-2 gap-2 rounded-xl bg-muted/40 p-1">
                            <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors" :class="!form.is_free ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground'" @click="form.is_free = false; form.free_reason = ''">Berbayar</button>
                            <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors" :class="form.is_free ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground'" @click="form.is_free = true; form.payment_status = 'paid'; form.payment_method = 'cash'">FREE</button>
                        </div>
                    </div>
                    <div v-if="form.is_free" class="grid gap-2">
                        <Label for="free-reason" class="text-xs">Alasan booking FREE</Label>
                        <textarea id="free-reason" v-model="form.free_reason" rows="3" maxlength="1000" required class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" placeholder="Contoh: kompensasi pelanggan, event, sponsorship, atau kebijakan manajemen." />
                        <p v-if="form.errors.free_reason" class="text-xs text-destructive">{{ form.errors.free_reason }}</p>
                        <p class="text-xs text-muted-foreground">Booking langsung disetujui oleh Admin dan tercatat sebagai transaksi Rp0.</p>
                    </div>
                    <template v-else>
                        <div class="grid gap-2">
                            <Label class="text-xs">Metode pembayaran</Label>
                            <FormSelect v-model="form.payment_method" :options="methodOptions" />
                        </div>
                        <div class="grid gap-2">
                            <Label class="text-xs">Status pembayaran</Label>
                            <FormSelect v-model="form.payment_status" :options="statusOptions" />
                        </div>
                    </template>
                    <div class="flex items-center justify-between rounded-xl bg-muted/40 p-3">
                        <span class="font-medium">Total</span>
                        <span class="text-lg font-semibold" :class="form.is_free ? 'text-emerald-600' : 'text-primary'">{{ formatIDR(checkoutTotal) }}</span>
                    </div>
                    <p v-if="form.errors.date" class="text-xs text-destructive">{{ form.errors.date }}</p>
                    <p v-if="form.errors.unit_id" class="text-xs text-destructive">{{ form.errors.unit_id }}</p>
                    <p v-if="form.errors.start_time" class="text-xs text-destructive">{{ form.errors.start_time }}</p>
                    <p v-if="form.errors.selected_slots" class="text-xs text-destructive">{{ form.errors.selected_slots }}</p>
                    <Button class="w-full" :disabled="form.processing || !canSubmit" @click="submit">{{ form.processing ? 'Menyimpan...' : 'Simpan booking' }}</Button>
                </div>

                <div v-else-if="selected" class="space-y-4 pt-4">
                    <div>
                        <div class="font-medium">{{ selected.name }}</div>
                        <div class="text-xs text-muted-foreground">
                            {{ activeSport?.name }}
                        </div>
                    </div>

                    <div
                        v-if="!isSession && !isMembership && selected.pricing_rules.length"
                        class="grid gap-2"
                    >
                        <Label for="pos-rule" class="text-xs">Harga</Label>
                        <FormSelect
                            id="pos-rule"
                            v-model="ruleId"
                            :options="
                                selected.pricing_rules.map((rule) => ({
                                    value: String(rule.id),
                                    label: `${rule.label} — ${formatIDR(rule.price)}`,
                                }))
                            "
                        />
                    </div>

                    <div v-if="isMembership" class="space-y-3">
                        <Label class="text-xs">Pendaftaran member</Label>
                        <div class="grid grid-cols-2 gap-2 rounded-xl bg-muted/40 p-1">
                            <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors" :class="membershipMemberType === 'existing' ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground'" @click="membershipMemberType = 'existing'">Member lama</button>
                            <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors" :class="membershipMemberType === 'new' ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground'" @click="membershipMemberType = 'new'">Member baru</button>
                        </div>
                        <div v-if="membershipMemberType === 'existing'" class="grid gap-2">
                            <Label for="membership-existing-member" class="text-xs">Pilih member</Label>
                            <FormSelect id="membership-existing-member" v-model="memberId" placeholder="Cari / pilih member" :options="memberOptions" />
                            <p v-if="!memberOptions.length" class="text-xs text-muted-foreground">Belum ada akun member terdaftar.</p>
                            <p v-if="form.errors.user_id" class="text-xs text-destructive">{{ form.errors.user_id }}</p>
                        </div>
                        <div v-else class="grid gap-3">
                            <div class="grid gap-1.5">
                                <Label for="new-member-name" class="text-xs">Nama lengkap</Label>
                                <Input id="new-member-name" v-model="form.new_member_name" placeholder="Nama member" />
                                <p v-if="form.errors.new_member_name" class="text-xs text-destructive">{{ form.errors.new_member_name }}</p>
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="new-member-email" class="text-xs">Email akun</Label>
                                <Input id="new-member-email" v-model="form.new_member_email" type="email" placeholder="nama@email.com" />
                                <p v-if="form.errors.new_member_email" class="text-xs text-destructive">{{ form.errors.new_member_email }}</p>
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="new-member-phone" class="text-xs">Nomor HP</Label>
                                <Input id="new-member-phone" v-model="form.new_member_phone" placeholder="08xxxxxxxxxx" />
                                <p v-if="form.errors.new_member_phone" class="text-xs text-destructive">{{ form.errors.new_member_phone }}</p>
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="new-member-password" class="text-xs">Password awal (min. 8 karakter)</Label>
                                <Input id="new-member-password" v-model="form.new_member_password" type="password" placeholder="Buat password akun" />
                                <p v-if="form.errors.new_member_password" class="text-xs text-destructive">{{ form.errors.new_member_password }}</p>
                            </div>
                        </div>
                    </div>

                    <div v-if="isMembership && trainerPackageId" class="space-y-3 rounded-xl border p-3">
                        <div class="font-medium">Paket Trainer · {{ selectedTrainerPackage?.name }}</div>
                        <div class="text-xs text-muted-foreground">{{ selectedTrainerPackage?.total_sessions }} sesi · {{ selectedTrainerPackage?.duration_days }} hari · {{ formatIDR(selectedTrainerPackage?.price ?? 0) }}</div>
                        <div class="grid gap-2">
                            <Label class="text-xs">Pelatih</Label>
                            <FormSelect v-model="trainerId" placeholder="Pilih pelatih" :options="visibleTrainers.map((trainer) => ({ value: String(trainer.id), label: trainer.name }))" />
                            <p v-if="form.errors.trainer_id" class="text-xs text-destructive">{{ form.errors.trainer_id }}</p>
                        </div>
                    </div>
                    <div
                        v-if="isSession"
                        class="space-y-1 rounded-xl bg-muted/40 p-3 text-sm"
                    >
                        <div class="flex justify-between gap-2">
                            <span class="text-muted-foreground">Tanggal</span>
                            <span class="font-medium">{{ date || '—' }}</span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-muted-foreground">Jam</span>
                            <span class="font-medium">
                                {{
                                    selectedSlot
                                        ? `${selectedSlot.start_time}–${selectedSlot.end_time}`
                                        : '—'
                                }}
                            </span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-muted-foreground">Tipe unit</span>
                            <span class="font-medium">
                                {{
                                    selectedSlot?.units.find(
                                        (unit) => unit.id === unitId,
                                    )?.name ?? '—'
                                }}
                            </span>
                        </div>
                    </div>

                    <div
                        v-else-if="isMembership"
                        class="space-y-1 rounded-xl bg-muted/40 p-3 text-sm"
                    >
                        <div class="grid gap-2">
                            <Label for="membership-start-date" class="text-xs">Ubah tanggal mulai aktif (opsional)</Label>
                            <Input
                                id="membership-start-date"
                                v-model="form.membership_start_date"
                                type="date"
                                class="w-full"
                            />
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-muted-foreground">Aktivasi</span>
                            <span class="font-medium">
                                {{ membershipPeriod?.start ?? '—' }}
                            </span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-muted-foreground">Expired</span>
                            <span class="font-medium">
                                {{ membershipPeriod?.end ?? '—' }}
                            </span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-muted-foreground"
                                >Masa aktif</span
                            >
                            <span class="font-medium">
                                {{ selected.duration_days ?? 30 }} hari
                            </span>
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="pos-customer" class="text-xs"
                            >Nama pelanggan (opsional)</Label
                        >
                        <Input
                            id="pos-customer"
                            v-model="form.customer_name"
                            :readonly="isMembership && membershipMemberType === 'existing'"
                            :class="isMembership && membershipMemberType === 'existing' ? 'cursor-not-allowed bg-muted text-muted-foreground' : ''"
                            :placeholder="isMembership && membershipMemberType === 'existing' ? 'Pilih member terlebih dahulu' : 'Umum / walk-in'"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-email" class="text-xs">Email (opsional)</Label>
                        <Input id="cashier-customer-email" v-model="form.guest_email" type="email" placeholder="nama@email.com" />
                        <p v-if="form.errors.guest_email" class="text-xs text-destructive">{{ form.errors.guest_email }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="cashier-customer-phone" class="text-xs">Nomor telepon (opsional)</Label>
                        <Input id="cashier-customer-phone" v-model="form.guest_phone" type="tel" placeholder="08xxxxxxxxxx" />
                        <p v-if="form.errors.guest_phone" class="text-xs text-destructive">{{ form.errors.guest_phone }}</p>
                    </div>

                    <template v-if="isEntryPackage">
                        <div class="grid gap-2">
                            <Label class="text-xs">Jenis transaksi</Label>
                            <div class="grid grid-cols-2 gap-2 rounded-xl bg-muted/40 p-1">
                                <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors" :class="!form.is_free ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground'" @click="form.is_free = false; form.free_reason = ''">Berbayar</button>
                                <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors" :class="form.is_free ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground'" @click="form.is_free = true; form.payment_status = 'paid'; form.payment_method = 'cash'">FREE</button>
                            </div>
                        </div>
                        <div v-if="form.is_free" class="grid gap-2">
                            <Label for="entry-free-reason" class="text-xs">Alasan tiket masuk FREE</Label>
                            <textarea id="entry-free-reason" v-model="form.free_reason" rows="3" maxlength="1000" required class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" placeholder="Contoh: undangan event, kompensasi, atau kebijakan manajemen." />
                            <p v-if="form.errors.free_reason" class="text-xs text-destructive">{{ form.errors.free_reason }}</p>
                            <p class="text-xs text-muted-foreground">Akses masuk langsung dikonfirmasi dan transaksi tercatat Rp0.</p>
                        </div>
                    </template>
                    <template v-if="!form.is_free || !isEntryPackage">
                        <div class="grid gap-2">
                            <Label class="text-xs">Metode pembayaran</Label>
                            <FormSelect v-model="form.payment_method" :options="methodOptions" />
                        </div>
                        <div class="grid gap-2">
                            <Label class="text-xs">Status pembayaran</Label>
                            <FormSelect v-model="form.payment_status" :options="statusOptions" />
                        </div>
                    </template>

                    <div class="space-y-2 rounded-xl bg-muted/40 p-3">
                        <div class="flex justify-between text-sm">
                            <span class="text-muted-foreground">Harga</span>
                            <span>{{ formatIDR(unitPrice) }}</span>
                        </div>
                        <div
                            class="flex items-center justify-between border-t pt-2"
                        >
                            <span class="font-medium">Total</span>
                            <span class="text-lg font-semibold text-primary">
                                {{ formatIDR(checkoutTotal) }}
                            </span>
                        </div>
                    </div>

                    <p
                        v-if="form.errors.unit_id"
                        class="text-xs text-destructive"
                    >
                        {{ form.errors.unit_id }}
                    </p>
                    <p
                        v-if="form.errors.start_time"
                        class="text-xs text-destructive"
                    >
                        {{ form.errors.start_time }}
                    </p>
                    <p
                        v-if="form.errors.selected_slots"
                        class="text-xs text-destructive"
                    >
                        {{ form.errors.selected_slots }}
                    </p>
                    <p
                        v-if="form.errors.date"
                        class="text-xs text-destructive"
                    >
                        {{ form.errors.date }}
                    </p>

                    <Button
                        class="w-full"
                        :disabled="form.processing || !canSubmit"
                        @click="submit"
                    >
                        {{
                            form.processing
                                ? 'Menyimpan...'
                                : 'Simpan transaksi'
                        }}
                    </Button>
                </div>

                <div
                    v-else
                    class="py-10 text-center text-sm text-muted-foreground"
                >
                    <ShoppingCart
                        class="mx-auto size-10 text-muted-foreground/40"
                    />
                    <p class="mt-3">
                        Pilih paket di sebelah kiri untuk memulai.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
