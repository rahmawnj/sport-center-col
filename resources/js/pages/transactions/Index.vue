<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CheckCircle2, Clock, Download, Eye, Pencil, Receipt, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import SummaryCards from '@/components/SummaryCards.vue';
import TableFilters from '@/components/TableFilters.vue';
import { Button } from '@/components/ui/button';

type PaymentStatus = 'pending' | 'paid' | 'partial' | 'failed' | 'refunded';
type Transaction = {
    id: number;
    invoice_number: string | null;
    customer_name: string | null;
    booking_source_label: string;
    is_free: boolean;
    free_reason: string | null;
    input_by_label: string;
    handled_by_label: string;
    reference: string;
    amount: number;
    payment_method: string | null;
    payment_status: PaymentStatus;
    type: string;
    type_label: string;
    item_summary: string;
    scan_count: number | null;
    created_at: string | null;
};
type LinkItem = { url: string | null; label: string; active: boolean };
type Props = {
    transactions: {
        data: Transaction[];
        current_page: number;
        last_page: number;
        total: number;
        links: LinkItem[];
    };
    filters: { search: string; status: string; from: string | null; to: string | null };
    stats: { today: number; total: number; paid: number; pending: number };
};

const props = defineProps<Props>();

const page = usePage();
const flash = computed(() => (page.props.flash ?? {}) as { success?: string | null; error?: string | null });

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? 'all');
const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');

const exportUrl = computed(() => {
    const params = new URLSearchParams({
        search: search.value || '',
        status: status.value === 'all' ? '' : status.value,
        from: from.value || '',
        to: to.value || '',
    });

    return '/transactions/export?' + params.toString();
});
const statusOptions = [
    { value: 'all', label: 'Semua status' },
    { value: 'paid', label: 'Lunas' },
    { value: 'partial', label: 'DP / Sebagian' },
    { value: 'pending', label: 'Pending' },
    { value: 'failed', label: 'Gagal' },
    { value: 'refunded', label: 'Refund' },
];

const statusMeta: Record<
    PaymentStatus,
    { label: string; badge: string; dot: string }
> = {
    paid: {
        label: 'Lunas',
        badge: 'bg-emerald-500/10 text-emerald-600',
        dot: 'bg-emerald-500',
    },
    pending: {
        label: 'Pending',
        badge: 'bg-amber-500/10 text-amber-600',
        dot: 'bg-amber-500',
    },
    partial: {
        label: 'DP / Sebagian',
        badge: 'bg-sky-500/10 text-sky-600',
        dot: 'bg-sky-500',
    },
    failed: {
        label: 'Gagal',
        badge: 'bg-red-500/10 text-red-600',
        dot: 'bg-red-500',
    },
    refunded: {
        label: 'Refund',
        badge: 'bg-muted text-muted-foreground',
        dot: 'bg-muted-foreground/60',
    },
};

const methodLabel: Record<string, string> = {
    cash: 'Tunai',
    bank_transfer: 'Transfer',
    qris: 'QRIS',
};

const statCards = computed(() => [
    {
        label: 'Pendapatan hari ini',
        value: formatIDR(props.stats.today),
        icon: Wallet,
        accent: 'emerald' as const,
    },
    {
        label: 'Total transaksi',
        value: props.stats.total,
        icon: Receipt,
        accent: 'sky' as const,
    },
    {
        label: 'Lunas',
        value: props.stats.paid,
        icon: CheckCircle2,
        accent: 'violet' as const,
    },
    {
        label: 'Pending',
        value: props.stats.pending,
        icon: Clock,
        accent: 'amber' as const,
    },
]);

function filter() {
    router.get(
        '/transactions',
        {
            search: search.value || undefined,
            status: status.value === 'all' ? undefined : status.value,
            from: from.value || undefined,
            to: to.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function reset() {
    search.value = '';
    status.value = 'all';
    from.value = '';
    to.value = '';
    filter();
}

function formatIDR(value: number) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

function formatDateTime(value: string | null) {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
}
</script>

<template>
    <Head title="Transaksi" />
    <div class="space-y-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Keuangan"
            title="Transaksi"
            description="Riwayat transaksi dan pembayaran di Sport Center."
        >
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <a :href="exportUrl">
                        <Download class="mr-2 size-4" />
                        Export Excel
                    </a>
                </Button>
                <Button as-child>
                <Link href="/transactions/create">
                    <Receipt class="mr-2 size-4" />
                    Buka Kasir
                </Link>
                </Button>
            </div>
        </PageHeader>

        <div v-if="flash.success || flash.error" class="space-y-2" aria-live="polite">
            <div v-if="flash.success" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-300">
                {{ flash.success }}
            </div>
            <div v-if="flash.error" class="rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive">
                {{ flash.error }}
            </div>
        </div>

        <SummaryCards :items="statCards" />

        <div class="space-y-4">
            <div class="rounded-2xl border bg-card p-4 shadow-sm">
                <div class="flex flex-col gap-3">
                    <TableFilters
                        v-model:search="search"
                        v-model:status="status"
                        search-placeholder="Cari nama pelanggan..."
                        :status-options="statusOptions"
                        @filter="filter"
                        @reset="reset"
                    >
                        <template #after-search>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="flex h-10 items-center gap-2 rounded-lg border bg-background px-3">
                                    <span class="text-xs text-muted-foreground">Dari</span>
                                    <input v-model="from" type="date" class="w-[132px] bg-transparent text-xs outline-none" aria-label="Tanggal mulai" @change="filter" />
                                </label>
                                <label class="flex h-10 items-center gap-2 rounded-lg border bg-background px-3">
                                    <span class="text-xs text-muted-foreground">Sampai</span>
                                    <input v-model="to" type="date" class="w-[132px] bg-transparent text-xs outline-none" aria-label="Tanggal akhir" :min="from || undefined" @change="filter" />
                                </label>
                            </div>
                        </template>
                    </TableFilters>
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
                <div class="overflow-x-auto">
                <table class="w-full min-w-[1400px] text-sm">
                    <thead class="border-b bg-muted/40 text-left text-xs">
                        <tr>
                            <th class="w-14 px-3 py-2 text-center font-medium">No.</th>
                            <th class="px-3 py-2 font-medium">Waktu</th>
                            <th class="px-3 py-2 font-medium">Invoice</th>
                            <th class="px-3 py-2 font-medium">Pelanggan</th>
                            <th class="px-3 py-2 font-medium">Sumber & Petugas</th>
                            <th class="px-3 py-2 font-medium">Jenis & detail pesanan</th>
                            <th class="px-3 py-2 font-medium">Referensi</th>
                            <th class="px-3 py-2 font-medium">Jumlah Scan</th>
                            <th class="px-3 py-2 font-medium">Metode</th>
                            <th class="px-3 py-2 font-medium">Status</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Jumlah
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="(row, index) in props.transactions.data"
                            :key="row.id"
                            class="hover:bg-muted/30"
                        >
                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex size-7 items-center justify-center rounded-lg bg-muted text-xs font-semibold tabular-nums text-muted-foreground">
                                    {{ (props.transactions.current_page - 1) * 10 + index + 1 }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                {{ formatDateTime(row.created_at) }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-mono text-xs">
                                    {{ row.invoice_number || '—' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                {{ row.customer_name || 'Umum' }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.booking_source_label === 'Cashier' ? 'bg-sky-500/10 text-sky-600' : 'bg-violet-500/10 text-violet-600'">
                                    {{ row.booking_source_label }}
                                </span>
                                <span v-if="row.is_free" class="ml-1 inline-flex rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-600" :title="row.free_reason || 'Booking gratis'">
                                    FREE
                                </span>
                                <div class="mt-1.5 space-y-0.5 text-xs text-muted-foreground">
                                    <p>Input By: <span class="font-medium text-foreground">{{ row.input_by_label }}</span></p>
                                    <p>Handled By: <span class="font-medium text-foreground">{{ row.handled_by_label }}</span></p>
                                </div>
                            </td>
                            <td class="min-w-[240px] px-4 py-3">
                                <div class="font-medium">{{ row.type_label }}</div>
                                <div class="mt-0.5 max-w-[360px] text-xs text-muted-foreground">{{ row.item_summary }}</div>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                {{ row.reference }}
                            </td>
                            <td class="px-4 py-3 tabular-nums">
                                {{ row.scan_count === null ? "—" : row.scan_count + " kali" }}
                            </td>
                            <td class="px-4 py-3">
                                {{
                                    row.payment_method
                                        ? (methodLabel[row.payment_method] ??
                                          row.payment_method)
                                        : '—'
                                }}
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium"
                                    :class="
                                        statusMeta[row.payment_status].badge
                                    "
                                >
                                    <span
                                        class="size-1.5 rounded-full"
                                        :class="
                                            statusMeta[row.payment_status].dot
                                        "
                                    />
                                    {{ statusMeta[row.payment_status].label }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-medium">
                                {{ formatIDR(row.amount) }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end">
                                    <div class="flex justify-end gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            title="Ubah transaksi"
                                            class="gap-2"
                                            as-child
                                        >
                                            <Link :href="`/transactions/${row.id}/edit`">
                                                <Pencil class="size-4" />
                                                Ubah
                                            </Link>
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            title="Lihat detail transaksi"
                                            class="gap-2"
                                            as-child
                                        >
                                            <Link :href="`/transactions/${row.id}`">
                                                <Eye class="size-4" />
                                                Detail
                                            </Link>
                                        </Button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!props.transactions.data.length">
                            <td
                                colspan="12"
                                class="px-4 py-12 text-center text-muted-foreground"
                            >
                                <Receipt
                                    class="mx-auto size-10 text-muted-foreground/50"
                                />
                                <p class="mt-3 font-medium">
                                    Belum ada transaksi
                                </p>
                                <p class="mt-1 text-sm">
                                    Buka kasir untuk mencatat transaksi baru.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>
            </div>

            <div
                v-if="props.transactions.last_page > 1"
                class="flex flex-col gap-3 rounded-2xl border bg-card p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="text-xs text-muted-foreground">
                    Halaman {{ props.transactions.current_page }} dari
                    {{ props.transactions.last_page }} ·
                    {{ props.transactions.total }} transaksi
                </p>
                <div class="flex flex-wrap gap-1">
                    <a
                        v-for="link in props.transactions.links"
                        :key="link.label"
                        :href="link.url ?? '#'"
                        @click.prevent="
                            link.url &&
                            router.get(link.url, {}, { preserveState: true })
                        "
                    >
                        <Button
                            size="sm"
                            :variant="link.active ? 'default' : 'outline'"
                            :disabled="!link.url"
                        >
                            <span v-html="link.label" />
                        </Button>
                    </a>
                </div>
            </div>
        </div>
    </div>
</template>
