<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';

defineProps<{
    href: string;
    parent: string;
    current: string;
}>();
</script>

<template>
    <nav aria-label="Breadcrumb" class="text-sm">
        <ol class="flex flex-wrap items-center gap-2 text-slate-300">
            <li>
                <Link :href="href" class="font-medium transition hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#c9f36a]">
                    {{ parent }}
                </Link>
            </li>
            <li aria-hidden="true"><ChevronRight class="size-4" /></li>
            <li aria-current="page" class="font-semibold text-white">{{ current }}</li>
        </ol>
    </nav>
</template>
