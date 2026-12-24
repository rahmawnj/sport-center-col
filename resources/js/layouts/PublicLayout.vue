<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import LandingFooter from '@/components/LandingFooter.vue';
import LandingHeader from '@/components/LandingHeader.vue';
import PublicPageLoader from '@/components/PublicPageLoader.vue';
const page = usePage();
const settings = computed(() => (page.props as any).settings ?? {});
const whatsappNumber = computed(() => {
    const number = String(settings.value.phone_number ?? '').replace(/\D/g, '');

    if (!number) return '';
    if (number.startsWith('0')) return `62${number.slice(1)}`;
    if (number.startsWith('8')) return `62${number}`;

    return number;
});

</script>

<template>
    <div class="public-site min-h-screen bg-white text-[#001428]" :style="{ '--sport-primary': settings.primary_color || '#2596be' }">
        <PublicPageLoader />
        <LandingHeader />

        <slot />

        <LandingFooter />

        <a
            v-if="whatsappNumber"
            :href="'https://wa.me/' + whatsappNumber"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Hubungi 7zone melalui WhatsApp"
            class="group fixed bottom-5 right-5 z-[60] inline-flex size-14 items-center justify-center rounded-full bg-[#25D366] text-white shadow-lg shadow-green-900/25 transition-transform duration-200 hover:scale-110 hover:bg-[#20bd5a] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#25D366]/30 sm:bottom-7 sm:right-7 sm:size-16"
        >
            <span
                class="pointer-events-none absolute right-full mr-3 translate-x-1 whitespace-nowrap rounded-lg bg-[#001428] px-3 py-2 text-xs font-semibold text-white opacity-0 shadow-lg transition-all duration-200 group-hover:translate-x-0 group-hover:opacity-100 group-focus-visible:translate-x-0 group-focus-visible:opacity-100"
                aria-hidden="true"
            >
                Hubungi kami via WhatsApp
                <span class="absolute right-[-4px] top-1/2 size-2 -translate-y-1/2 rotate-45 bg-[#001428]"></span>
            </span>
            <svg viewBox="0 0 32 32" class="size-9 fill-current sm:size-10" aria-hidden="true">
                <path d="M16 2.5C8.55 2.5 2.5 8.55 2.5 16c0 2.38.62 4.72 1.8 6.75L2.4 29.6l7.02-1.84A13.43 13.43 0 0 0 16 29.5c7.45 0 13.5-6.05 13.5-13.5S23.45 2.5 16 2.5Zm0 24.55c-2.08 0-4.12-.56-5.9-1.63l-.42-.25-4.17 1.1 1.11-4.07-.27-.42A11.1 11.1 0 1 1 16 27.05Z"/>
                <path d="M22.15 18.7c-.34-.17-2.02-1-2.33-1.1-.31-.12-.54-.17-.77.17-.23.34-.88 1.1-1.08 1.33-.2.23-.4.26-.74.09-.34-.17-1.44-.53-2.74-1.69-1.01-.9-1.7-2.02-1.9-2.36-.2-.34-.02-.52.15-.69.15-.15.34-.4.51-.6.17-.2.23-.34.34-.57.11-.23.06-.43-.03-.6-.08-.17-.77-1.85-1.05-2.53-.28-.66-.56-.57-.77-.58h-.66c-.23 0-.6.09-.91.43-.31.34-1.19 1.16-1.19 2.82s1.22 3.27 1.39 3.5c.17.23 2.4 3.67 5.81 5.14.81.35 1.44.56 1.93.72.81.26 1.55.22 2.13.13.65-.1 2.02-.83 2.3-1.63.29-.8.29-1.48.2-1.62-.08-.14-.31-.23-.65-.4Z"/>
            </svg>
        </a>

    </div>
</template>

<style>
.public-site {
    --sport-lime: var(--sport-primary);
    --primary: var(--sport-primary);
    --ring: var(--sport-primary);
    --accent: color-mix(in srgb, var(--sport-primary) 9%, white);
    --accent-foreground: var(--sport-primary);
    --secondary: color-mix(in srgb, var(--sport-primary) 14%, white);
    --secondary-foreground: color-mix(in srgb, var(--sport-primary) 72%, #111827);
    --sport-navy: #001428;
    font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif;
}
.public-site .brand-mark {
    display: grid;
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    place-items: center;
    border-radius: 12px;
    background: var(--sport-lime);
    color: var(--sport-navy);
    font-size: 13px;
    font-weight: 950;
    letter-spacing: -.06em;
}
.public-site .brand-accent { color: color-mix(in srgb, var(--sport-primary) 78%, #001428); }
.public-site .public-primary-button {
    background: var(--sport-lime);
    color: var(--sport-navy);
    transition: transform .2s ease, background .2s ease;
}
.public-site .public-primary-button:hover {
    transform: translateY(-1px);
    background: color-mix(in srgb, var(--sport-primary) 82%, white);
}
.public-site .public-book-link { color: var(--sport-navy); }
.public-site .public-book-link:hover { background: #f1f5f9; }
.public-site .public-nav-link {
    position: relative;
    padding: 10px 0;
    transition: color .2s ease;
}
.public-site .public-nav-link:hover { color: var(--sport-primary); }
.public-site .public-nav-link::after {
    position: absolute;
    right: 0;
    bottom: 2px;
    left: 0;
    height: 2px;
    background: var(--sport-lime);
    content: '';
    transform: scaleX(0);
    transform-origin: left;
    transition: transform .2s ease;
}
.public-site .public-nav-link:hover::after { transform: scaleX(1); }
@media (max-width: 420px) {
    .public-site .brand-mark { width: 32px; height: 32px; border-radius: 10px; }
    .public-site .public-book-link { padding-right: .65rem; padding-left: .65rem; }
}

/* Public navigation and footer follow the same light/dark appearance as the app. */
.dark .public-site {
    background: #020617 !important;
    color: #e2e8f0 !important;
}
.dark .public-header {
    background: rgba(2, 6, 23, .92) !important;
    border-color: #1e293b !important;
    color: #f8fafc !important;
}
.dark .public-header a:not(.public-primary-button):not(.mobile-nav-link[class*="bg-"]),
.dark .public-header button,
.dark .public-header summary,
.dark .public-header [class*="text-[#001428]"] {
    color: #f8fafc !important;
}
.dark .public-header .public-primary-button,
.dark .public-header .mobile-nav-link[class*="bg-"] {
    color: #001428 !important;
}
.dark .public-header .text-slate-500,
.dark .public-header .text-slate-700 {
    color: #cbd5e1 !important;
}
.dark .public-header .profile-dropdown > div {
    background: #0f172a !important;
    border-color: #334155 !important;
}
.dark .public-header .profile-dropdown > div > div {
    border-color: #334155 !important;
}
.dark .public-header .mobile-nav-link,
.dark .public-header #mobile-public-navigation {
    background-color: #0f172a !important;
    border-color: #334155 !important;
    color: #e2e8f0 !important;
}
.dark .public-header .mobile-nav-link:hover {
    color: var(--sport-primary) !important;
}
.dark .public-footer {
    background: #0f172a !important;
    color: #e2e8f0 !important;
}
.dark .public-footer p,
.dark .public-footer [class*="text-[#001428]"] {
    color: #cbd5e1 !important;
}

</style>
