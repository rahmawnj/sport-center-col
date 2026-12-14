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
                <section class="grid gap-5 md:grid-cols-2 xl:grid-cols-4">
                    <a :href="'https://wa.me/' + contact.whatsapp" target="_blank" rel="noopener noreferrer"
                        class="group rounded-2xl border border-slate-100 bg-white p-6 shadow-[0_8px_30px_rgba(15,23,42,0.05)] transition duration-200 hover:-translate-y-1 hover:shadow-lg">
                        <span class="grid size-12 place-items-center rounded-2xl bg-[#e9f9ed] text-[#159447]"><MessageCircle class="size-6" /></span>
                        <p class="mt-5 text-sm font-semibold text-slate-500">WhatsApp</p>
                        <p class="mt-1 text-lg font-bold text-[#001428]">{{ contact.phone }}</p>
                        <span class="mt-4 inline-flex max-w-full items-center gap-2 whitespace-nowrap text-sm font-bold leading-none text-[#587600]">Chat sekarang <ArrowUpRight class="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" /></span>
                    </a>

                    <a :href="'tel:' + contact.phone"
                        class="group rounded-2xl border border-slate-100 bg-white p-6 shadow-[0_8px_30px_rgba(15,23,42,0.05)] transition duration-200 hover:-translate-y-1 hover:shadow-lg">
                        <span class="grid size-12 place-items-center rounded-2xl bg-[#f1f6df] text-[#587600]"><Phone class="size-6" /></span>
                        <p class="mt-5 text-sm font-semibold text-slate-500">Telepon</p>
                        <p class="mt-1 text-lg font-bold text-[#001428]">{{ contact.phone }}</p>
                        <span class="mt-4 inline-flex max-w-full items-center gap-2 whitespace-nowrap text-sm font-bold leading-none text-[#587600]">Hubungi kami <ArrowUpRight class="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" /></span>
                    </a>

                    <a :href="contact.instagramUrl" target="_blank" rel="noopener noreferrer"
                        class="group rounded-2xl border border-slate-100 bg-white p-6 shadow-[0_8px_30px_rgba(15,23,42,0.05)] transition duration-200 hover:-translate-y-1 hover:shadow-lg">
                        <span class="grid size-12 place-items-center rounded-2xl bg-[#fff0f5] text-[#c13584]"><AtSign class="size-6" /></span>
                        <p class="mt-5 text-sm font-semibold text-slate-500">Instagram</p>
                        <p class="mt-1 text-lg font-bold text-[#001428]">{{ contact.instagram }}</p>
                        <span class="mt-4 inline-flex max-w-full items-center gap-2 whitespace-nowrap text-sm font-bold leading-none text-[#587600]">Kunjungi Instagram <ArrowUpRight class="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" /></span>
                    </a>

                    <a :href="contact.mapsUrl" target="_blank" rel="noopener noreferrer"
                        class="group rounded-2xl border border-slate-100 bg-white p-6 shadow-[0_8px_30px_rgba(15,23,42,0.05)] transition duration-200 hover:-translate-y-1 hover:shadow-lg">
                        <span class="grid size-12 place-items-center rounded-2xl bg-[#eef4ff] text-[#3b6fc4]"><MapPin class="size-6" /></span>
                        <p class="mt-5 text-sm font-semibold text-slate-500">Alamat</p>
                        <p class="mt-1 text-lg font-bold text-[#001428]">{{ contact.address }}</p>
                        <span class="mt-4 inline-flex max-w-full items-center gap-2 whitespace-nowrap text-sm font-bold leading-none text-[#587600]">Buka Google Maps <ArrowUpRight class="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" /></span>
                    </a>
                </section>

                <section class="mt-8">
                    <div class="min-h-[420px] overflow-hidden rounded-2xl border border-slate-200 bg-slate-200 shadow-[0_8px_30px_rgba(15,23,42,0.06)]">
                        <iframe
                            :src="contact.mapsEmbedUrl"
                            title="Peta lokasi Sport Center"
                            class="h-full min-h-[420px] w-full border-0"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            allowfullscreen
                        ></iframe>
                    </div>
                </section>

            </main>
        </div>
    </PublicLayout>
</template>
