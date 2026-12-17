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

        $units = DB::table('units')->select('id', 'sport_id')->orderBy('id')->get();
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

        if ($units->isEmpty() || $members->isEmpty()) {
            $this->command?->warn('Seeder monitoring tidak dijalankan. Pastikan data unit dan akun member sudah tersedia dengan menjalankan DatabaseSeeder.');

            return;
        }

        DB::transaction(function () use ($today, $now, $units, $members): void {
            $oldBookingIds = DB::table('transaction_bookings')
                ->whereDate('date', $today->toDateString())
                ->where('guest_name', 'like', 'Demo Monitoring %')
                ->pluck('id');

            $oldBookingInvoices = $oldBookingIds
                ->map(fn ($id) => 'BK-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT));

            $oldTransactionIds = DB::table('transactions')
                ->whereIn('invoice_number', $oldBookingInvoices)
                ->orWhere('invoice_number', self::INVOICE_PREFIX.'WALKIN-'.$today->format('Ymd'))
                ->pluck('id');

            if ($oldTransactionIds->isNotEmpty()) {
                DB::table('transaction_walk_ins')->whereIn('transaction_id', $oldTransactionIds)->delete();
                DB::table('transactions')->whereIn('id', $oldTransactionIds)->delete();
            }

            DB::table('transaction_bookings')
                ->whereIn('id', $oldBookingIds)
                ->delete();

            // Demo last successful membership scans for today's Monitoring screen.
            $activeMemberships = DB::table('transaction_memberships')
                ->join('packages', 'packages.id', '=', 'transaction_memberships.package_id')
                ->where('packages.type', 'membership')
                ->where('transaction_memberships.status', 'active')
                ->whereDate('transaction_memberships.start_date', '<=', $today->toDateString())
                ->whereDate('transaction_memberships.end_date', '>=', $today->toDateString())
                ->select('transaction_memberships.id', 'transaction_memberships.user_id', 'packages.sport_id')
                ->orderBy('transaction_memberships.id')
                ->get();

            foreach ($activeMemberships as $index => $membership) {
                $device = DB::table('devices')
                    ->leftJoin('units', 'units.id', '=', 'devices.unit_id')
                    ->where('devices.status', 'active')
                    ->where(function ($query) use ($membership): void {
                        $query->where('devices.sport_id', $membership->sport_id)
                            ->orWhere('units.sport_id', $membership->sport_id);
                    })
                    ->orderByRaw('devices.unit_id IS NULL DESC')
                    ->orderBy('devices.id')
                    ->first(['devices.id']);

                if (! $device) {
                    continue;
                }

                DB::table('transaction_memberships')
                    ->where('id', $membership->id)
                    ->update([
                        'last_accessed_at' => $now->copy()->subMinutes(($index * 7) % 55),
                        'last_access_device_id' => $device->id,
                        'updated_at' => $now,
                    ]);
            }

            $transactionNumber = 0;
            $bookingNumber = 0;

            $makeTransaction = function (User $member, string $type, int $amount, string $invoice) use ($today, &$transactionNumber): int {
                $createdAt = $today->copy()->setTime(8, 0)->addMinutes($transactionNumber * 32);

                return DB::table('transactions')->insertGetId([
                    'invoice_number' => $invoice,
                    'transactionable_type' => $type === 'walk_in' ? 'walk_in' : 'booking',
                    'user_id' => $member->id,
                    'guest_name' => $member->name,
                    'guest_email' => $member->email,
                    'guest_phone' => $member->phone,
                    'total_amount' => $amount,
                    'paid_amount' => $amount,
                    'payment_method' => 'cash',
                    'payment_status' => 'fully_paid',
                    'payment_review_status' => 'accepted',
                    'booking_status' => 'approved',
                    'booking_source' => 'cashier',
                    'input_by_automatic' => true,
                    'handled_by_automatic' => true,
                    'is_free' => false,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
            };

            $makeBooking = function (int $unitId, User $member, Carbon $start, Carbon $end, string $status) use (&$bookingNumber, $today): int {
                $bookingNumber++;

                return DB::table('transaction_bookings')->insertGetId([
                    'user_id' => $member->id,
                    'guest_name' => 'Demo Monitoring '.$member->name,
                    'guest_email' => $member->email,
                    'guest_phone' => $member->phone,
                    'unit_id' => $unitId,
                    'date' => $today->toDateString(),
                    'start_time' => $start->format('H:i:s'),
                    'end_time' => $end->format('H:i:s'),
                    'status' => $status,
                    'access_count' => 0,
                    'created_at' => $today->copy()->setTime(8, 0)->addMinutes($bookingNumber * 25),
                    'updated_at' => now(),
                ]);
            };

            // Four completed transaction_bookings to populate the morning transaction history.
            for ($i = 0; $i < 4; $i++) {
                $unit = $units[$i % $units->count()];
                $member = $members[$i % $members->count()];
                $start = $today->copy()->setTime(8 + $i, 0);
                $end = $start->copy()->addHour();

                $bookingId = $makeBooking($unit->id, $member, $start, $end, 'completed');
                $invoice = 'BK-'.str_pad((string) $bookingId, 6, '0', STR_PAD_LEFT);
                $makeTransaction($member, 'booking', 80000 + ($i * 10000), $invoice);
                $transactionNumber++;
            }

            // One booking that is active right now.
            $activeUnit = $units[4 % $units->count()];
            $activeMember = $members[4 % $members->count()];
            $activeBookingId = $makeBooking(
                $activeUnit->id,
                $activeMember,
                $now->copy()->subMinutes(25),
                $now->copy()->addMinutes(35),
                'confirmed'
            );
            $activeInvoice = 'BK-'.str_pad((string) $activeBookingId, 6, '0', STR_PAD_LEFT);
            $makeTransaction($activeMember, 'booking', 120000, $activeInvoice);
            $transactionNumber++;

            // One active walk-in purchase, represented by its usage-session detail.
            if ($units->count() > 1) {
                $walkInUnit = $units[5 % $units->count()];
                $walkInMember = $members[5 % $members->count()];
                $walkInTransactionId = $makeTransaction(
                    $walkInMember,
                    'walk_in',
                    50000,
                    self::INVOICE_PREFIX.'WALKIN-'.$today->format('Ymd')
                );
                $transactionNumber++;

                DB::table('transaction_walk_ins')->insert([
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
                    'created_at' => $today->copy()->setTime(11, 30),
                    'updated_at' => $now,
                ]);
            }

            // Create hourly incoming transaction_bookings from the next full hour through 21:00.
            // Rotate across units so every unit can show a realistic evening timeline.
            $incomingStart = $now->copy()->addHour()->startOfHour();
            $eveningEnd = $today->copy()->setTime(21, 0);

            for ($i = 0, $start = $incomingStart->copy(); $start->lessThanOrEqualTo($eveningEnd); $i++, $start->addHour()) {
                $unit = $units[($i + 6) % $units->count()];
                $member = $members[($i + 6) % $members->count()];

                $bookingId = $makeBooking($unit->id, $member, $start, $start->copy()->addHour(), 'confirmed');
                $invoice = 'BK-'.str_pad((string) $bookingId, 6, '0', STR_PAD_LEFT);
                $makeTransaction($member, 'booking', 90000 + (($i % 4) * 10000), $invoice);
                $transactionNumber++;
            }

            $this->command?->info("Berhasil membuat {$transactionNumber} transaksi demo hari ini dan {$bookingNumber} detail booking, termasuk 1 walk-in aktif jika tersedia lebih dari satu unit. Invoice booking memakai format BK-ID agar halaman detail transaksi dapat menemukan data booking. Tidak membuat atau mengubah device access log.");
        });
    }
}
