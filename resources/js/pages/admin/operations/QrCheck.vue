<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CheckCircle2, QrCode, Search, XCircle } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type CheckResult = {
    device: { name: string; device_code: string; sport: string | null; unit: string | null; connection_type: string | null } | null;
    kind: string;
    valid: boolean;
    status: string;
    name: string | null;
    identifier: string;
    detail: string;
    period: string | null;
    mqtt_dispatch?: { attempted: boolean; sent: boolean; message: string | null };
    order?: { id: number; invoice_number: string | null; type: string; type_label: string; url: string } | null;
};

const props = withDefaults(defineProps<{
    searchedCode?: string | null;
    result?: CheckResult | null;
}>(), {
    searchedCode: null,
    result: null,
});

const form = useForm({
    code: props.searchedCode ?? '',
});

function submit() {
    form.post('/admin/operasional/cek-qr', {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Cek QR Code" />
    <div class="space-y-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Operasional"
            title="Cek QR Code"
            description="Periksa validitas QR dan kirim perintah akses melalui MQTT jika QR valid."
        />

        <div class="grid w-full gap-5 lg:grid-cols-[360px_minmax(0,1fr)] lg:items-start">
            <form class="space-y-4 rounded-xl border bg-card p-5" @submit.prevent="submit">
                <div class="flex items-center gap-3">
                    <div class="flex size-11 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <QrCode class="size-5" />
                    </div>
                    <div>
                        <h2 class="font-semibold">Masukkan kode QR</h2>
                        <p class="text-sm text-muted-foreground">Scan atau masukkan kode QR secara manual.</p>
                    </div>
                </div>
                <div class="space-y-2">
                    <Label for="qr-code-input">Kode QR</Label>
                    <Input
                        id="qr-code-input"
                        v-model="form.code"
                        autofocus
                        autocomplete="off"
                        placeholder="Scan atau masukkan kode QR"
                        :disabled="form.processing"
                        @keydown.enter.prevent="submit"
                    />
                    <p v-if="form.errors.code" class="text-sm text-destructive">{{ form.errors.code }}</p>
                </div>
                <Button type="submit" class="w-full" :disabled="form.processing || !form.code.trim()">
                    <Search class="mr-2 size-4" />
                    Periksa QR Code
                </Button>
            </form>

            <div class="min-w-0">
                <div v-if="result" class="min-w-0 rounded-xl border bg-card p-5">
                    <div class="flex items-start gap-3">
                        <div
                            class="flex size-11 shrink-0 items-center justify-center rounded-full"
                            :class="result.valid ? 'bg-emerald-500/10 text-emerald-600' : 'bg-destructive/10 text-destructive'"
                        >
                            <CheckCircle2 v-if="result.valid" class="size-6" />
                            <XCircle v-else class="size-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold" :class="result.valid ? 'text-emerald-600' : 'text-destructive'">
                                {{ result.status }}
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">{{ result.detail }}</p>
                        </div>
                    </div>

                    <div class="mt-5 border-t pt-5">
                        <h3 class="text-sm font-semibold">Perangkat yang terkait</h3>
                        <div v-if="result.device" class="mt-3 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="font-medium">{{ result.device.name }}</p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ result.device.sport || '—' }}<span v-if="result.device.unit"> · {{ result.device.unit }}</span>
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-muted px-2 py-1 text-xs font-medium">{{ result.device.connection_type || '—' }}</span>
                                <code class="rounded bg-muted px-2 py-1 text-xs">{{ result.device.device_code }}</code>
                            </div>
                        </div>
                        <p v-else class="mt-2 text-sm text-muted-foreground">Tidak ada perangkat yang menerima QR ini. Periksa kembali keterkaitan QR dengan perangkat dan fasilitasnya.</p>
                    </div>

                    <div v-if="result.mqtt_dispatch?.message" class="mt-5 rounded-lg border p-3 text-sm" :class="result.mqtt_dispatch.sent ? 'border-emerald-500/30 bg-emerald-500/5 text-emerald-700' : result.mqtt_dispatch.attempted ? 'border-destructive/30 bg-destructive/5 text-destructive' : 'bg-muted/30 text-muted-foreground'">
                        {{ result.mqtt_dispatch.message }}
                    </div>

                    <div v-if="result.order" class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t pt-5">
                        <div>
                            <h3 class="text-sm font-semibold">Pesanan</h3>
                            <p class="mt-1 text-sm text-muted-foreground">{{ result.order.type_label }} · {{ result.order.invoice_number || 'Tanpa invoice' }}</p>
                        </div>
                        <Button as-child variant="outline" size="sm">
                            <Link :href="result.order.url">Detail transaksi</Link>
                        </Button>
                    </div>

                    <dl class="mt-5 grid gap-4 border-t pt-5 sm:grid-cols-2 xl:grid-cols-3">
                        <div>
                            <dt class="text-xs text-muted-foreground">Nama</dt>
                            <dd class="mt-1 font-medium">{{ result.name || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">Kode</dt>
                            <dd class="mt-1 break-all font-medium">{{ result.identifier }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">Jenis</dt>
                            <dd class="mt-1 font-medium">{{ result.kind === 'member' ? 'Member' : result.kind === 'walkin' ? 'Walk-in' : result.kind === 'class' ? 'Kelas' : result.kind === 'qrcode' ? 'Booking' : 'QR Code' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">Periode</dt>
                            <dd class="mt-1 font-medium">{{ result.period || '—' }}</dd>
                        </div>
                    </dl>
                </div>
                <div v-else class="flex min-h-40 items-center justify-center rounded-xl border border-dashed bg-muted/20 p-8 text-center">
                    <div class="max-w-sm">
                        <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                            <Search class="size-5" />
                        </div>
                        <h2 class="mt-3 font-semibold">Hasil pemeriksaan QR</h2>
                        <p class="mt-1 text-sm text-muted-foreground">Masukkan kode QR. Status QR diperiksa terlebih dahulu. Jika valid dan perangkat menggunakan MQTT, perintah akses akan dikirim.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
