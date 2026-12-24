<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const currentYear = new Date().getFullYear();
const page = usePage();
const settings = computed(() => (page.props as any).settings ?? {});
const logoImageUrl = computed(() => {
    const image = String(settings.value.logo_image ?? '').trim();
    if (!image) return null;
    if (image.startsWith('http://') || image.startsWith('https://') || image.startsWith('/')) return image;
    return '/storage/' + image.replace('storage/', '');
});
</script>

<template>
    <footer class="public-footer text-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-5 px-5 py-8 sm:flex-row sm:items-center sm:justify-between lg:px-8">
            <Link href="/" class="flex items-center gap-2.5">
                <img v-if="logoImageUrl" :src="logoImageUrl" :alt="settings.app_name || '7zone'" class="h-10 max-w-28 object-contain" />
                <span v-else class="footer-brand-mark" aria-hidden="true">7Z</span>
                <span class="text-lg font-black">{{ settings.app_name || "7zone" }}</span>
            </Link>
            <div class="flex items-center gap-4">
                <p class="footer-tagline text-sm">{{ settings.app_tagline || 'Temukan permainanmu. Bergerak lebih aktif.' }}</p>
            </div>
            <p class="footer-copyright text-xs">© {{ currentYear }} {{ settings.app_name || '7zone' }}. {{ settings.footer_text || 'Hak cipta dilindungi.' }}</p>
        </div>
    </footer>
</template>

<style scoped>
.public-footer {
    background: var(--sport-primary, #2596be);
}
.public-footer,
.public-footer :deep(a),
.public-footer :deep(span),
.public-footer :deep(p) {
    color: #ffffff !important;
}
.footer-tagline,
.footer-copyright {
    color: rgba(255, 255, 255, .9) !important;
}
.footer-brand-mark {
    display: grid;
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    place-items: center;
    border-radius: 12px;
    background: #001428;
    color: white;
    font-size: 13px;
    font-weight: 950;
    letter-spacing: -.06em;
}
</style>
