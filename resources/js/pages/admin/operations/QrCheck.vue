<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { CheckCircle2, QrCode, Search, XCircle } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type CheckResult = {
    kind: string;
    valid: boolean;
    status: string;
    name: string | null;
    identifier: string;
    detail: string;
    period: string | null;
};

type DeviceOption = {
    id: number;
    name: string;
    device_code: string;
    sport: string | null;
    unit: string | null;
};

const props = withDefaults(defineProps<{
    searchedCode?: string | null;
    result?: CheckResult | null;
    devices: DeviceOption[];
    selectedDeviceId?: number | null;
}>(), {
    searchedCode: null,
    result: null,
    selectedDeviceId: null,
});

const devices = props.devices;

const form = useForm({
    code: props.searchedCode ?? '',
    device_id: props.selectedDeviceId ? String(props.selectedDeviceId) : '',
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
            description="Simulasikan validasi QR melalui perangkat API tanpa membuka akses atau menambah jumlah scan."
        />

        <div class="grid w-full gap-5 lg:grid-cols-[360px_minmax(0,1fr)] lg:items-start">
            <form class="space-y-4 rounded-xl border bg-card p-5" @submit.prevent="submit">
                <div class="flex items-center gap-3">
                    <div class="flex size-11 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <QrCode class="size-5" />
                    </div>
                    <div>
                        <h2 class="font-semibold">Masukkan kode QR</h2>
                        <p class="text-sm text-muted-foreground">Scan QR menggunakan scanner atau tempelkan kode secara manual.</p>
                    </div>
                </div>
                <div class="space-y-2">
                    <div class="space-y-2">
                    <Label for="qr-device">Perangkat QR API</Label>
                    <select
                        id="qr-device"
                        v-model="form.device_id"
                        class="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :disabled="form.processing"
                    >
                        <option value="" disabled>Pilih perangkat QR</option>
                        <option v-for="device in devices" :key="device.id" :value="String(device.id)">
                            {{ device.name }} · {{ device.sport || '—' }}{{ device.unit ? ' / ' + device.unit : '' }} ({{ device.device_code }})
                        </option>
                    </select>
                    <p v-if="form.errors.device_id" class="text-sm text-destructive">{{ form.errors.device_id }}</p>
                </div>
                <div class="space-y-2">
                    <Label for="qr-code-input">Kode hasil scan QR</Label>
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
                <Button type="submit" class="w-full" :disabled="form.processing || !form.code.trim() || !form.device_id">
                    <Search class="mr-2 size-4" />
                    Periksa QR Code
                </Button>
            </form>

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
                        <dd class="mt-1 font-medium">{{ result.kind === 'member' ? 'Member' : result.detail }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">{{ result.kind === 'member' ? 'Masa aktif' : 'Waktu transaksi' }}</dt>
                        <dd class="mt-1 font-medium">{{ result.period || '—' }}</dd>
                    </div>
                </dl>
            </div>
            <div v-else class="flex min-h-64 items-center justify-center rounded-xl border border-dashed bg-muted/20 p-8 text-center">
                <div class="max-w-sm">
                    <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                        <Search class="size-5" />
                    </div>
                    <h2 class="mt-3 font-semibold">{{ devices.length ? 'Data hasil pemeriksaan' : 'Belum ada perangkat QR API' }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ devices.length ? 'Pilih perangkat QR API dan scan kode. Hasil keputusan akses akan tampil di sini.' : 'Aktifkan perangkat dengan tipe QR Code dan koneksi API pada menu perangkat terlebih dahulu.' }}</p>
                </div>
            </div>
        </div>
    </div>
</template>
