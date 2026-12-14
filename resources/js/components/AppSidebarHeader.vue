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
        .replace(/\b\w/g, (letter) => letter.toUpperCase());

const sidebarRouteGroups: Record<string, { group?: string; title: string; href: string }> = {
    '/admin/admins': { group: 'Users', title: 'Admin', href: '/admin/admins' },
    '/admin/members': { group: 'Users', title: 'Member', href: '/admin/members' },
    '/admin/trainers': { group: 'Users', title: 'Trainer', href: '/admin/trainers' },
    '/admin/reports/membership': { group: 'Laporan', title: 'Pembelian Membership', href: '/admin/reports/membership' },
    '/admin/reports/trainer': { group: 'Laporan', title: 'Pembelian Paket Trainer', href: '/admin/reports/trainer' },
    '/admin/reports/booking': { group: 'Laporan', title: 'Pembelian Booking Lapangan', href: '/admin/reports/booking' },
    '/admin/reports/class': { group: 'Laporan', title: 'Pembelian Kelas', href: '/admin/reports/class' },
    '/admin/reports/walkin': { group: 'Laporan', title: 'Walk-in', href: '/admin/reports/walkin' },
};

const activeBreadcrumbs = computed<BreadcrumbItem[]>(() => {
    const pathname = page.url.split('?')[0].split('#')[0].replace(/\/$/, '') || '/';
    const segments = pathname.split('/').filter(Boolean);

    if (pathname === '/' || pathname === '/dashboard' || pathname === '/admin') {
        return [{ title: 'Dashboard', href: '/admin' }];
    }

    const items: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/admin' },
    ];

    // Kasir is a separate sidebar item, not a child of Transaksi.
    if (pathname === '/admin/transactions/create') {
        items.push({ title: 'Kasir', href: '/admin/transactions/create' });
        return items;
    }

    const sidebarRoute = Object.entries(sidebarRouteGroups)
        .sort(([a], [b]) => b.length - a.length)
        .find(([route]) => pathname === route || pathname.startsWith(`${route}/`));

    if (sidebarRoute) {
        const [, config] = sidebarRoute;
        if (config.group) {
            items.push({ title: config.group, href: config.group === 'Users' ? '/admin/members' : '/admin/reports/membership' });
        }
        items.push({ title: config.title, href: config.href });

        const remainder = pathname.slice(config.href.length).split('/').filter(Boolean);
        remainder.forEach((segment) => {
            items.push({
                title: /^\d+$/.test(segment) ? 'Detail' : toTitle(segment),
                href: `${config.href}/${remainder.slice(0, remainder.indexOf(segment) + 1).join('/')}`,
            });
        });

        return items;
    }

    let href = '';
    segments.forEach((segment, index) => {
        href += `/${segment}`;

        // Pada halaman Olahraga, "Admin" hanya prefix URL, bukan breadcrumb.
        if (segment === 'admin' && ['sports', 'facilities'].includes(segments[index + 1] ?? '')) {
            return;
        }

        items.push({
            title: /^\d+$/.test(segment) ? 'Detail' : toTitle(segment),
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
