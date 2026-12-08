<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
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

const overviewItems: NavItem[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    { title: 'Monitoring', href: '/monitoring', icon: Activity },
];

const operationalItems: NavItem[] = [
    { title: 'Kasir', href: '/transactions/create', icon: ShoppingCart },
    { title: 'Transaksi', href: '/transactions', icon: ReceiptText },
];

const managementItems: (NavItem | NavGroup)[] = [
    { title: 'Olahraga', href: '/sports', icon: Building2 },
    { title: 'Accounts', href: '/accounts', icon: ContactRound },
    {
        title: 'Users',
        icon: UsersRound,
        items: [
            { title: 'Admin', href: '/admins', icon: ShieldCheck },
            { title: 'Member', href: '/members', icon: Users },
            { title: 'Trainer', href: '/trainers', icon: Dumbbell },
        ],
    },
    { title: 'Membership', href: '/memberships', icon: BadgeCheck },
    { title: 'Membership Trainer', href: '/membership-trainers', icon: Dumbbell },
];

const reportItems: (NavItem | NavGroup)[] = [
    {
        title: 'Laporan',
        icon: FileChartColumn,
        items: [
            { title: 'Pembelian Membership', href: '/reports/membership', icon: BadgeCheck },
            { title: 'Pembelian Paket Trainer', href: '/reports/trainer', icon: Dumbbell },
            { title: 'Pembelian Booking Lapangan', href: '/reports/booking', icon: MapPin },
            { title: 'Pembelian Kelas', href: '/reports/class', icon: Users },
            { title: 'Pembelian Walk-in', href: '/reports/walkin', icon: MapPin },
        ],
    },
];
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
