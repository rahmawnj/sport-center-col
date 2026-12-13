<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Trainer = {
    id: number;
    name: string;
    specialty: string | null;
    image: string | null;
    sports: string[];
};

type TrainerPackage = {
    id: number;
    name: string;
    total_sessions: number;
    duration_days: number;
    price: number;
    description: string | null;
    sports: string[];
};

defineProps<{
    trainer: Trainer;
    packages: TrainerPackage[];
}>();

const formatCurrency = (amount: number) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);
</script>

<template>
    <Head :title="`${trainer.name} — Detail Pelatih`">
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="anonymous" />
        <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;500;600;700&display=swap" rel="stylesheet" />
    </Head>

    <PublicLayout>
        <main class="trainer-page min-h-screen bg-[#f5f7f1] text-[#001428]">
            <section class="trainer-hero relative overflow-hidden bg-[#001428] text-white">
                <div class="trainer-hero-glow"></div>
                <div class="relative mx-auto max-w-7xl px-5 pb-16 pt-8 sm:px-7 sm:pb-20 lg:px-10 lg:pb-24">
                    <Link href="/#pelatih" class="inline-flex items-center gap-2 text-sm font-medium text-slate-300 transition hover:text-[#a4da01]">
                        <i class="fa-solid fa-arrow-left"></i>
                        Kembali ke daftar pelatih
                    </Link>

                    <div class="mt-10 grid items-center gap-10 lg:grid-cols-[.85fr_1.15fr] lg:gap-16">
                        <div class="trainer-photo-wrap relative mx-auto w-full max-w-md lg:mx-0">
                            <div class="trainer-photo-frame absolute -inset-3 rounded-[2rem] border border-white/10"></div>
                            <div class="relative aspect-[4/4.3] overflow-hidden rounded-[1.6rem] bg-[#102b40]">
                                <img
                                    v-if="trainer.image"
                                    :src="trainer.image"
                                    :alt="'Foto ' + trainer.name"
                                    class="size-full object-cover"
                                />
                                <div v-else class="grid size-full place-items-center text-8xl text-[#a4da01]">
                                    <i class="fa-solid fa-user-tie"></i>
                                </div>
                                <div class="absolute inset-0 bg-gradient-to-t from-[#001428]/65 via-transparent to-transparent"></div>
                                <div class="absolute bottom-5 left-5 inline-flex items-center gap-2 rounded-full border border-white/15 bg-[#001428]/75 px-4 py-2 text-xs font-semibold text-white backdrop-blur">
                                    <span class="size-2 rounded-full bg-[#a4da01]"></span>
                                    Pelatih Sport Center
                                </div>
                            </div>
                            <div class="absolute -bottom-5 -right-4 -z-0 hidden h-24 w-24 rounded-2xl bg-[#a4da01] sm:block"></div>
                        </div>

                        <div class="relative z-10 lg:py-8">
                            <p class="mb-4 flex items-center gap-3 text-xs font-semibold uppercase tracking-[.24em] text-[#b7e83b]">
                                <span class="h-px w-8 bg-[#a4da01]"></span>
                                Kenali pelatih kami
                            </p>
                            <h1 class="trainer-heading max-w-3xl text-5xl font-semibold leading-[.98] tracking-tight text-white sm:text-6xl lg:text-7xl">
                                {{ trainer.name }}
                            </h1>
                            <p class="mt-5 max-w-xl text-lg leading-8 text-slate-300 sm:text-xl">
                                {{ trainer.specialty || 'Pelatih olahraga profesional' }}
                            </p>

                            <div v-if="trainer.sports.length" class="mt-8">
                                <p class="mb-3 text-xs font-semibold uppercase tracking-[.16em] text-slate-400">Bidang olahraga</p>
                                <div class="flex flex-wrap gap-2">
                                    <span
                                        v-for="sport in trainer.sports"
                                        :key="sport"
                                        class="rounded-full border border-white/15 bg-white/[.06] px-4 py-2 text-sm font-medium text-white"
                                    >
                                        {{ sport }}
                                    </span>
                                </div>
                            </div>

                            <a
                                href="#paket-latihan"
                                class="mt-9 inline-flex items-center gap-3 rounded-full bg-[#a4da01] px-6 py-3.5 text-sm font-semibold text-[#001428] transition hover:-translate-y-0.5 hover:bg-[#b8ec24]"
                            >
                                Lihat paket latihan
                                <i class="fa-solid fa-arrow-down"></i>
                            </a>
                        </div>
                    </div>
                </div>
                <div class="absolute bottom-0 left-0 h-1 w-full bg-gradient-to-r from-transparent via-[#a4da01] to-transparent"></div>
            </section>

            <section id="paket-latihan" class="mx-auto max-w-7xl px-5 py-16 sm:px-7 sm:py-20 lg:px-10 lg:py-24">
                <div class="mb-9 flex flex-col justify-between gap-4 md:flex-row md:items-end">
                    <div class="max-w-2xl">
                        <p class="mb-3 flex items-center gap-3 text-xs font-bold uppercase tracking-[.2em] text-[#789900]">
                            <span class="h-0.5 w-7 bg-[#a4da01]"></span>
                            Program latihan
                        </p>
                        <h2 class="trainer-heading text-4xl font-semibold leading-none tracking-tight text-[#001428] sm:text-5xl">
                            Paket latihan bersama pelatih
                        </h2>
                        <p class="mt-4 max-w-xl text-sm leading-7 text-slate-500 sm:text-base">
                            Pilih program latihan yang sesuai dengan target dan jadwalmu. Pelatih dapat dipilih saat proses booking.
                        </p>
                    </div>
                    <span v-if="packages.length" class="text-sm font-medium text-slate-500">
                        {{ packages.length }} paket tersedia
                    </span>
                </div>

                <div v-if="packages.length" class="grid gap-5 lg:grid-cols-2">
                    <article
                        v-for="(item, index) in packages"
                        :key="item.id"
                        class="trainer-package group relative overflow-hidden rounded-[1.4rem] border border-slate-200/80 bg-white p-6 shadow-[0_8px_30px_rgba(0,20,40,.045)] transition duration-300 hover:-translate-y-1 hover:border-[#c5e879] hover:shadow-[0_18px_42px_rgba(0,20,40,.09)] sm:p-8"
                    >
                        <div class="absolute right-0 top-0 h-28 w-28 translate-x-1/3 -translate-y-1/3 rounded-full bg-[#a4da01]/10 transition duration-300 group-hover:scale-150"></div>
                        <div class="relative">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <span class="text-xs font-bold uppercase tracking-[.16em] text-[#789900]">Program {{ String(index + 1).padStart(2, '0') }}</span>
                                    <h3 class="mt-3 text-2xl font-semibold tracking-tight text-[#001428]">{{ item.name }}</h3>
                                    <p v-if="item.sports.length" class="mt-2 text-sm font-medium text-[#789900]">
                                        {{ item.sports.join(' · ') }}
                                    </p>
                                </div>
                                <span class="shrink-0 rounded-full bg-[#f0f7d9] px-3.5 py-2 text-xs font-bold text-[#587500]">
                                    {{ item.total_sessions }} sesi
                                </span>
                            </div>

                            <p v-if="item.description" class="mt-5 min-h-12 text-sm leading-6 text-slate-500">
                                {{ item.description }}
                            </p>

                            <div class="mt-7 flex flex-col gap-5 border-t border-slate-100 pt-6 sm:flex-row sm:items-end sm:justify-between">
                                <div>
                                    <p class="text-xs font-medium text-slate-400">Durasi program</p>
                                    <p class="mt-1 text-sm font-semibold text-[#001428]">{{ item.duration_days }} hari</p>
                                    <p class="mt-4 text-xs font-medium text-slate-400">Harga paket</p>
                                    <p class="mt-1 text-2xl font-bold tracking-tight text-[#001428]">{{ formatCurrency(item.price) }}</p>
                                </div>
                                <a
                                    href="/membership#pilih-paket"
                                    class="inline-flex items-center justify-center gap-3 rounded-full bg-[#001428] px-5 py-3.5 text-sm font-semibold text-white transition hover:bg-[#12334a]"
                                >
                                    Pilih paket
                                    <i class="fa-solid fa-arrow-right text-[#a4da01] transition group-hover:translate-x-1"></i>
                                </a>
                            </div>
                        </div>
                    </article>
                </div>

                <div v-else class="rounded-[1.4rem] border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                    <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-[#f0f7d9] text-xl text-[#789900]">
                        <i class="fa-solid fa-dumbbell"></i>
                    </div>
                    <h3 class="mt-5 text-lg font-semibold text-[#001428]">Belum ada paket latihan</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500">
                        Saat ini belum ada paket trainer aktif untuk pelatih ini. Silakan cek kembali nanti.
                    </p>
                </div>
            </section>
        </main>
    </PublicLayout>
</template>

<style scoped>
.trainer-heading {
    font-family: 'Barlow Condensed', 'Instrument Sans', sans-serif;
}
.trainer-hero {
    isolation: isolate;
}
.trainer-hero-glow {
    position: absolute;
    top: -18rem;
    right: -10rem;
    z-index: -1;
    width: 48rem;
    height: 48rem;
    border-radius: 9999px;
    background: radial-gradient(circle, rgba(164, 218, 1, .12), transparent 68%);
    pointer-events: none;
}
.trainer-photo-wrap {
    isolation: isolate;
}
@media (prefers-reduced-motion: reduce) {
    .trainer-package,
    .trainer-package * {
        transition-duration: .01ms !important;
    }
}
</style>
