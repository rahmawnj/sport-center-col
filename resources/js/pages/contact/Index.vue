<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { AtSign, MapPin, MessageCircle, Phone, ArrowUpRight, Clock3 } from '@lucide/vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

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
            <header class="relative overflow-hidden [background-image:linear-gradient(rgba(0,4,11,0.84),rgba(0,4,11,0.84)),url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=2000&q=90')] bg-cover bg-center px-4 py-12 text-white sm:px-6 sm:py-16 lg:px-8 lg:py-20">
                <div class="relative mx-auto max-w-7xl">
                    <p class="mb-3 text-xs font-bold uppercase tracking-[.22em] text-[#b6e52b]">Sport Center</p>
                    <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl lg:text-5xl">Hubungi kami</h1>
                    <p class="mt-4 max-w-2xl text-sm leading-7 text-slate-300 sm:text-base">
                        Ada pertanyaan tentang olahraga, jadwal, atau fasilitas? Hubungi tim kami melalui informasi kontak berikut.
                    </p>
                    <div class="mt-6 flex items-center gap-2 text-sm text-slate-300">
                        <a href="/" class="transition hover:text-[#b6e52b]">Beranda</a>
                        <span class="text-slate-500">/</span>
                        <span class="font-semibold text-white">Kontak</span>
                    </div>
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

                <section class="mt-8 grid gap-6 lg:grid-cols-[.8fr_1.2fr]">
                    <div class="rounded-2xl bg-[#001428] p-7 text-white shadow-[0_12px_35px_rgba(0,20,40,0.12)] sm:p-9">
                        <span class="grid size-12 place-items-center rounded-2xl bg-white/10 text-[#b6e52b]"><MapPin class="size-6" /></span>
                        <p class="mt-6 text-xs font-bold uppercase tracking-[.2em] text-[#b6e52b]">Lokasi kami</p>
                        <h2 class="mt-2 text-2xl font-semibold">Kunjungi Sport Center</h2>
                        <p class="mt-3 text-sm leading-7 text-slate-300">{{ contact.addressNote }}</p>
                        <p class="mt-5 border-t border-white/10 pt-5 text-sm font-semibold text-white">{{ contact.address }}</p>
                        <a :href="contact.mapsUrl" target="_blank" rel="noopener noreferrer"
                            class="mt-6 inline-flex min-h-11 w-fit max-w-full shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-xl bg-[#a4da01] px-6 py-3 text-sm font-extrabold leading-none text-[#001428] transition hover:bg-[#b8ec24]">
                            Petunjuk arah <ArrowUpRight class="size-4" />
                        </a>
                    </div>

                    <div class="min-h-[320px] overflow-hidden rounded-2xl border border-slate-200 bg-slate-200 shadow-[0_8px_30px_rgba(15,23,42,0.06)]">
                        <iframe
                            :src="contact.mapsEmbedUrl"
                            title="Peta lokasi Sport Center"
                            class="h-full min-h-[320px] w-full border-0"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            allowfullscreen
                        ></iframe>
                    </div>
                </section>

                <section class="mt-8 flex flex-col gap-4 rounded-2xl border border-[#e4edc8] bg-[#f7fbe9] p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
                    <div>
                        <div class="flex items-center gap-2 text-[#587600]"><Clock3 class="size-5" /><span class="text-xs font-bold uppercase tracking-[.16em]">Butuh bantuan?</span></div>
                        <h2 class="mt-2 text-xl font-bold text-[#001428]">Tim kami siap membantu.</h2>
                        <p class="mt-1 text-sm text-slate-600">Kirim pesan melalui WhatsApp untuk pertanyaan dan informasi lebih lanjut.</p>
                    </div>
                    <a :href="'https://wa.me/' + contact.whatsapp + '?text=Halo%20Sport%20Center%2C%20saya%20ingin%20bertanya.'"
                        target="_blank" rel="noopener noreferrer"
                        class="inline-flex min-h-11 w-fit max-w-full shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-xl bg-[#25D366] px-6 py-3 text-sm font-extrabold leading-none text-white transition hover:bg-[#20bd5a]">
                        <MessageCircle class="size-4" /> Chat WhatsApp
                    </a>
                </section>
            </main>
        </div>
    </PublicLayout>
</template>
