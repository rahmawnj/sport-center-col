<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Moon, Sun, User } from '@lucide/vue';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useAppearance } from '@/composables/useAppearance';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();
const auth = computed(() => page.props.auth);
const breadcrumbLabels: Record<string, string> = {
    dashboard: 'Dashboard',
    sports: 'Olahraga',
    facilities: 'Olahraga',
    transactions: 'Transaksi',
    create: 'Kasir',
    members: 'Member',
    users: 'Pengguna',
    trainers: 'Trainer',
    courts: 'Lapangan',
    packages: 'Paket',
    memberships: 'Membership',
    bookings: 'Booking',
    'walk-in': 'Walk-in',
    walkin: 'Walk-in',
    classes: 'Kelas',
    schedules: 'Jadwal',
    reports: 'Laporan',
    settings: 'Pengaturan',
    profile: 'Profil',
    security: 'Keamanan',
    appearance: 'Tampilan',
    payments: 'Pembayaran',
    payment: 'Pembayaran',
    categories: 'Kategori',
    pricing: 'Harga',
    devices: 'Perangkat',
    transactions: 'Transaksi',
    income: 'Pendapatan',
    detail: 'Detail',
    edit: 'Edit',
    show: 'Detail',
    new: 'Baru',
    api: 'API',
    'api-docs': 'Dokumentasi API',
};

const toTitle = (segment: string) =>
    breadcrumbLabels[segment.toLowerCase()] ??
    decodeURIComponent(segment)
        .replace(/[-_]/g, ' ')
        .replace(/\\b\\w/g, (letter) => letter.toUpperCase());

const activeBreadcrumbs = computed<BreadcrumbItem[]>(() => {
    const pathname = page.url.split('?')[0].split('#')[0];
    const segments = pathname.split('/').filter(Boolean);

    if (segments.length === 0) {
        return [{ title: 'Dashboard', href: '/dashboard' }];
    }

    const items: BreadcrumbItem[] = [];
    if (segments[0] !== 'dashboard') {
        items.push({ title: 'Dashboard', href: '/dashboard' });
    }

    let href = '';
    segments.forEach((segment, index) => {
        href += `/${segment}`;

        // Numeric route parameters represent a detail page, not a useful label.
        if (/^\\d+$/.test(segment)) {
            items.push({ title: 'Detail', href });
            return;
        }

        items.push({
            title: toTitle(segment),
            href,
        });
    });

    return items;
});
const { resolvedAppearance, updateAppearance } = useAppearance();

const toggleAppearance = () => {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
};
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <Breadcrumbs :breadcrumbs="breadcrumbs.length ? breadcrumbs : activeBreadcrumbs" />
        </div>

        <div class="ml-auto flex items-center gap-2">
            <Button
                variant="ghost"
                size="icon"
                title="Toggle dark mode"
                @click="toggleAppearance"
            >
                <Sun v-if="resolvedAppearance === 'dark'" class="size-5" />
                <Moon v-else class="size-5" />
                <span class="sr-only">Toggle dark mode</span>
            </Button>

            <DropdownMenu>
                <DropdownMenuTrigger :as-child="true">
                    <Button
                        variant="ghost"
                        size="icon"
                        title="Akun"
                        class="rounded-full"
                    >
                        <User class="size-5" />
                        <span class="sr-only">Menu akun</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-56">
                    <UserMenuContent :user="auth.user" />
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </header>
</template>
