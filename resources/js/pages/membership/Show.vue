<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Trainer = {
    id: number;
    name: string;
    specialty: string | null;
};

type TrainerPackage = {
    id: number;
    name: string;
    total_sessions: number;
    duration_days: number;
    price: number;
    description: string | null;
    trainers: Trainer[];
};

type MembershipPackage = {
    id: number;
    name: string;
    duration_days: number;
    sport: string | null;
    sport_slug: string | null;
    price: number | null;
    description: string;
};

const props = defineProps<{
    package: MembershipPackage;
    trainerPackages: TrainerPackage[];
}>();

const selectedTrainerPackageId = ref<number | null>(null);
const selectedTrainerId = ref<number | null>(null);

const selectedTrainerPackage = computed(() =>
    props.trainerPackages.find((item) => item.id === selectedTrainerPackageId.value) ?? null,
);
const selectedTrainer = computed(() =>
    selectedTrainerPackage.value?.trainers.find((item) => item.id === selectedTrainerId.value) ?? null,
);
const totalPrice = computed(() =>
    (props.package.price ?? 0) + (selectedTrainerPackage.value?.price ?? 0),
);
const canContinue = computed(() =>
    props.package.price !== null
    && (!selectedTrainerPackage.value || selectedTrainer.value !== null),
);

const checkoutUrl = computed(() => {
    const params = new URLSearchParams({
        package_id: String(props.package.id),
        payment_method: 'qris',
    });

    if (selectedTrainerPackage.value && selectedTrainer.value) {
        params.set('trainer_package_id', String(selectedTrainerPackage.value.id));
        params.set('trainer_id', String(selectedTrainer.value.id));
    }

    return `/membership/register?${params.toString()}`;
});

const formatCurrency = (value: number | null) => value === null
    ? 'Harga belum tersedia'
    : new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);

const durationLabel = (days: number) => {
    if (days >= 365 && days % 365 === 0) return days / 365 + ' tahun';
    if (days >= 30 && days % 30 === 0) return days / 30 + ' bulan';
    return days + ' hari';
};
</script>

<template>
    <Head :title="package.name + ' — Membership DreamSports'" />
    <PublicLayout>
        <main class="min-h-screen bg-[#f6f8f3] text-[#10251b]">
            <section class="relative overflow-hidden bg-[#071f18] text-white">
                <div class="pointer-events-none absolute -right-24 -top-48 h-[520px] w-[520px] rounded-full border border-[#a4da01]/20 shadow-[0_0_0_65px_rgba(164,218,1,.035),0_0_0_130px_rgba(164,218,1,.025)]"></div>
                <div class="relative mx-auto max-w-7xl px-5 pb-14 pt-10 sm:px-8 sm:pb-16 sm:pt-12">
                    <Link href="/#membership" class="inline-flex items-center gap-2 text-sm font-semibold text-white/65 transition hover:text-[#c5f36b]">
                        <i class="fa-solid fa-arrow-left"></i> Kembali ke membership
                    </Link>
                    <div class="mt-10 grid gap-8 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-end">
                        <div class="max-w-3xl">
                            <div class="inline-flex items-center gap-2 rounded-full border border-[#a4da01]/25 bg-[#a4da01]/10 px-3 py-1.5 text-[11px] font-extrabold uppercase tracking-[.18em] text-[#c5f36b]">
                                <i class="fa-solid fa-dumbbell"></i> {{ package.sport || 'DreamSports' }}
                            </div>
                            <h1 class="mt-5 text-4xl font-black leading-[1.08] tracking-tight sm:text-5xl lg:text-6xl">{{ package.name }}</h1>
                            <p class="mt-5 max-w-2xl text-sm leading-7 text-white/65 sm:text-base">{{ package.description }}</p>
                            <div class="mt-7 flex flex-wrap gap-2.5">
                                <span class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[.06] px-4 py-3 text-sm font-semibold">
                                    <i class="fa-regular fa-calendar text-[#c5f36b]"></i>
                                    {{ durationLabel(package.duration_days) }}
                                </span>
                                <span class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[.06] px-4 py-3 text-sm font-semibold">
                                    <i class="fa-solid fa-shield-halved text-[#c5f36b]"></i>
                                    Akses sesuai masa aktif
                                </span>
                            </div>
                        </div>
                        <div class="rounded-2xl border border-white/10 bg-white/[.06] p-5 backdrop-blur">
                            <p class="text-xs font-bold uppercase tracking-[.15em] text-white/50">Harga membership</p>
                            <p class="mt-2 text-3xl font-black tracking-tight text-[#c5f36b]">{{ formatCurrency(package.price) }}</p>
                            <div class="mt-4 h-px bg-white/10"></div>
                            <div class="mt-4 flex items-center justify-between text-sm">
                                <span class="text-white/55">Durasi</span>
                                <span class="font-bold">{{ durationLabel(package.duration_days) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="mx-auto grid max-w-7xl gap-6 px-5 py-8 sm:px-8 sm:py-10 lg:grid-cols-[minmax(0,1fr)_360px] lg:items-start">
                <div class="space-y-6">
                    <div class="rounded-2xl border border-[#e5eadf] bg-white p-5 shadow-[0_8px_30px_rgba(20,50,30,.04)] sm:p-7">
                        <div class="flex items-start gap-4">
                            <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#eff7df] text-[#547b00]">
                                <i class="fa-solid fa-id-card text-lg"></i>
                            </div>
                            <div>
                                <p class="text-xs font-extrabold uppercase tracking-[.15em] text-[#71951c]">Membership terpilih</p>
                                <h2 class="mt-1 text-xl font-extrabold">{{ package.name }}</h2>
                                <p class="mt-1 text-sm text-slate-500">{{ package.sport }} · {{ durationLabel(package.duration_days) }}</p>
                            </div>
                        </div>
                        <p class="mt-5 border-t border-slate-100 pt-4 text-sm leading-6 text-slate-600">
                            Membership terhubung dengan akun member yang digunakan saat pembelian. Masa aktif dimulai mengikuti antrean aktivasi membership kamu.
                        </p>
                    </div>

                    <div class="rounded-2xl border border-[#e5eadf] bg-white p-5 shadow-[0_8px_30px_rgba(20,50,30,.04)] sm:p-7">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-xs font-extrabold uppercase tracking-[.15em] text-[#71951c]">Tambahan opsional</p>
                                <h2 class="mt-1 text-xl font-extrabold">Pilih paket personal trainer</h2>
                                <p class="mt-1 text-sm text-slate-500">Mau latihan dengan pendampingan trainer? Tambahkan paket di sini.</p>
                            </div>
                            <span class="w-fit rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-500">Opsional</span>
                        </div>

                        <div v-if="trainerPackages.length" class="mt-6 grid gap-3 sm:grid-cols-2">
                            <button
                                v-for="trainerPackage in trainerPackages"
                                :key="trainerPackage.id"
                                type="button"
                                class="rounded-xl border p-4 text-left transition"
                                :class="selectedTrainerPackageId === trainerPackage.id ? 'border-[#6f9e00] bg-[#f5fae9] ring-2 ring-[#a4da01]/25' : 'border-slate-200 bg-white hover:border-[#b6ce83] hover:bg-slate-50'"
                                @click="selectedTrainerPackageId = selectedTrainerPackageId === trainerPackage.id ? null : trainerPackage.id; selectedTrainerId = null"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-extrabold">{{ trainerPackage.name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ trainerPackage.total_sessions }} sesi · {{ durationLabel(trainerPackage.duration_days) }}</p>
                                    </div>
                                    <span class="flex size-5 shrink-0 items-center justify-center rounded-full border text-[10px]" :class="selectedTrainerPackageId === trainerPackage.id ? 'border-[#6f9e00] bg-[#6f9e00] text-white' : 'border-slate-300 text-transparent'">
                                        <i class="fa-solid fa-check"></i>
                                    </span>
                                </div>
                                <p class="mt-4 text-lg font-black text-[#426400]">{{ formatCurrency(trainerPackage.price) }}</p>
                                <p v-if="trainerPackage.description" class="mt-2 text-xs leading-5 text-slate-500">{{ trainerPackage.description }}</p>
                            </button>
                        </div>
                        <div v-else class="mt-5 rounded-xl bg-slate-50 px-4 py-5 text-sm text-slate-500">
                            Belum ada paket personal trainer untuk olahraga ini.
                        </div>

                        <div v-if="selectedTrainerPackage" class="mt-7 border-t border-slate-100 pt-6">
                            <h3 class="font-extrabold">Pilih trainer</h3>
                            <p class="mt-1 text-sm text-slate-500">Pilih trainer yang akan mendampingi sesi latihanmu.</p>
                            <div v-if="selectedTrainerPackage.trainers.length" class="mt-4 grid gap-2 sm:grid-cols-2">
                                <button
                                    v-for="trainer in selectedTrainerPackage.trainers"
                                    :key="trainer.id"
                                    type="button"
                                    class="flex items-center gap-3 rounded-xl border p-3 text-left transition"
                                    :class="selectedTrainerId === trainer.id ? 'border-[#6f9e00] bg-[#f5fae9]' : 'border-slate-200 hover:border-[#b6ce83]'"
                                    @click="selectedTrainerId = trainer.id"
                                >
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#edf4e2] text-[#587b12]">
                                        <i class="fa-solid fa-user"></i>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-bold">{{ trainer.name }}</span>
                                        <span class="mt-0.5 block truncate text-xs text-slate-500">{{ trainer.specialty || 'Personal trainer' }}</span>
                                    </span>
                                    <i v-if="selectedTrainerId === trainer.id" class="fa-solid fa-circle-check text-[#6f9e00]"></i>
                                </button>
                            </div>
                            <p v-else class="mt-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
                                Belum ada trainer aktif yang terhubung dengan olahraga ini.
                            </p>
                            <p v-if="!selectedTrainerId && selectedTrainerPackage.trainers.length" class="mt-3 text-xs font-semibold text-amber-700">
                                Pilih trainer untuk melanjutkan dengan paket personal trainer.
                            </p>
                        </div>
                    </div>
                </div>

                <aside class="lg:sticky lg:top-6">
                    <div class="rounded-2xl border border-[#dfe8d3] bg-white p-5 shadow-[0_12px_35px_rgba(20,50,30,.07)] sm:p-6">
                        <h2 class="text-lg font-extrabold">Ringkasan pembelian</h2>
                        <div class="mt-5 space-y-3 text-sm">
                            <div class="flex items-start justify-between gap-4">
                                <span class="text-slate-500">Membership</span>
                                <span class="text-right font-bold">{{ formatCurrency(package.price) }}</span>
                            </div>
                            <div v-if="selectedTrainerPackage" class="flex items-start justify-between gap-4">
                                <span class="max-w-[55%] text-slate-500">Personal trainer</span>
                                <span class="text-right font-bold">{{ formatCurrency(selectedTrainerPackage.price) }}</span>
                            </div>
                            <div v-if="selectedTrainer" class="flex items-start justify-between gap-4">
                                <span class="text-slate-500">Trainer</span>
                                <span class="text-right font-bold">{{ selectedTrainer.name }}</span>
                            </div>
                        </div>
                        <div class="my-5 h-px bg-slate-100"></div>
                        <div class="flex items-end justify-between gap-3">
                            <span class="text-sm font-semibold text-slate-500">Total</span>
                            <span class="text-2xl font-black tracking-tight text-[#294b12]">{{ formatCurrency(totalPrice) }}</span>
                        </div>
                        <Link
                            v-if="canContinue"
                            :href="checkoutUrl"
                            class="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#a4da01] px-5 py-4 text-sm font-extrabold text-[#10251b] transition hover:-translate-y-0.5 hover:bg-[#b8ec24]"
                        >
                            Lanjutkan pendaftaran <i class="fa-solid fa-arrow-right"></i>
                        </Link>
                        <button v-else type="button" disabled class="mt-6 inline-flex w-full cursor-not-allowed items-center justify-center gap-2 rounded-xl bg-slate-200 px-5 py-4 text-sm font-bold text-slate-400">
                            Pilih trainer terlebih dahulu
                        </button>
                        <p class="mt-3 text-center text-xs leading-5 text-slate-400">Pembayaran dilakukan melalui QRIS pada tahap berikutnya.</p>
                    </div>
                </aside>
            </section>
        </main>
    </PublicLayout>
</template>
