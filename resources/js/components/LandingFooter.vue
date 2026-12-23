<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const currentYear = new Date().getFullYear();
const page = usePage();
const settings = computed(() => (page.props as any).settings ?? {});
</script>

<template>
    <footer class="public-footer bg-[#001428] text-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-5 px-5 py-8 sm:flex-row sm:items-center sm:justify-between lg:px-8">
            <Link href="/" class="flex items-center gap-2.5">
                <span class="brand-mark" aria-hidden="true">7Z</span>
                <span class="text-lg font-black">{{ settings.app_name || "7zone" }}</span>
            </Link>
            <div class="flex items-center gap-4">
                <p class="text-sm text-slate-400">{{ settings.app_tagline || 'Temukan permainanmu. Bergerak lebih aktif.' }}</p>
            </div>
            <p class="text-xs text-slate-500">© {{ currentYear }} {{ settings.app_name || '7zone' }}. {{ settings.footer_text || 'Hak cipta dilindungi.' }}</p>
        </div>
    </footer>
</template>
