<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChevronDown,
    ArrowLeft,
    CircleUserRound,
    CreditCard,
    QrCode,
    LayoutDashboard,
    LogOut,
    House,
    Trophy,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import type { BreadcrumbItem } from '@/types';

type DashboardRole = 'member' | 'trainer';
const props = withDefaults(defineProps<{ role?: DashboardRole }>(), { role: 'member' });
const isTrainer = computed(() => props.role === 'trainer');

const page = usePage();
const isNavigating = ref(false);

router.on('start', () => { isNavigating.value = true; });
router.on('finish', () => { isNavigating.value = false; });
const profileMenuOpen = ref(false);
const sidebarProfileMenuOpen = ref(false);
const user = computed(() => (page.props.auth as { user?: { name?: string; email?: string; image_profile_url?: string | null } } | undefined)?.user);
const currentPath = computed(() => page.url.split('?')[0]);
const currentYear = new Date().getFullYear();
const pendingPaymentsCount = computed(() => Number(page.props.pendingPaymentsCount || 0));
const isNavigationActive = (href: string) => currentPath.value === href || currentPath.value.startsWith(href + '/');

const breadcrumbItems = computed<BreadcrumbItem[]>(() => {
    const path = currentPath.value;
    const sections: { href: string; title: string; detail: string }[] = [
        { href: '/member/bookings', title: 'Aktivitas Saya', detail: 'Detail Aktivitas' },
        { href: '/member/activities', title: 'Aktivitas Saya', detail: 'Detail Aktivitas' },
        { href: '/member/membership', title: 'Membership Saya', detail: 'Detail Membership' },
        { href: '/member/qr-code', title: 'QR Access', detail: 'QR Access' },
        { href: '/member/payments', title: 'Pembayaran', detail: 'Detail Pembayaran' },
        { href: '/member/profile', title: 'Profil Saya', detail: 'Profil Saya' },
        { href: '/member/classes', title: 'Kelas Saya', detail: 'Detail Kelas' },
        { href: '/member/trainer-schedules', title: 'Jadwal Personal Trainer', detail: 'Detail Jadwal' },
    ];

    if (path === '/member/dashboard') {
        return [{ title: 'Dashboard Member', href: '/member/dashboard' }];
    }

    const section = sections.find((item) => path === item.href || path.startsWith(item.href + '/'));
    if (!section) {
        return [{ title: 'Dashboard Member', href: '/member/dashboard' }];
    }

    const items: BreadcrumbItem[] = [
        { title: 'Dashboard Member', href: '/member/dashboard' },
        { title: section.title, href: section.href },
    ];

    if (path !== section.href) {
        items.push({ title: section.detail, href: path });
    }

    return items;
});

const navigation = computed(() => isTrainer.value ? [
    { label: 'Dashboard', href: '/trainer/dashboard', icon: LayoutDashboard },
    { label: 'Jadwal Saya', href: '/trainer/schedules', icon: CalendarDays },
    { label: 'Pendapatan', href: '/trainer/income', icon: CreditCard },
    { label: 'Member Binaan', href: '/trainer/members', icon: Trophy },
] : [
    { label: 'Dashboard', href: '/member/dashboard', icon: LayoutDashboard },
    { label: 'Aktivitas Saya', href: '/member/bookings', icon: CalendarDays },
    { label: 'Membership Saya', href: '/member/membership', icon: Trophy },
    { label: 'QR Access', href: '/member/qr-code', icon: QrCode },
    { label: 'Pembayaran', href: '/member/payments', icon: CreditCard },
]); 
const profileHref = computed(() => isTrainer.value ? '/trainer/profile' : '/member/profile');
const profileLabel = computed(() => isTrainer.value ? 'Profil Trainer' : 'Profil Saya');
const roleLabel = computed(() => isTrainer.value ? 'Trainer' : 'Member');
</script>

<template>
    <div class="member-dashboard min-h-screen bg-[#f5f7fb] text-slate-800">
        <Transition
            enter-active-class="transition-opacity duration-150"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-150"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="isNavigating"
                class="fixed inset-0 z-[35] flex cursor-wait items-center justify-center bg-white/75 backdrop-blur-[2px]"
                role="status"
                aria-live="polite"
                aria-label="Memuat halaman"
            >
                <div class="flex flex-col items-center gap-3">
                    <span class="size-10 animate-spin rounded-full border-[3px] border-slate-200 border-t-[#86b400]" />
                </div>
            </div>
        </Transition>
        <aside
            class="member-sidebar fixed inset-y-0 left-0 z-50 hidden w-[264px] flex-col overflow-hidden border-r border-slate-200 bg-white lg:flex"
        >
            <div class="flex h-[76px] items-center justify-between border-b border-slate-100 px-6">
                <Link href="/" class="flex items-center gap-3" aria-label="Sport Center home">
                    <span class="grid size-10 place-items-center rounded-xl bg-[#a4da01] text-sm font-black tracking-tight text-[#001428]">SC</span>
                    <span class="text-lg font-extrabold tracking-tight text-[#001428]">SPORT<span class="text-[#86b400]">CENTER</span></span>
                </Link>
            </div>

            <div class="relative shrink-0 border-b border-slate-100 py-3">
                <button
                    type="button"
                    class="flex w-full items-center gap-3 px-5 py-2 text-left transition hover:bg-transparent focus-visible:outline-none"
                    :aria-expanded="sidebarProfileMenuOpen"
                    aria-label="Buka menu profil"
                    @click="sidebarProfileMenuOpen = !sidebarProfileMenuOpen"
                >
                    <img v-if="user?.image_profile_url" :src="user.image_profile_url" :alt="'Foto ' + user.name" class="size-11 shrink-0 rounded-full object-cover" />
                    <div v-else class="grid size-11 shrink-0 place-items-center rounded-full bg-lime-100 font-bold text-lime-800">
                        {{ (user?.name || 'M').slice(0, 1).toUpperCase() }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold leading-tight">{{ user?.name || roleLabel }}</p>
                        <p class="truncate text-xs leading-tight text-slate-500">{{ user?.email || 'Akun ' + roleLabel }}</p>
                    </div>
                    <ChevronDown class="size-4 shrink-0 text-slate-400 transition" :class="sidebarProfileMenuOpen ? 'rotate-180' : ''" />
                </button>

                <Transition
                    enter-active-class="transition-[grid-template-rows,opacity] duration-300 ease-in-out"
                    enter-from-class="grid-rows-[0fr] opacity-0"
                    enter-to-class="grid-rows-[1fr] opacity-100"
                    leave-active-class="transition-[grid-template-rows,opacity] duration-250 ease-in-out"
                    leave-from-class="grid-rows-[1fr] opacity-100"
                    leave-to-class="grid-rows-[0fr] opacity-0"
                >
                    <div v-if="sidebarProfileMenuOpen" id="member-sidebar-profile-menu" class="mt-2 grid overflow-hidden" aria-label="Menu profil">
                        <div class="min-h-0 space-y-1 overflow-hidden">
                            <Link :href="profileHref" class="flex w-full items-center gap-3 px-8 py-2.5 text-sm font-medium text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-950" @click="sidebarProfileMenuOpen = false">
                                <CircleUserRound class="size-[18px]" />
                                {{ profileLabel }}
                            </Link>
                        </div>
                    </div>
                </Transition>
            </div>

            <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain px-4 py-5" :class="{ 'pointer-events-none': isNavigating }" :aria-disabled="isNavigating">
                <p class="mb-3 px-3 text-[10px] font-bold uppercase tracking-[.16em] text-slate-400">Menu utama</p>
                <Link
                    v-for="item in navigation"
                    :key="item.href"
                    :href="item.href"
                    class="group flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium transition-colors"
                    :aria-disabled="isNavigating"
                    :tabindex="isNavigating ? -1 : 0"
                    :class="isNavigationActive(item.href) ? 'bg-[#a4da01]/20 text-[#203000]' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950'"
                >
                    <component :is="item.icon" class="size-[18px]" />
                    <span>{{ item.label }}</span>
                    <span
                        v-if="!isTrainer && item.href === '/member/payments' && pendingPaymentsCount > 0"
                        class="ml-auto inline-flex min-w-5 items-center justify-center rounded-full bg-rose-600 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white"
                    >{{ pendingPaymentsCount > 99 ? '99+' : pendingPaymentsCount }}</span>
                    <span v-else-if="isNavigationActive(item.href)" class="ml-auto size-1.5 rounded-full bg-[#719900]" />
                </Link>
            </nav>

            <div class="mt-auto border-t border-slate-100 p-4">
                <p class="px-3 py-2 text-[11px] text-slate-400">© {{ currentYear }} Sport Center</p>
            </div>
        </aside>

        <div class="min-h-screen lg:pl-[264px]">
            <header class="sticky top-0 z-30 flex h-[76px] items-center justify-between border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur-xl sm:px-7">
                <div class="flex items-center gap-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-900">Area {{ roleLabel }}</p>
                    </div>
                </div>
                <div class="relative">
                    <button
                        type="button"
                        class="flex items-center gap-3 rounded-xl px-2 py-1.5 text-left transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-lime-500"
                        :aria-expanded="profileMenuOpen"
                        aria-haspopup="menu"
                        aria-label="Buka menu profil"
                        @click="profileMenuOpen = !profileMenuOpen"
                    >
                        <div class="hidden text-right sm:block">
                            <p class="text-sm font-semibold text-slate-900">{{ user?.name || roleLabel }}</p>
                            <p class="text-xs text-slate-500">Akun {{ roleLabel }}</p>
                        </div>
                        <img v-if="user?.image_profile_url" :src="user.image_profile_url" :alt="'Foto ' + user.name" class="size-10 rounded-full border border-slate-200 object-cover" />
                        <div v-else class="grid size-10 place-items-center rounded-full bg-[#a4da01]/25 font-bold text-[#304600]">
                            {{ (user?.name || 'M').slice(0, 1).toUpperCase() }}
                        </div>
                        <ChevronDown class="size-4 text-slate-500 transition" :class="profileMenuOpen ? 'rotate-180' : ''" />
                    </button>

                    <template v-if="profileMenuOpen">
                        <button type="button" class="fixed inset-0 z-40 cursor-default" aria-label="Tutup menu profil" @click="profileMenuOpen = false" />
                        <div class="absolute right-0 z-50 mt-3 w-64 overflow-hidden rounded-2xl border border-slate-200 bg-white py-2 shadow-xl shadow-slate-900/10" role="menu">
                            <div class="border-b border-slate-100 px-4 py-3">
                                <p class="truncate text-sm font-semibold text-slate-900">{{ user?.name || roleLabel }}</p>
                                <p class="truncate text-xs text-slate-500">{{ user?.email || ('Akun ' + roleLabel.toLowerCase()) }}</p>
                            </div>
                            <Link :href="profileHref" class="flex items-center gap-3 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50" role="menuitem" @click="profileMenuOpen = false">
                                <CircleUserRound class="size-[18px] text-slate-500" />
                                {{ profileLabel }}
                            </Link>
                            <template v-if="(page.props.auth as { impersonation?: { active?: boolean } }).impersonation?.active">
                                <button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm font-medium text-slate-700 transition hover:bg-slate-50" role="menuitem" @click="profileMenuOpen = false; router.post('/impersonation/stop')">
                                    <ArrowLeft class="size-[18px] text-slate-500" />
                                    Kembali as Admin
                                </button>
                            </template>
                            <Link href="/" class="flex items-center gap-3 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50" role="menuitem" @click="profileMenuOpen = false">
                                <House class="size-[18px] text-slate-500" />
                                Kembali ke Website
                            </Link>
                            <div class="my-1 border-t border-slate-100" />
                            <Link href="/logout" method="post" as="button" class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm font-semibold text-rose-600 transition hover:bg-rose-50" role="menuitem" @click="profileMenuOpen = false">
                                <LogOut class="size-[18px]" />
                                Logout
                            </Link>
                        </div>
                    </template>
                </div>
            </header>

            <main class="mx-auto w-full max-w-[1600px] px-4 pb-28 pt-4 sm:p-6 sm:pb-28 lg:p-8">
                <div class="mb-5">
                    <Breadcrumbs :breadcrumbs="breadcrumbItems" />
                </div>
                <slot />
            </main>
        </div>

        <nav
            :aria-label="'Navigasi ' + roleLabel.toLowerCase()"
            class="member-mobile-nav fixed inset-x-0 z-50 mx-auto flex w-[calc(100%-1.5rem)] max-w-[440px] items-center justify-around rounded-2xl border border-slate-200/80 bg-white/95 px-1.5 py-2 shadow-[0_12px_40px_rgba(15,23,42,.18)] backdrop-blur-xl lg:hidden"
            :class="{ 'pointer-events-none': isNavigating }"
            :aria-disabled="isNavigating"
        >
            <Link
                v-for="item in navigation"
                :key="item.href"
                :href="item.href"
                :aria-label="item.label"
                :title="item.label"
                class="relative grid size-10 shrink-0 place-items-center rounded-xl transition-colors"
                :aria-disabled="isNavigating"
                :tabindex="isNavigating ? -1 : 0"
                :class="isNavigationActive(item.href) ? 'bg-[#a4da01] text-[#001428] shadow-sm' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900'"
            >
                <component :is="item.icon" class="size-5" />
                <span
                    v-if="!isTrainer && item.href === '/member/payments' && pendingPaymentsCount > 0"
                    class="absolute -right-0.5 -top-0.5 inline-flex min-w-4 items-center justify-center rounded-full bg-rose-600 px-1 text-[9px] font-bold leading-4 text-white ring-2 ring-white"
                >{{ pendingPaymentsCount > 99 ? '99+' : pendingPaymentsCount }}</span>
            </Link>
        </nav>
    </div>
</template>

<style>
.member-dashboard {
    font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif;
}

.member-sidebar {
    height: 100dvh;
    overscroll-behavior-y: contain;
    scrollbar-width: thin;
    scrollbar-color: #cbd5e1 transparent;
}

.member-mobile-nav {
    bottom: max(1rem, env(safe-area-inset-bottom));
}
</style>
