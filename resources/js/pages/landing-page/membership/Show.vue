<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CheckoutBreadcrumbs from '@/components/CheckoutBreadcrumbs.vue';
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
    canPurchase: boolean;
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
        <main class="min-h-screen bg-[#f6f8f3] text-slate-900">
            <header class="relative overflow-hidden [background-image:linear-gradient(rgba(0,4,11,0.82),rgba(0,4,11,0.82)),url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=2000&q=90')] bg-cover bg-center px-4 py-8 text-white sm:px-6 sm:py-10 lg:px-8 lg:py-12">
                <div class="mx-auto w-full max-w-7xl">
                    <h1 class="mb-3 text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">Checkout membership</h1>
                    <CheckoutBreadcrumbs href="/membership#pilih-paket" parent="Membership" current="Pilih paket" />
                </div>
            </header>

            <section class="mx-auto grid w-full max-w-7xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start lg:px-8">
                <div class="space-y-6">
                    <div class="rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] sm:p-7">
                        <div class="flex items-start gap-4">
                            <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#eff7df] text-[#547b00]">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8" cy="10" r="2"/><path d="M6 15c.7-1.3 3.3-1.3 4 0M14 9h4M14 13h4"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-extrabold uppercase tracking-[.15em] text-[#71951c]">Membership terpilih</p>
                                <h1 class="mt-1 text-xl font-extrabold">{{ package.name }}</h1>
                                <p class="mt-1 text-sm text-slate-500">{{ package.sport }} · {{ durationLabel(package.duration_days) }}</p>
                                <p class="mt-3 text-sm leading-6 text-slate-600">{{ package.description }}</p>
                                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                                    <span class="text-sm font-semibold text-slate-500">{{ durationLabel(package.duration_days) }} masa berlaku</span>
                                    <span class="text-xl font-black text-[#294b12]">{{ formatCurrency(package.price) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] sm:p-7">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-xs font-extrabold uppercase tracking-[.15em] text-[#71951c]">Tambahan opsional</p>
                                <h2 class="mt-1 text-xl font-extrabold">Pilih paket personal trainer</h2>
                                <p class="mt-1 text-sm text-slate-500">Mau latihan dengan pendampingan trainer? Tambahkan paket di sini.</p>
                            </div>
                            <span class="text-xs font-semibold text-slate-400">OPSIONAL</span>
                        </div>

                        <div v-if="trainerPackages.length" class="mt-6 grid gap-3 sm:grid-cols-2">
                            <button
                                v-for="trainerPackage in trainerPackages"
                                :key="trainerPackage.id"
                                type="button"
                                :disabled="!canPurchase"
                                class="rounded-2xl border-0 p-4 text-left shadow-sm transition-all duration-200 hover:bg-[#eff5e2] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]"
                                :class="selectedTrainerPackageId === trainerPackage.id ? 'bg-[#e8f3c9]' : 'bg-[#f5f7f0]'"
                                @click="selectedTrainerPackageId = selectedTrainerPackageId === trainerPackage.id ? null : trainerPackage.id; selectedTrainerId = null"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-extrabold">{{ trainerPackage.name }}</p>
                                        <p class="mt-2 text-base font-semibold text-slate-600">{{ trainerPackage.total_sessions }} sesi · {{ durationLabel(trainerPackage.duration_days) }}</p>
                                    </div>
                                    <span class="flex size-5 shrink-0 items-center justify-center text-[10px]" :class="selectedTrainerPackageId === trainerPackage.id ? 'text-[#6f9e00]' : 'text-transparent'">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="size-3.5" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                                    </span>
                                </div>
                                <p class="mt-4 text-lg font-black text-[#426400]">{{ formatCurrency(trainerPackage.price) }}</p>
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
                                    :disabled="!canPurchase"
                                    class="flex items-center gap-3 rounded-2xl border-0 p-3 text-left shadow-sm transition-all duration-200 hover:bg-[#eff5e2] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#a4da01]"
                                    :class="selectedTrainerId === trainer.id ? 'bg-[#e8f3c9]' : 'bg-[#f5f7f0]'"
                                    @click="selectedTrainerId = trainer.id"
                                >
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#edf4e2] text-[#587b12]">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-bold">{{ trainer.name }}</span>
                                        <span class="mt-0.5 block truncate text-xs text-slate-500">{{ trainer.specialty || 'Personal trainer' }}</span>
                                    </span>
                                    <svg v-if="selectedTrainerId === trainer.id" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-5 shrink-0 text-[#6f9e00]" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg>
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

                <aside class="h-fit rounded-2xl border border-slate-100 bg-white p-5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] lg:sticky lg:top-24 sm:p-6">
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
                        v-if="canPurchase && canContinue"
                        :href="checkoutUrl"
                        class="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#a4da01] px-5 py-4 text-sm font-extrabold text-[#10251b] transition hover:-translate-y-0.5 hover:bg-[#b8ec24]"
                    >
                        Lanjutkan pendaftaran <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </Link>
                    <button v-else type="button" disabled class="mt-6 inline-flex w-full cursor-not-allowed items-center justify-center gap-2 rounded-xl bg-slate-200 px-5 py-4 text-sm font-bold text-slate-400">
                        {{ !canPurchase ? 'Pembelian tidak tersedia untuk akun ini' : 'Pilih trainer terlebih dahulu' }}
                    </button>
                    <p v-if="!canPurchase" class="mt-3 text-center text-xs leading-5 text-slate-500">Akun admin dan trainer hanya dapat melihat informasi membership, bukan melakukan pembelian.</p>
                </aside>
            </section>
        </main>
    </PublicLayout>
</template>
