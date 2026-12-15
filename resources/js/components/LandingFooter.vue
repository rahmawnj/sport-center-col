<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

const currentYear = new Date().getFullYear();
</script>

<template>
    <footer class="public-footer bg-[#001428] text-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-5 px-5 py-8 sm:flex-row sm:items-center sm:justify-between lg:px-8">
            <Link href="/" class="flex items-center gap-2.5">
                <span class="brand-mark" aria-hidden="true">SC</span>
                <span class="text-lg font-black">SPORT<span class="brand-accent">CENTER</span></span>
            </Link>
            <div class="flex items-center gap-4">
                <p class="text-sm text-slate-400">Temukan permainanmu. Bergerak lebih aktif.</p>
                <a
                    href="https://wa.me/6289637761500?text=Halo%20Sport%20Center%2C%20saya%20ingin%20bertanya."
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="WhatsApp Sport Center"
                    class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-[#25D366] text-white shadow-md shadow-black/20 transition hover:scale-105 hover:bg-[#20bd5a] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#25D366] focus-visible:ring-offset-2 focus-visible:ring-offset-[#001428]"
                >
                    <svg viewBox="0 0 32 32" class="size-6 fill-current" aria-hidden="true">
                        <path d="M19.11 17.42c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.67-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.49s1.07 2.89 1.22 3.09c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.5 1.69.64.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.42.25-.7.25-1.29.17-1.42-.07-.12-.27-.2-.57-.35M16.02 27.2h-.01a11.2 11.2 0 0 1-5.7-1.56l-.41-.24-4.23 1.11 1.13-4.12-.27-.42a11.18 11.18 0 0 1-1.72-5.97c0-6.19 5.04-11.23 11.23-11.23 3 0 5.82 1.17 7.94 3.29a11.16 11.16 0 0 1 3.29 7.95c0 6.19-5.04 11.23-11.25 11.23m9.56-20.8A13.43 13.43 0 0 0 16.03 2.4C8.58 2.4 2.52 8.46 2.52 15.91c0 2.38.62 4.7 1.8 6.74L2.4 29.6l7.12-1.87a13.48 13.48 0 0 0 6.5 1.66h.01c7.45 0 13.51-6.06 13.52-13.51a13.43 13.43 0 0 0-3.97-9.48Z" />
                    </svg>
                </a>
            </div>
            <p class="text-xs text-slate-500">© {{ currentYear }} Sport Center. Hak cipta dilindungi.</p>
        </div>
    </footer>
</template>
