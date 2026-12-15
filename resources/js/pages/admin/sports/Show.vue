<script setup lang="ts">
import { Form, Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Building2,
    Clock,
    Cpu,
    Copy,
    Download,
    EllipsisVertical,
    LayoutGrid,
    Package as PackageIcon,
    Pencil,
    Plus,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import QrcodeVue from 'qrcode.vue';
import FormSelect from '@/components/FormSelect.vue';
import FacilityClasses from '@/components/FacilityClasses.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type SportStatus = 'active' | 'maintenance' | 'inactive';
type UnitStatus = 'available' | 'maintenance' | 'inactive';
type DeviceStatus = 'active' | 'maintenance' | 'inactive';
type Device = {
    id: number;
    name: string;
    type: 'qrcode' | 'faceid';
    device_code: string | null;
    mqtt_topic: string | null;
    connection_type: 'api' | 'mqtt';
    unit_id: number | null;
    unit_name: string | null;
    status: DeviceStatus;
};
type PackageType = 'session' | 'membership' | 'entry';
type DayType = 'weekday' | 'weekend' | 'all';
type Unit = {
    id: number;
    name: string;
    capacity: number | null;
    image: string | null;
    amenities: string[];
    price_adjustment: number;
    status: UnitStatus;
    walk_in_url: string;
};
type PricingRule = {
    id: number;
    day_type: DayType;
    date_start: string | null;
    date_end: string | null;
    start_time: string | null;
    end_time: string | null;
    price: number;
    priority: number;
};
type PricingRuleInput = {
    _key: number;
    day_type: DayType;
    date_start: string;
    date_end: string;
    start_time: string;
    end_time: string;
    price: string;
    priority: string;
};
type Trainer = { id: number; name: string; specialty: string | null };
type TrainerPackage = { id: number; name: string; total_sessions: number; duration_days: number; price: number; trainer_share_percentage: number; description: string | null; is_active: boolean };
type TrainerAddon = { trainer_id: number; trainer_name: string; price: number };
type Package = {
    id: number;
    name: string;
    type: PackageType;
    duration_minutes: number;
    duration_days: number | null;
    pricing_rules: PricingRule[];
    trainer_addons: TrainerAddon[];
};
type WalkInDay = 'monday' | 'tuesday' | 'wednesday' | 'thursday' | 'friday' | 'saturday' | 'sunday';
type WalkInPricingRule = { id: number; day_of_week: WalkInDay; pricing_type: 'regular' | 'promo' | 'duration_promo'; start_time: string | null; end_time: string | null; price: number | null; min_duration_minutes: number | null; duration_threshold_minutes: number | null; max_duration_minutes: number | null; discount_type: 'percentage' | 'fixed' | null; discount_value: number | null; is_active: boolean };
type BookingDay = 'monday' | 'tuesday' | 'wednesday' | 'thursday' | 'friday' | 'saturday' | 'sunday';
type BookingTimeSlot = { id: number; day: BookingDay; start_time: string; end_time: string; price: number; is_active: boolean };
type Props = {
    sport: {
        id: number;
        name: string;
        slug: string;
        unit_type: 'court' | 'table' | 'area' | 'rink' | 'room' | 'bike';
        is_bookable_online: boolean;
        has_booking: boolean;
        has_walk_in: boolean;
        has_session: boolean;
        has_membership: boolean;
        trainer_packages: TrainerPackage[];
        turnaround_minutes: number;
        status: SportStatus;
        created_at: string | null;
        units: Unit[];
        packages: Package[];
        trainers: Trainer[];
        classes: { id:number; sport_id:number; name:string; description:string|null; duration_minutes:number; default_capacity:number; is_active:boolean; schedules:{ id:number; trainer_id:number|null; trainer:string|null; day:string; start_time:string; end_time:string; capacity:number|null; effective_capacity:number; registered_count:number; price:number; is_active:boolean; participants:{id:number;name:string;session_date:string;status:string}[] }[] }[];
        devices: Device[];
        booking_time_slots: BookingTimeSlot[];
        walk_in_pricing_rules: WalkInPricingRule[];
    };
};

const props = defineProps<Props>();

const activeTab = ref('general');
const sportTabs = computed(() => [
    { value: 'general', label: 'General' },
    ...(props.sport.has_booking ? [{ value: 'booking', label: 'Booking' }] : []),
    ...(props.sport.has_walk_in ? [{ value: 'walk_in', label: 'Walk-in' }] : []),
    ...(props.sport.has_membership ? [{ value: 'membership', label: 'Membership' }] : []),
    ...(props.sport.has_session ? [{ value: 'session', label: 'Sesi Kelas' }] : []),
]);

const editingWalkInPricing = ref<WalkInPricingRule | null>(null);
const showWalkInPricingForm = ref(false);
const walkInPricingForm = useForm({
    day_of_week: 'monday' as WalkInDay,
    pricing_type: 'regular' as 'regular' | 'promo' | 'duration_promo',
    start_time: '07:00',
    end_time: '16:00',
    price: '50000',
    min_duration_minutes: '60',
    duration_threshold_minutes: '301',
    max_duration_minutes: '',
    discount_type: 'percentage' as 'percentage' | 'fixed',
    discount_value: '20',
    is_active: true,
});
function openCreateWalkInPricing(day: WalkInDay) {
    editingWalkInPricing.value = null;
    walkInPricingForm.reset();
    walkInPricingForm.clearErrors();
    walkInPricingForm.day_of_week = day;
    walkInPricingForm.pricing_type = 'regular';
    walkInPricingForm.start_time = '07:00';
    walkInPricingForm.end_time = '16:00';
    walkInPricingForm.price = '50000';
    walkInPricingForm.min_duration_minutes = '60';
    walkInPricingForm.duration_threshold_minutes = '301';
    walkInPricingForm.max_duration_minutes = '';
    walkInPricingForm.discount_type = 'percentage';
    walkInPricingForm.discount_value = '20';
    walkInPricingForm.is_active = true;
    showWalkInPricingForm.value = true;
}
function submitWalkInPricing() {
    const isDurationPromo = walkInPricingForm.pricing_type === 'duration_promo';
    const payload = {
        day_of_week: walkInPricingForm.day_of_week,
        pricing_type: walkInPricingForm.pricing_type,
        start_time: isDurationPromo ? null : walkInPricingForm.start_time,
        end_time: isDurationPromo ? null : walkInPricingForm.end_time,
        price: isDurationPromo ? null : walkInPricingForm.price,
        min_duration_minutes: isDurationPromo ? null : walkInPricingForm.min_duration_minutes,
        duration_threshold_minutes: isDurationPromo ? walkInPricingForm.duration_threshold_minutes : null,
        max_duration_minutes: isDurationPromo ? (walkInPricingForm.max_duration_minutes || null) : null,
        discount_type: isDurationPromo ? walkInPricingForm.discount_type : null,
        discount_value: isDurationPromo ? walkInPricingForm.discount_value : null,
        is_active: walkInPricingForm.is_active,
    };
    const options = { preserveScroll: true, onSuccess: () => {
        showWalkInPricingForm.value = false;
        editingWalkInPricing.value = null;
        walkInPricingForm.reset();
        walkInPricingForm.clearErrors();
    }};
    if (editingWalkInPricing.value) {
        walkInPricingForm.transform(() => payload).put('/admin/walk-in/pricing-rules/' + editingWalkInPricing.value.id, options);
    } else {
        walkInPricingForm.transform(() => payload).post('/admin/sports/' + props.sport.id + '/walk-in/pricing-rules', options);
    }
}
function editWalkInPricing(rule: WalkInPricingRule) {
    editingWalkInPricing.value = rule;
    walkInPricingForm.day_of_week = rule.day_of_week;
    walkInPricingForm.pricing_type = rule.pricing_type;
    walkInPricingForm.start_time = rule.start_time ?? '07:00';
    walkInPricingForm.end_time = rule.end_time ?? '16:00';
    walkInPricingForm.price = rule.price === null ? '50000' : String(rule.price);
    walkInPricingForm.min_duration_minutes = rule.min_duration_minutes === null ? '60' : String(rule.min_duration_minutes);
    walkInPricingForm.duration_threshold_minutes = rule.duration_threshold_minutes === null ? '301' : String(rule.duration_threshold_minutes);
    walkInPricingForm.max_duration_minutes = rule.max_duration_minutes === null ? '' : String(rule.max_duration_minutes);
    walkInPricingForm.discount_type = rule.discount_type ?? 'percentage';
    walkInPricingForm.discount_value = rule.discount_value === null ? '20' : String(rule.discount_value);
    walkInPricingForm.is_active = rule.is_active;
    walkInPricingForm.clearErrors();
    showWalkInPricingForm.value = true;
}
function cancelEditWalkInPricing() {
    showWalkInPricingForm.value = false;
    editingWalkInPricing.value = null;
    walkInPricingForm.reset();
    walkInPricingForm.clearErrors();
}
function deleteWalkInPricing(rule: WalkInPricingRule) {
    if (confirm('Hapus tarif Walk-in ini?')) router.delete('/admin/walk-in/pricing-rules/' + rule.id, { preserveScroll: true });
}

const selectedWalkInQrUnit = ref<Unit | null>(null);
const walkInQrCopied = ref(false);

function openWalkInQrModal(unit: Unit) {
    selectedWalkInQrUnit.value = unit;
    walkInQrCopied.value = false;
}

function closeWalkInQrModal() {
    selectedWalkInQrUnit.value = null;
    walkInQrCopied.value = false;
}

async function copyWalkInUrl() {
    if (!selectedWalkInQrUnit.value) return;
    try {
        await navigator.clipboard.writeText(selectedWalkInQrUnit.value.walk_in_url);
        walkInQrCopied.value = true;
        window.setTimeout(() => { walkInQrCopied.value = false; }, 1800);
    } catch {
        window.alert('URL gagal disalin. Salin URL secara manual.');
    }
}

async function downloadWalkInQr(unit: Unit) {
    const qr = document.querySelector<SVGSVGElement>('#walk-in-qr-modal svg');
    if (!qr) return;

    const qrClone = qr.cloneNode(true) as SVGSVGElement;
    qrClone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
    qrClone.setAttribute('width', '272');
    qrClone.setAttribute('height', '272');

    const svgBlob = new Blob([new XMLSerializer().serializeToString(qrClone)], {
        type: 'image/svg+xml;charset=utf-8',
    });
    const svgUrl = URL.createObjectURL(svgBlob);
    const qrImage = new Image();

    try {
        await new Promise<void>((resolve, reject) => {
            qrImage.onload = () => resolve();
            qrImage.onerror = () => reject(new Error('QR code gagal diproses.'));
            qrImage.src = svgUrl;
        });

        const canvas = document.createElement('canvas');
        canvas.width = 880;
        canvas.height = 360;
        const context = canvas.getContext('2d');
        if (!context) throw new Error('Browser tidak mendukung pembuatan PNG.');

        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(qrImage, 36, 44, 272, 272);

        context.fillStyle = '#17211b';
        context.textBaseline = 'alphabetic';
        context.font = '700 42px Arial, sans-serif';
        context.fillText(props.sport.name, 356, 132, 480);
        context.font = '400 36px Arial, sans-serif';
        context.fillText(unit.name, 356, 190, 480);
        context.font = '400 28px Arial, sans-serif';
        context.fillText('Scan untuk menjalankan.', 356, 252, 480);

        const pngBlob = await new Promise<Blob>((resolve, reject) => {
            canvas.toBlob((blob) => {
                if (blob) resolve(blob);
                else reject(new Error('PNG gagal dibuat.'));
            }, 'image/png');
        });

        const pngUrl = URL.createObjectURL(pngBlob);
        const link = document.createElement('a');
        link.href = pngUrl;
        link.download = `qr-walk-in-${props.sport.slug}-unit-${unit.id}.png`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(pngUrl), 1000);
    } catch (error) {
        console.error('Gagal mengunduh QR Walk-in:', error);
        window.alert('QR Code gagal diunduh. Silakan coba lagi.');
    } finally {
        URL.revokeObjectURL(svgUrl);
    }
}

const showBookingSlotForm = ref(false);
const bookingSlotEditing = ref<BookingTimeSlot | null>(null);
const bookingSlotTitle = computed(() => bookingSlotEditing.value ? 'Edit jam booking' : 'Tambah jam booking');
const bookingSlotForm = useForm({
    day: 'monday' as BookingDay,
    start_time: '07:00',
    end_time: '12:00',
    price: '50000',
    is_active: true,
});
const bookingDays: { value: BookingDay; label: string }[] = [
    { value: 'monday', label: 'Senin' }, { value: 'tuesday', label: 'Selasa' },
    { value: 'wednesday', label: 'Rabu' }, { value: 'thursday', label: 'Kamis' },
    { value: 'friday', label: 'Jumat' }, { value: 'saturday', label: 'Sabtu' },
    { value: 'sunday', label: 'Minggu' },
];
const walkInPricingByDay = computed(() => bookingDays.map((day) => ({
    ...day,
    rules: props.sport.walk_in_pricing_rules.filter((rule) => rule.day_of_week === day.value).sort((a, b) => {
        const priority = (type: WalkInPricingRule['pricing_type']) => type === 'promo' ? 0 : type === 'regular' ? 1 : 2;
        return priority(a.pricing_type) - priority(b.pricing_type)
            || (a.start_time ?? '').localeCompare(b.start_time ?? '');
    }),
})));
const bookingSlotsByDay = computed(() => bookingDays.map((day) => ({
    ...day,
    slots: props.sport.booking_time_slots
        .filter((slot) => slot.day === day.value)
        .sort((a, b) => a.start_time.localeCompare(b.start_time)),
})));
function getBookingSlotSuggestion(day: BookingDay): { startTime: string | null; previousEnd: string | null } {
    const latestSlot = props.sport.booking_time_slots.filter((slot) => slot.is_active && slot.day === day).sort((a, b) => b.end_time.localeCompare(a.end_time))[0];
    if (!latestSlot) return { startTime: '07:00', previousEnd: null };
    const [hours, minutes] = latestSlot.end_time.split(':').map(Number);
    const total = hours * 60 + minutes + Math.max(0, props.sport.turnaround_minutes);
    if (total >= 1440) return { startTime: null, previousEnd: latestSlot.end_time.slice(0, 5) };
    return { startTime: String(Math.floor(total / 60)).padStart(2, '0') + ':' + String(total % 60).padStart(2, '0'), previousEnd: latestSlot.end_time.slice(0, 5) };
}
function applyBookingSlotSuggestion() { bookingSlotForm.start_time = getBookingSlotSuggestion(bookingSlotForm.day).startTime ?? ''; }
function openBookingSlotCreate(day: BookingDay = 'monday') {
    bookingSlotEditing.value = null; bookingSlotForm.day = day;
    bookingSlotForm.start_time = getBookingSlotSuggestion(day).startTime ?? '';
    bookingSlotForm.end_time = '12:00'; bookingSlotForm.price = '50000';
    bookingSlotForm.is_active = true; bookingSlotForm.clearErrors(); showBookingSlotForm.value = true;
}
function editBookingSlot(slot: BookingTimeSlot) {
    bookingSlotEditing.value = slot; showBookingSlotForm.value = true;
    bookingSlotForm.day = slot.day; bookingSlotForm.start_time = slot.start_time;
    bookingSlotForm.end_time = slot.end_time; bookingSlotForm.price = String(slot.price);
    bookingSlotForm.is_active = slot.is_active; bookingSlotForm.clearErrors();
}
function closeBookingSlotForm() {
    showBookingSlotForm.value = false;
    bookingSlotEditing.value = null;
    bookingSlotForm.clearErrors();
}
function resetBookingSlotForm() {
    showBookingSlotForm.value = false;
    bookingSlotEditing.value = null;
    bookingSlotForm.reset();
    bookingSlotForm.clearErrors();
    bookingSlotForm.day = 'monday';
    bookingSlotForm.start_time = '07:00';
    bookingSlotForm.end_time = '12:00';
    bookingSlotForm.price = '50000';
    bookingSlotForm.is_active = true;
}
function submitBookingSlot() {
    const url = `/admin/sports/${props.sport.id}/booking-time-slots`;
    const options = { preserveScroll: true, onSuccess: resetBookingSlotForm };
    if (bookingSlotEditing.value) {
        bookingSlotForm.put(`${url}/${bookingSlotEditing.value.id}`, options);
    } else {
        bookingSlotForm.post(url, options);
    }
}
function removeBookingSlot(slot: BookingTimeSlot) {
    if (!window.confirm(`Hapus rentang jam ${slot.start_time}–${slot.end_time}?`)) return;
    router.delete(`/admin/sports/${props.sport.id}/booking-time-slots/${slot.id}`, { preserveScroll: true });
}

const statusMeta: Record<
    SportStatus,
    { label: string; badge: string; dot: string }
> = {
    active: {
        label: 'Aktif',
        badge: 'bg-emerald-500/10 text-emerald-600',
        dot: 'bg-emerald-500',
    },
    maintenance: {
        label: 'Perawatan',
        badge: 'bg-amber-500/10 text-amber-600',
        dot: 'bg-amber-500',
    },
    inactive: {
        label: 'Tidak aktif',
        badge: 'bg-muted text-muted-foreground',
        dot: 'bg-muted-foreground/60',
    },
};

const unitStatusMeta: Record<UnitStatus, { label: string; badge: string }> = {
    available: {
        label: 'Tersedia',
        badge: 'bg-emerald-500/10 text-emerald-600',
    },
    maintenance: {
        label: 'Perawatan',
        badge: 'bg-amber-500/10 text-amber-600',
    },
    inactive: { label: 'Tidak aktif', badge: 'bg-muted text-muted-foreground' },
};

const packageTypeLabel: Record<PackageType, string> = {
    session: 'Sesi',
    membership: 'Keanggotaan',
    entry: 'Harian',
};
const typeOptions = (Object.keys(packageTypeLabel) as PackageType[]).map(
    (value) => ({ value, label: packageTypeLabel[value] }),
);

const dayTypeLabel: Record<DayType, string> = {
    all: 'Semua hari',
    weekday: 'Weekday',
    weekend: 'Weekend',
};
const dayTypeOptions = (Object.keys(dayTypeLabel) as DayType[]).map(
    (value) => ({ value, label: dayTypeLabel[value] }),
);

let ruleUid = 0;
function emptyRule(): PricingRuleInput {
    return {
        _key: ++ruleUid,
        day_type: 'all',
        date_start: '',
        date_end: '',
        start_time: '',
        end_time: '',
        price: '',
        priority: '0',
    };
}

const showForm = ref(false);
const editing = ref<Package | null>(null);
const formKey = ref(0);
const form = ref<{
    type: PackageType;
    duration_minutes: string;
    duration_days: string;
    pricing_rules: PricingRuleInput[];
    trainer_addons: { trainer_id: number; price: string }[];
}>({
    type: 'session',
    duration_minutes: '60',
    duration_days: '30',
    pricing_rules: [emptyRule()],
    trainer_addons: [],
});
const formTitle = computed(() =>
    editing.value ? 'Edit paket' : 'Tambah paket',
);
const formAction = computed(() =>
    editing.value
        ? `/admin/packages/${editing.value.id}`
        : `/admin/sports/${props.sport.id}/packages`,
);
const formMethod = computed(() => (editing.value ? 'put' : 'post'));

const info = computed(() => [
    {
        key: 'has_booking',
        label: 'Booking',
        enabled: props.sport.has_booking,
        value: props.sport.has_booking ? 'Tersedia' : 'Tidak tersedia',
        disabled: false,
    },
    {
        key: 'has_walk_in',
        label: 'Walk-in',
        enabled: props.sport.has_walk_in,
        value: props.sport.has_walk_in ? 'Tersedia' : 'Tidak tersedia',
        disabled: false,
    },
    {
        key: 'has_membership',
        label: 'Membership',
        enabled: props.sport.has_membership,
        value: props.sport.has_membership ? 'Tersedia' : 'Tidak tersedia',
        disabled: false,
    },
    {
        key: 'has_session',
        label: 'Kelas',
        enabled: props.sport.has_session,
        value: props.sport.has_session ? 'Tersedia' : 'Tidak tersedia',
        disabled: false,
    },
]);

const updatingCapability = ref<string | null>(null);
const sportStatusOptions = [
    { value: 'active', label: 'Aktif' },
    { value: 'maintenance', label: 'Maintenance' },
    { value: 'inactive', label: 'Nonaktif' },
];

function updateSportStatus(status: string) {
    if (status === props.sport.status || updatingCapability.value) return;

    updatingCapability.value = 'status';
    router.patch(
        `/admin/sports/${props.sport.id}/capabilities`,
        { capability: 'status', status },
        {
            preserveScroll: true,
            onFinish: () => {
                updatingCapability.value = null;
            },
        },
    );
}

function toggleCapability(item: (typeof info.value)[number]) {
    if (item.disabled || updatingCapability.value) return;

    updatingCapability.value = item.key;
    router.patch(
        `/admin/sports/${props.sport.id}/capabilities`,
        { capability: item.key, enabled: !item.enabled },
        {
            preserveScroll: true,
            onFinish: () => {
                updatingCapability.value = null;
            },
        },
    );
}

function openCreate() {
    editing.value = null;
    form.value = {
        type: 'session',
        duration_minutes: '60',
        duration_days: '30',
        pricing_rules: [emptyRule()],
        trainer_addons: [],
    };
    formKey.value++;
    showForm.value = true;
}

function openEdit(pkg: Package) {
    editing.value = pkg;
    form.value = {
        type: pkg.type,
        duration_minutes: String(pkg.duration_minutes ?? 60),
        duration_days: pkg.duration_days ? String(pkg.duration_days) : '',
        trainer_addons: pkg.trainer_addons.map((addon) => ({ trainer_id: addon.trainer_id, price: String(addon.price) })),
        pricing_rules: pkg.pricing_rules.length
            ? pkg.pricing_rules.map((rule) => ({
                  _key: ++ruleUid,
                  day_type: rule.day_type,
                  date_start: rule.date_start ?? '',
                  date_end: rule.date_end ?? '',
                  start_time: rule.start_time ?? '',
                  end_time: rule.end_time ?? '',
                  price: String(rule.price),
                  priority: String(rule.priority ?? 0),
              }))
            : [emptyRule()],
    };
    formKey.value++;
    showForm.value = true;
}

function handleTrainerAddonToggle(trainerId: number, event: Event) {
    toggleTrainerAddon(trainerId, (event.target as HTMLInputElement).checked);
}

function updateTrainerAddonPrice(trainerId: number, event: Event) {
    const addon = form.value.trainer_addons.find((item) => item.trainer_id === trainerId);
    if (addon) {
        addon.price = (event.target as HTMLInputElement).value;
    }
}

function toggleTrainerAddon(trainerId: number, checked: boolean) {
    if (checked) {
        if (!form.value.trainer_addons.some((addon) => addon.trainer_id === trainerId)) {
            form.value.trainer_addons.push({ trainer_id: trainerId, price: '0' });
        }
        return;
    }

    form.value.trainer_addons = form.value.trainer_addons.filter((addon) => addon.trainer_id !== trainerId);
}

function addRule() {
    form.value.pricing_rules.push(emptyRule());
}

function removeRule(index: number) {
    form.value.pricing_rules.splice(index, 1);
}

function closeForm() {
    showForm.value = false;
    editing.value = null;
}

function removePackage(pkg: Package) {
    if (!window.confirm(`Hapus paket ${pkg.name}?`)) {
        return;
    }

    router.delete(`/admin/packages/${pkg.id}`, { preserveScroll: true });
}


const showTrainerPackageForm = ref(false);
const editingTrainerPackage = ref<TrainerPackage | null>(null);
const trainerPackageForm = useForm({
    name: '',
    sport_id: String(props.sport.id),
    total_sessions: 5,
    duration_days: 30,
    price: '',
    trainer_share_percentage: 0,
    description: '',
    is_active: true,
});
const trainerPackageTitle = computed(() => editingTrainerPackage.value ? 'Edit paket trainer' : 'Tambah paket trainer');

function openTrainerPackageCreate() {
    editingTrainerPackage.value = null;
    trainerPackageForm.reset();
    trainerPackageForm.clearErrors();
    trainerPackageForm.name = '';
    trainerPackageForm.sport_id = String(props.sport.id);
    trainerPackageForm.total_sessions = 5;
    trainerPackageForm.duration_days = 30;
    trainerPackageForm.price = '';
    trainerPackageForm.trainer_share_percentage = 0;
    trainerPackageForm.description = '';
    trainerPackageForm.is_active = true;
    showTrainerPackageForm.value = true;
}
function openTrainerPackageEdit(item: TrainerPackage) {
    editingTrainerPackage.value = item;
    trainerPackageForm.clearErrors();
    trainerPackageForm.name = item.name;
    trainerPackageForm.sport_id = String(props.sport.id);
    trainerPackageForm.total_sessions = item.total_sessions;
    trainerPackageForm.duration_days = item.duration_days;
    trainerPackageForm.price = String(item.price);
    trainerPackageForm.trainer_share_percentage = item.trainer_share_percentage;
    trainerPackageForm.description = item.description ?? '';
    trainerPackageForm.is_active = item.is_active;
    showTrainerPackageForm.value = true;
}
function closeTrainerPackageForm() {
    showTrainerPackageForm.value = false;
    editingTrainerPackage.value = null;
    trainerPackageForm.clearErrors();
}
function saveTrainerPackage() {
    const options = { preserveScroll: true, onSuccess: closeTrainerPackageForm };
    if (editingTrainerPackage.value) {
        trainerPackageForm.put('/admin/trainer-packages/' + editingTrainerPackage.value.id, options);
    } else {
        trainerPackageForm.post('/admin/trainer-packages', options);
    }
}
function removeTrainerPackage(item: TrainerPackage) {
    if (window.confirm('Hapus paket trainer ' + item.name + '?')) {
        router.delete('/admin/trainer-packages/' + item.id, { preserveScroll: true });
    }
}
function formatTrainerPackagePrice(value: number) {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

const showUnitForm = ref(false);
const editingUnit = ref<Unit | null>(null);
const unitFormKey = ref(0);
const unitForm = ref({ status: 'available' });
const unitStatusOptions = [
    { value: 'available', label: 'Tersedia' },
    { value: 'maintenance', label: 'Perawatan' },
    { value: 'inactive', label: 'Tidak aktif' },
];
const unitTypeLabels = computed(() => ({
    court: { singular: 'lapangan', plural: 'lapangan' },
    table: { singular: 'meja', plural: 'meja' },
    area: { singular: 'area', plural: 'area' },
    rink: { singular: 'arena', plural: 'arena' },
    room: { singular: 'ruangan', plural: 'ruangan' },
    bike: { singular: 'sepeda spinning', plural: 'sepeda spinning' },
}[props.sport.unit_type] ?? { singular: 'tipe unit', plural: 'tipe unit' }));
const unitFormTitle = computed(() =>
    editingUnit.value ? `Edit ${unitTypeLabels.value.singular}` : `Tambah ${unitTypeLabels.value.singular}`,
);
const unitFormAction = computed(() =>
    editingUnit.value
        ? `/admin/units/${editingUnit.value.id}`
        : `/admin/sports/${props.sport.id}/units`,
);
const unitFormMethod = computed(() => (editingUnit.value ? 'put' : 'post'));

function openUnitCreate() {
    editingUnit.value = null;
    unitForm.value = { status: 'available' };
    unitFormKey.value++;
    showUnitForm.value = true;
}

function openUnitEdit(unit: Unit) {
    editingUnit.value = unit;
    unitForm.value = { status: unit.status };
    unitFormKey.value++;
    showUnitForm.value = true;
}

function closeUnitForm() {
    showUnitForm.value = false;
    editingUnit.value = null;
}

function removeUnit(unit: Unit) {
    if (!window.confirm(`Hapus ${unitTypeLabels.value.singular} ${unit.name}?`)) {
        return;
    }

    router.delete(`/admin/units/${unit.id}`, { preserveScroll: true });
}

const showDeviceForm = ref(false);
const editingDevice = ref<Device | null>(null);
const deviceFormKey = ref(0);
const deviceForm = ref({ status: 'active', unit_id: 'none', type: 'qrcode' as 'qrcode' | 'faceid', connection_type: 'api' as 'api' | 'mqtt' });
const deviceUnitOptions = computed(() => [
    { value: 'none', label: 'Seluruh olahraga (semua tipe unit)' },
    ...props.sport.units.map((unit) => ({
        value: String(unit.id),
        label: unit.name,
    })),
]);
const deviceStatusOptions = [
    { value: 'active', label: 'Aktif' },
    { value: 'maintenance', label: 'Perawatan' },
    { value: 'inactive', label: 'Tidak aktif' },
];
const deviceTypeOptions = [
    { value: 'qrcode', label: 'QR Code' },
    { value: 'faceid', label: 'Face ID' },
];
const deviceConnectionOptions = [
    { value: 'api', label: 'API' },
    { value: 'mqtt', label: 'MQTT' },
];
const deviceStatusMeta: Record<
    DeviceStatus,
    { label: string; badge: string; dot: string }
> = {
    active: {
        label: 'Aktif',
        badge: 'bg-emerald-500/10 text-emerald-600',
        dot: 'bg-emerald-500',
    },
    maintenance: {
        label: 'Perawatan',
        badge: 'bg-amber-500/10 text-amber-600',
        dot: 'bg-amber-500',
    },
    inactive: {
        label: 'Tidak aktif',
        badge: 'bg-muted text-muted-foreground',
        dot: 'bg-muted-foreground/60',
    },
};
const deviceFormTitle = computed(() =>
    editingDevice.value ? 'Edit perangkat' : 'Tambah perangkat',
);
const deviceFormAction = computed(() =>
    editingDevice.value
        ? `/admin/devices/${editingDevice.value.id}`
        : `/admin/sports/${props.sport.id}/devices`,
);
const deviceFormMethod = computed(() => (editingDevice.value ? 'put' : 'post'));

function openDeviceCreate() {
    editingDevice.value = null;
    deviceForm.value = { status: 'active', unit_id: 'none', type: props.sport.slug === 'gym' ? 'faceid' : 'qrcode', connection_type: 'api' };
    deviceFormKey.value++;
    showDeviceForm.value = true;
}

function openDeviceEdit(device: Device) {
    editingDevice.value = device;
    deviceForm.value = {
        status: device.status,
        unit_id: device.unit_id ? String(device.unit_id) : 'none',
        type: device.type,
        connection_type: device.connection_type ?? (device.mqtt_topic ? 'mqtt' : 'api'),
    };
    deviceFormKey.value++;
    showDeviceForm.value = true;
}

function closeDeviceForm() {
    showDeviceForm.value = false;
    editingDevice.value = null;
}

function removeDevice(device: Device) {
    if (!window.confirm(`Hapus perangkat ${device.name}?`)) {
        return;
    }

    router.delete(`/admin/devices/${device.id}`, { preserveScroll: true });
}

function formatDuration(minutes: number) {
    return minutes % 60 === 0 ? `${minutes / 60} jam` : `${minutes} menit`;
}

function formatDate(value: string | null) {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(new Date(value));
}

function formatIDR(value: number) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

function ruleTiming(rule: PricingRule) {
    const time =
        rule.start_time && rule.end_time
            ? `${rule.start_time}–${rule.end_time}`
            : '';

    return [dayTypeLabel[rule.day_type], time].filter(Boolean).join(' · ');
}

function promoRange(rule: PricingRule) {
    if (!rule.date_start && !rule.date_end) {
        return '';
    }

    return `Promo: ${rule.date_start ?? '…'} s/d ${rule.date_end ?? '…'}`;
}
</script>

<template>
    <Head :title="`Olahraga · ${props.sport.name}`" />
    <div class="space-y-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Detail olahraga"
            :title="props.sport.name"
        >
            <div class="flex w-full items-center gap-2 sm:w-40">
                <span class="shrink-0 text-sm text-muted-foreground sm:hidden">Status</span>
                <FormSelect
                    :model-value="props.sport.status"
                    @update:model-value="updateSportStatus"
                    :options="sportStatusOptions"
                    :disabled="updatingCapability === 'status'"
                    aria-label="Status olahraga"
                />
            </div>
        </PageHeader>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div
                v-for="item in info"
                :key="item.key"
                class="flex items-center justify-between gap-4 rounded-2xl border bg-card p-4 shadow-sm"
            >
                <div class="min-w-0">
                    <div class="font-medium">{{ item.label }}</div>
                    <div class="mt-1 text-sm text-muted-foreground">{{ item.value }}</div>
                </div>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="item.enabled"
                    :aria-label="`Aktifkan atau nonaktifkan ${item.label}`"
                    :disabled="item.disabled || updatingCapability !== null"
                    @click="toggleCapability(item)"
                    class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                    :class="item.enabled ? 'bg-emerald-500' : 'bg-muted-foreground/40'"
                >
                    <span
                        class="inline-block size-5 transform rounded-full bg-white shadow-sm transition-transform duration-200"
                        :class="item.enabled ? 'translate-x-5' : 'translate-x-0.5'"
                    />
                    <span v-if="updatingCapability === item.key" class="sr-only">Menyimpan...</span>
                </button>
            </div>
        </div>

        <div class="w-full overflow-x-auto">
            <div class="inline-flex min-w-max items-center rounded-lg border bg-muted p-1" role="tablist" aria-label="Bagian pengaturan olahraga">
                <button
                    v-for="tab in sportTabs"
                    :key="tab.value"
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === tab.value"
                    @click="activeTab = tab.value"
                    class="rounded-md px-4 py-2 text-sm font-medium transition-all"
                    :class="activeTab === tab.value
                        ? 'bg-background text-foreground shadow-sm'
                        : 'text-muted-foreground hover:text-foreground'"
                >
                    {{ tab.label }}
                </button>
            </div>
        </div>

        <section v-if="props.sport.has_booking && activeTab === 'booking'" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <Clock class="size-4 text-primary" />
                    <h2 class="font-semibold">Master Jam Booking</h2>
                    <span class="text-sm text-muted-foreground">({{ props.sport.booking_time_slots.length }})</span>
                </div>
            </div>
            <p class="text-sm text-muted-foreground">
                Jam operasional untuk booking online dan kasir. Jeda antar-slot mengikuti pengaturan fasilitas ({{ props.sport.turnaround_minutes }} menit).
            </p>
            <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
                <div v-for="(day, index) in bookingSlotsByDay" :key="day.value" class="border-b last:border-b-0">
                    <div class="flex items-center justify-between gap-3 bg-muted/30 px-4 py-3">
                        <div class="flex items-center gap-2">
                            <span class="font-semibold">{{ day.label }}</span>
                            <span class="rounded-full bg-background px-2 py-0.5 text-xs text-muted-foreground">{{ day.slots.length }} rentang</span>
                        </div>
                        <Button size="sm" variant="outline" @click="openBookingSlotCreate(day.value)">
                            <Plus class="mr-1 size-3.5" />Tambah
                        </Button>
                    </div>
                    <div v-if="day.slots.length" class="divide-y">
                        <div v-for="slot in day.slots" :key="slot.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-6 gap-y-2">
                                <div class="min-w-[130px]">
                                    <div class="text-xs text-muted-foreground">Jam operasional</div>
                                    <div class="font-medium tabular-nums">{{ slot.start_time }} – {{ slot.end_time }}</div>
                                </div>
                                <div class="min-w-[130px]">
                                    <div class="text-xs text-muted-foreground">Harga per jam</div>
                                    <div class="font-semibold tabular-nums">{{ formatIDR(slot.price) }}</div>
                                </div>
                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium" :class="slot.is_active ? 'bg-emerald-500/10 text-emerald-600' : 'bg-muted text-muted-foreground'">
                                    {{ slot.is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button variant="ghost" size="icon"><EllipsisVertical class="size-4" /></Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem @click="editBookingSlot(slot)"><Pencil class="mr-2 size-4" />Edit</DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem class="text-destructive focus:text-destructive" @click="removeBookingSlot(slot)"><Trash2 class="mr-2 size-4" />Hapus</DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </div>
                    <div v-else class="px-4 py-4 text-sm text-muted-foreground">
                        Belum ada jam operasional untuk hari {{ day.label }}.
                    </div>
                </div>
            </div>
        </section>

        



        <section v-if="props.sport.has_walk_in && activeTab === 'walk_in'" class="space-y-4">
            <div>
                <h2 class="text-lg font-semibold">Pengaturan Walk-in</h2>
                <p class="text-sm text-muted-foreground">Setiap tarif disimpan terpisah. Promo diprioritaskan saat jamnya bertumpuk dengan Regular.</p>
            </div>
            <section>
                <div v-if="props.sport.units.length" class="grid gap-3 md:grid-cols-2">
                    <article v-for="unit in props.sport.units" :key="unit.id" class="flex items-center gap-4 rounded-xl border bg-card p-4">
                        <div :id="`walk-in-qr-${unit.id}`" class="shrink-0 rounded-lg bg-white p-2">
                            <QrcodeVue :value="unit.walk_in_url" :size="136" level="H" render-as="svg" />
                        </div>
                        <div class="min-w-0 flex-1 space-y-2">
                            <div>
                                <h4 class="truncate font-semibold">{{ props.sport.name }}</h4>
                                <p class="truncate text-sm text-muted-foreground">{{ unit.name }}</p>
                            </div>
                            <p class="text-xs leading-relaxed text-muted-foreground">Scan untuk menjalankan.</p>
                            <Button type="button" size="sm" variant="outline" @click="openWalkInQrModal(unit)">
                                Lihat QR
                            </Button>
                        </div>
                    </article>
                </div>
                <p v-else class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">Tambahkan unit terlebih dahulu untuk membuat QR Code Walk-in.</p>
            </section>
            <div v-if="selectedWalkInQrUnit" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="closeWalkInQrModal">
                <div class="w-full max-w-lg overflow-hidden rounded-2xl border bg-background shadow-2xl">
                    <div class="flex items-center justify-between border-b p-5">
                        <div>
                            <h3 class="font-semibold">{{ props.sport.name }}</h3>
                            <p class="text-sm text-muted-foreground">{{ selectedWalkInQrUnit.name }}</p>
                        </div>
                        <Button type="button" variant="ghost" size="icon" @click="closeWalkInQrModal"><X class="size-4" /></Button>
                    </div>
                    <div class="space-y-4 p-5">
                        <div id="walk-in-qr-modal" class="mx-auto w-fit rounded-xl bg-white p-3">
                            <QrcodeVue :value="selectedWalkInQrUnit.walk_in_url" :size="220" level="H" render-as="svg" />
                        </div>
                        <div class="space-y-2">
                            <Label for="walk-in-qr-url">URL Walk-in</Label>
                            <div class="flex gap-2">
                                <Input id="walk-in-qr-url" :model-value="selectedWalkInQrUnit.walk_in_url" readonly />
                                <Button type="button" variant="outline" size="icon" @click="copyWalkInUrl" :aria-label="walkInQrCopied ? 'URL disalin' : 'Salin URL'">
                                    <Copy class="size-4" />
                                </Button>
                            </div>
                            <p v-if="walkInQrCopied" class="text-xs text-emerald-600">URL disalin.</p>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 border-t p-4">
                        <Button type="button" variant="ghost" @click="closeWalkInQrModal">Tutup</Button>
                        <Button type="button" @click="downloadWalkInQr(selectedWalkInQrUnit)"><Download class="mr-1.5 size-4" /> Download PNG</Button>
                    </div>
                </div>
            </div>
            <div class="overflow-hidden rounded-2xl border bg-card">
                <div v-for="(day, index) in walkInPricingByDay" :key="day.value" class="space-y-3 p-4" :class="index !== walkInPricingByDay.length - 1 ? 'border-b' : ''">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <h3 class="font-semibold">{{ day.label }}</h3>
                            <span class="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">{{ day.rules.length }} tarif</span>
                        </div>
                        <Button size="sm" variant="outline" type="button" @click="openCreateWalkInPricing(day.value)"><Plus class="mr-1.5 size-4" />Tambah tarif</Button>
                    </div>
                    <div v-if="day.rules.length" class="grid gap-2 md:grid-cols-2 xl:grid-cols-3">
                        <div v-for="rule in day.rules" :key="rule.id" class="rounded-xl border bg-muted/20 p-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-md px-2 py-0.5 text-xs font-semibold" :class="rule.pricing_type === 'duration_promo' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : rule.pricing_type === 'promo' ? 'bg-amber-500/10 text-amber-700 dark:text-amber-400' : 'bg-muted text-foreground'">{{ rule.pricing_type === 'duration_promo' ? 'Duration Promo' : rule.pricing_type === 'promo' ? 'Promo Price' : 'Regular Price' }}</span>
                                        <span v-if="rule.pricing_type !== 'duration_promo'" class="text-xs text-muted-foreground">{{ rule.start_time }}–{{ rule.end_time }}</span>
                                        <span v-else class="text-xs text-muted-foreground">{{ rule.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                    </div>
                                    <template v-if="rule.pricing_type === 'duration_promo'">
                                        <p class="mt-2 font-semibold">Diskon {{ rule.discount_type === 'percentage' ? (rule.discount_value + '%') : formatIDR(rule.discount_value ?? 0) }}</p>
                                        <p class="mt-1 text-xs text-muted-foreground">Durasi {{ rule.duration_threshold_minutes }}{{ rule.max_duration_minutes ? '–' + rule.max_duration_minutes : '+' }} menit</p>
                                    </template>
                                    <template v-else>
                                        <p class="mt-2 font-semibold">{{ formatIDR(rule.price ?? 0) }}/jam</p>
                                        <p class="mt-1 text-xs text-muted-foreground">Minimum durasi {{ rule.min_duration_minutes }} menit</p>
                                    </template>
                                </div>
                                <div class="flex shrink-0 items-center">
                                    <Button size="icon" variant="ghost" type="button" aria-label="Edit tarif" @click="editWalkInPricing(rule)"><Pencil class="size-4" /></Button>
                                    <Button size="icon" variant="ghost" type="button" aria-label="Hapus tarif" @click="deleteWalkInPricing(rule)"><Trash2 class="size-4" /></Button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p v-else class="text-sm text-muted-foreground">Belum ada tarif untuk hari ini.</p>
                </div>
            </div>
        </section>

        <div v-if="showWalkInPricingForm" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="cancelEditWalkInPricing">
            <div class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-2xl border bg-background shadow-2xl">
                <div class="flex items-start justify-between border-b p-5">
                    <div>
                        <p class="text-sm font-medium text-primary">Pengaturan Walk-in · {{ bookingDays.find((day) => day.value === walkInPricingForm.day_of_week)?.label }}</p>
                        <h3 class="mt-1 text-xl font-semibold">{{ editingWalkInPricing ? 'Edit tarif' : 'Tambah tarif' }}</h3>
                        <p class="mt-1 text-sm text-muted-foreground">Satu formulir untuk satu jenis tarif.</p>
                    </div>
                    <Button variant="ghost" size="icon" type="button" @click="cancelEditWalkInPricing" :disabled="walkInPricingForm.processing"><X class="size-4" /></Button>
                </div>
                <form class="space-y-5 p-5" @submit.prevent="submitWalkInPricing">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="walk-in-pricing-type">Jenis tarif</Label>
                            <select id="walk-in-pricing-type" v-model="walkInPricingForm.pricing_type" class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" :disabled="walkInPricingForm.processing">
                                <option value="regular">Regular Price</option>
                                <option value="promo">Promo Price</option>
                                <option value="duration_promo">Promo Durasi</option>
                            </select>
                            <p v-if="walkInPricingForm.errors.pricing_type" class="text-xs text-destructive">{{ walkInPricingForm.errors.pricing_type }}</p>
                        </div>
                        <template v-if="walkInPricingForm.pricing_type !== 'duration_promo'">
                            <div class="space-y-1.5">
                                <Label for="walk-in-start">Jam mulai</Label>
                                <Input id="walk-in-start" v-model="walkInPricingForm.start_time" type="time" required :disabled="walkInPricingForm.processing" />
                                <p v-if="walkInPricingForm.errors.start_time" class="text-xs text-destructive">{{ walkInPricingForm.errors.start_time }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <Label for="walk-in-end">Jam selesai</Label>
                                <Input id="walk-in-end" v-model="walkInPricingForm.end_time" type="time" required :disabled="walkInPricingForm.processing" />
                                <p v-if="walkInPricingForm.errors.end_time" class="text-xs text-destructive">{{ walkInPricingForm.errors.end_time }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <Label for="walk-in-price">Harga per jam (Rp)</Label>
                                <Input id="walk-in-price" v-model="walkInPricingForm.price" type="number" min="0" step="1000" inputmode="numeric" placeholder="Contoh: 150000" required :disabled="walkInPricingForm.processing" />
                                <p v-if="walkInPricingForm.errors.price" class="text-xs text-destructive">{{ walkInPricingForm.errors.price }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <Label for="walk-in-min-duration">Minimum durasi tarif (menit)</Label>
                                <Input id="walk-in-min-duration" v-model="walkInPricingForm.min_duration_minutes" type="number" min="1" max="10080" step="1" required :disabled="walkInPricingForm.processing" />
                                <p v-if="walkInPricingForm.errors.min_duration_minutes" class="text-xs text-destructive">{{ walkInPricingForm.errors.min_duration_minutes }}</p>
                                <p class="text-xs text-muted-foreground">Batas minimum berlaku untuk tarif ini saja. Nilai awal 60 menit.</p>
                            </div>
                        </template>
                        <template v-else>
                            <div class="space-y-1.5">
                                <Label for="walk-in-duration-threshold">Minimal durasi untuk promo (menit)</Label>
                                <Input id="walk-in-duration-threshold" v-model="walkInPricingForm.duration_threshold_minutes" type="number" min="1" max="10080" step="1" required :disabled="walkInPricingForm.processing" />
                                <p v-if="walkInPricingForm.errors.duration_threshold_minutes" class="text-xs text-destructive">{{ walkInPricingForm.errors.duration_threshold_minutes }}</p>
                                <p class="text-xs text-muted-foreground">Contoh: 301 menit berarti promo berlaku setelah melewati 5 jam.</p>
                            </div>
                            <div class="space-y-1.5">
                                <Label for="walk-in-max-duration">Maksimal durasi (menit, opsional)</Label>
                                <Input id="walk-in-max-duration" v-model="walkInPricingForm.max_duration_minutes" type="number" min="1" max="10080" step="1" placeholder="Kosongkan jika tanpa batas" :disabled="walkInPricingForm.processing" />
                                <p v-if="walkInPricingForm.errors.max_duration_minutes" class="text-xs text-destructive">{{ walkInPricingForm.errors.max_duration_minutes }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <Label for="walk-in-discount-type">Jenis diskon</Label>
                                <select id="walk-in-discount-type" v-model="walkInPricingForm.discount_type" class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" :disabled="walkInPricingForm.processing">
                                    <option value="percentage">Persentase (%)</option>
                                    <option value="fixed">Potongan nominal (Rp)</option>
                                </select>
                                <p v-if="walkInPricingForm.errors.discount_type" class="text-xs text-destructive">{{ walkInPricingForm.errors.discount_type }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <Label for="walk-in-discount-value">Nilai diskon</Label>
                                <Input id="walk-in-discount-value" v-model="walkInPricingForm.discount_value" type="number" min="0.01" :max="walkInPricingForm.discount_type === 'percentage' ? 100 : undefined" step="0.01" required :disabled="walkInPricingForm.processing" />
                                <p v-if="walkInPricingForm.errors.discount_value" class="text-xs text-destructive">{{ walkInPricingForm.errors.discount_value }}</p>
                            </div>
                            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                                <input v-model="walkInPricingForm.is_active" type="checkbox" class="size-4 accent-primary" />
                                Promo durasi aktif
                            </label>
                        </template>
                    </div>
                    <div class="rounded-lg bg-muted/50 px-3 py-2.5 text-xs text-muted-foreground">{{ walkInPricingForm.pricing_type === 'duration_promo' ? 'Promo durasi berlaku pada hari yang dipilih ketika durasi sewa memenuhi batas. Aturan diskon tersimpan, tetapi belum otomatis diterapkan ke transaksi.' : 'Tarif Promo boleh bertumpuk dengan Regular. Jika keduanya aktif pada jam yang sama, Promo dipilih. Dua tarif dengan jenis sama tidak boleh bertumpuk.' }}</div>
                    <p v-if="walkInPricingForm.errors.day_of_week" class="text-sm text-destructive">{{ walkInPricingForm.errors.day_of_week }}</p>
                    <p v-if="walkInPricingForm.hasErrors" class="text-sm text-destructive">Masih ada isian yang perlu diperbaiki. Periksa pesan validasi pada setiap kolom.</p>
                    <div class="flex justify-end gap-2 border-t pt-4">
                        <Button type="button" variant="ghost" @click="cancelEditWalkInPricing" :disabled="walkInPricingForm.processing">Batal</Button>
                        <Button type="submit" :disabled="walkInPricingForm.processing">{{ walkInPricingForm.processing ? 'Menyimpan...' : editingWalkInPricing ? 'Simpan perubahan' : 'Simpan tarif' }}</Button>
                    </div>
                </form>
            </div>
        </div>

        <section v-if="props.sport.has_membership && activeTab === 'membership'" class="space-y-5">
            <div class="border-b pb-3">
                <h2 class="text-lg font-semibold">Membership</h2>
                <p class="text-sm text-muted-foreground">Pengaturan paket keanggotaan dan paket personal trainer untuk olahraga ini.</p>
            </div>
        <section class="space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <PackageIcon class="size-4 text-primary" />
                    <h2 class="font-semibold">Paket</h2>
                    <span class="text-sm text-muted-foreground"
                        >({{ props.sport.packages.length }})</span
                    >
                </div>
                <Button size="sm" @click="openCreate">
                    <Plus class="mr-2 size-4" />
                    Tambah paket
                </Button>
            </div>

            <div
                v-if="props.sport.packages.length"
                class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3"
            >
                <div
                    v-for="pkg in props.sport.packages"
                    :key="pkg.id"
                    class="flex flex-col gap-3 rounded-2xl border bg-card p-4 shadow-sm transition-shadow hover:shadow-md"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <div
                                class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                            >
                                <PackageIcon class="size-5" />
                            </div>
                            <div class="min-w-0">
                                <div class="truncate font-medium">
                                    {{ pkg.name }}
                                </div>
                                <div
                                    class="mt-0.5 flex items-center gap-1.5 text-xs text-muted-foreground"
                                >
                                    <span>{{
                                        packageTypeLabel[pkg.type]
                                    }}</span>
                                    <template v-if="pkg.duration_minutes > 0">
                                        <span class="text-muted-foreground/40"
                                            >·</span
                                        >
                                        <Clock class="size-3" />
                                        <span>{{
                                            formatDuration(pkg.duration_minutes)
                                        }}</span>
                                    </template>

                                    <template
                                        v-if="
                                            pkg.type === 'membership' &&
                                            pkg.duration_days
                                        "
                                    >
                                        <span class="text-muted-foreground/40"
                                            >·</span
                                        >
                                        <Clock class="size-3" />
                                        <span
                                            >{{ pkg.duration_days }} hari</span
                                        >
                                    </template>
                                </div>
                            </div>
                        </div>
                        <DropdownMenu>
                            <DropdownMenuTrigger :as-child="true">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title="Aksi"
                                    class="hover:bg-primary/10 hover:text-primary"
                                >
                                    <EllipsisVertical class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-40">
                                <DropdownMenuItem @click="openEdit(pkg)">
                                    <Pencil class="size-4" />
                                    Edit
                                </DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    variant="destructive"
                                    @click="removePackage(pkg)"
                                >
                                    <Trash2 class="size-4" />
                                    Hapus
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>

                    <div v-if="pkg.trainer_addons.length" class="space-y-1.5 rounded-xl bg-primary/5 p-3">
                        <div class="text-xs font-semibold text-primary">Trainer Add-on</div>
                        <div v-for="addon in pkg.trainer_addons" :key="addon.trainer_id" class="flex items-center justify-between gap-2 text-sm">
                            <span>{{ addon.trainer_name }}</span>
                            <span class="font-medium">{{ formatIDR(addon.price) }}</span>
                        </div>
                    </div>
                    <div class="mt-auto space-y-1.5 border-t pt-3">
                        <div class="text-xs text-muted-foreground">
                            Aturan harga
                        </div>
                        <template v-if="pkg.pricing_rules.length">
                            <div
                                v-for="rule in pkg.pricing_rules"
                                :key="rule.id"
                                class="flex items-center justify-between gap-2 text-sm"
                            >
                                <span
                                    class="flex items-center gap-1.5 text-muted-foreground"
                                    :title="promoRange(rule)"
                                >
                                    {{ ruleTiming(rule) }}
                                    <span
                                        v-if="rule.date_start || rule.date_end"
                                        class="inline-flex items-center rounded-full bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold text-amber-600"
                                    >
                                        Promo
                                    </span>
                                </span>
                                <span class="font-medium">
                                    {{ formatIDR(rule.price) }}
                                </span>
                            </div>
                        </template>
                        <p v-else class="text-xs text-muted-foreground">
                            Belum ada harga.
                        </p>
                    </div>
                </div>
            </div>

            <div
                v-else
                class="rounded-2xl border bg-card p-8 text-center text-sm text-muted-foreground shadow-sm"
            >
                Belum ada paket pada olahraga ini.
            </div>
        </section>
        <section v-if="props.sport.has_membership" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <PackageIcon class="size-4 text-primary" />
                    <div>
                        <h2 class="font-semibold">Paket Personal Trainer</h2>
                        <p class="text-xs text-muted-foreground">Paket latihan khusus untuk olahraga {{ props.sport.name }}.</p>
                    </div>
                    <span class="text-sm text-muted-foreground">({{ props.sport.trainer_packages.length }})</span>
                </div>
                <Button size="sm" @click="openTrainerPackageCreate"><Plus class="mr-2 size-4" /> Tambah paket trainer</Button>
            </div>
            <div v-if="props.sport.trainer_packages.length" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <article v-for="item in props.sport.trainer_packages" :key="item.id" class="rounded-2xl border bg-card p-4 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="font-semibold">{{ item.name }}</h3>
                            <p class="mt-1 text-xs text-muted-foreground">{{ item.total_sessions }} sesi · {{ item.duration_days }} hari</p>
                        </div>
                        <DropdownMenu>
                            <DropdownMenuTrigger :as-child="true"><Button variant="ghost" size="icon" title="Aksi"><EllipsisVertical class="size-4" /></Button></DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem @click="openTrainerPackageEdit(item)"><Pencil class="size-4" /> Edit</DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem variant="destructive" @click="removeTrainerPackage(item)"><Trash2 class="size-4" /> Hapus</DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                    <p class="mt-3 text-xl font-bold">{{ formatTrainerPackagePrice(item.price) }}</p>
                    <p class="mt-1 text-xs text-muted-foreground">Bagian trainer: {{ Number(item.trainer_share_percentage).toLocaleString('id-ID') }}%</p>
                    <p v-if="item.description" class="mt-3 text-sm text-muted-foreground">{{ item.description }}</p>
                    <span class="mt-3 inline-flex rounded-full px-2.5 py-1 text-xs font-medium" :class="item.is_active ? 'bg-emerald-500/10 text-emerald-600' : 'bg-muted text-muted-foreground'">{{ item.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                </article>
            </div>
            <div v-else class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground">Belum ada paket personal trainer untuk olahraga ini.</div>
        </section>
        </section>

        <section v-if="props.sport.has_session && activeTab === 'session'" class="space-y-3">
            <FacilityClasses :sport-id="props.sport.id" :sport-name="props.sport.name" :classes="props.sport.classes" :trainers="props.sport.trainers" />
        </section>

        <section v-if="activeTab === 'general'" class="space-y-6">
        <section class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <LayoutGrid class="size-4 text-primary" />
                            <h2 class="font-semibold">{{ unitTypeLabels.plural }}</h2>
                            <span class="text-sm text-muted-foreground"
                                >({{ props.sport.units.length }})</span
                            >
                        </div>
                        <Button size="sm" @click="openUnitCreate">
                            <Plus class="mr-2 size-4" />
                            Tambah {{ unitTypeLabels.singular }}
                        </Button>
                    </div>
        
                    <div
                        v-if="props.sport.units.length"
                        class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3"
                    >
                        <div
                            v-for="unit in props.sport.units"
                            :key="unit.id"
                            class="flex items-center justify-between gap-3 rounded-2xl border bg-card p-4 shadow-sm"
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <div class="size-16 shrink-0 overflow-hidden rounded-lg bg-muted">
                                    <img v-if="unit.image" :src="unit.image" :alt="unit.name" class="size-full object-cover" />
                                    <div v-else class="flex size-full items-center justify-center text-primary">
                                        <Building2 class="size-5" />
                                    </div>
                                </div>
                                <div class="min-w-0">
                                    <span class="block truncate font-medium">{{
                                        unit.name
                                    }}</span>
                                    <span class="mt-0.5 block text-xs font-medium text-primary">
                                        {{ unit.capacity ? `${unit.capacity} orang` : 'Kapasitas belum diatur' }}
                                    </span>
                                    <span
                                        v-if="unit.amenities?.length"
                                        class="mt-0.5 block truncate text-xs text-muted-foreground"
                                        >{{ unit.amenities.join(' · ') }}</span
                                    >
                                    <span
                                        v-else
                                        class="mt-0.5 block text-xs text-muted-foreground"
                                        >Tanpa fasilitas</span
                                    >
                                    <span
                                        v-if="unit.price_adjustment"
                                        class="mt-0.5 block text-xs font-medium text-emerald-700"
                                        >+{{ formatIDR(unit.price_adjustment) }}</span
                                    >
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <span
                                    class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium"
                                    :class="unitStatusMeta[unit.status].badge"
                                >
                                    {{ unitStatusMeta[unit.status].label }}
                                </span>
                                <DropdownMenu>
                                    <DropdownMenuTrigger :as-child="true">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title="Aksi"
                                            class="hover:bg-primary/10 hover:text-primary"
                                        >
                                            <EllipsisVertical class="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" class="w-40">
                                        <DropdownMenuItem @click="openUnitEdit(unit)">
                                            <Pencil class="size-4" />
                                            Edit
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            variant="destructive"
                                            @click="removeUnit(unit)"
                                        >
                                            <Trash2 class="size-4" />
                                            Hapus
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>
                    </div>
        
                    <div
                        v-else
                        class="rounded-2xl border bg-card p-8 text-center text-sm text-muted-foreground shadow-sm"
                    >
                        Belum ada {{ unitTypeLabels.singular }} pada olahraga ini.
                    </div>
                </section>
<section class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <Cpu class="size-4 text-primary" />
                            <h2 class="font-semibold">Perangkat</h2>
                            <span class="text-sm text-muted-foreground"
                                >({{ props.sport.devices.length }})</span
                            >
                        </div>
                        <Button size="sm" @click="openDeviceCreate">
                            <Plus class="mr-2 size-4" />
                            Tambah perangkat
                        </Button>
                    </div>
        
                    <div
                        v-if="props.sport.devices.length"
                        class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3"
                    >
                        <div
                            v-for="device in props.sport.devices"
                            :key="device.id"
                            class="flex items-center justify-between gap-3 rounded-2xl border bg-card p-4 shadow-sm"
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <div
                                    class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                >
                                    <Cpu class="size-4" />
                                </div>
                                <div class="min-w-0">
                                    <div class="truncate font-medium">
                                        {{ device.name }}
                                    </div>
                                    <div
                                        class="truncate font-mono text-xs text-muted-foreground"
                                    >
                                        {{ device.device_code || '—' }}
                                    </div>
                                    <div class="truncate text-xs text-muted-foreground">
                                        {{ device.unit_name || 'Semua tipe unit' }}
                                    </div>
                                    <div class="truncate text-xs font-medium text-foreground">
                                        {{ device.type === 'faceid' ? 'Face ID' : 'QR Code' }}
                                    </div>
                                    <div class="truncate text-xs font-medium" :class="device.connection_type === 'mqtt' ? 'text-sky-600' : 'text-emerald-600'">
                                        {{ device.connection_type === 'mqtt' ? 'MQTT' : 'API' }}
                                    </div>
                                    <div
                                        v-if="device.connection_type === 'mqtt' && device.mqtt_topic"
                                        class="truncate font-mono text-xs text-sky-600"
                                    >
                                        {{ device.mqtt_topic }}
                                    </div>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium"
                                    :class="deviceStatusMeta[device.status].badge"
                                >
                                    <span
                                        class="size-1.5 rounded-full"
                                        :class="deviceStatusMeta[device.status].dot"
                                    />
                                    {{ deviceStatusMeta[device.status].label }}
                                </span>
                                <DropdownMenu>
                                    <DropdownMenuTrigger :as-child="true">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title="Aksi"
                                            class="hover:bg-primary/10 hover:text-primary"
                                        >
                                            <EllipsisVertical class="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" class="w-40">
                                        <DropdownMenuItem
                                            @click="openDeviceEdit(device)"
                                        >
                                            <Pencil class="size-4" />
                                            Edit
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            variant="destructive"
                                            @click="removeDevice(device)"
                                        >
                                            <Trash2 class="size-4" />
                                            Hapus
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>
                    </div>
        
                    <div
                        v-else
                        class="rounded-2xl border bg-card p-8 text-center text-sm text-muted-foreground shadow-sm"
                    >
                        Belum ada perangkat pada olahraga ini.
                    </div>
                </section>

                </section>
    </div>

    <div
        v-if="showForm"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        @click.self="closeForm"
    >
        <div
            class="max-h-[90vh] w-full max-w-4xl overflow-y-auto rounded-2xl border bg-background shadow-2xl"
        >
            <div class="flex items-start justify-between border-b p-5">
                <div>
                    <p class="text-sm font-medium text-primary">
                        Manajemen paket
                    </p>
                    <h2 class="mt-1 text-xl font-semibold">{{ formTitle }}</h2>
                </div>
                <Button variant="ghost" size="icon" @click="closeForm"
                    ><X class="size-4"
                /></Button>
            </div>
            <Form
                :key="formKey"
                :action="formAction"
                :method="formMethod"
                class="space-y-5 p-5"
                @success="closeForm"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="package-name">Nama paket</Label>
                        <Input
                            id="package-name"
                            name="name"
                            :default-value="editing?.name"
                            required
                            placeholder="e.g. Paket Bulanan"
                        />
                        <p v-if="errors.name" class="text-xs text-destructive">
                            {{ errors.name }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="package-type">Tipe</Label>
                        <FormSelect
                            id="package-type"
                            v-model="form.type"
                            name="type"
                            :options="typeOptions"
                        />
                        <p v-if="errors.type" class="text-xs text-destructive">
                            {{ errors.type }}
                        </p>
                    </div>
                    <div v-if="form.type === 'session'" class="grid gap-2">
                        <Label for="package-duration">Durasi (menit)</Label>
                        <Input
                            id="package-duration"
                            type="number"
                            name="duration_minutes"
                            :default-value="editing?.duration_minutes ?? 60"
                            required
                            placeholder="60"
                        />
                        <p
                            v-if="errors.duration_minutes"
                            class="text-xs text-destructive"
                        >
                            {{ errors.duration_minutes }}
                        </p>
                    </div>
                    <div v-if="form.type === 'membership'" class="grid gap-2">
                        <Label for="package-duration-days"
                            >Masa aktif (hari)</Label
                        >
                        <Input
                            id="package-duration-days"
                            type="number"
                            min="1"
                            name="duration_days"
                            :default-value="editing?.duration_days ?? 30"
                            required
                            placeholder="30"
                        />
                        <p
                            v-if="errors.duration_days"
                            class="text-xs text-destructive"
                        >
                            {{ errors.duration_days }}
                        </p>
                    </div>
                    <div v-if="form.type === 'session'" class="grid gap-3 sm:col-span-2 rounded-xl border p-4">
                        <div>
                            <Label>Trainer Add-on (opsional)</Label>
                            <p class="mt-1 text-xs text-muted-foreground">Pilih pelatih yang dapat ditambahkan saat booking. Harga berlaku satu kali per booking, bukan per jam.</p>
                        </div>
                        <div v-if="props.sport.trainers.length" class="grid gap-3 sm:grid-cols-2">
                            <div v-for="trainer in props.sport.trainers" :key="trainer.id" class="rounded-lg border p-3">
                                <label class="flex items-center gap-2 text-sm font-medium">
                                    <input
                                        type="checkbox"
                                        :checked="form.trainer_addons.some((addon) => addon.trainer_id === trainer.id)"
                                        @change="handleTrainerAddonToggle(trainer.id, $event)"
                                    />
                                    {{ trainer.name }}
                                    <span v-if="trainer.specialty" class="text-xs font-normal text-muted-foreground">· {{ trainer.specialty }}</span>
                                </label>
                                <div v-if="form.trainer_addons.some((addon) => addon.trainer_id === trainer.id)" class="mt-2 grid gap-1">
                                    <Label :for="`trainer-addon-price-${trainer.id}`" class="text-xs">Biaya add-on per booking</Label>
                                    <input
                                        :id="`trainer-addon-price-${trainer.id}`"
                                        type="number"
                                        min="0"
                                        step="1000"
                                        class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                        :name="`trainer_addons[${form.trainer_addons.findIndex((addon) => addon.trainer_id === trainer.id)}][price]`"
                                        :value="form.trainer_addons.find((addon) => addon.trainer_id === trainer.id)?.price ?? '0'"
                                        @input="updateTrainerAddonPrice(trainer.id, $event)"
                                    />
                                    <input
                                        type="hidden"
                                        :name="`trainer_addons[${form.trainer_addons.findIndex((addon) => addon.trainer_id === trainer.id)}][trainer_id]`"
                                        :value="trainer.id"
                                    />
                                </div>
                            </div>
                        </div>
                        <p v-else class="text-xs text-muted-foreground">Belum ada trainer yang terhubung dengan olahraga ini. Hubungkan trainer melalui menu Trainer terlebih dahulu.</p>
                        <template v-for="(msg, key) in errors" :key="key">
                            <p v-if="String(key).startsWith('trainer_addons')" class="text-xs text-destructive">{{ msg }}</p>
                        </template>
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <Label>Aturan harga</Label>
                                <p class="text-[11px] text-muted-foreground">
                                    Isi rentang tanggal + prioritas untuk promo
                                    (menimpa harga normal saat aktif).
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="addRule"
                            >
                                <Plus class="mr-1.5 size-3.5" />
                                Tambah harga
                            </Button>
                        </div>
                        <div class="space-y-2">
                            <div
                                v-for="(rule, index) in form.pricing_rules"
                                :key="rule._key"
                                class="space-y-2 rounded-lg border p-2.5"
                            >
                                <div class="grid grid-cols-12 items-end gap-2">
                                    <div
                                        class="col-span-12 grid gap-1 sm:col-span-3"
                                    >
                                        <Label class="text-xs">Hari</Label>
                                        <FormSelect
                                            :id="`rule-day-${index}`"
                                            v-model="rule.day_type"
                                            :name="`pricing_rules[${index}][day_type]`"
                                            :options="dayTypeOptions"
                                        />
                                    </div>
                                    <div
                                        class="col-span-6 grid gap-1 sm:col-span-3"
                                    >
                                        <Label class="text-xs">Mulai</Label>
                                        <Input
                                            type="time"
                                            v-model="rule.start_time"
                                            :name="`pricing_rules[${index}][start_time]`"
                                        />
                                    </div>
                                    <div
                                        class="col-span-6 grid gap-1 sm:col-span-3"
                                    >
                                        <Label class="text-xs">Selesai</Label>
                                        <Input
                                            type="time"
                                            v-model="rule.end_time"
                                            :name="`pricing_rules[${index}][end_time]`"
                                        />
                                    </div>
                                    <div
                                        class="col-span-10 grid gap-1 sm:col-span-2"
                                    >
                                        <Label class="text-xs">Harga</Label>
                                        <Input
                                            type="number"
                                            min="0"
                                            step="1000"
                                            v-model="rule.price"
                                            :name="`pricing_rules[${index}][price]`"
                                            placeholder="0"
                                        />
                                    </div>
                                    <div
                                        class="col-span-2 flex justify-end sm:col-span-1"
                                    >
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            class="text-destructive hover:bg-destructive/10"
                                            :disabled="
                                                form.pricing_rules.length === 1
                                            "
                                            @click="removeRule(index)"
                                        >
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </div>
                                </div>
                                <div
                                    class="grid grid-cols-12 items-end gap-2 border-t pt-2"
                                >
                                    <div
                                        class="col-span-6 grid gap-1 sm:col-span-4"
                                    >
                                        <Label class="text-xs">
                                            Promo mulai (opsional)
                                        </Label>
                                        <Input
                                            type="date"
                                            v-model="rule.date_start"
                                            :name="`pricing_rules[${index}][date_start]`"
                                        />
                                    </div>
                                    <div
                                        class="col-span-6 grid gap-1 sm:col-span-4"
                                    >
                                        <Label class="text-xs">
                                            Promo sampai (opsional)
                                        </Label>
                                        <Input
                                            type="date"
                                            v-model="rule.date_end"
                                            :name="`pricing_rules[${index}][date_end]`"
                                        />
                                    </div>
                                    <div
                                        class="col-span-6 grid gap-1 sm:col-span-2"
                                    >
                                        <Label class="text-xs">Prioritas</Label>
                                        <Input
                                            type="number"
                                            v-model="rule.priority"
                                            :name="`pricing_rules[${index}][priority]`"
                                            placeholder="0"
                                        />
                                    </div>
                                    <p
                                        class="col-span-6 text-[11px] leading-tight text-muted-foreground sm:col-span-2"
                                    >
                                        Prioritas lebih tinggi akan dipakai saat
                                        jam &amp; tanggalnya sama.
                                    </p>
                                </div>
                            </div>
                        </div>
                        <template v-for="(msg, key) in errors" :key="key">
                            <p
                                v-if="String(key).startsWith('pricing_rules')"
                                class="text-xs text-destructive"
                            >
                                {{ msg }}
                            </p>
                        </template>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t pt-4">
                    <Button type="button" variant="ghost" @click="closeForm"
                        >Batal</Button
                    >
                    <Button type="submit" :disabled="processing">
                        {{
                            processing
                                ? 'Menyimpan...'
                                : editing
                                  ? 'Simpan perubahan'
                                  : 'Tambah paket'
                        }}
                    </Button>
                </div>
            </Form>
        </div>
    </div>

    <div
        v-if="showBookingSlotForm"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        @click.self="closeBookingSlotForm"
    >
        <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border bg-background shadow-2xl">
            <div class="flex items-start justify-between border-b p-5">
                <div>
                    <p class="text-sm font-medium text-primary">Master jam booking</p>
                    <h2 class="mt-1 text-xl font-semibold">{{ bookingSlotTitle }}</h2>
                </div>
                <Button variant="ghost" size="icon" @click="closeBookingSlotForm"><X class="size-4" /></Button>
            </div>
            <form class="space-y-5 p-5" @submit.prevent="submitBookingSlot">
                <div class="grid gap-4">
                    <div class="grid gap-2">
                        <Label for="booking-day">Hari</Label>
                        <select id="booking-day" v-model="bookingSlotForm.day" @change="applyBookingSlotSuggestion" class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
                            <option v-for="day in bookingDays" :key="day.value" :value="day.value">{{ day.label }}</option>
                        </select>
                        <p v-if="bookingSlotForm.errors.day" class="text-xs text-destructive">{{ bookingSlotForm.errors.day }}</p>
                        <p class="text-xs text-muted-foreground">
                            <template v-if="getBookingSlotSuggestion(bookingSlotForm.day).previousEnd">
                                Saran otomatis: {{ getBookingSlotSuggestion(bookingSlotForm.day).startTime ?? 'Tidak tersedia' }} ({{ getBookingSlotSuggestion(bookingSlotForm.day).previousEnd }} + jeda {{ props.sport.turnaround_minutes }} menit).
                            </template>
                            <template v-else>Belum ada rentang aktif untuk hari ini. Saran awal: 07:00.</template>
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="booking-start">Jam mulai</Label>
                        <Input
                            id="booking-start"
                            v-model="bookingSlotForm.start_time"
                            type="text"
                            inputmode="numeric"
                            maxlength="5"
                            pattern="([01][0-9]|2[0-3]):[0-5][0-9]"
                            placeholder="07:00"
                            autocomplete="off"
                            required
                        />
                        <p v-if="bookingSlotForm.errors.start_time" class="text-xs text-destructive">{{ bookingSlotForm.errors.start_time }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="booking-price">Harga per jam (Rp)</Label>
                        <Input id="booking-price" v-model="bookingSlotForm.price" type="number" min="0" step="1000" placeholder="50000" required />
                        <p v-if="bookingSlotForm.errors.price" class="text-xs text-destructive">{{ bookingSlotForm.errors.price }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="booking-end">Jam selesai</Label>
                        <Input
                            id="booking-end"
                            v-model="bookingSlotForm.end_time"
                            type="text"
                            inputmode="numeric"
                            maxlength="5"
                            pattern="([01][0-9]|2[0-3]):[0-5][0-9]"
                            placeholder="12:00"
                            autocomplete="off"
                            required
                        />
                        <p v-if="bookingSlotForm.errors.end_time" class="text-xs text-destructive">{{ bookingSlotForm.errors.end_time }}</p>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="bookingSlotForm.is_active" type="checkbox" class="size-4 rounded border" />
                        Aktif
                    </label>
                    <p class="text-xs text-muted-foreground">
                        Slot dibuat otomatis berdasarkan durasi paket. Jeda minimal antar-rentang mengikuti pengaturan fasilitas: {{ props.sport.turnaround_minutes }} menit.
                    </p>
                </div>
                <div class="flex justify-end gap-2 border-t pt-4">
                    <Button type="button" variant="ghost" @click="closeBookingSlotForm">Batal</Button>
                    <Button type="submit" :disabled="bookingSlotForm.processing">
                        {{ bookingSlotForm.processing ? 'Menyimpan...' : bookingSlotEditing ? 'Simpan perubahan' : 'Tambah jam' }}
                    </Button>
                </div>
            </form>
        </div>
    </div>

    <div
        v-if="showUnitForm"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        @click.self="closeUnitForm"
    >
        <div
            class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border bg-background shadow-2xl"
        >
            <div class="flex items-start justify-between border-b p-5">
                <div>
                    <p class="text-sm font-medium text-primary">
                        Manajemen {{ unitTypeLabels.singular }}
                    </p>
                    <h2 class="mt-1 text-xl font-semibold">
                        {{ unitFormTitle }}
                    </h2>
                </div>
                <Button variant="ghost" size="icon" @click="closeUnitForm"
                    ><X class="size-4"
                /></Button>
            </div>
            <Form
                :key="unitFormKey"
                :action="unitFormAction"
                :method="unitFormMethod"
                class="space-y-5 p-5"
                @success="closeUnitForm"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="unit-name">Nama {{ unitTypeLabels.singular }}</Label>
                        <Input
                            id="unit-name"
                            name="name"
                            :default-value="editingUnit?.name"
                            required
                             :placeholder="`Contoh: ${unitTypeLabels.singular} 1`"
                        />
                        <p v-if="errors.name" class="text-xs text-destructive">
                            {{ errors.name }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="unit-capacity">Kapasitas maksimal (orang)</Label>
                        <Input
                            id="unit-capacity"
                            name="capacity"
                            type="number"
                            min="1"
                            max="65535"
                            :default-value="editingUnit?.capacity ?? ''"
                            required
                            placeholder="Contoh: 4"
                        />
                        <p v-if="errors.capacity" class="text-xs text-destructive">{{ errors.capacity }}</p>
                        <p class="text-xs text-muted-foreground">Jumlah maksimal orang yang dapat menggunakan {{ unitTypeLabels.singular }} ini.</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="unit-image">Foto {{ unitTypeLabels.singular }}</Label>
                        <input
                            id="unit-image"
                            type="file"
                            name="image"
                            accept="image/*"
                            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-1.5 file:text-sm file:font-medium"
                        />
                        <img
                            v-if="editingUnit?.image"
                            :src="editingUnit.image"
                            :alt="editingUnit.name"
                            class="mt-1 h-28 w-40 rounded-lg border object-cover"
                        />
                        <p v-if="errors.image" class="text-xs text-destructive">{{ errors.image }}</p>
                        <p class="text-xs text-muted-foreground">Opsional. Format gambar JPG, PNG, atau WebP, maksimal 5 MB. Kosongkan saat edit jika tidak ingin mengganti foto.</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="unit-amenities">Fasilitas ruangan</Label>
                        <Input
                            id="unit-amenities"
                            name="amenities"
                            :default-value="editingUnit?.amenities?.join(', ')"
                            placeholder="AC, Free WiFi, Loker"
                        />
                        <p class="text-xs text-muted-foreground">
                            Pisahkan dengan koma.
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="unit-price-adjustment">Tambahan harga</Label>
                        <Input
                            id="unit-price-adjustment"
                            name="price_adjustment"
                            type="number"
                            min="0"
                            step="1000"
                            :default-value="
                                Number(editingUnit?.price_adjustment ?? 0)
                            "
                            placeholder="0"
                        />
                        <p class="text-xs text-muted-foreground">
                            Surcharge per booking untuk {{ unitTypeLabels.singular }} ini (0 jika
                            tidak ada).
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="unit-status">Status</Label>
                        <FormSelect
                            id="unit-status"
                            v-model="unitForm.status"
                            name="status"
                            :options="unitStatusOptions"
                        />
                        <p
                            v-if="errors.status"
                            class="text-xs text-destructive"
                        >
                            {{ errors.status }}
                        </p>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t pt-4">
                    <Button
                        type="button"
                        variant="ghost"
                        @click="closeUnitForm"
                        >Batal</Button
                    >
                    <Button type="submit" :disabled="processing">
                        {{
                            processing
                                ? 'Menyimpan...'
                                : editingUnit
                                  ? 'Simpan perubahan'
                                  : `Tambah ${unitTypeLabels.singular}`
                        }}
                    </Button>
                </div>
            </Form>
        </div>
    </div>

    <div
        v-if="showDeviceForm"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        @click.self="closeDeviceForm"
    >
        <div
            class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border bg-background shadow-2xl"
        >
            <div class="flex items-start justify-between border-b p-5">
                <div>
                    <p class="text-sm font-medium text-primary">
                        Manajemen perangkat
                    </p>
                    <h2 class="mt-1 text-xl font-semibold">
                        {{ deviceFormTitle }}
                    </h2>
                </div>
                <Button variant="ghost" size="icon" @click="closeDeviceForm"
                    ><X class="size-4"
                /></Button>
            </div>
            <Form
                :key="deviceFormKey"
                :action="deviceFormAction"
                :method="deviceFormMethod"
                class="space-y-5 p-5"
                @success="closeDeviceForm"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="device-name">Nama perangkat</Label>
                        <Input
                            id="device-name"
                            name="name"
                            :default-value="editingDevice?.name"
                            required
                            placeholder="e.g. Sensor Pintu"
                        />
                        <p v-if="errors.name" class="text-xs text-destructive">
                            {{ errors.name }}
                        </p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="device-type">Tipe akses</Label>
                            <FormSelect
                                id="device-type"
                                v-model="deviceForm.type"
                                name="type"
                                :options="deviceTypeOptions"
                            />
                            <p
                                v-if="errors.type"
                                class="text-xs text-destructive"
                            >
                                {{ errors.type }}
                            </p>
                        </div>
                        <div class="grid gap-2">
                            <Label for="device-status">Status</Label>
                            <FormSelect
                                id="device-status"
                                v-model="deviceForm.status"
                                name="status"
                                :options="deviceStatusOptions"
                            />
                            <p
                                v-if="errors.status"
                                class="text-xs text-destructive"
                            >
                                {{ errors.status }}
                            </p>
                        </div>
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="device-unit">{{ unitTypeLabels.singular }}</Label>
                        <FormSelect
                            id="device-unit"
                            v-model="deviceForm.unit_id"
                            name="unit_id"
                            :options="deviceUnitOptions"
                        />
                        <p
                            v-if="errors.unit_id"
                            class="text-xs text-destructive"
                        >
                            {{ errors.unit_id }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Pilih {{ unitTypeLabels.singular }} untuk perangkat per-unit, atau
                            biarkan kosong untuk satu perangkat per olahraga.
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="device-code">Kode perangkat</Label>
                        <Input
                            id="device-code"
                            name="device_code"
                            :default-value="editingDevice?.device_code ?? ''"
                            placeholder="e.g. DEV-0001"
                        />
                        <p
                            v-if="errors.device_code"
                            class="text-xs text-destructive"
                        >
                            {{ errors.device_code }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="device-connection-type">Metode komunikasi</Label>
                        <FormSelect
                            id="device-connection-type"
                            v-model="deviceForm.connection_type"
                            name="connection_type"
                            :options="deviceConnectionOptions"
                        />
                        <p v-if="errors.connection_type" class="text-xs text-destructive">
                            {{ errors.connection_type }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            API untuk integrasi melalui endpoint HTTP, atau MQTT untuk komunikasi melalui broker dan topic.
                        </p>
                    </div>
                    <div v-if="deviceForm.connection_type === 'mqtt'" class="grid gap-2 sm:col-span-2">
                        <Label for="device-mqtt-topic">MQTT Topic</Label>
                        <Input
                            id="device-mqtt-topic"
                            name="mqtt_topic"
                            :default-value="editingDevice?.mqtt_topic ?? ''"
                            placeholder="sportcenter/PADEL-01/command"
                        />
                        <p v-if="errors.mqtt_topic" class="text-xs text-destructive">
                            {{ errors.mqtt_topic }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Topic yang digunakan controller untuk mengirim perintah ke perangkat.
                        </p>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t pt-4">
                    <Button
                        type="button"
                        variant="ghost"
                        @click="closeDeviceForm"
                        >Batal</Button
                    >
                    <Button type="submit" :disabled="processing">
                        {{
                            processing
                                ? 'Menyimpan...'
                                : editingDevice
                                  ? 'Simpan perubahan'
                                  : 'Tambah perangkat'
                        }}
                    </Button>
                </div>
            </Form>
        </div>
    </div>
    <div v-if="showTrainerPackageForm" class="fixed inset-0 z-50 flex items-center justify-center bg-black/30 p-4" @click.self="closeTrainerPackageForm">
        <div class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-2xl border bg-background shadow-2xl">
            <div class="flex items-start justify-between border-b p-5">
                <div><p class="text-sm font-medium text-primary">{{ props.sport.name }}</p><h2 class="mt-1 text-xl font-semibold">{{ trainerPackageTitle }}</h2></div>
                <Button variant="ghost" size="icon" @click="closeTrainerPackageForm"><X class="size-4" /></Button>
            </div>
            <form class="space-y-4 p-5" @submit.prevent="saveTrainerPackage">
                <input v-model="trainerPackageForm.sport_id" type="hidden" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2 sm:col-span-2"><Label>Nama paket</Label><Input v-model="trainerPackageForm.name" placeholder="Personal Trainer 10 Sesi" /><p v-if="trainerPackageForm.errors.name" class="text-xs text-destructive">{{ trainerPackageForm.errors.name }}</p></div>
                    <div class="grid gap-2"><Label>Jumlah sesi</Label><Input v-model.number="trainerPackageForm.total_sessions" type="number" min="1" /><p v-if="trainerPackageForm.errors.total_sessions" class="text-xs text-destructive">{{ trainerPackageForm.errors.total_sessions }}</p></div>
                    <div class="grid gap-2"><Label>Masa berlaku (hari)</Label><Input v-model.number="trainerPackageForm.duration_days" type="number" min="1" /><p v-if="trainerPackageForm.errors.duration_days" class="text-xs text-destructive">{{ trainerPackageForm.errors.duration_days }}</p></div>
                    <div class="grid gap-2"><Label>Harga (Rp)</Label><Input v-model="trainerPackageForm.price" type="number" min="0" placeholder="900000" /><p v-if="trainerPackageForm.errors.price" class="text-xs text-destructive">{{ trainerPackageForm.errors.price }}</p></div>
                    <div class="grid gap-2"><Label>Bagian trainer (%)</Label><Input v-model.number="trainerPackageForm.trainer_share_percentage" type="number" min="0" max="100" step="0.01" /><p v-if="trainerPackageForm.errors.trainer_share_percentage" class="text-xs text-destructive">{{ trainerPackageForm.errors.trainer_share_percentage }}</p><p class="text-xs text-muted-foreground">Persentase dari harga paket yang menjadi hak trainer.</p></div>
                    <div class="grid gap-2 sm:col-span-2"><Label>Deskripsi</Label><textarea v-model="trainerPackageForm.description" rows="3" class="w-full rounded-md border bg-background px-3 py-2 text-sm" placeholder="Deskripsi paket..." /><p v-if="trainerPackageForm.errors.description" class="text-xs text-destructive">{{ trainerPackageForm.errors.description }}</p></div>
                    <label v-if="editingTrainerPackage" class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="trainerPackageForm.is_active" type="checkbox" class="size-4" /> Paket aktif dan bisa dijual</label>
                </div>
                <div class="flex justify-end gap-2 border-t pt-4"><Button type="button" variant="ghost" @click="closeTrainerPackageForm">Batal</Button><Button type="submit" :disabled="trainerPackageForm.processing">{{ trainerPackageForm.processing ? 'Menyimpan...' : 'Simpan paket' }}</Button></div>
            </form>
        </div>
    </div>

</template>
