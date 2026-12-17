<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import MemberDashboardLayout from '@/layouts/member/MemberDashboardLayout.vue';

defineOptions({ layout: MemberDashboardLayout });

type PaginationLink = { url: string | null; label: string; active: boolean };
type Membership = { id: number; package: string; sport: string | null; start_date: string | null; end_date: string | null; duration_days: number | null; status: string; access_count: number };
type TrainerPackage = { id: number; package: string; trainer: string; specialty: string | null; sport: string | null; start_date: string | null; expires_at: string | null; total_sessions: number; used_sessions: number; remaining_sessions: number; status: string };

const props = defineProps<{
    memberships: { data: Membership[]; links: PaginationLink[] };
    trainerPackages: { data: TrainerPackage[]; links: PaginationLink[] };
    hasUnpaidMembership: boolean;
}>();

const dateLabel = (value: string | null) =>
    value ? new Date(value + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';
const statusLabel = (value: string) =>
    ({ active: 'Aktif', scheduled: 'Terjadwal', pending: 'Menunggu pembayaran', completed: 'Selesai', expired: 'Berakhir', cancelled: 'Dibatalkan' }[value] || value);
const statusClass = (value: string) => ({
    active: 'bg-emerald-50 text-emerald-700',
    scheduled: 'bg-sky-50 text-sky-700',
    pending: 'bg-amber-50 text-amber-700',
    completed: 'bg-slate-100 text-slate-600',
    expired: 'bg-slate-100 text-slate-600',
    cancelled: 'bg-rose-50 text-rose-700',
}[value] || 'bg-slate-100 text-slate-600');
</script>

<template>
    <Head title="Membership Saya" />
    <div class="space-y-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Membership Saya</h1>
                <p class="mt-1 text-sm text-slate-500">Membership dan sesi latihanmu.</p>
            </div>
            <Link v-if="!hasUnpaidMembership" href="/membership" class="inline-flex items-center rounded-xl bg-[#a4da01] px-4 py-2.5 text-sm font-semibold text-[#001428] transition hover:bg-[#b8ec24]">
                Beli membership
            </Link>
        </header>

        <section>
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-base font-semibold text-slate-900">Membership</h2>
                <span class="text-xs text-slate-400">{{ memberships.data.length }} ditampilkan</span>
            </div>
            <div v-if="memberships.data.length" class="grid gap-3 xl:grid-cols-2">
                <Link v-for="item in memberships.data" :key="item.id" :href="`/member/membership/${item.id}`" class="group rounded-2xl border border-slate-200 bg-white p-5 transition hover:border-[#a4da01] hover:shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-slate-500">{{ item.sport || 'Sport Center' }}</p>
                            <h3 class="mt-1 truncate text-lg font-semibold text-slate-900">{{ item.package }}</h3>
                        </div>
                        <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold" :class="statusClass(item.status)">{{ statusLabel(item.status) }}</span>
                    </div>
                    <div class="mt-5 grid grid-cols-2 gap-4">
                        <div><p class="text-xs text-slate-400">Mulai</p><p class="mt-1 text-sm font-medium text-slate-800">{{ dateLabel(item.start_date) }}</p></div>
                        <div><p class="text-xs text-slate-400">Berakhir</p><p class="mt-1 text-sm font-medium text-slate-800">{{ dateLabel(item.end_date) }}</p></div>
                    </div>
                    <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-xs text-slate-500">
                        <span>{{ item.duration_days ? item.duration_days + ' hari' : 'Membership' }} · {{ item.access_count }} akses</span>
                        <span class="font-semibold text-slate-700 transition group-hover:text-[#527500]">Detail <span aria-hidden="true">→</span></span>
                    </div>
                </Link>
            </div>
            <div v-else class="rounded-2xl border border-dashed border-slate-200 bg-white px-5 py-8 text-center">
                <p class="font-semibold text-slate-800">Belum ada membership</p>
                <Link v-if="!hasUnpaidMembership" href="/membership" class="mt-2 inline-flex text-sm font-semibold text-[#527500] hover:underline">Lihat membership <span class="ml-1" aria-hidden="true">→</span></Link>
            </div>
            <nav v-if="memberships.links.length > 3" class="mt-4 flex flex-wrap gap-1.5">
                <template v-for="link in memberships.links" :key="link.label">
                    <Link v-if="link.url" :href="link.url" class="rounded-lg px-3 py-2 text-sm" :class="link.active ? 'bg-[#a4da01] font-semibold text-[#001428]' : 'bg-white text-slate-600 hover:bg-slate-100'" v-html="link.label" />
                    <span v-else class="px-3 py-2 text-sm text-slate-300" v-html="link.label" />
                </template>
            </nav>
        </section>

        <section>
            <h2 class="mb-3 text-base font-semibold text-slate-900">Personal Trainer</h2>
            <div v-if="trainerPackages.data.length" class="grid gap-3 xl:grid-cols-2">
                <article v-for="item in trainerPackages.data" :key="item.id" class="rounded-2xl border border-slate-200 bg-white p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-slate-500">{{ item.sport || 'Sport Center' }}</p>
                            <h3 class="mt-1 text-base font-semibold text-slate-900">{{ item.package }}</h3>
                            <p class="mt-1 text-sm text-slate-500">{{ item.trainer }}</p>
                        </div>
                        <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold" :class="statusClass(item.status)">{{ statusLabel(item.status) }}</span>
                    </div>
                    <div class="mt-4 flex items-end justify-between border-t border-slate-100 pt-4">
                        <div><p class="text-xs text-slate-400">Sisa sesi</p><p class="mt-1 text-lg font-semibold text-slate-900">{{ item.remaining_sessions }} <span class="text-sm font-normal text-slate-400">/ {{ item.total_sessions }}</span></p></div>
                        <p class="text-right text-xs text-slate-500">Berlaku sampai<br><span class="mt-1 inline-block font-medium text-slate-800">{{ dateLabel(item.expires_at) }}</span></p>
                    </div>
                </article>
            </div>
            <div v-else class="rounded-2xl border border-dashed border-slate-200 bg-white px-5 py-8 text-center">
                <p class="font-semibold text-slate-800">Belum ada paket Personal Trainer</p>
            </div>
            <nav v-if="trainerPackages.links.length > 3" class="mt-4 flex flex-wrap gap-1.5">
                <template v-for="link in trainerPackages.links" :key="link.label">
                    <Link v-if="link.url" :href="link.url" class="rounded-lg px-3 py-2 text-sm" :class="link.active ? 'bg-[#a4da01] font-semibold text-[#001428]' : 'bg-white text-slate-600 hover:bg-slate-100'" v-html="link.label" />
                    <span v-else class="px-3 py-2 text-sm text-slate-300" v-html="link.label" />
                </template>
            </nav>
        </section>
    </div>
</template>
