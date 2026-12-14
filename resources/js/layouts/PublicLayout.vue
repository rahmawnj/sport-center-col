<script setup lang="ts">
import LandingFooter from '@/components/LandingFooter.vue';
import LandingHeader from '@/components/LandingHeader.vue';
import PublicPageLoader from '@/components/PublicPageLoader.vue';
</script>

<template>
    <div class="public-site min-h-screen bg-white text-[#001428]">
        <PublicPageLoader />
        <LandingHeader />

        <slot />

        <LandingFooter />

        <a
            href="https://wa.me/6289637761500?text=Halo%20Sport%20Center%2C%20saya%20ingin%20bertanya."
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Hubungi Sport Center melalui WhatsApp"
            class="group fixed bottom-5 right-5 z-[60] inline-flex h-14 w-14 shrink-0 items-center justify-center gap-0 overflow-hidden rounded-full bg-[#25D366] px-0 text-white shadow-lg shadow-green-900/20 transition-[width,background-color,gap,padding] duration-300 ease-out hover:w-auto hover:gap-2 hover:bg-[#20bd5a] hover:px-4 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#25D366]/30 sm:bottom-7 sm:right-7 sm:h-16 sm:w-16"
        >
            <svg viewBox="0 0 32 32" class="block h-8 w-8 shrink-0 fill-current sm:h-9 sm:w-9" aria-hidden="true">
                <path d="M19.11 17.42c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.67-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.49s1.07 2.89 1.22 3.09c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.5 1.69.64.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.42.25-.7.25-1.29.17-1.42-.07-.12-.27-.2-.57-.35M16.02 27.2h-.01a11.2 11.2 0 0 1-5.7-1.56l-.41-.24-4.23 1.11 1.13-4.12-.27-.42a11.18 11.18 0 0 1-1.72-5.97c0-6.19 5.04-11.23 11.23-11.23 3 0 5.82 1.17 7.94 3.29a11.16 11.16 0 0 1 3.29 7.95c0 6.19-5.04 11.23-11.25 11.23m9.56-20.8A13.43 13.43 0 0 0 16.03 2.4C8.58 2.4 2.52 8.46 2.52 15.91c0 2.38.62 4.7 1.8 6.74L2.4 29.6l7.12-1.87a13.48 13.48 0 0 0 6.5 1.66h.01c7.45 0 13.51-6.06 13.52-13.51a13.43 13.43 0 0 0-3.97-9.48Z" />
            </svg>
            <span class="max-w-0 overflow-hidden whitespace-nowrap text-sm font-semibold opacity-0 transition-all duration-300 group-hover:max-w-32 group-hover:opacity-100 group-focus-visible:max-w-32 group-focus-visible:opacity-100">Chat WhatsApp</span>
        </a>
    </div>
</template>

<style>
.public-site {
    --sport-lime: #a4da01;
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
.public-site .brand-accent { color: #8dbb00; }
.public-site .public-primary-button {
    background: var(--sport-lime);
    color: var(--sport-navy);
    transition: transform .2s ease, background .2s ease;
}
.public-site .public-primary-button:hover {
    transform: translateY(-1px);
    background: #b8ec24;
}
.public-site .public-book-link { color: var(--sport-navy); }
.public-site .public-book-link:hover { background: #f1f5f9; }
.public-site .public-nav-link {
    position: relative;
    padding: 10px 0;
    transition: color .2s ease;
}
.public-site .public-nav-link:hover { color: #729700; }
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
</style>
