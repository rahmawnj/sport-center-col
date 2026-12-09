<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MonitoringTodayDemoSeeder extends Seeder
{
    private const INVOICE_PREFIX = 'MONITOR-DEMO-';

    public function run(): void
    {
        $today = Carbon::today();
        $now = Carbon::now();

        $units = DB::table('units')
            ->select('id', 'sport_id', 'name')
            ->orderBy('id')
            ->get();

        if ($units->isEmpty()) {
            $this->command?->warn('Monitoring demo skipped: belum ada unit. Buat data olahraga dan unit terlebih dahulu.');

            return;
        }

        $members = User::query()
            ->whereIn('email', [
                'member@example.com',
                'andi.pratama@example.com',
                'siti.rahma@example.com',
                'budi.santoso@example.com',
                'dewi.lestari@example.com',
                'rizky.maulana@example.com',
                'putri.amelia@example.com',
                'fajar.nugraha@example.com',
            ])
            ->orderBy('id')
            ->get();

        if ($members->isEmpty()) {
            $this->command?->warn('Monitoring demo skipped: belum ada akun pelanggan. Jalankan DatabaseSeeder terlebih dahulu.');

            return;
        }

        if (! DB::getSchemaBuilder()->hasTable('device_access_logs')) {
            $this->command?->warn('Monitoring demo skipped: tabel device_access_logs belum tersedia. Jalankan php artisan migrate.');

            return;
        }

        DB::transaction(function () use ($today, $now, $units, $members): void {
            $oldTransactionIds = DB::table('transactions')
                ->where('invoice_number', 'like', self::INVOICE_PREFIX.$today->format('Ymd').'%')
                ->pluck('id');

            DB::table('device_access_logs')
                ->where('access_type', 'monitoring_demo')
                ->whereDate('scanned_at', $today->toDateString())
                ->delete();

            if ($oldTransactionIds->isNotEmpty()) {
                DB::table('sport_usage_sessions')->whereIn('transaction_id', $oldTransactionIds)->delete();
                DB::table('device_access_logs')->whereIn('transaction_id', $oldTransactionIds)->delete();
                DB::table('transactions')->whereIn('id', $oldTransactionIds)->delete();
            }

            DB::table('bookings')
                ->whereDate('date', $today->toDateString())
                ->where('guest_name', 'like', 'Demo Monitoring %')
                ->delete();

            $transactionIndex = 0;
            $createdTransactions = 0;
            $createdBookings = 0;
            $createdScans = 0;

            $createTransaction = function (User $member, string $category, int $index) use ($today, &$createdTransactions): int {
                $createdAt = $today->copy()->setTime(8, 0)->addMinutes(min(238, $index * 34));
                $invoice = self::INVOICE_PREFIX.$today->format('Ymd').'-'.$category.'-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);

                $id = DB::table('transactions')->insertGetId([
                    'invoice_number' => $invoice,
                    'transactionable_type' => $category === 'walkin' ? 'walk_in' : 'booking',
                    'user_id' => $member->id,
                    'guest_name' => $member->name,
                    'guest_email' => $member->email,
                    'guest_phone' => $member->phone,
                    'total_amount' => $category === 'walkin' ? 50000 : 100000,
                    'paid_amount' => $category === 'walkin' ? 50000 : 100000,
                    'payment_method' => 'cash',
                    'payment_status' => 'fully_paid',
                    'payment_review_status' => 'accepted',
                    'booking_source' => 'cashier',
                    'is_free' => false,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);

                $createdTransactions++;

                return $id;
            };

            $createScan = function (
                int $unitId,
                int $sportId,
                User $member,
                int $transactionId,
                ?int $bookingId,
                Carbon $scannedAt,
                bool $allowed
            ) use (&$createdScans): void {
                $device = DB::table('devices')
                    ->where('unit_id', $unitId)
                    ->orderBy('id')
                    ->first();

                if (! $device) {
                    $device = DB::table('devices')
                        ->where('sport_id', $sportId)
                        ->whereNull('unit_id')
                        ->orderBy('id')
                        ->first();
                }

                DB::table('device_access_logs')->insert([
                    'device_id' => $device?->id,
                    'unit_id' => $unitId,
                    'sport_id' => $sportId,
                    'user_id' => $member->id,
                    'transaction_id' => $transactionId,
                    'booking_id' => $bookingId,
                    'access_type' => 'monitoring_demo',
                    'allowed' => $allowed,
                    'scanned_at' => $scannedAt,
                ]);

                $createdScans++;
            };

            // Four completed morning bookings, distributed across the available units.
            for ($slot = 0; $slot < 4; $slot++) {
                $unit = $units[$slot % $units->count()];
                $member = $members[$slot % $members->count()];
                $start = $today->copy()->setTime(8 + $slot, 0);
                $end = $start->copy()->addHour();
                $transactionId = $createTransaction($member, 'booking', $transactionIndex++);
                $bookingId = DB::table('bookings')->insertGetId([
                    'user_id' => $member->id,
                    'guest_name' => 'Demo Monitoring '.$member->name,
                    'guest_email' => $member->email,
                    'guest_phone' => $member->phone,
                    'unit_id' => $unit->id,
                    'date' => $today->toDateString(),
                    'start_time' => $start->format('H:i:s'),
                    'end_time' => $end->format('H:i:s'),
                    'status' => 'completed',
                    'scan_count' => 2,
                    'created_at' => $start->copy()->subMinutes(30),
                    'updated_at' => $end,
                ]);
                $createdBookings++;

                $createScan($unit->id, $unit->sport_id, $member, $transactionId, $bookingId, $start->copy()->addMinutes(5), true);
                $createScan($unit->id, $unit->sport_id, $member, $transactionId, $bookingId, $start->copy()->addMinutes(10), false);
            }

            // One booking that is active at the moment this seeder is executed.
            $activeUnit = $units[4 % $units->count()];
            $activeMember = $members[4 % $members->count()];
            $activeStart = $now->copy()->subMinutes(25);
            $activeEnd = $now->copy()->addMinutes(35);
            $activeTransactionId = $createTransaction($activeMember, 'booking', $transactionIndex++);
            $activeBookingId = DB::table('bookings')->insertGetId([
                'user_id' => $activeMember->id,
                'guest_name' => 'Demo Monitoring '.$activeMember->name,
                'guest_email' => $activeMember->email,
                'guest_phone' => $activeMember->phone,
                'unit_id' => $activeUnit->id,
                'date' => $today->toDateString(),
                'start_time' => $activeStart->format('H:i:s'),
                'end_time' => $activeEnd->format('H:i:s'),
                'status' => 'confirmed',
                'scan_count' => 1,
                'created_at' => $today->copy()->setTime(11, 30),
                'updated_at' => $now,
            ]);
            $createdBookings++;
            $createScan($activeUnit->id, $activeUnit->sport_id, $activeMember, $activeTransactionId, $activeBookingId, $now->copy()->subMinutes(5), true);

            // A live walk-in session on another unit when the center has more than one.
            if ($units->count() > 1) {
                $walkInUnit = $units[($units->search(fn ($unit) => $unit->id === $activeUnit->id) + 1) % $units->count()];
                $walkInMember = $members[5 % $members->count()];
                $walkInTransactionId = $createTransaction($walkInMember, 'walkin', $transactionIndex++);
                DB::table('sport_usage_sessions')->insert([
                    'transaction_id' => $walkInTransactionId,
                    'sport_id' => $walkInUnit->sport_id,
                    'unit_id' => $walkInUnit->id,
                    'start_time' => $now->copy()->subMinutes(15),
                    'end_time' => $now->copy()->addMinutes(45),
                    'duration_minutes' => 60,
                    'subtotal' => 50000,
                    'pricing_breakdown' => json_encode(['source' => 'monitoring_demo']),
                    'started_at' => $now->copy()->subMinutes(15),
                    'status' => 'active',
                    'created_at' => $today->copy()->setTime(11, 50),
                    'updated_at' => $now,
                ]);
                $createScan($walkInUnit->id, $walkInUnit->sport_id, $walkInMember, $walkInTransactionId, null, $now->copy()->subMinutes(2), true);
            }

            // Two upcoming bookings, with their schedule kept after the current time.
            for ($upcomingIndex = 0; $upcomingIndex < 2; $upcomingIndex++) {
                $unit = $units[($upcomingIndex + 6) % $units->count()];
                $member = $members[($upcomingIndex + 6) % $members->count()];
                $start = $now->copy()->addMinutes(50 + ($upcomingIndex * 70));
                $end = $start->copy()->addHour();
                $transactionId = $createTransaction($member, 'booking', $transactionIndex++);
                DB::table('bookings')->insert([
                    'user_id' => $member->id,
                    'guest_name' => 'Demo Monitoring '.$member->name,
                    'guest_email' => $member->email,
                    'guest_phone' => $member->phone,
                    'unit_id' => $unit->id,
                    'date' => $today->toDateString(),
                    'start_time' => $start->format('H:i:s'),
                    'end_time' => $end->format('H:i:s'),
                    'status' => 'confirmed',
                    'scan_count' => 0,
                    'created_at' => $today->copy()->setTime(11, 55)->addMinutes($upcomingIndex),
                    'updated_at' => $now,
                ]);
                $createdBookings++;
            }

            $this->command?->info("Monitoring demo seeded for {$today->toDateString()}: {$createdTransactions} transaksi, {$createdBookings} booking, {$createdScans} scan log. Data transaksi dibuat pada rentang 08.00–12.00; satu booking aktif dan jadwal berikutnya dihitung relatif terhadap waktu eksekusi.");
        });
    }
}
