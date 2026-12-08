<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Masuk ke akun Anda',
        description: 'Masukkan email dan kata sandi Anda untuk masuk',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const page = usePage();

const continuePendingMembershipCheckout = () => {
    const key = 'sport-center-membership-selection-v1';
    const auth = page.props.auth as { user?: { role?: { name?: string } } } | undefined;
    const role = auth?.user?.role?.name;

    // Pending public checkout may only continue for a Member account.
    // Clear stale browser state for other roles so it cannot hijack their login.
    if (role !== 'Member') {
        localStorage.removeItem(key);
        return;
    }

    const raw = localStorage.getItem(key);

    if (!raw) return;

    try {
        const selection = JSON.parse(raw) as {
            package_id?: number;
            trainer_package_id?: number | null;
            trainer_id?: number | null;
            payment_method?: 'bank_transfer' | 'cash';
            purchase_type?: 'membership' | 'trainer';
        };

        if (!selection.package_id && !selection.trainer_package_id) {
            localStorage.removeItem(key);
            return;
        }

        const params = new URLSearchParams();
        if (selection.package_id) params.set('package_id', String(selection.package_id));
        if (selection.trainer_package_id) params.set('trainer_package_id', String(selection.trainer_package_id));
        if (selection.trainer_id) params.set('trainer_id', String(selection.trainer_id));
        if (selection.payment_method) params.set('payment_method', selection.payment_method);
        if (selection.purchase_type) params.set('purchase_type', selection.purchase_type);

        localStorage.removeItem(key);
        router.visit(`/membership/register?${params.toString()}`);
    } catch {
        localStorage.removeItem(key);
    }
};
</script>

<template>
    <Head title="Masuk" />

    <div v-if="status" class="mb-4 text-center text-sm font-medium text-green-600">{{ status }}</div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        @success="continuePendingMembershipCheckout"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="email">Alamat email</Label>
                <Input id="email" type="email" name="email" required autofocus :tabindex="1" autocomplete="email" placeholder="email@contoh.com" />
                <InputError :message="errors.email" />
            </div>
            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <Label for="password">Kata sandi</Label>
                    <TextLink v-if="canResetPassword" :href="request()" class="text-sm" :tabindex="5">Lupa kata sandi?</TextLink>
                </div>
                <PasswordInput id="password" name="password" required :tabindex="2" autocomplete="current-password" placeholder="Kata sandi" />
                <InputError :message="errors.password" />
            </div>
            <div class="flex items-center justify-between">
                <Label for="remember" class="flex items-center space-x-3">
                    <Checkbox id="remember" name="remember" :tabindex="3" />
                    <span>Ingat saya</span>
                </Label>
            </div>
            <Button type="submit" class="mt-4 w-full" :tabindex="4" :disabled="processing" data-test="login-button">
                <Spinner v-if="processing" /> Masuk
            </Button>
        </div>
        <div class="text-center text-sm text-muted-foreground">
            Belum punya akun? <TextLink href="/#membership" :tabindex="5">Daftar</TextLink>
        </div>
    </Form>
</template>
