<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowUpRight, CalendarDays, Clock3, CreditCard, Plus, Trophy } from '@lucide/vue';
import MemberDashboardLayout from '@/layouts/member/MemberDashboardLayout.vue';

defineOptions({ layout: MemberDashboardLayout });
type Booking = { id:number; date:string|null; start_time:string|null; end_time:string|null; court:string|null; sport:string|null; status:string };
type ClassBooking = { id:number; transaction_id:number|null; class_name:string; sport:string|null; trainer:string|null; date:string|null; start_time:string; end_time:string; status:string; payment_status:string|null; invoice_number:string|null };
type Membership = { id:number; package:string; sport:string|null; start_date:string|null; end_date:string|null; duration_days:number|null; status:string };
defineProps<{
  needsFaceRegistration:boolean;
  stats:{upcoming_bookings:number;completed_bookings:number;active_memberships:number;payments_count:number;payments_total:number};
  bookings:Booking[];
  classBookings:ClassBooking[];
  memberships:Membership[];
  currentMembership:{id:number;package:string;sport:string|null;start_date:string|null;end_date:string|null;duration_days:number|null}|null;
  upcomingMemberships:{id:number;package:string;sport:string|null;start_date:string|null;end_date:string|null;duration_days:number|null}[];
  activeTrainerPackages:{id:number;package:string;trainer:string;specialty:string|null;sport:string|null;start_date:string|null;expires_at:string|null;total_sessions:number;used_sessions:number;remaining_sessions:number}[];
  trainerSchedules:{id:number;trainer:string|null;package:string|null;date:string;start_time:string;end_time:string;member_attended:boolean;trainer_attended:boolean;member_confirmed_at:string|null;trainer_confirmed_at:string|null;status:string;can_confirm:boolean}[];
}>();
const currency=(value:number)=>new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR',maximumFractionDigits:0}).format(value);
const dateLabel=(value:string|null)=>value?new Date(value+'T00:00:00').toLocaleDateString('id-ID',{day:'2-digit',month:'short',year:'numeric'}):'Jadwal belum ditentukan';
const statusLabel=(value:string)=>({pending:'Menunggu pembayaran',confirmed:'Dikonfirmasi',attended:'Sudah diikuti',no_show:'Tidak hadir',completed:'Selesai',cancelled:'Dibatalkan',active:'Aktif',expired:'Kedaluwarsa'}[value]||value);
const summaries = (stats:{upcoming_bookings:number;completed_bookings:number;active_memberships:number;payments_count:number;payments_total:number}) => [
 {label:'Booking mendatang',value:String(stats.upcoming_bookings),note:'Jadwal yang sudah kamu pesan',icon:CalendarDays,tone:'lime'},
 {label:'Booking selesai',value:String(stats.completed_bookings),note:'Total sesi olahraga selesai',icon:Clock3,tone:'blue'},
 {label:'Membership aktif',value:String(stats.active_memberships),note:'Paket keanggotaan kamu',icon:Trophy,tone:'violet'},
 {label:'Total pembayaran lunas',value:currency(stats.payments_total),note:stats.payments_count+' transaksi tercatat',icon:CreditCard,tone:'orange'},
];
</script>
<template>
  <Head title="Dashboard Member" />
  <div class="space-y-7">
    <section v-if="needsFaceRegistration" class="flex flex-col gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-5 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex items-start gap-3">
        <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700"><Clock3 class="size-5" /></div>
        <div>
          <p class="font-bold text-amber-950">Registrasi wajah belum selesai</p>
          <p class="mt-1 text-sm leading-6 text-amber-900">Kamu belum memiliki foto wajah untuk akses Face Recognition. Setelah pembayaran paket berhasil, silakan hubungi petugas/Admin untuk melakukan pendaftaran wajah.</p>
        </div>
      </div>
      <span class="shrink-0 rounded-full bg-amber-100 px-3 py-1.5 text-xs font-bold text-amber-800">Perlu tindakan</span>
    </section>
    <section class="relative isolate overflow-hidden rounded-3xl bg-[#001428] p-6 text-white sm:p-8 lg:p-10">
      <div class="absolute -right-10 -top-20 -z-10 size-72 rounded-full bg-[#a4da01]/20 blur-3xl" /><div class="absolute bottom-0 right-1/4 -z-10 size-40 rounded-full bg-sky-400/10 blur-3xl" />
      <div class="grid gap-6 lg:grid-cols-[1.15fr_.85fr]">
        <div class="relative z-10">
          <p class="text-xs font-bold uppercase tracking-[.2em] text-[#b9ec35]">Keanggotaan kamu</p>
          <template v-if="currentMembership">
            <div class="mt-4 flex items-center gap-2"><span class="inline-flex items-center gap-2 rounded-full bg-[#a4da01]/15 px-3 py-1.5 text-xs font-bold text-[#c9f36a]"><span class="size-1.5 rounded-full bg-[#a4da01]" /> MEMBERSHIP AKTIF</span></div>
            <h1 class="mt-4 text-2xl font-bold tracking-tight sm:text-3xl">{{ currentMembership.package }}</h1>
            <p class="mt-2 text-sm text-slate-300">{{ currentMembership.sport || 'Sport Center' }}</p>
            <div class="mt-6 grid max-w-lg grid-cols-2 gap-3">
              <div class="rounded-2xl border border-white/10 bg-white/5 p-4"><p class="text-xs text-slate-400">Mulai aktif</p><p class="mt-2 text-sm font-bold text-white">{{ dateLabel(currentMembership.start_date) }}</p></div>
              <div class="rounded-2xl border border-white/10 bg-white/5 p-4"><p class="text-xs text-slate-400">Berlaku sampai</p><p class="mt-2 text-sm font-bold text-white">{{ dateLabel(currentMembership.end_date) }}</p></div>
            </div>
          </template>
          <template v-else>
            <h1 class="mt-4 text-2xl font-bold tracking-tight sm:text-3xl">Belum ada membership aktif</h1>
            <p class="mt-3 max-w-xl text-sm leading-6 text-slate-300">Membership yang sudah aktif akan tampil di sini, lengkap dengan tanggal mulai dan masa berlakunya.</p>
            <a href="/#membership" class="mt-6 inline-flex items-center gap-2 rounded-xl bg-[#a4da01] px-5 py-3 text-sm font-bold text-[#001428] transition hover:-translate-y-0.5 hover:bg-[#b8ec24]">Lihat paket membership <ArrowUpRight class="size-4" /></a>
          </template>
          <div v-if="upcomingMemberships.length" class="mt-5 max-w-lg space-y-2">
            <p class="text-xs font-bold uppercase tracking-[.16em] text-slate-300">Membership berikutnya</p>
            <article v-for="item in upcomingMemberships" :key="item.id" class="rounded-xl border border-sky-300/20 bg-sky-300/10 p-4">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div><p class="font-semibold text-white">{{ item.package }}</p><p class="mt-1 text-xs text-slate-300">{{ item.sport || 'Sport Center' }}</p></div>
                <span class="rounded-full bg-sky-300/15 px-2.5 py-1 text-[11px] font-bold text-sky-200">AKAN AKTIF</span>
              </div>
              <p class="mt-3 text-xs text-slate-300">Mulai {{ dateLabel(item.start_date) }} · Berakhir {{ dateLabel(item.end_date) }}</p>
            </article>
          </div>
                    <a href="/book" class="mt-6 inline-flex items-center gap-2 rounded-xl border border-white/15 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-white/10"><Plus class="size-4" /> Buat booking</a>
        </div>
        <div class="rounded-2xl border border-white/10 bg-white/[.06] p-5 sm:p-6">
          <div class="flex items-center justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-[.16em] text-[#b9ec35]">Personal trainer</p><h2 class="mt-2 text-lg font-bold text-white">Paket trainer aktif</h2></div><Trophy class="size-8 text-[#b9ec35]" /></div>
          <div v-if="activeTrainerPackages.length" class="mt-4 space-y-3">
            <article v-for="item in activeTrainerPackages" :key="item.id" class="rounded-xl border border-white/10 bg-[#00101f]/50 p-4">
              <p class="font-semibold text-white">{{ item.package }}</p>
              <p class="mt-1 text-xs text-slate-300">{{ item.trainer }}<span v-if="item.sport"> · {{ item.sport }}</span></p>
              <div class="mt-3 flex items-end justify-between gap-3"><div><p class="text-[11px] text-slate-400">Sisa sesi</p><p class="mt-1 text-lg font-bold text-[#c9f36a]">{{ item.remaining_sessions }}<span class="text-xs font-medium text-slate-400"> / {{ item.total_sessions }}</span></p></div><div class="text-right"><p class="text-[11px] text-slate-400">Berakhir</p><p class="mt-1 text-xs font-semibold text-white">{{ dateLabel(item.expires_at) }}</p></div></div>
              <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-[#a4da01]" :style="{width: (item.total_sessions ? (item.remaining_sessions / item.total_sessions) * 100 : 0) + '%'}" /></div>
            </article>
          </div>
          <div v-else class="mt-5 rounded-xl border border-dashed border-white/15 px-4 py-6 text-center"><p class="text-sm font-semibold text-white">Belum ada paket trainer aktif</p><p class="mt-1 text-xs leading-5 text-slate-400">Paket personal trainer yang aktif akan muncul di bagian ini.</p></div>
        </div>
      </div>
    </section>
    <section v-if="trainerSchedules.some(item => item.status === 'scheduled' && (!item.member_confirmed_at || !item.trainer_confirmed_at))" class="rounded-2xl border border-amber-200 bg-amber-50/70 p-5 shadow-sm sm:p-6">
      <div class="flex items-start gap-3"><div class="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700"><CalendarDays class="size-5" /></div><div><h2 class="font-bold text-slate-900">Notifikasi jadwal personal trainer</h2><p class="mt-1 text-sm text-slate-600">Ada jadwal sesi yang masih menunggu konfirmasi kehadiran. Buka detail jadwal untuk melihat status dan melakukan konfirmasi.</p></div></div>
      <div class="mt-4 space-y-2">
        <article v-for="item in trainerSchedules.filter(item => item.status === 'scheduled' && (!item.member_confirmed_at || !item.trainer_confirmed_at))" :key="item.id" class="flex flex-col gap-3 rounded-xl border border-amber-100 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
          <div><p class="font-semibold text-slate-900">{{ item.package || 'Sesi personal trainer' }}</p><p class="mt-1 text-xs text-slate-500">{{ item.trainer || 'Trainer' }} · {{ dateLabel(item.date) }} · {{ item.start_time }}–{{ item.end_time }}</p><p class="mt-2 text-xs font-medium text-amber-700">{{ !item.member_confirmed_at ? 'Menunggu konfirmasi kamu' : 'Konfirmasi kamu tersimpan' }} · {{ !item.trainer_confirmed_at ? 'Menunggu konfirmasi trainer' : 'Trainer sudah konfirmasi' }}</p></div>
          <Link :href="'/member/trainer-schedules/'+item.id" class="inline-flex items-center justify-center rounded-lg bg-[#001428] px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">Lihat detail</Link>
        </article>
      </div>
    </section>
    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <article v-for="item in summaries(stats)" :key="item.label" class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-[0_4px_20px_rgba(15,23,42,.03)] transition duration-200 hover:-translate-y-1 hover:shadow-lg"><div class="flex items-start justify-between gap-3"><div><p class="text-sm font-medium text-slate-500">{{ item.label }}</p><p class="mt-3 text-2xl font-bold tracking-tight text-slate-900">{{ item.value }}</p></div><div class="grid size-11 place-items-center rounded-xl" :class="{'bg-lime-100 text-lime-800':item.tone==='lime','bg-sky-100 text-sky-700':item.tone==='blue','bg-violet-100 text-violet-700':item.tone==='violet','bg-orange-100 text-orange-700':item.tone==='orange'}"><component :is="item.icon" class="size-5" /></div></div><p class="mt-4 text-xs text-slate-400">{{ item.note }}</p></article>
    </section>
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
      <div class="flex items-center justify-between gap-3"><div><h2 class="font-bold text-slate-900">Kelas yang saya pesan</h2><p class="mt-1 text-sm text-slate-500">Riwayat kelas dan jadwal sesi yang kamu daftarkan</p></div><Link href="/member/classes" class="text-sm font-semibold text-lime-800 hover:underline">Lihat semua</Link></div>
      <div v-if="classBookings.length" class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        <Link v-for="item in classBookings" :key="item.id" :href="item.transaction_id ? '/member/payments/'+item.transaction_id : '/member/classes'" class="rounded-xl border border-slate-100 p-4 transition hover:border-lime-300 hover:bg-lime-50/30">
          <div class="flex items-start justify-between gap-2"><div><p class="text-xs font-bold uppercase tracking-wider text-lime-700">{{ item.sport || 'Sport Center' }}</p><h3 class="mt-1 font-semibold text-slate-900">{{ item.class_name }}</h3></div><span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600">{{ statusLabel(item.status) }}</span></div>
          <p class="mt-3 text-xs text-slate-500">{{ dateLabel(item.date) }} · {{ item.start_time }}–{{ item.end_time }}</p>
          <p class="mt-1 text-xs text-slate-500">Trainer: {{ item.trainer || 'Belum ditentukan' }}</p>
          <p v-if="item.invoice_number" class="mt-2 text-[11px] text-slate-400">Invoice {{ item.invoice_number }}</p>
          <p class="mt-3 text-xs font-semibold text-lime-800">Lihat detail →</p>
        </Link>
      </div>
      <div v-else class="mt-5 rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-5 py-8 text-center"><CalendarDays class="mx-auto size-7 text-slate-400" /><h3 class="mt-2 text-sm font-semibold text-slate-800">Belum ada kelas yang dipesan</h3><p class="mt-1 text-sm text-slate-500">Kelas yang kamu daftarkan akan muncul di sini.</p><Link href="/kelas" class="mt-4 inline-flex rounded-xl bg-[#a4da01] px-4 py-2.5 text-sm font-semibold text-[#001428]">Cari kelas</Link></div>
    </section>
    <section class="grid gap-5 xl:grid-cols-[1.35fr_1fr]">
      <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex items-center justify-between gap-3"><div><h2 class="font-bold text-slate-900">Booking terbaru</h2><p class="mt-1 text-sm text-slate-500">Data booking dari akunmu</p></div><Link href="/member/bookings" class="text-sm font-semibold text-lime-800 hover:underline">Lihat semua</Link></div>
        <div v-if="bookings.length" class="mt-5 divide-y divide-slate-100"><div v-for="item in bookings" :key="item.id" class="flex items-center justify-between gap-3 py-4"><div><p class="text-sm font-semibold text-slate-900">{{ item.sport || 'Olahraga' }}<span v-if="item.court" class="font-normal text-slate-500"> · {{ item.court }}</span></p><p class="mt-1 text-xs text-slate-500">{{ dateLabel(item.date) }}<span v-if="item.start_time"> · {{ item.start_time }}–{{ item.end_time }}</span></p></div><span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600">{{ statusLabel(item.status) }}</span></div></div>
        <div v-else class="mt-5 rounded-2xl border border-dashed border-slate-200 bg-slate-50/70 px-5 py-9 text-center"><CalendarDays class="mx-auto size-8 text-slate-400" /><h3 class="mt-3 text-sm font-semibold text-slate-800">Belum ada booking</h3><p class="mt-1 text-sm text-slate-500">Booking lapangan dan datanya akan tersimpan di sini.</p><a href="/book" class="mt-4 inline-flex rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200">Cari jadwal</a></div>
      </div>
      <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex items-center justify-between gap-3"><div><h2 class="font-bold text-slate-900">Membership saya</h2><p class="mt-1 text-sm text-slate-500">Paket yang terdaftar pada akunmu</p></div><Link href="/member/membership" class="text-sm font-semibold text-violet-700 hover:underline">Lihat semua</Link></div>
        <div v-if="memberships.length" class="mt-5 space-y-3">
          <Link
            v-for="item in memberships.slice(0,3)"
            :key="item.id"
            :href="'/member/membership/'+item.id"
            class="group block rounded-2xl border border-slate-200 bg-white p-4 transition duration-200 hover:-translate-y-0.5 hover:border-lime-300 hover:bg-lime-50/30 hover:shadow-[0_8px_24px_rgba(15,23,42,.07)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-lime-500 focus-visible:ring-offset-2"
          >
            <div class="flex items-start gap-3">
              <div class="grid size-11 shrink-0 place-items-center rounded-xl bg-lime-100 text-lime-800 transition group-hover:bg-lime-200">
                <Trophy class="size-5" />
              </div>
              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-start justify-between gap-2">
                  <div class="min-w-0">
                    <p class="font-bold leading-snug text-slate-900">{{ item.package }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ item.sport || 'Sport Center' }}</p>
                  </div>
                  <span
                    class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-bold"
                    :class="{
                      'bg-amber-50 text-amber-700': item.status === 'pending',
                      'bg-lime-50 text-lime-800': item.status === 'active',
                      'bg-sky-50 text-sky-700': item.status === 'scheduled',
                      'bg-slate-100 text-slate-600': item.status === 'expired' || item.status === 'cancelled',
                    }"
                  >{{ statusLabel(item.status) }}</span>
                </div>
                <div class="mt-3 flex items-center justify-between gap-3 border-t border-slate-100 pt-3">
                  <p class="min-w-0 text-xs leading-5 text-slate-500">
                    <span class="block">Masa berlaku</span>
                    <span class="font-semibold text-slate-700">{{ dateLabel(item.start_date) }} – {{ dateLabel(item.end_date) }}</span>
                  </p>
                  <span class="inline-flex shrink-0 items-center gap-1 text-xs font-bold text-lime-800 transition group-hover:gap-2">Detail <ArrowUpRight class="size-3.5" /></span>
                </div>
              </div>
            </div>
          </Link>
        </div>
        <div v-else class="mt-5 rounded-2xl bg-gradient-to-br from-[#f5fbdc] to-[#f8fafc] p-5"><span class="inline-flex rounded-full bg-white/90 px-3 py-1 text-xs font-semibold text-slate-600">Belum berlangganan</span><h3 class="mt-4 text-lg font-bold text-slate-900">Mulai jadi member</h3><p class="mt-2 text-sm leading-6 text-slate-600">Pilih package membership yang tersedia dan pantau statusnya di sini.</p><a href="/membership" class="mt-5 inline-flex items-center gap-2 rounded-xl bg-[#001428] px-4 py-3 text-sm font-semibold text-white">Lihat package <ArrowUpRight class="size-4" /></a></div>
      </div>
    </section>
  </div>
</template>