<?php

namespace Database\Seeders;

use App\Models\BookingTimeSlot;
use App\Models\ClassSchedule;
use App\Models\MemberTrainerPackage;
use App\Models\Package;
use App\Models\SessionParticipant;
use App\Models\Sport;
use App\Models\Transaction;
use App\Models\Trainer;
use App\Models\TrainerPackage;
use App\Models\User;
use App\Models\UserMembership;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TransactionSeeder extends Seeder
{
    private const TOTAL_TRANSACTIONS = 5000;

    private const INVOICE_PREFIX = 'DEMO-2026-';

    public function run(): void
    {
        $members = User::query()->whereHas('memberProfile')->orderBy('id')->get();
        $membershipPackages = Package::query()->where('type', 'membership')->orderBy('id')->get();
        $bookingPackages = Package::query()->where('type', 'session')->orderBy('id')->get();
        $entryPackages = Package::query()->where('type', 'entry')->orderBy('id')->get();
        $trainerPackages = TrainerPackage::query()->where('is_active', true)->orderBy('id')->get();
        $units = DB::table('units')->where('status', 'available')->orderBy('id')->get();
        $classSchedules = ClassSchedule::query()->where('is_active', true)->with('sportClass')->orderBy('id')->get();
        $sports = Sport::query()->where('status', 'active')->orderBy('id')->get();

        if ($members->isEmpty() || $membershipPackages->isEmpty() || $bookingPackages->isEmpty()
            || $entryPackages->isEmpty() || $trainerPackages->isEmpty() || $units->isEmpty()
            || $classSchedules->isEmpty() || $sports->isEmpty()) {
            throw new RuntimeException(
                'TransactionSeeder membutuhkan member, paket membership/session/entry, paket trainer, unit, jadwal kelas aktif, dan olahraga aktif. Jalankan seeder katalog terlebih dahulu.'
            );
        }

        $trainers = Trainer::query()->with('sports:id')->orderBy('id')->get();
        if ($trainers->isEmpty()) {
            throw new RuntimeException('TransactionSeeder membutuhkan minimal satu trainer.');
        }

        $from = now()->copy()->subYear()->startOfDay();
        $until = now()->copy()->endOfDay();
        $created = 0;
        $skipped = 0;

        for ($index = 1; $index <= self::TOTAL_TRANSACTIONS; $index++) {
            $invoice = self::INVOICE_PREFIX.str_pad((string) $index, 5, '0', STR_PAD_LEFT);

            if (Transaction::query()->where('invoice_number', $invoice)->exists()) {
                $skipped++;
                continue;
            }

            $createdAt = Carbon::createFromTimestamp(random_int($from->timestamp, $until->timestamp));
            $member = $members[($index - 1) % $members->count()];
            $customerName = $member->name;
            // Spread the demo data across all transaction categories used by the app.
            $type = match (($index - 1) % 10) {
                0, 1 => 'membership',
                2, 3, 4 => 'booking',
                5 => 'trainer_package',
                6, 7 => 'class',
                8 => 'entry',
                default => 'walk_in',
            };
            $customerType = in_array($type, ['membership', 'trainer_package'], true)
                ? 'member'
                : ($index % 5 === 0 ? 'guest' : 'member');
            $userId = $customerType === 'member' ? $member->id : null;
            $guestName = $customerType === 'guest' ? 'Pelanggan Umum '.str_pad((string) $index, 4, '0', STR_PAD_LEFT) : $customerName;

            $paymentStatus = $this->paymentStatus();
            $paymentMethod = ['cash', 'bank_transfer', 'qris'][random_int(0, 2)];
            DB::transaction(function () use (
                $index, $invoice, $createdAt, $member, $userId, $guestName, $type,
                $paymentStatus, $paymentMethod, &$created,
                $membershipPackages, $bookingPackages, $entryPackages, $trainerPackages,
                $units, $classSchedules, $sports, $trainers
            ): void {
                $sport = null;
                $amount = 0.0;
                if ($type === 'membership') {
                    $package = $membershipPackages[($index - 1) % $membershipPackages->count()];
                    $sport = $sports->firstWhere('id', $package->sport_id) ?? Sport::query()->findOrFail($package->sport_id);
                    $amount = (float) ($package->price ?: $package->pricingRules()->orderByDesc('priority')->value('price') ?: 0);
                } elseif ($type === 'booking') {
                    $package = $bookingPackages[($index - 1) % $bookingPackages->count()];
                    $sport = $sports->firstWhere('id', $package->sport_id) ?? Sport::query()->findOrFail($package->sport_id);
                    $venue = $units->first(fn ($venue) => (int) $venue->sport_id === (int) $sport->id)
                        ?? $units->first();
                    $amount = (float) ($package->price ?: 100000) + (float) $venue->price_adjustment;
                } elseif ($type === 'trainer_package') {
                    $package = $trainerPackages[($index - 1) % $trainerPackages->count()];
                    $sport = $sports->firstWhere('id', $package->sport_id) ?? $sports->first();
                    $amount = (float) $package->price;
                } elseif ($type === 'class') {
                    $schedule = $classSchedules[($index - 1) % $classSchedules->count()];
                    $sport = $schedule->sportClass?->sport ?? Sport::query()->firstOrFail();
                    $amount = (float) $schedule->price;
                } elseif ($type === 'entry') {
                    $package = $entryPackages[($index - 1) % $entryPackages->count()];
                    $sport = Sport::query()->findOrFail($package->sport_id);
                    $amount = (float) $package->price;
                } else {
                    $sport = $sports->firstWhere('has_walk_in', true) ?? $sports->first();
                    $amount = (float) random_int(50000, 250000);
                }

                $amount = max(0, $amount);
                $paidAmount = match ($paymentStatus) {
                    'fully_paid', 'refunded' => $amount,
                    'dp_paid' => round($amount * 0.5, 2),
                    default => 0,
                };

                $transaction = Transaction::query()->create([
                    'invoice_number' => $invoice,
                    'transactionable_type' => $type,
                    'booking_source' => $index % 4 === 0 ? 'cashier' : 'website',
                    'user_id' => $userId,
                    'guest_name' => $guestName,
                    'guest_email' => $userId ? $member->email : null,
                    'guest_phone' => $userId ? $member->phone : null,
                    'total_amount' => $amount,
                    'paid_amount' => $paidAmount,
                    'payment_method' => $paymentMethod,
                    'payment_status' => $paymentStatus,
                    'payment_review_status' => match ($paymentStatus) {
                        'fully_paid', 'refunded' => 'accepted',
                        'failed' => 'rejected',
                        default => 'pending',
                    },
                    'input_by_automatic' => true,
                    'handled_by_automatic' => true,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);

                $statusIsPaid = $paymentStatus === 'fully_paid';

                if ($type === 'membership') {
                    $package = $membershipPackages[($index - 1) % $membershipPackages->count()];
                    $endDate = $createdAt->copy()->addDays(max(1, (int) ($package->duration_days ?? 30)));
                    UserMembership::query()->create([
                        'user_id' => $member->id,
                        'transaction_id' => $transaction->id,
                        'package_id' => $package->id,
                        'start_date' => $createdAt->toDateString(),
                        'end_date' => $endDate->toDateString(),
                        'status' => match ($paymentStatus) { 'fully_paid' => ($endDate->isPast() ? 'expired' : 'active'), 'failed', 'refunded' => 'cancelled', default => 'pending' },
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                } elseif ($type === 'booking') {
                    $package = $bookingPackages[($index - 1) % $bookingPackages->count()];
                    $venue = $units->first(fn ($venue) => (int) $venue->sport_id === (int) $package->sport_id)
                        ?? $units->first();
                    $bookingDate = $createdAt->toDateString();
                    $startHour = random_int(7, 19);
                    DB::table('transaction_bookings')->insert([
                        'user_id' => $userId,
                        'guest_name' => $guestName,
                        'guest_email' => $userId ? $member->email : null,
                        'guest_phone' => $userId ? $member->phone : null,
                        'unit_id' => $venue->id,
                        'date' => $bookingDate,
                        'start_time' => sprintf('%02d:00:00', $startHour),
                        'end_time' => sprintf('%02d:00:00', min(23, $startHour + 1)),
                        'status' => in_array($paymentStatus, ['failed', 'refunded'], true) ? 'cancelled' : ($statusIsPaid ? 'confirmed' : 'pending'),
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                } elseif ($type === 'trainer_package') {
                    $package = $trainerPackages[($index - 1) % $trainerPackages->count()];
                    $trainer = $trainers->first(fn (Trainer $trainer) => $trainer->sports->contains('id', (int) $package->sport_id))
                        ?? $trainers->first();
                    $durationDays = max(1, (int) $package->duration_days);
                    MemberTrainerPackage::query()->create([
                        'user_id' => $member->id,
                        'transaction_id' => $transaction->id,
                        'trainer_package_id' => $package->id,
                        'trainer_id' => $trainer->id,
                        'sport_id' => $package->sport_id,
                        'start_date' => $createdAt->toDateString(),
                        'expires_at' => $createdAt->copy()->addDays($durationDays)->toDateString(),
                        'total_sessions' => max(1, (int) $package->total_sessions),
                        'used_sessions' => 0,
                        'trainer_share_percentage' => (float) $package->trainer_share_percentage,
                        'status' => $statusIsPaid ? 'active' : (in_array($paymentStatus, ['failed', 'refunded'], true) ? 'cancelled' : 'pending'),
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                } elseif ($type === 'class') {
                    $schedule = $classSchedules[($index - 1) % $classSchedules->count()];
                    $sessionDate = $createdAt->copy();
                    while (strtolower($sessionDate->englishDayOfWeek) !== strtolower((string) $schedule->day)) {
                        $sessionDate->addDay();
                    }
                    if ($sessionDate->greaterThan(now())) {
                        $sessionDate->subWeek();
                    }
                    SessionParticipant::query()->create([
                        'class_schedule_id' => $schedule->id,
                        'session_date' => $sessionDate->toDateString(),
                        'user_id' => null,
                        'guest_name' => $guestName,
                        'guest_email' => null,
                        'guest_phone' => null,
                        'transaction_id' => $transaction->id,
                        'price' => $amount,
                        'status' => in_array($paymentStatus, ['failed', 'refunded'], true) ? 'cancelled' : ($statusIsPaid ? 'confirmed' : 'pending'),
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                } elseif ($type === 'walk_in') {
                    $venue = $units->first(fn ($venue) => (int) $venue->sport_id === (int) $sport->id);
                    $startAt = $createdAt->copy()->setTime(random_int(7, 20), 0);
                    if ($startAt->greaterThan(now())) {
                        $startAt->subDay();
                    }
                    $durationMinutes = random_int(60, 300);
                    DB::table('transaction_walk_ins')->insert([
                        'transaction_id' => $transaction->id,
                        'sport_id' => $sport->id,
                        'unit_id' => $venue?->id,
                        'device_id' => null,
                        'start_time' => $startAt,
                        'end_time' => $startAt->copy()->addMinutes($durationMinutes),
                        'duration_minutes' => $durationMinutes,
                        'subtotal' => $amount,
                        'pricing_breakdown' => json_encode([['label' => 'Demo rate', 'amount' => $amount]]),
                        'started_at' => $statusIsPaid ? $startAt : null,
                        'finished_at' => $statusIsPaid ? $startAt->copy()->addMinutes($durationMinutes) : null,
                        'status' => in_array($paymentStatus, ['failed', 'refunded'], true) ? 'cancelled' : ($statusIsPaid ? 'completed' : 'pending'),
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                }

                $created++;
            });
        }

        $bookingCreated = $this->seedAnnualBookings();
        $this->command?->info("TransactionSeeder selesai: {$created} transaksi umum baru, {$bookingCreated} booking tahunan beserta transaksinya, {$skipped} transaksi demo sebelumnya dilewati. Target transaksi umum: ".self::TOTAL_TRANSACTIONS.'.');
    }

    /**
     * Generate a dense year of booking activity as part of the main transaction seeder.
     * These booking rows use their own invoice convention (BK-<booking id>) so the
     * transaction detail resolver can locate the related booking.
     */
    private function seedAnnualBookings(): int
    {
        $units = DB::table('units')
            ->join('sports', 'sports.id', '=', 'units.sport_id')
            ->where('sports.has_booking', true)
            ->where('sports.status', 'active')
            ->where('units.status', 'available')
            ->select(['units.id', 'units.sport_id', 'units.price_adjustment', 'sports.turnaround_minutes'])
            ->orderBy('units.id')
            ->get();

        $members = User::query()->whereHas('memberProfile')->orderBy('id')->get();
        $slotsBySportDay = BookingTimeSlot::query()
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get()
            ->groupBy(fn (BookingTimeSlot $slot) => $slot->sport_id.'|'.$slot->day);

        if ($units->isEmpty() || $members->isEmpty() || $slotsBySportDay->isEmpty()) {
            throw new RuntimeException(
                'TransactionSeeder membutuhkan unit aktif pada olahraga yang mendukung booking, akun member, dan master jam booking aktif.'
            );
        }

        $from = Carbon::today()->subDays(364);
        $days = (int) $from->diffInDays(Carbon::today()) + 1;
        $basePerDay = intdiv(5000, $days);
        $extraDays = 5000 % $days;
        $created = 0;

        DB::transaction(function () use ($units, $members, $slotsBySportDay, $from, $days, $basePerDay, $extraDays, &$created): void {
            $oldBookingIds = DB::table('transaction_bookings')
                ->where('guest_name', 'like', 'Demo Booking Annual %')
                ->pluck('id');

            if ($oldBookingIds->isNotEmpty()) {
                $oldInvoices = $oldBookingIds->map(
                    fn ($id) => 'BK-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT)
                );
                DB::table('transactions')->whereIn('invoice_number', $oldInvoices)->delete();
                DB::table('transaction_bookings')->whereIn('id', $oldBookingIds)->delete();
            }

            $number = 0;
            for ($dayIndex = 0; $dayIndex < $days; $dayIndex++) {
                $date = $from->copy()->addDays($dayIndex);
                $dayName = strtolower($date->englishDayOfWeek);
                $target = $basePerDay + ($dayIndex < $extraDays ? 1 : 0);
                $candidates = [];

                foreach ($units as $unit) {
                    $slots = $slotsBySportDay->get($unit->sport_id.'|'.$dayName, collect());
                    $turnaround = max(0, (int) $unit->turnaround_minutes);
                    foreach ($slots as $slot) {
                        $windowStart = $this->timeToMinutes((string) $slot->start_time);
                        $windowEnd = $this->timeToMinutes((string) $slot->end_time);
                        $duration = 60;
                        for ($start = $windowStart; $start + $duration <= $windowEnd; $start += $duration + $turnaround) {
                            $candidates[] = [
                                'unit' => $unit,
                                'start' => $start,
                                'end' => $start + $duration,
                                'price' => (float) $slot->price + (float) $unit->price_adjustment,
                                'turnaround' => $turnaround,
                            ];
                        }
                    }
                }

                shuffle($candidates);
                $selected = [];
                $occupied = [];
                foreach ($candidates as $candidate) {
                    $unitId = (int) $candidate['unit']->id;
                    $conflict = collect($occupied[$unitId] ?? [])->contains(
                        fn (array $period) => $candidate['start'] < ($period['end'] + $candidate['turnaround'])
                            && ($candidate['end'] + $candidate['turnaround']) > $period['start']
                    );
                    if ($conflict) {
                        continue;
                    }
                    $selected[] = $candidate;
                    $occupied[$unitId][] = ['start' => $candidate['start'], 'end' => $candidate['end']];
                    if (count($selected) >= $target) {
                        break;
                    }
                }

                if (count($selected) < $target) {
                    throw new RuntimeException("Slot booking aktif tidak cukup untuk membuat {$target} booking tanpa bentrok pada {$date->toDateString()}.");
                }

                foreach ($selected as $candidate) {
                    $number++;
                    $member = $members[($number - 1) % $members->count()];
                    $startTime = $this->minutesToTime($candidate['start']);
                    $endTime = $this->minutesToTime($candidate['end']);
                    $createdAt = $date->copy()->setTime(max(0, intdiv($candidate['start'], 60) - 1), random_int(0, 59));
                    if ($createdAt->greaterThan(now())) {
                        $createdAt = now()->copy()->subMinutes(random_int(1, 90));
                    }

                    $isPast = $date->isBefore(today())
                        || ($date->isToday() && $candidate['end'] <= (now()->hour * 60 + now()->minute));
                    $bookingStatus = $isPast ? 'completed' : 'confirmed';

                    $bookingId = DB::table('transaction_bookings')->insertGetId([
                        'user_id' => $member->id,
                        'guest_name' => 'Demo Booking Annual '.$member->name,
                        'guest_email' => $member->email,
                        'guest_phone' => $member->phone,
                        'unit_id' => $candidate['unit']->id,
                        'date' => $date->toDateString(),
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                        'status' => $bookingStatus,
                        'access_count' => $isPast ? random_int(1, 3) : 0,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);

                    DB::table('transactions')->insert([
                        'invoice_number' => 'BK-'.str_pad((string) $bookingId, 6, '0', STR_PAD_LEFT),
                        'transactionable_type' => 'booking',
                        'booking_source' => random_int(1, 4) === 1 ? 'cashier' : 'website',
                        'user_id' => $member->id,
                        'guest_name' => $member->name,
                        'guest_email' => $member->email,
                        'guest_phone' => $member->phone,
                        'total_amount' => max(0, $candidate['price']),
                        'paid_amount' => max(0, $candidate['price']),
                        'payment_method' => ['cash', 'bank_transfer', 'qris'][random_int(0, 2)],
                        'payment_status' => 'fully_paid',
                        'payment_review_status' => 'accepted',
                        'booking_status' => 'approved',
                        'input_by_automatic' => true,
                        'handled_by_automatic' => true,
                        'is_free' => false,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                    $created++;
                }
            }
        });

        return $created;
    }

    private function timeToMinutes(string $time): int
    {
        [$hours, $minutes] = array_pad(explode(':', $time), 2, '0');
        return ((int) $hours * 60) + (int) $minutes;
    }

    private function minutesToTime(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }

    private function paymentStatus(): string
    {
        $value = random_int(1, 100);

        return match (true) {
            $value <= 76 => 'fully_paid',
            $value <= 86 => 'unpaid',
            $value <= 93 => 'dp_paid',
            $value <= 97 => 'refunded',
            default => 'failed',
        };
    }
}
