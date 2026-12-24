<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

type PricingRule = {
    price: number;
    day_type: string | null;
    start_time: string | null;
    end_time: string | null;
};

type PackageItem = {
    id: number;
    name: string;
    type: string;
    duration_minutes: number | null;
    duration_days: number | null;
    pricing_rules: PricingRule[];
};

type SportItem = {
    id: number;
    name: string;
    slug: string;
    image: string | null;
    can_book: boolean;
    can_walk_in: boolean;
    current_regular_price: number | null;
    available_units: number;
    unit_label: string;
    packages: PackageItem[];
};

type TrainerItem = {
    id: number;
    name: string;
    specialty: string | null;
    image: string | null;
    sports: string[];
};

type TrainerPackageItem = {
    id: number;
    sport_id: number;
    name: string;
    total_sessions: number;
    duration_days: number;
    price: number;
    description: string | null;
    sports: string[];
    trainers: TrainerItem[];
};


type ClassScheduleItem = {
    id: number;
    day: string;
    start_time: string;
    end_time: string;
    trainer: string | null;
    capacity: number;
    price: number;
};

type ClassItem = {
    id: number;
    name: string;
    description: string | null;
    sport: string | null;
    duration_minutes: number;
    schedules: ClassScheduleItem[];
};

type MembershipPackage = {
    id: number;
    sport_id: number;
    name: string;
    sport: string | null;
    price: number | null;
    duration_days: number;
    description: string;
};

const props = defineProps<{
    sports: SportItem[];
    classes: ClassItem[];
    trainers: TrainerItem[];
    membershipPackages: MembershipPackage[];
    trainerPackages: TrainerPackageItem[];
    stats: {
        sports: number;
        units: number;
        trainers: number;
        membershipPackages: number;
    };
}>();

const featuredSports = computed(() => props.sports);
const page = usePage();
const siteSettings = computed(() => (page.props as any).settings ?? {});

const trainerCarousel = ref<HTMLElement | null>(null);
const centeredTrainerIndex = ref(0);
let trainerHoverDirection = 0;
let trainerHoverTimer: ReturnType<typeof setInterval> | null = null;

const stopTrainerHoverScroll = () => {
    trainerHoverDirection = 0;
    if (trainerHoverTimer) {
        clearInterval(trainerHoverTimer);
        trainerHoverTimer = null;
    }
};

const moveTrainerOneStep = (direction: number) => {
    const carousel = trainerCarousel.value;
    if (!carousel) return;

    const card = carousel.querySelector<HTMLElement>('.trainer-card');
    if (!card) return;

    const gap = Number.parseFloat(getComputedStyle(carousel).columnGap) || 20;
    const distance = card.getBoundingClientRect().width + gap;
    const maxScroll = Math.max(0, carousel.scrollWidth - carousel.clientWidth);
    const target = Math.max(0, Math.min(maxScroll, carousel.scrollLeft + direction * distance));

    if (Math.abs(target - carousel.scrollLeft) > 2) {
        carousel.scrollTo({ left: target, behavior: 'smooth' });
    } else {
        stopTrainerHoverScroll();
    }
};

const updateCenteredTrainer = () => {
    const carousel = trainerCarousel.value;
    if (!carousel) return;

    const center = carousel.getBoundingClientRect().left + carousel.clientWidth / 2;
    const cards = Array.from(carousel.querySelectorAll<HTMLElement>('.trainer-card'));
    let nearestIndex = 0;
    let nearestDistance = Number.POSITIVE_INFINITY;

    cards.forEach((card, index) => {
        const cardCenter = card.getBoundingClientRect().left + card.getBoundingClientRect().width / 2;
        const distance = Math.abs(center - cardCenter);
        if (distance < nearestDistance) {
            nearestDistance = distance;
            nearestIndex = index;
        }
    });

    centeredTrainerIndex.value = nearestIndex;
};

const handleTrainerMouseMove = (event: MouseEvent) => {
    const carousel = trainerCarousel.value;
    if (!carousel || window.matchMedia('(max-width: 640px)').matches) {
        stopTrainerHoverScroll();
        return;
    }

    const bounds = carousel.getBoundingClientRect();
    const edgeZone = Math.min(180, bounds.width * 0.3);
    const nextDirection = event.clientX <= bounds.left + edgeZone
        ? -1
        : event.clientX >= bounds.right - edgeZone
            ? 1
            : 0;

    if (nextDirection !== trainerHoverDirection) {
        stopTrainerHoverScroll();
        trainerHoverDirection = nextDirection;

        if (nextDirection !== 0) {
            moveTrainerOneStep(nextDirection);
            trainerHoverTimer = setInterval(() => moveTrainerOneStep(nextDirection), 720);
        }
    }
};

const scrollTrainers = (direction: number) => {
    stopTrainerHoverScroll();
    moveTrainerOneStep(direction);
};

let trainerAutoplayTimer: ReturnType<typeof setInterval> | null = null;
const stopTrainerAutoplay = () => {
    if (trainerAutoplayTimer) {
        clearInterval(trainerAutoplayTimer);
        trainerAutoplayTimer = null;
    }
};
const startTrainerAutoplay = () => {
    stopTrainerAutoplay();
    if (
        props.trainers.length < 2 ||
        window.matchMedia('(prefers-reduced-motion: reduce)').matches ||
        (trainerCarousel.value && trainerCarousel.value.scrollWidth <= trainerCarousel.value.clientWidth + 1)
    ) return;

    trainerAutoplayTimer = setInterval(() => moveTrainerOneStep(1), 4000);
};

const statsPanel = ref<HTMLElement | null>(null);
const animatedStats = ref({
    sports: 0,
    units: 0,
    trainers: 0,
    membershipPackages: 0,
});
let statsObserver: IntersectionObserver | null = null;
let animationFrame = 0;

const animateStats = () => {
    cancelAnimationFrame(animationFrame);
    const targets = {
        sports: Number(props.stats.sports) || 0,
        units: Number(props.stats.units) || 0,
        trainers: Number(props.stats.trainers) || 0,
        membershipPackages: Number(props.stats.membershipPackages) || 0,
    };

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        animatedStats.value = targets;

        return;
    }

    const duration = 1400;
    const startedAt = performance.now();
    const tick = (now: number) => {
        const progress = Math.min((now - startedAt) / duration, 1);
        const eased = 1 - Math.
        pow(1 - progress, 4);
        animatedStats.value = {
            sports: Math.round(targets.sports * eased),
            units: Math.round(targets.units * eased),
            trainers: Math.round(targets.trainers * eased),
            membershipPackages: Math.round(targets.membershipPackages * eased),
        };

        if (progress < 1) {
animationFrame = requestAnimationFrame(tick);
}
    };

    animationFrame = requestAnimationFrame(tick);
};

onMounted(() => {
    startTrainerAutoplay();
});

onMounted(() => {
    if (!statsPanel.value) return;

    statsObserver = new IntersectionObserver(
        ([entry]) => {
            if (entry.isIntersecting) {
                animateStats();
                statsObserver?.disconnect();
                statsObserver = null;
            }
        },
        { threshold: 0.25 },
    );
    statsObserver.observe(statsPanel.value);
});

onBeforeUnmount(() => {
    statsObserver?.disconnect();
    cancelAnimationFrame(animationFrame);
    stopTrainerAutoplay();
    stopTrainerHoverScroll();
});

const dayLabel = (day: string) => ({
    monday: 'Senin',
    tuesday: 'Selasa',
    wednesday: 'Rabu',
    thursday: 'Kamis',
    friday: 'Jumat',
    saturday: 'Sabtu',
    sunday: 'Minggu',
}[day.toLowerCase()] ?? day);

const formatDuration = (minutes: number) => {
    const hours = Math.floor(minutes / 60);
    const remainingMinutes = minutes % 60;
    if (hours && remainingMinutes) {
return `${hours} jam ${remainingMinutes} menit`;
}

    if (hours) {
return `${hours} jam`;
}

    return `${remainingMinutes} menit`;
};

const formatCurrency = (amount: number | string) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount));

const currentRegularPrice = (sport: SportItem) =>
    sport.current_regular_price !== null ? Number(sport.current_regular_price) : null;

const priceUnit = (sport: SportItem) => {
    switch (sport.slug.toLowerCase()) {
        case 'padel':
        case 'billiard':
            return '/ jam';
        case 'yoga':
        case 'pilates':
            return '/ sesi';
        case 'spinning':
            return '/ masuk';
        case 'ice-skating':
            return '/ jam';
        case 'gym':
            return ' · berbagai paket';
        default:
            return '';
    }
};

const heroImages: Record<string, string> = {
    padel: 'https://images.unsplash.com/photo-1626224583764-f87db24ac4ea?auto=format&fit=crop&w=1100&q=85',
    billiard: 'https://images.unsplash.com/photo-1606925797300-0b35e9d1794e?auto=format&fit=crop&w=1100&q=85',
    gym: 'https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=1100&q=85',
    yoga: 'https://images.unsplash.com/photo-1544367567-0f2fcb009e0b?auto=format&fit=crop&w=1100&q=85',
    pilates: 'https://images.unsplash.com/photo-1518611012118-696072aa579a?auto=format&fit=crop&w=1100&q=85',
    spinning: 'https://images.unsplash.com/photo-1558611848-73f7eb4001a1?auto=format&fit=crop&w=1100&q=85',
    'ice-skating': 'https://images.unsplash.com/photo-1515703407324-5f753afd8be8?auto=format&fit=crop&w=1100&q=85',
};

const sportImage = (sport: SportItem) =>
    sport.image ||
    heroImages[sport.slug.toLowerCase()] ||
    'https://images.unsplash.com/photo-1517649763962-0c623066013b?auto=format&fit=crop&w=900&q=80';


</script>

<template>
    <Head :title="(siteSettings.app_name || '7zone') + ' — Olahraga, Lebih Mudah'">
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="anonymous" />
        <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;500;600;700&display=swap" rel="stylesheet" />
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
    </Head>

    <PublicLayout>
    <div class="dream-home min-h-screen bg-white text-[#001428]">
        <main>
            <section class="hero-section relative overflow-hidden">
                <div class="hero-glow"></div>
                <div class="relative mx-auto grid max-w-7xl items-center gap-10 px-5 py-14 md:py-20 lg:grid-cols-[1.02fr_.98fr] lg:px-8 lg:py-24">
                    <div class="relative z-10">
                        <div class="hero-tagline mb-6 inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-4 py-2 text-xs font-medium uppercase tracking-[.18em]">
                            <span class="h-2 w-2 rounded-full bg-[#a4da01]"></span>
                            {{ siteSettings.app_tagline || 'Waktunya bergerak' }}
                        </div>
                        <h1 class="max-w-2xl text-4xl font-medium leading-[1.08] tracking-tight text-white sm:text-5xl lg:text-7xl">
                            {{ siteSettings.hero_title || 'Olahraga favoritmu. Jadwalmu. Semudah itu.' }}
                        </h1>
                        <p class="mt-6 max-w-xl text-base leading-7 text-slate-300 sm:text-lg">
                            {{ siteSettings.hero_subtitle || 'Temukan lapangan, pilih jadwal, dan mulai bermain. Semua kebutuhan olahragamu dalam satu tempat.' }}
                        </p>
                        <div class="mt-8 flex flex-wrap gap-3">
                            <a href="#olahraga" class="public-action-button inline-flex items-center gap-2 rounded-[15px] border border-white/20 px-7 py-4 font-medium text-white transition hover:bg-white/10">
                                Jelajahi olahraga <i class="fa-solid fa-arrow-down"></i>
                            </a>
                        </div>
                    </div>

                    <div class="hero-visual relative mx-auto w-full max-w-xl">
                        <div class="hero-image-main" :style="{ backgroundImage: siteSettings.hero_image ? 'url(' + siteSettings.hero_image + ')' : undefined }"></div>
                        <div class="hero-image-small"></div>
                        <div class="hero-floating-card">
                            <span class="mb-1 block text-xs font-medium text-slate-500">Pilihan aktivitas</span>
                            <span class="text-lg font-medium text-[#001428]">{{ stats.sports }} olahraga</span>
                            <span class="mt-2 flex items-center gap-2 text-xs font-medium text-slate-500"><span class="h-2 w-2 rounded-full bg-[#a4da01]"></span>Siap untuk jadwal berikutnya</span>
                        </div>
                        <div class="hero-circle-label"><i class="fa-solid fa-bolt"></i><span>LET'S<br />PLAY</span></div>
                    </div>
                </div>
                <div class="hero-bottom-line"></div>
            </section>

            <section class="relative z-10 mx-auto -mt-14 max-w-7xl px-5 lg:px-8 md:-mt-16">
                <div ref="statsPanel" class="stats-panel grid grid-cols-2 rounded-2xl border p-5 shadow-xl md:grid-cols-4 md:px-8 md:py-7">
                    <div class="stat-item">
                        <span class="stat-icon"><i class="fa-solid fa-dumbbell"></i></span>
                        <span class="stat-copy"><span class="stat-number">{{ animatedStats.sports }}</span><span class="stat-label">Jenis olahraga</span></span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-icon"><i class="fa-solid fa-table-tennis-paddle-ball"></i></span>
                        <span class="stat-copy"><span class="stat-number">{{ animatedStats.units }}</span><span class="stat-label">Tipe unit tersedia</span></span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-icon"><i class="fa-solid fa-user-tie"></i></span>
                        <span class="stat-copy"><span class="stat-number">{{ animatedStats.trainers }}</span><span class="stat-label">Pelatih terdaftar</span></span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-icon"><i class="fa-solid fa-id-card"></i></span>
                        <span class="stat-copy"><span class="stat-number">{{ animatedStats.membershipPackages }}</span><span class="stat-label">Paket keanggotaan</span></span>
                    </div>
                </div>
            </section>

            <section id="olahraga" class="mx-auto max-w-7xl px-5 py-20 lg:px-8 lg:py-28">
                <div class="section-heading mb-10 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="section-title">Temukan <span>olahraga favoritmu</span></h2>
                    </div>
                </div>

                <div v-if="featuredSports.length" class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    <article v-for="(sport, index) in featuredSports" :key="sport.id" class="sport-card group overflow-hidden rounded-2xl border border-slate-100 bg-white">
                        <div class="sport-card-image relative">
                            <img :src="sportImage(sport)" :alt="sport.name" loading="lazy" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" />
                            <span class="absolute left-4 top-4 rounded-full bg-[#a4da01] px-3 py-1.5 text-xs font-medium uppercase tracking-wide text-[#001428]">0{{ index + 1 }}</span>
                            <span class="absolute bottom-4 right-4 rounded-full bg-[#001428]/90 px-3 py-2 text-xs font-medium text-white"><i class="fa-solid fa-location-dot mr-1.5 text-[#a4da01]"></i>{{ sport.available_units }} {{ sport.unit_label }}</span>
                        </div>
                        <div class="p-6">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <h3 class="text-xl font-medium">{{ sport.name }}</h3>
                                </div>
                            </div>
                            <div class="mt-6 flex items-end justify-between border-t border-slate-100 pt-5">
                                <div>
                                    <p class="text-xs font-medium text-slate-500">Tarif reguler saat ini</p>
                                    <p class="mt-1 text-lg font-medium text-[#001428]">{{ currentRegularPrice(sport) !== null ? formatCurrency(currentRegularPrice(sport) ?? 0) : 'Tidak tersedia' }}<span v-if="currentRegularPrice(sport) !== null" class="text-xs font-medium text-slate-400"> {{ priceUnit(sport) }}</span></p>
                                </div>
                                <div class="flex flex-wrap items-center justify-end gap-2"><Link v-if="sport.can_book" :href="`/book?sport=${sport.id}`" class="sport-cta-primary inline-flex min-h-11 items-center justify-center gap-2 rounded-[15px] border px-4 py-3 text-sm font-semibold">Booking <i class="fa-solid fa-arrow-right text-xs"></i></Link><Link v-if="sport.can_walk_in" :href="`/walk-in?sport=${sport.id}`" class="sport-cta-secondary inline-flex min-h-11 items-center justify-center gap-2 rounded-[15px] border px-4 py-3 text-sm font-semibold">Walk-in <i class="fa-solid fa-arrow-right text-xs"></i></Link><span v-if="!sport.can_walk_in && !sport.can_book" class="rounded-full bg-slate-100 px-4 py-3 text-xs font-medium text-slate-500">Informasi olahraga</span></div>
                            </div>
                        </div>
                    </article>
                </div>
                <div v-else class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500">Olahraga belum tersedia. Silakan cek kembali nanti.</div>
            </section>

            <section v-if="trainers.length" id="pelatih" class="trainer-section relative overflow-hidden">
                <div class="w-full py-20 lg:py-24">
                    <div class="mx-auto mb-10 flex max-w-7xl flex-col gap-5 px-5 sm:flex-row sm:items-end sm:justify-between lg:px-8">
                        <div>
                            <p class="section-kicker">Berlatih bersama ahlinya</p>
                            <h2 class="section-title">Kenalan dengan <span>pelatih kami</span></h2>
                            <p class="mt-3 max-w-xl text-slate-500">Temukan dukungan latihan dari pelatih yang terdaftar di pusat olahraga kami.</p>
                        </div>
                        <div v-if="trainers.length > 1" class="flex shrink-0 items-center gap-2">
                            <button type="button" aria-label="Pelatih sebelumnya" class="trainer-carousel-control" @click="scrollTrainers(-1)">
                                <i class="fa-solid fa-arrow-left"></i>
                            </button>
                            <button type="button" aria-label="Pelatih berikutnya" class="trainer-carousel-control" @click="scrollTrainers(1)">
                                <i class="fa-solid fa-arrow-right"></i>
                            </button>
                        </div>
                    </div>
                    <div ref="trainerCarousel" class="trainer-carousel" @mousemove="handleTrainerMouseMove" @scroll.passive="updateCenteredTrainer" @mouseenter="stopTrainerAutoplay" @mouseleave="stopTrainerHoverScroll(); startTrainerAutoplay()" @focusin="stopTrainerAutoplay" @focusout="startTrainerAutoplay()">
                        <article v-for="(trainer, index) in trainers" :key="trainer.id" :class="{ 'is-centered': index === centeredTrainerIndex }" class="trainer-card group block w-full shrink-0 overflow-hidden rounded-3xl bg-white shadow-[0_10px_28px_rgba(0,20,40,0.08)] focus:outline-none focus:ring-2 focus:ring-[#a4da01]">
                            <div class="trainer-avatar relative flex flex-col items-start justify-end p-5" :class="'trainer-avatar-' + (index % 4)">
                                <span class="absolute left-4 top-4 z-10 rounded-full border border-white/70 bg-white px-3 py-1.5 text-[10px] font-medium uppercase tracking-[.16em] text-[#001428] shadow-sm">Personal trainer</span>
                                <div class="absolute inset-0">
                                    <img v-if="trainer.image" :src="trainer.image" :alt="'Foto ' + trainer.name" class="size-full object-cover transition-transform duration-500 ease-out group-hover:scale-[1.03]" />
                                    <div v-else class="trainer-avatar-icon absolute inset-0 grid place-items-center text-7xl text-[#001428]/70 transition-transform duration-500 ease-out group-hover:scale-[1.03]">
                                        <i class="fa-solid fa-user-tie"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="p-4">
                                <p class="text-[10px] font-medium uppercase tracking-[.16em] text-[#789900]">Personal trainer</p>
                                <h3 class="mt-1 truncate text-lg font-medium tracking-tight text-[#001428]">{{ trainer.name }}</h3>
                                <div v-if="trainer.sports?.length" class="mt-3 flex min-h-10 flex-wrap content-start gap-1.5">
                                    <span v-for="sport in trainer.sports.slice(0, 3)" :key="sport" class="rounded-full bg-lime-50 px-2.5 py-1 text-[11px] font-medium text-lime-900">{{ sport }}</span>
                                    <span v-if="trainer.sports.length > 3" class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-600">+{{ trainer.sports.length - 3 }}</span>
                                </div>
                                <p v-else class="mt-3 min-h-10 text-xs text-slate-400">Spesialisasi olahraga segera diperbarui.</p>
                                </div>
                        </article>
                    </div>
                </div>
            </section>

            <section v-if="membershipPackages.length" id="membership" class="mx-auto max-w-7xl px-5 py-20 lg:px-8 lg:py-24">
                <div class="mb-10 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="section-title">Pilih <span>paket membership</span></h2>
                    </div>
                </div>
                <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    <article v-for="(item, index) in membershipPackages" :key="item.id" class="membership-buy-card group relative flex h-full flex-col overflow-hidden rounded-3xl bg-white shadow-[0_16px_45px_rgba(0,20,40,.09)] transition duration-300 hover:-translate-y-2 hover:shadow-[0_26px_60px_rgba(0,20,40,.16)]">
                        <div class="membership-buy-card-top relative overflow-hidden bg-[#001428] px-6 pb-7 pt-6 text-white">
                            <div class="membership-card-orbit"></div>
                            <div class="relative z-10 flex items-center justify-between gap-3">
                                <span class="membership-label inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1.5 text-xs font-semibold uppercase tracking-[.14em]"><i class="fa-solid fa-crown"></i> Membership</span>
                                <span class="text-xs font-semibold tracking-[.16em] text-white/45">{{ String(index + 1).padStart(2, '0') }}</span>
                            </div>
                            <p class="membership-sport-label relative z-10 mt-7 text-xs font-semibold uppercase tracking-[.2em] text-white/55">Akses olahraga</p>
                            <h3 class="membership-sport-name relative z-10 mt-1 break-words text-3xl font-bold leading-none tracking-tight sm:text-4xl">{{ item.sport || 'Sport Center' }}</h3>
                            <p class="relative z-10 mt-3 text-base font-medium text-white">{{ item.name }}</p>
                        </div>
                        <div class="flex flex-1 flex-col p-6">
                            <div class="membership-price-panel mt-5 flex items-end justify-between gap-3 rounded-2xl p-4">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Harga membership</p>
                                    <p class="mt-1 text-2xl font-bold tracking-tight text-[#001428]">{{ formatCurrency(item.price ?? 0) }}</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-xs text-slate-500">Masa aktif</p>
                                    <p class="membership-duration mt-1 text-lg font-bold">{{ item.duration_days }} hari</p>
                                </div>
                            </div>
                            <div class="mt-auto pt-6">
                                <Link :href="`/membership/${item.id}`" class="membership-buy-cta inline-flex w-full items-center justify-center gap-2 rounded-2xl px-5 py-4 text-sm font-bold transition focus:outline-none focus:ring-2 focus:ring-offset-2">
                                    Beli Membership
                                </Link>
                            </div>
                        </div>
                    </article>
                </div>
            </section>


            <section v-if="classes.length" id="kelas" class="class-section">
                <div class="mx-auto max-w-7xl px-5 py-20 lg:px-8 lg:py-24">
                    <div class="mb-10 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h2 class="section-title">Ikuti <span>kelas olahraga</span></h2>
                        </div>
                        <Link href="/kelas" class="inline-flex items-center gap-2 self-start text-sm font-medium text-[#001428] transition hover:text-[#729700] sm:self-auto">
                            Lihat semua kelas <i class="fa-solid fa-arrow-right"></i>
                        </Link>
                    </div>

                    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                        <article v-for="(item, index) in classes" :key="item.id" class="overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
                            <div class="flex items-start justify-between gap-4 bg-[#001428] p-6 text-white">
                                <div>
                                    <span class="class-category-badge inline-flex rounded-full px-3 py-1.5 text-xs font-medium"><i class="fa-solid fa-calendar-days mr-1"></i> Kelas · {{ item.sport || 'Sport Center' }}</span>
                                    <h3 class="mt-4 text-xl font-medium">{{ item.name }}</h3>
                                    <p class="mt-2 text-sm leading-6 text-slate-300">{{ item.description || 'Kelas olahraga bersama instruktur.' }}</p>
                                </div>
                                <span class="class-icon grid size-10 shrink-0 place-items-center rounded-xl bg-white/10">
                                    <i :class="index % 2 === 0 ? 'fa-solid fa-dumbbell' : 'fa-solid fa-heart-pulse'"></i>
                                </span>
                            </div>
                            <div class="p-6">
                                <div class="mb-4 flex items-center justify-between gap-3">
                                    <p class="text-sm font-medium text-[#001428]">Jadwal kelas</p>
                                    <span class="class-schedule-count rounded-full px-3 py-1 text-xs font-medium">{{ item.schedules.length }} jadwal</span>
                                </div>
                                <div class="space-y-2">
                                    <div v-for="schedule in item.schedules.slice(0, 2)" :key="schedule.id" class="class-schedule-row flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-xl px-3 py-2.5 text-sm">
                                        <span class="font-medium text-slate-700">{{ dayLabel(schedule.day) }} · {{ schedule.start_time }}–{{ schedule.end_time }}</span>
                                        <span class="font-medium text-[#001428]">{{ formatCurrency(schedule.price) }}</span>
                                    </div>
                                    <p v-if="item.schedules.length > 2" class="px-1 text-xs font-medium text-slate-500">+{{ item.schedules.length - 2 }} jadwal lainnya</p>
                                </div>
                                <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                                    <p class="text-xs text-slate-500">Durasi <span class="font-medium text-[#001428]">{{ formatDuration(item.duration_minutes) }}</span></p>
                                    <Link href="/kelas" class="class-choose-cta inline-flex items-center gap-2 rounded-full px-5 py-3 text-sm font-medium transition">
                                        Pilih kelas <i class="fa-solid fa-arrow-right"></i>
                                    </Link>
                                </div>
                            </div>
                        </article>
                    </div>
                </div>
            </section>



            <section class="cta-section relative overflow-hidden px-5 py-20 lg:px-8 lg:py-28">
                <div class="cta-strip mx-auto flex max-w-7xl flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="section-kicker">Mulai dari sekarang</p>
                        <h2 class="mt-2 text-2xl font-medium text-white sm:text-3xl">Siap untuk pertandingan berikutnya?</h2>
                        <p class="mt-2 text-sm text-white/80">Pilih olahraga dan amankan jadwal bermainmu.</p>
                    </div>
                    <a href="#olahraga" class="btn-lime inline-flex shrink-0 items-center justify-center gap-3 rounded-full px-7 py-4 font-medium">Pilih olahraga <i class="fa-solid fa-arrow-right"></i></a>
                </div>
            </section>
        </main>
    </div>
    </PublicLayout>
</template>

<style scoped>
.dream-home { --lime: var(--sport-primary, #2596be); --navy: #001428; font-family: 'Barlow Condensed', 'Arial Narrow', ui-sans-serif, sans-serif; }
.btn-lime { border-radius: 15px; background: var(--lime); color: var(--navy); transition: transform .2s ease, background .2s ease; }
.dream-home .bg-\[\#a4da01\] { background-color: var(--lime) !important; }
.dream-home .text-\[\#a4da01\] { color: var(--lime) !important; }
.dream-home .bg-lime-50 { background-color: color-mix(in srgb, var(--lime) 10%, white) !important; }
.dream-home .text-lime-900 { color: color-mix(in srgb, var(--lime) 75%, #001428) !important; }
.dream-home button, .dream-home .public-action-button, .dream-home a[class*="px-"][class*="py-"] { border-radius: 15px !important; }
.btn-lime:hover { background: #b8ec24; transform: translateY(-2px); }
.sport-cta-primary { border-color: var(--lime); background: var(--lime); color: var(--navy); transition: background .2s ease, transform .2s ease, box-shadow .2s ease; }
.sport-cta-primary:hover { background: #b8ec24; transform: translateY(-2px); box-shadow: 0 6px 16px rgba(164,218,1,.24); }
.sport-cta-secondary { border-color: #000; background: #000; color: #fff; transition: background .2s ease, transform .2s ease, box-shadow .2s ease; }
.sport-cta-secondary:hover { border-color: #262626; background: #262626; color: #fff; transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0,0,0,.18); }
.brand-mark { display: grid; width: 38px; height: 38px; place-items: center; border-radius: 12px; background: var(--lime); color: var(--navy); font-size: 18px; }
.nav-link { position: relative; padding: 10px 0; transition: color .2s ease; }
.nav-link:hover { color: #729700; }
.nav-link::after { position: absolute; right: 0; bottom: 2px; left: 0; height: 2px; background: var(--lime); content: ''; transform: scaleX(0); transform-origin: left; transition: transform .2s ease; }
.nav-link:hover::after { transform: scaleX(1); }
.hero-section { background: var(--navy); }
.hero-tagline { color: var(--lime); }
.hero-glow { position: absolute; top: -240px; right: -130px; width: 660px; height: 660px; border: 1px solid rgba(164,218,1,.16); border-radius: 50%; box-shadow: 0 0 0 65px rgba(164,218,1,.035), 0 0 0 130px rgba(164,218,1,.025); }
.hero-visual { min-height: 440px; }
.hero-image-main { position: absolute; top: 0; right: 2%; width: 78%; height: 390px; border: 8px solid rgba(255,255,255,.08); border-radius: 180px 180px 28px 28px; background: linear-gradient(180deg, rgba(0,20,40,.05), rgba(0,20,40,.25)), url('https://images.unsplash.com/photo-1626224583764-f87db24ac4ea?auto=format&fit=crop&w=1100&q=85') center/cover; box-shadow: 0 28px 60px rgba(0,0,0,.22); }
.hero-image-small { position: absolute; bottom: 4px; left: 0; width: 42%; height: 185px; border: 7px solid var(--navy); border-radius: 24px; background: url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=700&q=85') center/cover; }
.hero-floating-card { position: absolute; right: 0; bottom: 34px; display: flex; flex-direction: column; min-width: 220px; border-radius: 18px; background: white; padding: 18px 22px; box-shadow: 0 18px 45px rgba(0,0,0,.2); }
.hero-circle-label { position: absolute; top: 34px; left: 0; display: flex; width: 84px; height: 84px; flex-direction: column; align-items: center; justify-content: center; gap: 4px; border-radius: 50%; background: var(--lime); color: var(--navy); font-size: 10px; font-weight: 700; letter-spacing: .12em; transform: rotate(-12deg); }
.hero-circle-label i { font-size: 22px; }
.hero-bottom-line { position: absolute; right: 0; bottom: 0; left: 0; height: 5px; background: linear-gradient(90deg, transparent, var(--lime), transparent); opacity: .8; }
.stats-panel { background: var(--lime); border-color: var(--lime); box-shadow: 0 18px 48px rgba(0,20,40,.16); }
.stat-item { position: relative; display: flex; min-width: 0; align-items: center; justify-content: center; gap: 13px; padding: 8px 16px; }
.stat-item:not(:last-child)::after { position: absolute; top: 12%; right: 0; width: 1px; height: 76%; background: rgba(0,20,40,.28); content: ''; }
.stat-icon { display: grid; width: 42px; height: 42px; flex: 0 0 42px; place-items: center; border-radius: 13px; background: rgba(0,20,40,.10); color: var(--navy); font-size: 19px; }
.stat-copy { display: flex; min-width: 0; flex-direction: column; gap: 4px; }
.stat-number { color: var(--navy); font-size: 27px; font-weight: 700; line-height: 1; letter-spacing: -.035em; }
.stat-label { color: var(--navy); font-size: 16px; font-weight: 600; line-height: 1.25; }
.section-kicker { color: #789900; font-size: 11px; font-weight: 700; letter-spacing: .2em; text-transform: uppercase; }
.cta-section .section-kicker { color: #ffffff !important; }
.section-title { margin-top: 10px; color: var(--navy); font-size: clamp(28px, 3vw, 40px); font-weight: 700; line-height: 1.16; letter-spacing: -.04em; }
.section-title span { color: var(--lime); }
.sport-card { box-shadow: 0 12px 35px rgba(0,20,40,.035); transition: transform .25s ease, box-shadow .25s ease; }
.sport-card:hover { transform: translateY(-6px); box-shadow: 0 24px 50px rgba(0,20,40,.11); }
.sport-card-image { height: 245px; overflow: hidden; background: #e9eee1; }
.sport-icon { display: grid; width: 38px; height: 38px; flex-shrink: 0; place-items: center; border-radius: 50%; background: #f2f7df; color: #6e9000; }
.trainer-carousel {
    display: flex;
    gap: 20px;
    overflow-x: auto;
    padding: 12px 10px 24px;
    scroll-behavior: auto;
    scroll-snap-type: none;
    scrollbar-width: none;
    -ms-overflow-style: none;
}
.trainer-carousel::-webkit-scrollbar { display: none; }
.trainer-carousel > .trainer-card { flex: 0 0 calc((100% - 80px) / 5); }
.trainer-carousel-control {
    display: grid;
    width: 44px;
    height: 44px;
    place-items: center;
    border: 1px solid rgba(255,255,255,.35);
    border-radius: 50%;
    background: rgba(255,255,255,.12);
    color: white;
    transition: background .2s ease, color .2s ease, transform .2s ease;
}
.trainer-carousel-control:hover { transform: translateY(-2px); background: var(--lime); color: var(--navy); }
.trainer-card { position: relative; min-width: 0; height: 100%; transform: scale(.94); opacity: .82; transition: transform .35s ease, opacity .35s ease, box-shadow .35s ease; }
.trainer-card.is-centered { z-index: 2; transform: scale(1.04); opacity: 1; box-shadow: 0 20px 44px rgba(0,20,40,.2); }
.trainer-card:hover { box-shadow: 0 18px 38px rgba(0,20,40,.14); }
.trainer-card > div:last-child { display: flex; min-height: 132px; flex-direction: column; }
.trainer-card > div:last-child > div:nth-of-type(1) { margin-top: auto; }
.trainer-avatar { width: 100%; height: 160px; overflow: hidden; border-radius: 0; color: var(--navy); isolation: isolate; }
.trainer-avatar::before { position: absolute; inset: 0; background: linear-gradient(145deg, rgba(255,255,255,.08), rgba(0,20,40,.04)); content: ''; }
.trainer-avatar-icon { z-index: 0; backdrop-filter: blur(2px); }
.trainer-avatar-0 { background: linear-gradient(135deg, #dceca5, #f4f7e8); }
.trainer-avatar-1 { background: linear-gradient(135deg, #d8e9ef, #f2f7f8); }
.trainer-avatar-2 { background: linear-gradient(135deg, #f3dfc9, #fbf4eb); }
.trainer-avatar-3 { background: linear-gradient(135deg, #ded8f3, #f5f2fc); }
.membership-buy-card { min-height: 100%; }
.membership-buy-card-top { min-height: 220px; }
.membership-card-orbit { position: absolute; top: -115px; right: -85px; width: 290px; height: 290px; border: 1px solid color-mix(in srgb, var(--lime) 28%, transparent); border-radius: 50%; box-shadow: 0 0 0 28px color-mix(in srgb, var(--lime) 6%, transparent), 0 0 0 58px color-mix(in srgb, var(--lime) 4%, transparent); }
.membership-label { color: color-mix(in srgb, var(--lime) 78%, white); }
.membership-sport-name { color: var(--lime); }
.membership-price-panel { background: color-mix(in srgb, var(--lime) 9%, white); }
.membership-duration { color: color-mix(in srgb, var(--lime) 72%, #001428); }
.membership-buy-cta { background: var(--lime); color: var(--navy); box-shadow: 0 8px 18px color-mix(in srgb, var(--lime) 24%, transparent); }
.membership-buy-cta:hover { background: color-mix(in srgb, var(--lime) 84%, white); transform: translateY(-2px); box-shadow: 0 12px 24px color-mix(in srgb, var(--lime) 30%, transparent); }
.membership-buy-cta:focus { --tw-ring-color: var(--lime); }
.class-section { background: color-mix(in srgb, var(--lime) 6%, white); }
.class-category-badge { background: color-mix(in srgb, var(--lime) 16%, transparent); color: color-mix(in srgb, var(--lime) 65%, #001428); }
.class-icon { color: var(--lime); }
.class-schedule-count { background: color-mix(in srgb, var(--lime) 12%, white); color: color-mix(in srgb, var(--lime) 70%, #001428); }
.class-schedule-row { background: color-mix(in srgb, var(--lime) 5%, #f8fafc); }
.class-choose-cta { background: var(--lime); color: var(--navy); }
.class-choose-cta:hover { background: color-mix(in srgb, var(--lime) 84%, white); }
.membership-banner { background: var(--navy); }
.membership-decoration { position: absolute; top: -170px; right: -110px; width: 500px; height: 500px; border: 1px solid rgba(164,218,1,.16); border-radius: 50%; box-shadow: 0 0 0 50px rgba(164,218,1,.035), 0 0 0 100px rgba(164,218,1,.025); }
.membership-card { border: 1px solid rgba(255,255,255,.14); background: rgba(255,255,255,.06); color: white; backdrop-filter: blur(8px); }
.membership-card-featured { border-color: rgba(164,218,1,.65); background: rgba(164,218,1,.09); }
.cta-section {
    background-image: linear-gradient(rgba(0, 12, 25, .78), rgba(0, 12, 25, .78)), url('https://images.daznservices.com/di/library/dazn_news_bet/3c/4f/baloncesto-generico_1q0koa9f3ca2l14rnv2pc05jmx.png?t=807791258');
    background-position: center;
    background-size: cover;
    background-attachment: fixed;
}
.cta-strip { position: relative; z-index: 1; }
.cta-section .section-kicker { color: var(--lime); }
.dream-home .trainer-section {
    background-color: #001428 !important;
    background-image: linear-gradient(rgba(0, 12, 25, .58), rgba(0, 12, 25, .68)), url('https://images.daznservices.com/di/library/dazn_news_bet/3c/4f/baloncesto-generico_1q0koa9f3ca2l14rnv2pc05jmx.png?t=807791258') !important;
    background-position: center;
    background-size: cover;
    background-attachment: fixed;
}
.dream-home .class-section article > div:first-child {
    background: color-mix(in srgb, var(--lime) 12%, white) !important;
}
.dream-home .class-section article > div:first-child h3 {
    color: var(--navy) !important;
}
.dream-home .class-section article > div:first-child p {
    color: color-mix(in srgb, var(--navy) 68%, white) !important;
}
.dream-home .class-section article > div:first-child .class-category-badge,
.dream-home .class-section article > div:first-child .class-icon {
    background: color-mix(in srgb, var(--lime) 22%, white) !important;
    color: color-mix(in srgb, var(--lime) 78%, var(--navy)) !important;
}

.dream-home .trainer-section .section-kicker,
.dream-home .trainer-section .section-title,
.dream-home .trainer-section .section-title span {
    color: #ffffff !important;
}
.dream-home .trainer-section > div > div:first-child p:last-child {
    color: rgba(255,255,255,.9) !important;
}
@media (max-width: 768px) {
    .dream-home .trainer-section { background-attachment: scroll; }
}
@media (max-width: 768px) {
    .cta-section { background-attachment: scroll; }
}
@media (min-width: 641px) and (max-width: 1023px) {
    .trainer-card { flex-basis: calc(50% - 10px); }
}
@media (min-width: 641px) and (max-width: 1023px) {
    .trainer-carousel > .trainer-card { flex-basis: calc((100% - 40px) / 3); }
}
@media (max-width: 640px) {
    .trainer-carousel { gap: 16px; }
    .trainer-carousel > .trainer-card { flex-basis: 76%; }
    .trainer-carousel-control { width: 40px; height: 40px; }
    .trainer-avatar { height: 145px; }
    .hero-visual { min-height: 350px; }    .hero-image-main { height: 305px; width: 82%; }
    .hero-image-small { height: 140px; width: 43%; }
    .hero-floating-card { right: 0; bottom: 16px; min-width: 185px; padding: 13px 15px; }
    .hero-floating-card .text-lg { font-size: 15px; }
    .hero-circle-label { top: 15px; width: 68px; height: 68px; }
    .stats-panel { row-gap: 0; }
    .stat-item { justify-content: flex-start; gap: 10px; padding: 14px 8px; }
    .stat-item:nth-child(odd)::after { top: 12%; right: 0; height: 76%; }
    .stat-item:nth-child(even)::after { display: none; }
    .stat-item:nth-child(-n+2) { border-bottom: 1px solid rgba(0,20,40,.22); }
    .stat-icon { width: 36px; height: 36px; flex-basis: 36px; font-size: 16px; }
    .stat-number { font-size: 24px; }
    .stat-label { font-size: 15px; }
}

/* Homepage cards use spacing and shadows instead of visible outlines. */
.dream-home .stats-panel,
.dream-home .sport-card,
.dream-home .trainer-card,
.dream-home .membership-card,
.dream-home .membership-card-featured,
.dream-home section article[class*="rounded-2xl"][class*="bg-white"] {
    border: 0 !important;
}


/* Homepage typography: use a restrained, consistent type scale. */
.dream-home .text-xs { font-size: 12px !important; }
.dream-home .text-sm { font-size: 14px !important; }
.dream-home .text-base { font-size: 15px !important; }
.dream-home .text-lg { font-size: 18px !important; }
.dream-home .text-xl { font-size: 21px !important; }
.dream-home .text-2xl { font-size: 28px !important; }
.dream-home .text-3xl { font-size: 32px !important; }
.dream-home .text-4xl { font-size: 42px !important; }
.dream-home .section-title { font-size: clamp(30px, 3vw, 38px); }
.dream-home h1 { font-size: clamp(42px, 5.2vw, 64px) !important; }
.dream-home .stat-number { font-size: 26px !important; }
.dream-home .stat-label { font-size: 14px !important; }
.dream-home .section-kicker { font-size: 11px !important; }
@media (max-width: 640px) {
    .dream-home .text-2xl { font-size: 25px !important; }
    .dream-home .text-3xl { font-size: 28px !important; }
    .dream-home .text-4xl { font-size: 36px !important; }
    .dream-home h1 { font-size: clamp(40px, 10vw, 48px) !important; }
    .dream-home .section-title { font-size: 30px; }
}


/* Respect the active application appearance while preserving intentionally dark photo sections. */
.dark .dream-home {
    background: #020617 !important;
    color: #e2e8f0;
}
.dark .dream-home > main > section:not(.hero-section):not(.trainer-section):not(.cta-section):not(.membership-banner) {
    color: #e2e8f0;
}
.dark .dream-home #olahraga,
.dark .dream-home .class-section {
    background-color: #020617 !important;
}
.dark .dream-home .section-title,
.dark .dream-home .sport-card h3,
.dark .dream-home .sport-card .text-\[\#001428\],
.dark .dream-home .class-section .text-\[\#001428\],
.dark .dream-home .membership-buy-card:not(.membership-card-featured) {
    color: #f8fafc !important;
}
.dark .dream-home .sport-card,
.dark .dream-home .membership-buy-card:not(.membership-card-featured),
.dark .dream-home .class-section article,
.dark .dream-home .class-schedule-row {
    background-color: #0f172a !important;
    color: #e2e8f0 !important;
}
.dark .dream-home .sport-card .border-t,
.dark .dream-home .class-section .border-t {
    border-color: #334155 !important;
}
.dark .dream-home .sport-card .text-slate-500,
.dark .dream-home .sport-card .text-slate-400,
.dark .dream-home .class-section .text-slate-500 {
    color: #94a3b8 !important;
}
.dark .dream-home .membership-price-panel,
.dark .dream-home .class-schedule-row {
    background-color: #1e293b !important;
}
.dark .dream-home .membership-duration,
.dark .dream-home .class-category-badge,
.dark .dream-home .class-schedule-count {
    color: color-mix(in srgb, var(--lime) 70%, white) !important;
}
.dark .dream-home .class-section {
    background-color: #0b1220 !important;
}
.dark .dream-home .sport-card-image {
    background-color: #1e293b;
}
.dark .dream-home .membership-buy-card:not(.membership-card-featured) .text-slate-500,
.dark .dream-home .membership-buy-card:not(.membership-card-featured) .text-slate-600 {
    color: #94a3b8 !important;
}


/* Explicit dark-mode text tokens for every light-content homepage section. */
.dark .dream-home #olahraga,
.dark .dream-home #membership,
.dark .dream-home .class-section {
    color: #f8fafc !important;
}
.dark .dream-home #olahraga [class*="text-"],
.dark .dream-home #membership [class*="text-"],
.dark .dream-home .class-section [class*="text-"] {
    color: #e2e8f0 !important;
}
.dark .dream-home #olahraga [class*="text-slate-500"],
.dark .dream-home #olahraga [class*="text-slate-400"],
.dark .dream-home #membership [class*="text-slate-500"],
.dark .dream-home #membership [class*="text-slate-400"],
.dark .dream-home .class-section [class*="text-slate-500"],
.dark .dream-home .class-section [class*="text-slate-400"] {
    color: #a8b4c5 !important;
}
.dark .dream-home #olahraga .section-title span,
.dark .dream-home #membership .section-title span,
.dark .dream-home .class-section .section-title span,
.dark .dream-home #membership .membership-sport-name,
.dark .dream-home #membership .membership-label {
    color: var(--lime) !important;
}
.dark .dream-home #olahraga .sport-card,
.dark .dark .dream-home #membership .membership-buy-card:not(.membership-card-featured),
.dark .dream-home .class-section article {
    background-color: #0f172a !important;
    color: #f8fafc !important;
}
.dark .dream-home #membership .membership-price-panel {
    background-color: #1e293b !important;
}
.dark .dream-home #membership .membership-price-panel [class*="text-"] {
    color: #f8fafc !important;
}
.dark .dream-home #olahraga .sport-cta-primary,
.dark .dream-home #membership .membership-buy-cta,
.dark .dream-home .class-section .class-choose-cta {
    color: #001428 !important;
}
.dark .dream-home #olahraga .sport-cta-secondary {
    color: #fff !important;
}
.dark .dream-home .class-section .class-category-badge,
.dark .dream-home .class-section .class-schedule-count {
    color: var(--lime) !important;
}
.dark .dream-home #olahraga .border-t,
.dark .dream-home #membership .border-t,
.dark .dream-home .class-section .border-t {
    border-color: #334155 !important;
}

</style>

<style>
/* Global dark-theme overrides: this block is intentionally unscoped so the
   html.dark class set by the app appearance controller always reaches the page. */
html.dark .dream-home {
    background-color: #020617 !important;
    color: #f8fafc !important;
}
html.dark .dream-home .hero-section h1,
html.dark .dream-home .hero-section p,
html.dark .dream-home .hero-section .hero-tagline {
    color: #f8fafc !important;
}
html.dark .dream-home .stats-panel {
    background: #0f172a !important;
    border-color: #334155 !important;
}
html.dark .dream-home .stats-panel .stat-number,
html.dark .dream-home .stats-panel .stat-label {
    color: #f8fafc !important;
}
html.dark .dream-home .stats-panel .stat-icon {
    background: #1e293b !important;
    color: var(--lime) !important;
}
html.dark .dream-home .stats-panel .stat-item:not(:last-child)::after,
html.dark .dream-home .stats-panel .stat-item:nth-child(-n+2) {
    border-color: #334155 !important;
}
html.dark .dream-home #olahraga,
html.dark .dream-home #membership,
html.dark .dream-home #kelas,
html.dark .dream-home .class-section {
    background-color: #020617 !important;
    color: #f8fafc !important;
}
html.dark .dream-home #olahraga .section-title,
html.dark .dream-home #membership .section-title,
html.dark .dream-home #kelas .section-title,
html.dark .dream-home #olahraga h3,
html.dark .dream-home #membership h3,
html.dark .dream-home #kelas h3,
html.dark .dream-home #olahraga p,
html.dark .dream-home #membership p,
html.dark .dream-home #kelas p,
html.dark .dream-home #kelas a:not(.class-choose-cta) {
    color: #f8fafc !important;
}
html.dark .dream-home #olahraga .sport-card,
html.dark .dream-home #membership .membership-buy-card,
html.dark .dream-home #kelas article {
    background-color: #0f172a !important;
    border-color: #334155 !important;
    color: #f8fafc !important;
}
html.dark .dream-home #membership .membership-buy-card-top,
html.dark .dream-home #kelas article > div:first-child {
    background-color: #001428 !important;
}
html.dark .dream-home #membership .membership-label,
html.dark .dream-home #membership .membership-sport-name,
html.dark .dream-home #membership .membership-sport-label,
html.dark .dream-home #membership .membership-buy-card-top p,
html.dark .dream-home #membership .membership-buy-card-top span {
    color: #f8fafc !important;
}
html.dark .dream-home #membership .membership-price-panel,
html.dark .dream-home #kelas .class-schedule-row {
    background-color: #1e293b !important;
}
html.dark .dream-home #membership .membership-price-panel *,
html.dark .dream-home #kelas .class-schedule-row *,
html.dark .dream-home #kelas .class-category-badge,
html.dark .dream-home #kelas .class-schedule-count {
    color: #f8fafc !important;
}
html.dark .dream-home #olahraga .sport-cta-primary,
html.dark .dream-home #membership .membership-buy-cta,
html.dark .dream-home #kelas .class-choose-cta {
    background-color: var(--lime) !important;
    border-color: var(--lime) !important;
    color: #001428 !important;
}
html.dark .dream-home #olahraga .sport-cta-secondary {
    color: #fff !important;
}
html.dark .dream-home #olahraga .border-t,
html.dark .dream-home #membership .border-t,
html.dark .dream-home #kelas .border-t {
    border-color: #334155 !important;
}
html.dark .dream-home #olahraga .text-slate-400,
html.dark .dream-home #olahraga .text-slate-500,
html.dark .dream-home #membership .text-slate-400,
html.dark .dream-home #membership .text-slate-500,
html.dark .dream-home #kelas .text-slate-400,
html.dark .dream-home #kelas .text-slate-500,
html.dark .dream-home #kelas .text-slate-700 {
    color: #cbd5e1 !important;
}
</style>


<style>
/* Text must follow the actual contrast of the rendered surface, not only the
   app-wide light/dark setting. The hero and stats panel use dark surfaces. */
.dream-home .hero-tagline {
    color: #ffffff !important;
}
.dream-home .stats-panel {
    color: #ffffff !important;
}
.dream-home .stats-panel .stat-number,
.dream-home .stats-panel .stat-label {
    color: #ffffff !important;
}
.dream-home .stats-panel .stat-icon {
    background: rgba(255, 255, 255, .14) !important;
    color: #ffffff !important;
}
.dream-home .stats-panel .stat-item:not(:last-child)::after {
    background: rgba(255, 255, 255, .28) !important;
}
.dream-home .stats-panel .stat-item:nth-child(-n+2) {
    border-color: rgba(255, 255, 255, .22) !important;
}
</style>


<style>
/* Complete dark-mode contrast for membership and class cards. */
html.dark .dream-home #membership,
html.dark .dream-home #kelas,
html.dark .dream-home .class-section {
    background-color: #020617 !important;
    color: #f8fafc !important;
}
html.dark .dream-home #membership .section-title,
html.dark .dream-home #kelas .section-title,
html.dark .dream-home #membership .section-title *,
html.dark .dream-home #kelas .section-title * {
    color: #f8fafc !important;
}
html.dark .dream-home #membership .membership-buy-card,
html.dark .dream-home #kelas article {
    background: #0f172a !important;
    border-color: #334155 !important;
    color: #f8fafc !important;
}
html.dark .dream-home #membership .membership-buy-card > div:not(.membership-buy-card-top),
html.dark .dream-home #kelas article > div:not(:first-child) {
    background-color: #0f172a !important;
    color: #f8fafc !important;
}
html.dark .dream-home #membership .membership-buy-card-top,
html.dark .dream-home #kelas article > div:first-child {
    background-color: #001428 !important;
}
html.dark .dream-home #membership .membership-buy-card :is(h3, p, span, i),
html.dark .dream-home #kelas article :is(h3, p, span, a:not(.class-choose-cta)) {
    color: #f8fafc !important;
}
html.dark .dream-home #membership .membership-price-panel,
html.dark .dream-home #kelas .class-schedule-row {
    background-color: #1e293b !important;
    border-color: #334155 !important;
}
html.dark .dream-home #membership .membership-price-panel :is(p, span, strong),
html.dark .dream-home #kelas .class-schedule-row :is(span, strong) {
    color: #f8fafc !important;
}
html.dark .dream-home #membership .membership-price-panel .text-slate-500,
html.dark .dream-home #kelas .text-slate-500,
html.dark .dream-home #kelas .text-slate-700,
html.dark .dream-home #kelas .text-slate-400 {
    color: #cbd5e1 !important;
}
html.dark .dream-home #membership .membership-label,
html.dark .dream-home #membership .membership-sport-name,
html.dark .dream-home #membership .membership-sport-label,
html.dark .dream-home #kelas .class-category-badge,
html.dark .dream-home #kelas .class-schedule-count {
    color: var(--lime) !important;
}
html.dark .dream-home #membership .membership-buy-cta,
html.dark .dream-home #kelas .class-choose-cta {
    background-color: var(--lime) !important;
    border-color: var(--lime) !important;
    color: #001428 !important;
}
html.dark .dream-home #membership .membership-buy-cta *,
html.dark .dream-home #kelas .class-choose-cta * {
    color: #001428 !important;
}
html.dark .dream-home #membership .border-t,
html.dark .dream-home #kelas .border-t {
    border-color: #334155 !important;
}
</style>


<style>
/* Keep action labels readable on the dark/colored action surfaces. */
.dream-home .cta-section .btn-lime,
.dream-home .class-section .class-choose-cta,
.dream-home #membership .membership-buy-cta {
    color: #ffffff !important;
}
.dream-home .cta-section .btn-lime *,
.dream-home .class-section .class-choose-cta *,
.dream-home #membership .membership-buy-cta * {
    color: #ffffff !important;
}
.dream-home #membership .membership-buy-card-top,
.dream-home #membership .membership-buy-card-top :is(p, span, h3, i) {
    color: #ffffff !important;
}
</style>
