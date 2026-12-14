<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { AtSign, MapPin, MessageCircle, Phone, ArrowUpRight } from '@lucide/vue';
import CheckoutBreadcrumbs from '@/components/CheckoutBreadcrumbs.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

defineOptions({ layout: null });

const contact = {
    phone: '089637761500',
    whatsapp: '6289637761500',
    address: 'Alamat lengkap Sport Center',
    addressNote: 'Informasi alamat akan diperbarui setelah lokasi resmi ditentukan.',
    instagram: 'Instagram Sport Center',
    instagramUrl: 'https://www.instagram.com/',
    mapsUrl: 'https://www.google.com/maps/search/?api=1&query=Sport+Center',
    mapsEmbedUrl: 'https://www.google.com/maps?q=Sport+Center&output=embed',
};
</script>

<template>
    <Head title="Kontak — Sport Center" />
    <PublicLayout>
        <div class="min-h-screen bg-slate-50 text-[#001428]">
            <header class="relative overflow-hidden [background-image:linear-gradient(rgba(0,4,11,0.82),rgba(0,4,11,0.82)),url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=2000&q=90')] bg-cover bg-center px-4 py-8 text-white sm:px-6 sm:py-10 lg:px-8 lg:py-12">
                <div class="mx-auto w-full max-w-7xl">
                    <h1 class="mb-3 text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">Hubungi kami</h1>
                    <CheckoutBreadcrumbs href="/" parent="Beranda" current="Kontak" />
                </div>
            </header>

            <main class="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
                <div class="grid items-stretch gap-8 lg:grid-cols-[0.9fr_1.1fr] lg:gap-10">
                    <section class="flex flex-col">
                        <div class="mb-7">
                            <p class="mb-3 text-sm font-bold uppercase tracking-[0.16em] text-[#587600]">Kami siap membantu</p>
                            <h2 class="text-2xl font-extrabold tracking-tight text-[#001428] sm:text-3xl">Terhubung dengan SportCenter</h2>
                            <p class="mt-3 max-w-xl text-sm leading-7 text-slate-600 sm:text-base">
                                Ada pertanyaan atau butuh bantuan? Hubungi tim SportCenter melalui kanal berikut. Kami siap membantu kebutuhan olahraga Anda.
                            </p>
                        </div>

                        <div class="flex flex-1 flex-col gap-3">
                            <a :href="'https://wa.me/' + contact.whatsapp" target="_blank" rel="noopener noreferrer"
                                class="group flex items-center gap-4 rounded-2xl border border-slate-100 bg-white p-4 shadow-[0_8px_30px_rgba(15,23,42,0.045)] transition duration-200 hover:-translate-y-0.5 hover:border-[#cce8d2] hover:shadow-lg sm:p-5">
                                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-[#e9f9ed] text-[#159447]"><MessageCircle class="size-6" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-xs font-semibold text-slate-500">WhatsApp</span>
                                    <span class="mt-1 block break-words text-base font-bold text-[#001428] sm:text-lg">{{ contact.phone }}</span>
                                    <span class="mt-1.5 inline-flex items-center gap-1 text-sm font-bold text-[#587600]">Chat sekarang <ArrowUpRight class="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" /></span>
                                </span>
                            </a>

                            <a :href="'tel:' + contact.phone"
                                class="group flex items-center gap-4 rounded-2xl border border-slate-100 bg-white p-4 shadow-[0_8px_30px_rgba(15,23,42,0.045)] transition duration-200 hover:-translate-y-0.5 hover:border-[#dce8b9] hover:shadow-lg sm:p-5">
                                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-[#f1f6df] text-[#587600]"><Phone class="size-6" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-xs font-semibold text-slate-500">Telepon</span>
                                    <span class="mt-1 block break-words text-base font-bold text-[#001428] sm:text-lg">{{ contact.phone }}</span>
                                    <span class="mt-1.5 inline-flex items-center gap-1 text-sm font-bold text-[#587600]">Hubungi kami <ArrowUpRight class="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" /></span>
                                </span>
                            </a>

                            <a :href="contact.instagramUrl" target="_blank" rel="noopener noreferrer"
                                class="group flex items-center gap-4 rounded-2xl border border-slate-100 bg-white p-4 shadow-[0_8px_30px_rgba(15,23,42,0.045)] transition duration-200 hover:-translate-y-0.5 hover:border-[#f2d7e5] hover:shadow-lg sm:p-5">
                                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-[#fff0f5] text-[#c13584]"><AtSign class="size-6" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-xs font-semibold text-slate-500">Instagram</span>
                                    <span class="mt-1 block break-words text-base font-bold text-[#001428] sm:text-lg">{{ contact.instagram }}</span>
                                    <span class="mt-1.5 inline-flex items-center gap-1 text-sm font-bold text-[#587600]">Kunjungi Instagram <ArrowUpRight class="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" /></span>
                                </span>
                            </a>

                            <a :href="contact.mapsUrl" target="_blank" rel="noopener noreferrer"
                                class="group flex items-center gap-4 rounded-2xl border border-slate-100 bg-white p-4 shadow-[0_8px_30px_rgba(15,23,42,0.045)] transition duration-200 hover:-translate-y-0.5 hover:border-[#d6e2f6] hover:shadow-lg sm:p-5">
                                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-[#eef4ff] text-[#3b6fc4]"><MapPin class="size-6" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-xs font-semibold text-slate-500">Alamat</span>
                                    <span class="mt-1 block break-words text-base font-bold text-[#001428] sm:text-lg">{{ contact.address }}</span>
                                    <span class="mt-1 block text-xs leading-5 text-slate-500">{{ contact.addressNote }}</span>
                                    <span class="mt-1.5 inline-flex items-center gap-1 text-sm font-bold text-[#587600]">Buka Google Maps <ArrowUpRight class="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" /></span>
                                </span>
                            </a>
                        </div>
                    </section>

                    <section class="min-h-[420px] overflow-hidden rounded-2xl border border-slate-200 bg-slate-200 shadow-[0_8px_30px_rgba(15,23,42,0.07)] lg:min-h-0">
                        <iframe
                            :src="contact.mapsEmbedUrl"
                            title="Peta lokasi Sport Center"
                            class="h-full min-h-[420px] w-full border-0 lg:min-h-[720px]"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            allowfullscreen
                        ></iframe>
                    </section>
                </div>
            </main>
        </div>
    </PublicLayout>
</template>
