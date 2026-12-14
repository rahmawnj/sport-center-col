<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import CheckoutBreadcrumbs from '@/components/CheckoutBreadcrumbs.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

type Selection = {
    purchase_type: 'membership' | 'trainer';
    package: { id: number; name: string; sport_id: number; sport: string; duration_days: number; price: number } | null;
    trainer_package: { id: number; name: string; total_sessions: number; duration_days: number; price: number } | null;
    trainer: { id: number; name: string; specialty: string | null } | null;
    total: number;
    payment_method: 'qris';
};
type CurrentUser = { name: string; email: string } | null;

const props = defineProps<{ selection: Selection; currentUser: CurrentUser; appName: string }>();
const showPhotoNotice = ref(false);
const isRedirecting = ref(false);
const form = useForm({
    purchase_type: props.selection.purchase_type,
    package_id: props.selection.package?.id ?? null as number | null,
    trainer_package_id: props.selection.trainer_package?.id ?? null as number | null,
    trainer_id: props.selection.trainer?.id ?? null as number | null,
    payment_method: props.selection.payment_method,
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    terms_accepted: false,
});

onMounted(() => {
    const key = 'sport-center-membership-selection-v1';
    const selection = {
        purchase_type: props.selection.purchase_type,
        package_id: props.selection.package?.id ?? null,
        trainer_package_id: props.selection.trainer_package?.id ?? null,
        trainer_id: props.selection.trainer?.id ?? null,
        payment_method: props.selection.payment_method,
    };

    // setItem otomatis mengganti pilihan lama dengan pilihan terbaru.
    localStorage.setItem(key, JSON.stringify(selection));

    // Query sudah diamankan di localStorage dan session server, jadi URL bisa dirapikan.
    if (window.location.search) {
        window.history.replaceState(window.history.state, '', window.location.pathname);
    }
});

const currency = (amount: number) => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
}).format(amount);
const duration = (days: number) => days >= 30 && days % 30 === 0 ? `${days / 30} bulan` : `${days} hari`;

const switchToMemberLogin = () => {
    if (isRedirecting.value) return;
    router.post('/membership/register/switch-account', {}, {
        onStart: () => { isRedirecting.value = true; },
        onFinish: () => { isRedirecting.value = false; },
    });
};

const submit = () => {
    showPhotoNotice.value = true;
};

const confirmSubmit = () => {
    if (form.processing || isRedirecting.value) return;
    showPhotoNotice.value = false;
    form.post('/membership/register', {
        preserveScroll: true,
        onSuccess: () => localStorage.removeItem('sport-center-membership-selection-v1'),
    });
};
</script>

<template>
    <Head :title="`Pendaftaran ${selection.purchase_type === 'trainer' ? 'Personal Trainer' : 'Membership'} — ${appName}`" />
    <PublicLayout>
        <main class="min-h-screen bg-[#f7f9f3] text-[#001428]">
            <div v-if="form.processing || isRedirecting" class="fixed inset-0 z-[200] flex flex-col items-center justify-center bg-white/85 px-6 text-center backdrop-blur-sm" role="status" aria-live="polite">
                <div class="grid size-16 place-items-center rounded-full bg-[#f1f8df]">
                    <span class="size-9 animate-spin rounded-full border-[3px] border-[#dce8bd] border-t-[#789900]"></span>
                </div>
                <p class="mt-5 text-base font-extrabold text-[#001428]">Sedang memproses pendaftaran</p>
                <p class="mt-1 text-sm text-slate-500">Mohon tunggu, jangan tutup atau muat ulang halaman.</p>
            </div>
            <div v-if="showPhotoNotice" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 px-4 py-8" role="dialog" aria-modal="true" aria-labelledby="photo-notice-title">
                <div class="w-full max-w-md rounded-3xl bg-white p-7 shadow-2xl sm:p-8">
                    <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-[#f1f8df] text-2xl text-[#668500]">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="size-7" aria-hidden="true"><path d="M14 4h-4l-2 3H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2-3Z"/><circle cx="12" cy="13" r="3.5"/></svg>
                    </div>
                    <h2 id="photo-notice-title" class="mt-5 text-center text-xl font-black text-[#001428]">Setelah melakukan pembayaran</h2>
                    <p class="mt-4 text-center text-base leading-7 text-slate-600">
                        Setelah membayar, lapor ke admin atau kasir untuk mendaftarkan wajah sebagai akses masuk fasilitas.
                    </p>
                    <button type="button" :disabled="form.processing || isRedirecting" @click="confirmSubmit" class="mt-6 w-full disabled:cursor-not-allowed disabled:opacity-60 rounded-full bg-[#a4da01] px-6 py-3.5 font-black text-[#001428] transition hover:bg-[#b8ec24]">
                        Saya mengerti, lanjutkan
                    </button>
                </div>
            </div>
            <section class="relative overflow-hidden bg-[linear-gradient(rgba(0,5,14,0.28),rgba(0,5,14,0.28)),radial-gradient(ellipse_at_top_right,rgba(120,153,0,0.08),transparent_45%)] bg-gradient-to-br from-[#00040b] via-[#000b16] to-[#001526] px-5 py-14 text-white sm:py-16 md:py-20">
                <div class="mx-auto max-w-6xl">
                    <p class="text-xs font-black uppercase tracking-[.2em] text-[#b7e934]">Langkah terakhir</p>
                    <h1 class="mt-2 text-4xl font-black tracking-tight sm:text-5xl lg:text-6xl">Lengkapi pendaftaranmu</h1>
                    <CheckoutBreadcrumbs
                        href="/membership#pilih-paket"
                        parent="Membership"
                        :current="selection.purchase_type === 'trainer' ? 'Pendaftaran personal trainer' : 'Pendaftaran membership'"
                    />
                    <p class="mt-4 max-w-2xl leading-7 text-slate-300">Pilihan paket yang kamu tentukan sudah dibawa ke halaman ini. Periksa ringkasannya, lalu lengkapi data akun.</p>
                </div>
            </section>

            <section class="mx-auto grid max-w-6xl gap-8 px-5 py-10 lg:grid-cols-[1.1fr_.9fr] lg:gap-10 lg:py-16">
                <div class="rounded-3xl border border-slate-200 bg-white p-7 shadow-sm sm:p-10">
                    <div class="mb-7">
                        <p class="text-sm font-black uppercase tracking-[.16em] text-[#789900]">Data pendaftaran</p>
                        <h2 class="mt-2 text-3xl font-black tracking-tight">Informasi member</h2>
                    </div>

                    <div v-if="currentUser" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5">
                        <div class="flex items-center gap-3"><span class="grid size-11 place-items-center rounded-xl bg-white text-emerald-700"><i class="fa-solid fa-user-check"></i></span><div><p class="text-xs font-bold uppercase tracking-wider text-emerald-700">Login sebagai member</p><p class="mt-1 font-extrabold text-slate-900">{{ currentUser.name }}</p><p class="text-sm text-slate-600">{{ currentUser.email }}</p></div></div>
                        <p class="mt-4 text-sm leading-6 text-slate-600">Paket akan langsung ditambahkan ke akun yang sedang aktif.</p>
                    </div>

                    <form class="mt-6 space-y-5" @submit.prevent="submit">
                        <template v-if="!currentUser">
                            <div><label for="name" class="mb-2 block text-base font-extrabold text-slate-800">Nama lengkap</label><input id="name" v-model="form.name" type="text" autocomplete="name" required class="form-input text-base" placeholder="Nama sesuai identitas" /><p v-if="form.errors.name" class="mt-1 text-sm text-rose-600">{{ form.errors.name }}</p></div>
                            <div><label for="email" class="mb-2 block text-sm font-bold text-slate-700">Alamat email</label><input id="email" v-model="form.email" type="email" autocomplete="email" required class="form-input" placeholder="nama@email.com" /><p v-if="form.errors.email" class="mt-1 text-sm text-rose-600">{{ form.errors.email }}</p></div>
                            <div><label for="phone" class="mb-2 block text-sm font-bold text-slate-700">Nomor WhatsApp / HP</label><input id="phone" v-model="form.phone" type="tel" autocomplete="tel" required class="form-input" placeholder="08xxxxxxxxxx" /><p v-if="form.errors.phone" class="mt-1 text-sm text-rose-600">{{ form.errors.phone }}</p></div>
                            <div class="grid gap-5 sm:grid-cols-2">
                                <div><label for="password" class="mb-2 block text-sm font-bold text-slate-700">Password</label><input id="password" v-model="form.password" type="password" autocomplete="new-password" required minlength="8" class="form-input" placeholder="Minimal 8 karakter" /><p v-if="form.errors.password" class="mt-1 text-sm text-rose-600">{{ form.errors.password }}</p></div>
                                <div><label for="password_confirmation" class="mb-2 block text-sm font-bold text-slate-700">Ulangi password</label><input id="password_confirmation" v-model="form.password_confirmation" type="password" autocomplete="new-password" required minlength="8" class="form-input" placeholder="Ulangi password" /></div>
                            </div>
                        </template>

                        <label class="flex cursor-pointer items-start gap-3 rounded-2xl bg-slate-50 p-4 text-sm leading-6 text-slate-600">
                            <input v-model="form.terms_accepted" type="checkbox" required class="mt-1 size-4 accent-[#789900]" />
                            <span>Saya menyetujui ketentuan pembelian dan memastikan pilihan paket di atas sudah benar.</span>
                        </label>
                        <p v-if="form.errors.terms_accepted" class="text-sm text-rose-600">{{ form.errors.terms_accepted }}</p>
                        <p v-if="form.errors.package_id || form.errors.trainer_package_id || form.errors.trainer_id" class="text-sm text-rose-600">{{ form.errors.package_id || form.errors.trainer_package_id || form.errors.trainer_id }}</p>

                        <button type="submit" :disabled="form.processing" class="flex w-full items-center justify-center gap-3 rounded-full bg-[#a4da01] px-6 py-4 font-black text-[#001428] transition hover:bg-[#b8ec24] disabled:cursor-not-allowed disabled:opacity-50">
                            <i v-if="form.processing" class="fa-solid fa-spinner fa-spin"></i>
                            {{ form.processing ? 'Menyimpan pendaftaran…' : currentUser ? 'Lanjutkan checkout' : 'Buat akun & lanjutkan checkout' }}
                            <i v-if="!form.processing" class="fa-solid fa-arrow-right"></i>
                        </button>
                    </form>

                    <div v-if="!currentUser" class="mt-6 rounded-2xl bg-slate-50 p-4 text-center text-sm text-slate-600">
                        <p>Sudah punya akun member?</p>
                        <button type="button" :disabled="isRedirecting" @click="switchToMemberLogin" class="mt-2 font-bold disabled:cursor-not-allowed disabled:opacity-50 text-[#668500] underline underline-offset-4">Keluar dari halaman ini dan login dengan akun member</button>
                    </div>
                </div>

                <aside class="h-fit rounded-3xl border border-slate-200 bg-white p-7 shadow-sm sm:p-8 lg:sticky lg:top-8">
                    <p class="text-xs font-black uppercase tracking-[.18em] text-[#789900]">Review pilihan</p>
                    <h2 class="mt-2 text-2xl font-black tracking-tight">Ringkasan pesanan</h2>
                    <div v-if="selection.package" class="mt-6 rounded-2xl bg-[#f6f8f2] p-5">
                        <p class="text-sm font-extrabold uppercase tracking-wider text-slate-600">Membership · {{ selection.package.sport }}</p>
                        <h3 class="mt-2 text-xl font-black tracking-tight">{{ selection.package.name }}</h3>
                        <p class="mt-2 text-base font-medium text-slate-600">Masa berlaku {{ duration(selection.package.duration_days) }}</p>
                        <p class="mt-5 text-xl font-black">{{ currency(selection.package.price) }}</p>
                    </div>
                    <div v-if="selection.trainer_package" class="mt-4 rounded-2xl border border-slate-200 p-5">
                        <p class="text-xs font-bold uppercase tracking-wider text-[#789900]">{{ selection.package ? 'Add-on personal trainer' : 'Paket personal trainer' }} · {{ selection.trainer_package.sport }}</p>
                        <h3 class="mt-2 text-lg font-black tracking-tight">{{ selection.trainer_package.name }}</h3>
                        <p class="mt-2 text-base font-medium text-slate-600">{{ selection.trainer_package.total_sessions }} sesi · {{ duration(selection.trainer_package.duration_days) }}</p>
                        <div class="mt-3 flex items-center justify-between gap-3 text-sm"><span class="text-slate-500">Trainer pilihan</span><strong>{{ selection.trainer?.name }}</strong></div>
                        <p class="mt-4 text-lg font-black">{{ currency(selection.trainer_package.price) }}</p>
                    </div>
                    <div class="mt-6 rounded-2xl border border-[#dce9b8] bg-[#f7fbe9] p-4"><p class="text-sm font-extrabold uppercase tracking-wider text-slate-600">Metode pembayaran</p><div class="mt-3 flex items-center gap-3"><span class="grid size-11 place-items-center rounded-xl bg-white text-xl text-[#668500]"><i class="fa-solid fa-qrcode"></i></span><div><strong class="text-base text-[#001428]">QRIS</strong></div></div></div>
                    <div class="mt-6 flex items-center justify-between border-t border-slate-100 pt-5"><span class="font-bold text-slate-600">Total pilihan</span><strong class="text-2xl font-black text-[#001428]">{{ currency(selection.total) }}</strong></div>
                </aside>
            </section>
        </main>
    </PublicLayout>
</template>

<style scoped>
.form-input { width: 100%; min-height: 52px; border: 1px solid #cbd5e1; border-radius: 14px; background: white; padding: 14px 16px; color: #001428; font-size: 1rem; font-weight: 500; line-height: 1.5; outline: none; transition: border-color .15s ease, box-shadow .15s ease; }
.form-input:focus { border-color: #8dbb00; box-shadow: 0 0 0 3px rgba(164,218,1,.18); }
</style>
