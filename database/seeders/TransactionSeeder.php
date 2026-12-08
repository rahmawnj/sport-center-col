<?php

namespace Database\\Seeders;

use App\\Models\\Booking;
use App\\Models\\ClassSchedule;
use App\\Models\\Court;
use App\\Models\\FacilityUsageSession;
use App\\Models\\MemberTrainerPackage;
use App\\Models\\Package;
use App\\Models\\SessionParticipant;
use App\\Models\\Sport;
use App\\Models\\Transaction;
use App\\Models\\Trainer;
use App\\Models\\TrainerPackage;
use App\\Models\\User;
use App\\Models\\UserMembership;
use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Carbon;
use Illuminate\\Support\\Facades\\DB;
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
        $courts = Court::query()->where('status', 'available')->orderBy('id')->get();
        $classSchedules = ClassSchedule::query()->where('is_active', true)->with('sportClass')->orderBy('id')->get();
        $sports = Sport::query()->where('status', 'active')->orderBy('id')->get();

        if ($members->isEmpty() || $membershipPackages->isEmpty() || $bookingPackages->isEmpty()
            || $entryPackages->isEmpty() || $trainerPackages->isEmpty() || $courts->isEmpty()
            || $classSchedules->isEmpty() || $sports->isEmpty()) {
            throw new RuntimeException(
                'TransactionSeeder membutuhkan member, paket membership/session/entry, paket trainer, lapangan, jadwal kelas aktif, dan olahraga aktif. Jalankan seeder katalog terlebih dahulu.'
            );
        }

        $trainers = Trainer::query()->orderBy('id')->get();
        if ($trainers->isEmpty()) {
            throw new RuntimeException('TransactionSeeder membutuhkan minimal satu trainer.');
        }

        $from = Carbon::parse('2025-12-08')->startOfDay();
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
            $customerType = $index % 5 === 0 ? 'guest' : 'member';
            $userId = $customerType === 'member' ? $member->id : null;
            $guestName = $customerType === 'guest' ? 'Pelanggan Umum '.str_pad((string) $index, 4, '0', STR_PAD_LEFT) : $customerName;

            // Spread the demo data across all transaction categories used by the app.
            $type = match (($index - 1) % 10) {
                0, 1 => 'membership',
                2, 3, 4 => 'booking',
                5 => 'trainer_package',
                6, 7 => 'class',
                8 => 'entry',
                default => 'walk_in',
            };

            $paymentStatus = $this->paymentStatus();
            $paymentMethod = ['cash', 'bank_transfer', 'qris'][random_int(0, 2)];
            $paidAmount = match ($paymentStatus) {
                'fully_paid', 'refunded' => 0, // Filled with the final amount after pricing is known.
                'dp_paid' => null,
                default => 0,
            };

            DB::transaction(function () use (
                $index, $invoice, $createdAt, $member, $userId, $guestName, $type,
                $paymentStatus, $paymentMethod, &$created, &$paidAmount
            ): void {
                $sport = null;
                $amount = 0.0;
                $related = null;

                if ($type === 'membership') {
                    $package = Package::query()->where('type', 'membership')->orderBy('id')->skip(($index - 1) % max(1, Package::query()->where('type', 'membership')->count()))->firstOrFail();
                    $sport = Sport::query()->findOrFail($package->sport_id);
                    $amount = (float) ($package->price ?: $package->pricingRules()->orderByDesc('priority')->value('price') ?: 0);
                } elseif ($type === 'booking') {
                    $package = Package::query()->where('type', 'session')->orderBy('id')->skip(($index - 1) % max(1, Package::query()->where('type', 'session')->count()))->firstOrFail();
                    $sport = Sport::query()->findOrFail($package->sport_id);
                    $court = Court::query()->where('sport_id', $sport->id)->where('status', 'available')->orderBy('id')->first()
                        ?? Court::query()->where('status', 'available')->orderBy('id')->firstOrFail();
                    $amount = (float) ($package->price ?: 100000) + (float) $court->price_adjustment;
                } elseif ($type === 'trainer_package') {
                    $package = TrainerPackage::query()->where('is_active', true)->orderBy('id')->skip(($index - 1) % max(1, TrainerPackage::query()->where('is_active', true)->count()))->firstOrFail();
                    $sport = Sport::query()->find($package->sport_id) ?? Sport::query()->firstOrFail();
                    $amount = (float) $package->price;
                } elseif ($type === 'class') {
                    $schedule = ClassSchedule::query()->where('is_active', true)->with('sportClass')->orderBy('id')->skip(($index - 1) % max(1, ClassSchedule::query()->where('is_active', true)->count()))->firstOrFail();
                    $sport = $schedule->sportClass?->sport ?? Sport::query()->firstOrFail();
                    $amount = (float) $schedule->price;
                } elseif ($type === 'entry') {
                    $package = Package::query()->where('type', 'entry')->orderBy('id')->skip(($index - 1) % max(1, Package::query()->where('type', 'entry')->count()))->firstOrFail();
                    $sport = Sport::query()->findOrFail($package->sport_id);
                    $amount = (float) $package->price;
                } else {
                    $sport = Sport::query()->where('has_walk_in', true)->orderBy('id')->first()
                        ?? Sport::query()->firstOrFail();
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

                $statusIsPaid = in_array($paymentStatus, ['fully_paid', 'refunded'], true);

                if ($type === 'membership') {
                    $package = Package::query()->where('type', 'membership')->orderBy('id')->skip(($index - 1) % max(1, Package::query()->where('type', 'membership')->count()))->firstOrFail();
                    $endDate = $createdAt->copy()->addDays(max(1, (int) ($package->duration_days ?? 30)));
                    UserMembership::query()->create([
                        'user_id' => $member->id,
                        'transaction_id' => $transaction->id,
                        'package_id' => $package->id,
                        'start_date' => $createdAt->toDateString(),
                        'end_date' => $endDate->toDateString(),
                        'status' => $paymentStatus === 'unpaid' || $paymentStatus === 'failed' ? 'pending' : ($endDate->isPast() ? 'expired' : 'active'),
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                } elseif ($type === 'booking') {
                    $package = Package::query()->where('type', 'session')->orderBy('id')->skip(($index - 1) % max(1, Package::query()->where('type', 'session')->count()))->firstOrFail();
                    $court = Court::query()->where('sport_id', $package->sport_id)->where('status', 'available')->orderBy('id')->first()
                        ?? Court::query()->where('status', 'available')->orderBy('id')->firstOrFail();
                    $bookingDate = $createdAt->toDateString();
                    $startHour = random_int(7, 19);
                    $booking = Booking::query()->create([
                        'user_id' => $userId,
                        'guest_name' => $guestName,
                        'guest_email' => $userId ? $member->email : null,
                        'guest_phone' => $userId ? $member->phone : null,
                        'court_id' => $court->id,
                        'date' => $bookingDate,
                        'start_time' => sprintf('%02d:00:00', $startHour),
                        'end_time' => sprintf('%02d:00:00', min(23, $startHour + 1)),
                        'status' => $paymentStatus === 'failed' ? 'cancelled' : ($statusIsPaid ? 'confirmed' : 'pending'),
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                    $transaction->update(['invoice_number' => 'DEMO-2026-BK-'.str_pad((string) $booking->id, 7, '0', STR_PAD_LEFT)]);
                } elseif ($type === 'trainer_package') {
                    $package = TrainerPackage::query()->where('is_active', true)->orderBy('id')->skip(($index - 1) % max(1, TrainerPackage::query()->where('is_active', true)->count()))->firstOrFail();
                    $trainer = Trainer::query()->whereHas('sports', fn ($query) => $query->where('sports.id', $package->sport_id))->orderBy('id')->first()
                        ?? Trainer::query()->orderBy('id')->firstOrFail();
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
                        'status' => $statusIsPaid ? 'active' : 'pending',
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                } elseif ($type === 'class') {
                    $schedule = ClassSchedule::query()->where('is_active', true)->orderBy('id')->skip(($index - 1) % max(1, ClassSchedule::query()->where('is_active', true)->count()))->firstOrFail();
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
                        'status' => $statusIsPaid ? 'confirmed' : 'pending',
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                } elseif ($type === 'walk_in') {
                    $court = Court::query()->where('sport_id', $sport->id)->where('status', 'available')->orderBy('id')->first();
                    $startAt = $createdAt->copy()->setTime(random_int(7, 20), 0);
                    if ($startAt->greaterThan(now())) {
                        $startAt->subDay();
                    }
                    $durationMinutes = random_int(60, 300);
                    FacilityUsageSession::query()->create([
                        'transaction_id' => $transaction->id,
                        'sport_id' => $sport->id,
                        'court_id' => $court?->id,
                        'device_id' => null,
                        'start_time' => $startAt,
                        'end_time' => $startAt->copy()->addMinutes($durationMinutes),
                        'duration_minutes' => $durationMinutes,
                        'subtotal' => $amount,
                        'pricing_breakdown' => [['label' => 'Demo rate', 'amount' => $amount]],
                        'started_at' => $statusIsPaid ? $startAt : null,
                        'finished_at' => $statusIsPaid ? $startAt->copy()->addMinutes($durationMinutes) : null,
                        'status' => $paymentStatus === 'failed' ? 'cancelled' : ($statusIsPaid ? 'completed' : 'pending'),
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                }

                $created++;
            });
        }

        $this->command?->info("TransactionSeeder selesai: {$created} transaksi baru, {$skipped} transaksi demo sebelumnya dilewati. Target: ".self::TOTAL_TRANSACTIONS.'.');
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
