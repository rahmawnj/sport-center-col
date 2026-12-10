<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    ArrowLeft,
    CircleUserRound,
    LayoutDashboard,
    CalendarDays,
    LogOut,
    House,
    Menu,
    Dumbbell,
    Wallet,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';

const page = usePage();
const isNavigating = ref(false);

router.on('start', () => { isNavigating.value = true; });
router.on('finish', () => { isNavigating.value = false; });
const sidebarOpen = ref(false);
const profileMenuOpen = ref(false);
const sidebarProfileOpen = ref(false);
const user = computed(() => (page.props.auth as { user?: { name?: string; email?: string; image_profile_url?: string | null } } | undefined)?.user);
const currentPath = computed(() => page.url.split('?')[0]);

const navigation = [
    { label: 'Dashboard', href: '/trainer/dashboard', icon: LayoutDashboard },
    { label: 'Jadwal Saya', href: '/trainer/schedules', icon: CalendarDays },
    { label: 'Pendapatan', href: '/trainer/income', icon: Wallet },
    { label: 'Member Binaan', href: '/trainer/members', icon: Dumbbell },
];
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
                class="fixed inset-0 z-[100] flex cursor-wait items-center justify-center bg-white/75 backdrop-blur-[2px]"
                role="status"
                aria-live="polite"
                aria-label="Memuat halaman"
            >
                <div class="flex flex-col items-center gap-3">
                    <span class="size-10 animate-spin rounded-full border-[3px] border-slate-200 border-t-[#86b400]" />
                </div>
            </div>
        </Transition>
        <div v-if="sidebarOpen" class="fixed inset-0 z-40 bg-slate-950/40 lg:hidden" @click="sidebarOpen = false" />

        <aside
            class="member-sidebar fixed inset-y-0 left-0 z-50 flex w-[264px] flex-col overflow-hidden border-r border-slate-200 bg-white transition-transform duration-200 lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
        >
            <div class="flex h-[76px] items-center justify-between border-b border-slate-100 px-6">
                <Link href="/" class="flex items-center gap-3" aria-label="Sport Center home">
                    <span class="grid size-10 place-items-center rounded-xl bg-[#a4da01] text-sm font-black tracking-tight text-[#001428]">SC</span>
                    <span class="text-lg font-extrabold tracking-tight text-[#001428]">SPORT<span class="text-[#86b400]">CENTER</span></span>
                </Link>
                <button class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden" aria-label="Tutup menu" @click="sidebarOpen = false">
                    <X class="size-5" />
                </button>
            </div>

            <div class="relative shrink-0 border-b border-slate-100 py-3">
                <button
                    type="button"
                    class="flex w-full items-center gap-3 px-5 py-2 text-left transition hover:bg-transparent focus-visible:outline-none"
                    :aria-expanded="sidebarProfileOpen"
                    aria-label="Buka menu profil"
                    @click="sidebarProfileOpen = !sidebarProfileOpen"
                >
                    <img v-if="user?.image_profile_url" :src="user.image_profile_url" :alt="'Foto ' + user.name" class="size-11 shrink-0 rounded-full object-cover" />
                    <div v-else class="grid size-11 shrink-0 place-items-center rounded-full bg-lime-100 font-bold text-lime-800">
                        {{ (user?.name || 'T').slice(0, 1).toUpperCase() }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold leading-tight">{{ user?.name || 'Trainer' }}</p>
                        <p class="truncate text-xs leading-tight text-slate-500">{{ user?.email || 'Akun trainer' }}</p>
                    </div>
                    <ChevronDown class="size-4 shrink-0 text-slate-400 transition" :class="sidebarProfileOpen ? 'rotate-180' : ''" />
                </button>

                <Transition
                    enter-active-class="transition-[grid-template-rows,opacity] duration-300 ease-in-out"
                    enter-from-class="grid-rows-[0fr] opacity-0"
                    enter-to-class="grid-rows-[1fr] opacity-100"
                    leave-active-class="transition-[grid-template-rows,opacity] duration-250 ease-in-out"
                    leave-from-class="grid-rows-[1fr] opacity-100"
                    leave-to-class="grid-rows-[0fr] opacity-0"
                >
                    <div v-if="sidebarProfileOpen" id="trainer-sidebar-profile-menu" class="mt-2 grid overflow-hidden" aria-label="Menu profil">
                        <div class="min-h-0 space-y-1 overflow-hidden">
                            <Link href="/trainer/profile" class="flex w-full items-center gap-3 px-8 py-2.5 text-sm font-medium text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-950" @click="sidebarProfileOpen = false; sidebarOpen = false">
                                <CircleUserRound class="size-[18px]" />
                                Profil Trainer
                            </Link>
                        </div>
                    </div>
                </Transition>
            </div>

            <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain px-4 py-5">
                <p class="mb-3 px-3 text-[10px] font-bold uppercase tracking-[.16em] text-slate-400">Menu Trainer</p>
                <Link
                    v-for="item in navigation"
                    :key="item.href"
                    :href="item.href"
                    class="group flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium transition-colors"
                    :class="currentPath === item.href ? 'bg-[#a4da01]/20 text-[#203000]' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950'"
                    @click="sidebarOpen = false"
                >
                    <component :is="item.icon" class="size-[18px]" />
                    <span>{{ item.label }}</span>
                    <span v-if="currentPath === item.href" class="ml-auto size-1.5 rounded-full bg-[#719900]" />
                </Link>
            </nav>

            <div class="mt-auto border-t border-slate-100 p-4">
                <p class="px-3 py-2 text-[11px] text-slate-400">Sport Center · Trainer Portal</p>
            </div>
        </aside>

        <div class="min-h-screen lg:pl-[264px]">
            <header class="sticky top-0 z-30 flex h-[76px] items-center justify-between border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur-xl sm:px-7">
                <div class="flex items-center gap-3">
                    <button class="rounded-xl border border-slate-200 p-2.5 text-slate-600 hover:bg-slate-50 lg:hidden" aria-label="Buka menu" @click="sidebarOpen = true">
                        <Menu class="size-5" />
                    </button>
                    <div>
                        <p class="text-xs text-slate-500">Trainer portal</p>
                        <p class="text-sm font-semibold text-slate-900">Area Trainer</p>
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
                            <p class="text-sm font-semibold text-slate-900">{{ user?.name || 'Trainer' }}</p>
                            <p class="text-xs text-slate-500">Akun Trainer</p>
                        </div>
                        <div class="grid size-10 place-items-center overflow-hidden rounded-full bg-[#a4da01]/25 font-bold text-[#304600]">
                            <img v-if="user?.image_profile_url" :src="user.image_profile_url" :alt="user?.name || 'Foto trainer'" class="size-full object-cover" />
                            <span v-else>{{ (user?.name || 'M').slice(0, 1).toUpperCase() }}</span>
                        </div>
                        <ChevronDown class="size-4 text-slate-500 transition" :class="profileMenuOpen ? 'rotate-180' : ''" />
                    </button>

                    <template v-if="profileMenuOpen">
                        <button type="button" class="fixed inset-0 z-40 cursor-default" aria-label="Tutup menu profil" @click="profileMenuOpen = false" />
                        <div class="absolute right-0 z-50 mt-3 w-64 overflow-hidden rounded-2xl border border-slate-200 bg-white py-2 shadow-xl shadow-slate-900/10" role="menu">
                            <div class="border-b border-slate-100 px-4 py-3">
                                <p class="truncate text-sm font-semibold text-slate-900">{{ user?.name || 'Trainer' }}</p>
                                <p class="truncate text-xs text-slate-500">{{ user?.email || 'Akun trainer' }}</p>
                            </div>
                            <Link href="/trainer/profile" class="flex items-center gap-3 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50" role="menuitem" @click="profileMenuOpen = false">
                                <CircleUserRound class="size-[18px] text-slate-500" />
                                Profil Trainer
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

            <main class="mx-auto w-full max-w-[1600px] p-4 sm:p-6 lg:p-8">
                <slot />
            </main>
        </div>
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
</style>
