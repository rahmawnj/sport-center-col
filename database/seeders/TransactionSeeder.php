<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\ClassSchedule;
use App\Models\Court;
use App\Models\FacilityUsageSession;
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

        $trainers = Trainer::query()->with('sports:id')->orderBy('id')->get();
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
                $courts, $classSchedules, $sports, $trainers
            ): void {
                $sport = null;
                $amount = 0.0;
                if ($type === 'membership') {
                    $package = $membershipPackages[($index - 1) % $membershipPackages->count()];
                    $sport = $sports->firstWhere('id', $package->sport_id) ?? Sport::query()->findOrFail($package->sport_id);
                    $amount = (float) ($package->price ?: $package->pricingRules()->orderByDesc('priority')->value('price') ?: 0);
                } elseif ($type === 'booking') {
                    $package = $bookingPackages[($index - 1) % $bookingPackages->count()];
                    $sport = Sport::query()->findOrFail($package->sport_id);
                    $court = $courts->first(fn (Court $court) => (int) $court->sport_id === (int) $sport->id)
                        ?? $courts->first();
                    $amount = (float) ($package->price ?: 100000) + (float) $court->price_adjustment;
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
                    $package = Package::query()->where('type', 'membership')->orderBy('id')->skip(($index - 1) % max(1, Package::query()->where('type', 'membership')->count()))->firstOrFail();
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
                    $package = Package::query()->where('type', 'session')->orderBy('id')->skip(($index - 1) % max(1, Package::query()->where('type', 'session')->count()))->firstOrFail();
                    $court = $courts->first(fn (Court $court) => (int) $court->sport_id === (int) $package->sport_id)
                        ?? $courts->first();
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
                        'status' => in_array($paymentStatus, ['failed', 'refunded'], true) ? 'cancelled' : ($statusIsPaid ? 'confirmed' : 'pending'),
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                    } elseif ($type === 'trainer_package') {
                    $package = TrainerPackage::query()->where('is_active', true)->orderBy('id')->skip(($index - 1) % max(1, TrainerPackage::query()->where('is_active', true)->count()))->firstOrFail();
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
                    $court = $courts->first(fn (Court $court) => (int) $court->sport_id === (int) $sport->id);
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
                        'status' => in_array($paymentStatus, ['failed', 'refunded'], true) ? 'cancelled' : ($statusIsPaid ? 'completed' : 'pending'),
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
