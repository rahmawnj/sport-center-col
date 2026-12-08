<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Participant = { id: number; name: string; status: string; session_date: string };
type Schedule = {
    id: number;
    trainer_id: number | null;
    trainer: string | null;
    day: string;
    start_time: string;
    end_time: string;
    capacity: number | null;
    effective_capacity: number;
    registered_count: number;
    price: number;
    is_active: boolean;
    participants: Participant[];
};
type SportClass = {
    id: number;
    sport_id: number;
    name: string;
    description: string | null;
    duration_minutes: number;
    default_capacity: number;
    is_active: boolean;
    schedules: Schedule[];
};
const props = defineProps<{
    sportId: number;
    sportName: string;
    classes: SportClass[];
    trainers: { id: number; name: string }[];
}>();

const days = [
    { value: 'monday', label: 'Senin', short: 'Sen' },
    { value: 'tuesday', label: 'Selasa', short: 'Sel' },
    { value: 'wednesday', label: 'Rabu', short: 'Rab' },
    { value: 'thursday', label: 'Kamis', short: 'Kam' },
    { value: 'friday', label: 'Jumat', short: 'Jum' },
    { value: 'saturday', label: 'Sabtu', short: 'Sab' },
    { value: 'sunday', label: 'Minggu', short: 'Min' },
];
const selectedDay = ref('monday');
const selectedDayLabel = computed(() => days.find((day) => day.value === selectedDay.value)?.label ?? 'Senin');
const schedulesForDay = (item: SportClass) => item.schedules
    .filter((schedule) => schedule.day === selectedDay.value)
    .sort((a, b) => a.start_time.localeCompare(b.start_time));
const totalSessionsForDay = computed(() => props.classes.reduce(
    (total, item) => total + schedulesForDay(item).length,
    0,
));
const money = (value: number) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
}).format(value);
const timeLabel = (value: string) => value.slice(0, 5);
const groupedParticipants = (participants: Participant[]) => {
    const groups = new Map<string, Participant[]>();
    for (const participant of [...participants].sort((a, b) =>
        a.session_date.localeCompare(b.session_date) || a.name.localeCompare(b.name)
    )) {
        groups.set(participant.session_date, [...(groups.get(participant.session_date) ?? []), participant]);
    }
    return [...groups.entries()].map(([date, people]) => ({ date, people }));
};
const dateLabel = (value: string) => new Date(value + 'T00:00:00').toLocaleDateString('id-ID', {
    weekday: 'long',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});
function endTime(start: string, duration: number) {
    const [hours, minutes] = start.split(':').map(Number);
    const total = hours * 60 + minutes + duration;
    return String(Math.floor(total / 60) % 24).padStart(2, '0') + ':' + String(total % 60).padStart(2, '0');
}

const classDialog = ref(false);
const editingClass = ref<number | null>(null);
const classForm = useForm({
    name: '',
    description: '',
    duration_minutes: '60',
    default_capacity: '10',
    is_active: true,
});
const scheduleDialog = ref(false);
const editingSchedule = ref<number | null>(null);
const scheduleClassId = ref<number | null>(null);
const scheduleForm = useForm({
    trainer_id: '',
    day: 'monday',
    start_time: '08:00',
    end_time: '09:00',
    capacity: '',
    price: '0',
    is_active: true,
});

function openClass(item?: SportClass) {
    editingClass.value = item?.id ?? null;
    classForm.clearErrors();
    classForm.name = item?.name ?? '';
    classForm.description = item?.description ?? '';
    classForm.duration_minutes = String(item?.duration_minutes ?? 60);
    classForm.default_capacity = String(item?.default_capacity ?? 10);
    classForm.is_active = item?.is_active ?? true;
    classDialog.value = true;
}
function saveClass() {
    const options = { preserveScroll: true, onSuccess: () => { classDialog.value = false; } };
    if (editingClass.value) classForm.put('/classes/' + editingClass.value, options);
    else classForm.post('/sports/' + props.sportId + '/classes', options);
}
function removeClass(item: SportClass) {
    if (confirm('Hapus master kelas ' + item.name + '?')) {
        router.delete('/classes/' + item.id, { preserveScroll: true });
    }
}
function openSchedule(item: SportClass, schedule?: Schedule) {
    scheduleClassId.value = item.id;
    editingSchedule.value = schedule?.id ?? null;
    scheduleForm.clearErrors();
    scheduleForm.trainer_id = String(schedule?.trainer_id ?? '');
    scheduleForm.day = schedule?.day ?? selectedDay.value;
    scheduleForm.start_time = schedule?.start_time ?? '08:00';
    scheduleForm.end_time = schedule?.end_time ?? endTime('08:00', item.duration_minutes);
    scheduleForm.capacity = schedule?.capacity == null ? '' : String(schedule.capacity);
    scheduleForm.price = String(schedule?.price ?? 0);
    scheduleForm.is_active = schedule?.is_active ?? true;
    scheduleDialog.value = true;
}
function saveSchedule() {
    const item = props.classes.find((entry) => entry.id === scheduleClassId.value);
    if (!item) return;
    const data = {
        ...scheduleForm.data(),
        trainer_id: scheduleForm.trainer_id || null,
        capacity: scheduleForm.capacity || null,
    };
    const options = { preserveScroll: true, onSuccess: () => { scheduleDialog.value = false; } };
    if (editingSchedule.value) router.put('/class-schedules/' + editingSchedule.value, data, options);
    else router.post('/classes/' + item.id + '/schedules', data, options);
}
function removeSchedule(schedule: Schedule) {
    if (confirm('Hapus jadwal kelas ini?')) {
        router.delete('/class-schedules/' + schedule.id, { preserveScroll: true });
    }
}
function setActive(schedule: Schedule, is_active: boolean) {
    router.put('/class-schedules/' + schedule.id + '/status', { is_active }, { preserveScroll: true });
}
function setAttendance(id: number, status: 'attended' | 'no_show') {
    router.put('/session-participants/' + id + '/attendance', { status }, { preserveScroll: true });
}
</script>

<template>
<section class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-semibold">Sesi Kelas</h2>
            <p class="mt-0.5 text-sm text-muted-foreground">Jadwal rutin mingguan {{ props.sportName }}.</p>
        </div>
        <Button size="sm" @click="openClass()">+ Tambah kelas</Button>
    </div>

    <div class="rounded-xl border bg-card p-3 sm:p-4">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
                <p class="text-sm font-semibold">Jadwal berdasarkan hari</p>
                <p class="text-xs text-muted-foreground">Pilih hari untuk melihat sesi yang tersedia.</p>
            </div>
            <span class="rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                {{ totalSessionsForDay }} sesi
            </span>
        </div>
        <div class="flex gap-1 overflow-x-auto rounded-lg bg-muted p-1">
            <button
                v-for="day in days"
                :key="day.value"
                type="button"
                class="min-w-[58px] flex-1 rounded-md px-2 py-2 text-xs font-medium transition-colors"
                :class="selectedDay === day.value ? 'bg-background text-emerald-700 shadow-sm dark:text-emerald-400' : 'text-muted-foreground hover:text-foreground'"
                @click="selectedDay = day.value"
            >
                <span class="hidden sm:inline">{{ day.label }}</span>
                <span class="sm:hidden">{{ day.short }}</span>
            </button>
        </div>
    </div>

    <div v-if="!classes.length" class="rounded-xl border border-dashed p-8 text-center">
        <p class="font-medium">Belum ada kelas</p>
        <p class="mt-1 text-sm text-muted-foreground">Tambahkan kelas seperti Yoga, Zumba, atau Pilates.</p>
    </div>

    <div v-else class="space-y-4">
        <div v-for="item in classes" :key="item.id" class="overflow-hidden rounded-xl border bg-card">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b bg-muted/20 px-4 py-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="font-semibold">{{ item.name }}</h3>
                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                            :class="item.is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : 'bg-muted text-muted-foreground'">
                            {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        {{ item.duration_minutes }} menit · Kapasitas default {{ item.default_capacity }} peserta
                    </p>
                    <p v-if="item.description" class="mt-1 text-xs text-muted-foreground">{{ item.description }}</p>
                </div>
                <div class="flex shrink-0 gap-1">
                    <Button size="sm" variant="outline" @click="openClass(item)">Edit kelas</Button>
                    <Button size="sm" variant="ghost" class="text-destructive" @click="removeClass(item)">Hapus</Button>
                </div>
            </div>

            <div class="space-y-2 p-3 sm:p-4">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-semibold text-muted-foreground">{{ selectedDayLabel }} · {{ schedulesForDay(item).length }} jadwal</p>
                    <Button size="sm" variant="outline" @click="openSchedule(item)">+ Tambah jadwal</Button>
                </div>

                <div v-if="!schedulesForDay(item).length" class="rounded-lg border border-dashed px-3 py-4 text-center">
                    <p class="text-xs text-muted-foreground">Tidak ada jadwal {{ item.name }} pada hari {{ selectedDayLabel }}.</p>
                </div>

                <div v-else class="grid gap-2 lg:grid-cols-2">
                    <article v-for="schedule in schedulesForDay(item)" :key="schedule.id"
                        class="rounded-lg border p-3"
                        :class="schedule.is_active ? 'border-l-[3px] border-l-emerald-500' : 'border-l-[3px] border-l-muted-foreground opacity-75'">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-lg font-bold tracking-tight tabular-nums">
                                    {{ timeLabel(schedule.start_time) }} <span class="text-muted-foreground">-</span> {{ timeLabel(schedule.end_time) }}
                                </p>
                                <p class="mt-0.5 text-xs text-muted-foreground">{{ schedule.trainer || 'Trainer belum ditentukan' }}</p>
                            </div>
                            <span class="rounded-full px-2 py-1 text-[10px] font-semibold"
                                :class="schedule.is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : 'bg-muted text-muted-foreground'">
                                {{ schedule.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 border-t pt-2 text-xs">
                            <span class="text-muted-foreground">{{ schedule.registered_count }}/{{ schedule.effective_capacity }} peserta</span>
                            <span class="font-semibold">{{ money(schedule.price) }}</span>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-1.5">
                            <Button size="sm" variant="outline" class="h-7 px-2 text-xs" @click="openSchedule(item, schedule)">Edit</Button>
                            <Button size="sm" variant="outline" class="h-7 px-2 text-xs" @click="setActive(schedule, !schedule.is_active)">
                                {{ schedule.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </Button>
                            <Button size="sm" variant="ghost" class="h-7 px-2 text-xs text-destructive" @click="removeSchedule(schedule)">Hapus</Button>
                        </div>
                        <details v-if="schedule.participants.length" class="mt-3 border-t pt-2">
                            <summary class="cursor-pointer text-xs font-medium text-muted-foreground">
                                Lihat {{ schedule.participants.length }} peserta
                            </summary>
                            <div class="mt-2 space-y-2">
                                <div v-for="group in groupedParticipants(schedule.participants)" :key="group.date" class="rounded-md bg-muted/40 p-2">
                                    <p class="mb-1 text-xs font-semibold">{{ dateLabel(group.date) }}</p>
                                    <div v-for="participant in group.people" :key="participant.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 py-2 first:border-0">
                                        <span class="text-xs">{{ participant.name }} · {{ participant.status }}</span>
                                        <div v-if="['confirmed', 'attended', 'no_show'].includes(participant.status)" class="flex gap-1">
                                            <Button size="sm" variant="outline" class="h-6 px-2 text-[10px]" @click="setAttendance(participant.id, 'attended')">Hadir</Button>
                                            <Button size="sm" variant="outline" class="h-6 px-2 text-[10px]" @click="setAttendance(participant.id, 'no_show')">Absen</Button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </details>
                    </article>
                </div>
            </div>
        </div>
    </div>
</section>

<div v-if="classDialog" class="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4" @click.self="classDialog = false">
    <form class="w-full max-w-lg space-y-4 rounded-2xl border bg-background p-6 shadow-xl" @submit.prevent="saveClass">
        <div>
            <h3 class="text-lg font-semibold">{{ editingClass ? 'Edit master kelas' : 'Tambah master kelas' }}</h3>
            <p class="text-sm text-muted-foreground">Olahraga: {{ props.sportName }}</p>
        </div>
        <div class="space-y-1">
            <Label>Nama kelas</Label>
            <Input v-model="classForm.name" required />
            <p v-if="classForm.errors.name" class="text-xs text-destructive">{{ classForm.errors.name }}</p>
        </div>
        <div class="space-y-1">
            <Label>Deskripsi</Label>
            <textarea v-model="classForm.description" rows="3" class="w-full rounded-md border bg-background p-3 text-sm" />
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div class="space-y-1"><Label>Durasi (menit)</Label><Input v-model="classForm.duration_minutes" type="number" min="1" max="600" required /></div>
            <div class="space-y-1"><Label>Kapasitas default</Label><Input v-model="classForm.default_capacity" type="number" min="1" required /></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input v-model="classForm.is_active" type="checkbox" /> Kelas aktif dan bisa dijadwalkan</label>
        <div class="flex justify-end gap-2">
            <Button type="button" variant="outline" @click="classDialog = false">Batal</Button>
            <Button type="submit" :disabled="classForm.processing">Simpan</Button>
        </div>
    </form>
</div>

<div v-if="scheduleDialog" class="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4" @click.self="scheduleDialog = false">
    <form class="w-full max-w-lg space-y-4 rounded-2xl border bg-background p-6 shadow-xl" @submit.prevent="saveSchedule">
        <div>
            <h3 class="text-lg font-semibold">{{ editingSchedule ? 'Edit jadwal rutin' : 'Tambah jadwal rutin' }}</h3>
            <p class="text-sm text-muted-foreground">Jadwal berulang setiap minggu.</p>
        </div>
        <div class="space-y-1">
            <Label>Hari</Label>
            <select v-model="scheduleForm.day" class="h-10 w-full rounded-md border bg-background px-3 text-sm">
                <option v-for="day in days" :key="day.value" :value="day.value">{{ day.label }}</option>
            </select>
            <p v-if="scheduleForm.errors.day" class="text-xs text-destructive">{{ scheduleForm.errors.day }}</p>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div class="space-y-1"><Label>Mulai</Label><Input v-model="scheduleForm.start_time" type="time" required /></div>
            <div class="space-y-1"><Label>Selesai</Label><Input v-model="scheduleForm.end_time" type="time" required /></div>
        </div>
        <div class="space-y-1">
            <Label>Trainer</Label>
            <select v-model="scheduleForm.trainer_id" class="h-10 w-full rounded-md border bg-background px-3 text-sm">
                <option value="">Belum ditentukan</option>
                <option v-for="trainer in trainers" :key="trainer.id" :value="String(trainer.id)">{{ trainer.name }}</option>
            </select>
            <p v-if="scheduleForm.errors.trainer_id" class="text-xs text-destructive">{{ scheduleForm.errors.trainer_id }}</p>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div class="space-y-1"><Label>Kapasitas</Label><Input v-model="scheduleForm.capacity" type="number" min="1" placeholder="Default" /></div>
            <div class="space-y-1"><Label>Harga (Rp)</Label><Input v-model="scheduleForm.price" type="number" min="0" required /></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input v-model="scheduleForm.is_active" type="checkbox" /> Jadwal aktif setiap minggu</label>
        <div class="flex justify-end gap-2">
            <Button type="button" variant="outline" @click="scheduleDialog = false">Batal</Button>
            <Button type="submit" :disabled="scheduleForm.processing">Simpan jadwal</Button>
        </div>
    </form>
</div>
</template>
