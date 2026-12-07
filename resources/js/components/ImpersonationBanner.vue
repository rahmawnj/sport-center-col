<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const impersonation = computed(() => (
    page.props.auth as {
        impersonation?: {
            active: boolean;
            original_user_name: string;
            original_user_role: string;
        } | null;
    }
).impersonation);
</script>

<template>
    <div
        v-if="impersonation?.active"
        class="flex flex-col gap-3 border-b border-amber-300 bg-amber-50 px-4 py-3 text-amber-950 sm:flex-row sm:items-center sm:justify-between sm:px-6"
    >
        <p class="text-sm font-medium">
            Kamu sedang menggunakan akun lain.
            <span class="font-bold">{{ impersonation.original_user_name }}</span>
            <span class="text-amber-800">({{ impersonation.original_user_role }})</span>
        </p>
        <button
            type="button"
            class="w-fit rounded-lg bg-amber-900 px-3 py-2 text-xs font-semibold text-white transition hover:bg-amber-800"
            @click="router.post('/impersonation/stop')"
        >
            Stop impersonating
        </button>
    </div>
</template>
