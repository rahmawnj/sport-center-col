<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    Activity,
    BadgeCheck,
    Building2,
    ContactRound,
    Dumbbell,
    FileChartColumn,
    LayoutGrid,
    MapPin,
    ReceiptText,
    QrCode,
    ShoppingCart,
    ShieldCheck,
    Users,
    UsersRound,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavGroup, NavItem } from '@/types';

const page = usePage();
const isSuperadmin = computed(() => {
    const auth = page.props.auth as { user?: { role?: { name?: string } } } | undefined;
    return auth?.user?.role?.name === 'Superadmin';
});

const overviewItems = computed<NavItem[]>(() => [
    { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    ...(isSuperadmin.value ? [{ title: 'Monitoring', href: '/admin/monitoring', icon: Activity }] : []),
]);

const operationalItems: NavItem[] = [
    { title: 'Kasir', href: '/admin/transactions/create', icon: ShoppingCart },
    { title: 'Transaksi', href: '/admin/transactions', icon: ReceiptText },
    { title: 'Cek QR Code', href: '/admin/operasional/cek-qr', icon: QrCode },
];

const managementItems = computed<(NavItem | NavGroup)[]>(() => isSuperadmin.value ? [
    { title: 'Olahraga', href: '/admin/sports', icon: Building2 },
    { title: 'Accounts', href: '/admin/accounts', icon: ContactRound },
    {
        title: 'Users',
        icon: UsersRound,
        items: [
            { title: 'Admin', href: '/admin/admins', icon: ShieldCheck },
            { title: 'Member', href: '/admin/members', icon: Users },
            { title: 'Trainer', href: '/admin/trainers', icon: Dumbbell },
        ],
    },
    { title: 'Membership', href: '/admin/memberships', icon: BadgeCheck },
    { title: 'Membership Trainer', href: '/admin/membership-trainers', icon: Dumbbell },
] : []);

const reportItems = computed<(NavItem | NavGroup)[]>(() => isSuperadmin.value ? [
    {
        title: 'Laporan',
        icon: FileChartColumn,
        items: [
            { title: 'Pembelian Membership', href: '/admin/reports/membership', icon: BadgeCheck },
            { title: 'Pembelian Paket Trainer', href: '/admin/reports/trainer', icon: Dumbbell },
            { title: 'Pembelian Booking Lapangan', href: '/admin/reports/booking', icon: MapPin },
            { title: 'Pembelian Kelas', href: '/admin/reports/class', icon: Users },
            { title: 'Pembelian Walk-in', href: '/admin/reports/walkin', icon: MapPin },
        ],
    },
] : []);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()"><AppLogo /></Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>
        <SidebarContent>
            <NavMain :items="overviewItems" label="Utama" />
            <NavMain :items="operationalItems" label="Operasional" />
            <NavMain :items="managementItems" label="Manajemen" />
            <NavMain :items="reportItems" label="Laporan" />
        </SidebarContent>
        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
