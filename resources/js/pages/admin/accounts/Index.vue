<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Search, Users } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Account = {
    id: number;
    name: string;
    email: string;
    role: string;
    image_profile_url: string | null;
    created_at: string | null;
};
type PaginationLink = { url: string | null; label: string; active: boolean };
type Props = {
    accounts: {
        data: Account[];
        current_page: number;
        last_page: number;
        total: number;
        links: PaginationLink[];
    };
    filters: { search: string };
    currentUserId: number;
};

const props = defineProps<Props>();
const search = ref(props.filters.search ?? '');

function filter() {
    router.get('/admin/admin/accounts', { search: search.value || undefined }, {
        preserveState: true,
        replace: true,
    });
}

function impersonate(account: Account) {
    router.post(`/admin/admin/accounts/${account.id}/impersonate`);
}

function initials(name: string) {
    return name.split(' ').filter(Boolean).slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase()).join('');
}

function formatDate(value: string | null) {
    if (!value) return '—';
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit', month: 'short', year: 'numeric',
    }).format(new Date(value));
}

function roleClass(role: string) {
    if (role === 'Superadmin') return 'bg-violet-500/10 text-violet-700';
    if (role === 'Admin') return 'bg-sky-500/10 text-sky-700';
    if (role === 'Trainer') return 'bg-amber-500/10 text-amber-700';
    if (role === 'Member') return 'bg-emerald-500/10 text-emerald-700';
    return 'bg-muted text-muted-foreground';
}
</script>

<template>
    <Head title="Accounts" />

    <div class="space-y-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Manajemen akses"
            title="Accounts"
            description="Lihat seluruh akun yang terdaftar beserta role masing-masing."
        />

        <div class="rounded-2xl border bg-card p-4 shadow-sm">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="relative w-full sm:max-w-sm">
                    <Search class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        v-model="search"
                        class="pl-9"
                        placeholder="Cari nama, email, atau role..."
                        @keyup.enter="filter"
                    />
                </div>
                <Button variant="secondary" @click="filter">Cari</Button>
            </div>
        </div>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="flex items-center justify-between border-b px-4 py-3">
                <div>
                    <h2 class="font-semibold">Daftar akun</h2>
                    <p class="text-xs text-muted-foreground">{{ props.accounts.total }} akun terdaftar</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b bg-muted/40 text-left">
                        <tr>
                            <th class="px-4 py-3 font-medium">Akun</th>
                            <th class="px-4 py-3 font-medium">Role</th>
                            <th class="px-4 py-3 font-medium">Terdaftar</th>
                            <th class="px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="account in props.accounts.data" :key="account.id" class="hover:bg-muted/30">
                            <td class="px-4 py-3">
                                <div class="flex min-w-56 items-center gap-3">
                                    <img
                                        v-if="account.image_profile_url"
                                        :src="account.image_profile_url"
                                        :alt="'Foto ' + account.name"
                                        class="size-10 shrink-0 rounded-xl border object-cover"
                                    />
                                    <div v-else class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-xs font-bold text-primary">
                                        {{ initials(account.name) }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold">{{ account.name }}</p>
                                        <p class="truncate text-xs text-muted-foreground">{{ account.email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold" :class="roleClass(account.role)">
                                    {{ account.role }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">
                                {{ formatDate(account.created_at) }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    :disabled="account.id === props.currentUserId || !['Member', 'Trainer', 'Admin'].includes(account.role)"
                                    :title="account.id === props.currentUserId ? 'Tidak bisa impersonate akun sendiri' : account.role === 'Superadmin' ? 'Akun Superadmin tidak dapat di-impersonate' : !['Member', 'Trainer', 'Admin'].includes(account.role) ? 'Role ini belum memiliki dashboard' : 'Masuk sebagai akun ini'"
                                    @click="impersonate(account)"
                                >
                                    Impersonate
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="!props.accounts.data.length">
                            <td colspan="4" class="px-4 py-12 text-center text-muted-foreground">
                                <Users class="mx-auto size-9 opacity-40" />
                                <p class="mt-2 font-medium">Akun tidak ditemukan</p>
                                <p class="mt-1 text-xs">Coba ubah kata kunci pencarian.</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div
            v-if="props.accounts.last_page > 1"
            class="flex flex-col gap-3 rounded-2xl border bg-card p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between"
        >
            <p class="text-xs text-muted-foreground">
                Halaman {{ props.accounts.current_page }} dari {{ props.accounts.last_page }}
            </p>
            <div class="flex flex-wrap gap-1">
                <a
                    v-for="link in props.accounts.links"
                    :key="link.label"
                    :href="link.url ?? '#'"
                    @click.prevent="link.url && router.get(link.url, {}, { preserveState: true })"
                >
                    <Button size="sm" :variant="link.active ? 'default' : 'outline'" :disabled="!link.url">
                        <span v-html="link.label" />
                    </Button>
                </a>
            </div>
        </div>
    </div>
</template>
