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
    <button
        v-if="impersonation?.active"
        type="button"
        class="inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-bold text-amber-900 transition hover:bg-amber-100"
        :title="'Kembali ke ' + impersonation.original_user_name"
        @click="router.post('/impersonation/stop')"
    >
        <span class="size-2 rounded-full bg-amber-500" />
        Kembali as Admin
    </button>
</template>
