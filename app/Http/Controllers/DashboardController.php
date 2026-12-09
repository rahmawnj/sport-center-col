<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\FacilityUsageSession;
use App\Models\Unit;
use App\Models\Transaction;
use App\Models\SessionParticipant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group_by' => ['nullable', 'in:day,month'],
        ]);

        // Default report period: the last 7 calendar days, including today.
        $from = $filters['from'] ?? Carbon::today()->subDays(6)->toDateString();
        $to = $filters['to'] ?? Carbon::today()->toDateString();
        $groupBy = $filters['group_by'] ?? 'day';

        // Reunit reports include only fully paid transactions accepted by the reviewer.
        $successfulTransactions = Transaction::query()
            ->where('payment_status', 'fully_paid')
            ->where('payment_review_status', 'accepted')
            ->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to));

        $summary = [
            'transaction_count' => (clone $successfulTransactions)->count(),
            'revenue' => (float) (clone $successfulTransactions)->sum('total_amount'),
            'average_transaction' => (float) ((clone $successfulTransactions)->avg('total_amount') ?? 0),
        ];

        $categories = [
            'booking' => 'Booking Lapangan',
            'membership' => 'Membership',
            'trainer_package' => 'Paket Trainer',
            'class' => 'Kelas',
        ];

        $categoryAggregates = (clone $successfulTransactions)
            ->selectRaw("COALESCE(NULLIF(transactionable_type, ''), 'other') as type, COUNT(*) as transaction_count, SUM(total_amount) as revenue")
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        $categoryRows = collect($categories)->map(function (string $label, string $type) use ($categoryAggregates) {
            $row = $categoryAggregates->get($type);

            return [
                'type' => $type,
                'label' => $label,
                'transaction_count' => (int) ($row?->transaction_count ?? 0),
                'revenue' => (float) ($row?->revenue ?? 0),
            ];
        })->values();

        $dateGrouping = $groupBy === 'month'
            ? "DATE_FORMAT(created_at, '%Y-%m-01')"
            : 'DATE(created_at)';

        $dailyRows = (clone $successfulTransactions)
            ->selectRaw("{$dateGrouping} as date, COUNT(*) as transaction_count, SUM(total_amount) as revenue")
            ->groupByRaw($dateGrouping)
            ->orderByDesc('date')
            ->get()
            ->sortBy('date')
            ->map(fn ($row) => [
                'date' => (string) $row->date,
                'transaction_count' => (int) $row->transaction_count,
                'revenue' => (float) $row->revenue,
            ])
            ->values();

        $paymentMethods = (clone $successfulTransactions)
            ->selectRaw("COALESCE(NULLIF(payment_method, ''), 'other') as method, COUNT(*) as transaction_count, SUM(total_amount) as revenue")
            ->groupBy('method')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => [
                'method' => $row->method,
                'label' => match ($row->method) {
                    'cash' => 'Tunai',
                    'bank_transfer' => 'Transfer bank',
                    'qris' => 'QRIS',
                    default => 'Lainnya',
                },
                'transaction_count' => (int) $row->transaction_count,
                'revenue' => (float) $row->revenue,
            ])
            ->values();

        return Inertia::render('Dashboard', [
            'summary' => $summary,
            'categoryRows' => $categoryRows,
            'dailyRows' => $dailyRows,
            'paymentMethods' => $paymentMethods,
            'filters' => ['from' => $from, 'to' => $to, 'group_by' => $groupBy],
        ]);
    }

    public function monitoring(Request $request): Response
    {
        // Monitoring is an operational view for today; historical reporting belongs in Dashboard.
        $selectedDate = Carbon::today()->toDateString();
        $nowTime = Carbon::now()->format('H:i');

        $selectedBookings = Booking::with(['court:id,name', 'user:id,name'])
            ->whereDate('date', $selectedDate)
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('start_time')
            ->get();

        // Include paid walk-in sessions in the live unit timeline.
        $usageSessions = FacilityUsageSession::query()
            ->with('transaction.user:id,name')
            ->whereIn('status', ['pending', 'active'])
            ->whereDate('start_time', $selectedDate)
            ->get();

        $unitScanCounts = DB::table('device_access_logs')
            ->select('unit_id', DB::raw('COUNT(*) as scan_count'), DB::raw('SUM(CASE WHEN allowed = 1 THEN 1 ELSE 0 END) as successful_scan_count'))
            ->whereDate('scanned_at', $selectedDate)
            ->whereNotNull('unit_id')
            ->groupBy('unit_id')
            ->get()
            ->keyBy('unit_id');

        $sportWideScanCounts = DB::table('device_access_logs')
            ->select('sport_id', DB::raw('COUNT(*) as scan_count'))
            ->whereDate('scanned_at', $selectedDate)
            ->whereNull('unit_id')
            ->whereNotNull('sport_id')
            ->groupBy('sport_id')
            ->pluck('scan_count', 'sport_id');

        $selectedClasses = SessionParticipant::query()
            ->with([
                'user:id,name',
                'schedule.sportClass.sport:id,name',
                'schedule.trainer:id,name',
                'transaction:id,payment_status,invoice_number',
            ])
            ->whereDate('session_date', $selectedDate)
            ->where('status', '!=', 'cancelled')
            ->get()
            ->map(fn (SessionParticipant $participant) => [
                'id' => $participant->id,
                'class_name' => $participant->schedule?->sportClass?->name ?? 'Kelas',
                'sport' => $participant->schedule?->sportClass?->sport?->name,
                'trainer' => $participant->schedule?->trainer?->name,
                'customer' => $participant->user?->name ?? $participant->guest_name ?? 'Peserta',
                'start_time' => substr((string) $participant->schedule?->start_time, 0, 5),
                'end_time' => substr((string) $participant->schedule?->end_time, 0, 5),
                'status' => $participant->status,
                'payment_status' => $participant->transaction?->payment_status,
                'invoice_number' => $participant->transaction?->invoice_number,
            ])
            ->sortBy('start_time')
            ->values();

        $unitMonitor = Unit::with('sport:id,name')
            ->orderBy('name')
            ->get()
            ->map(function (Unit $unit) use ($selectedBookings, $usageSessions, $nowTime, $unitScanCounts) {
                $unitBookings = $selectedBookings->where('unit_id', $unit->id);
                $unitSessions = $usageSessions->where('unit_id', $unit->id);

                $currentSession = $unitSessions->first(fn (FacilityUsageSession $session) => in_array($session->status, ['pending', 'active'], true)
                    && $session->start_time?->format('H:i') <= $nowTime
                    && $session->end_time?->format('H:i') > $nowTime);
                $currentBooking = $unitBookings->first(fn (Booking $booking) => substr((string) $booking->start_time, 0, 5) <= $nowTime
                    && substr((string) $booking->end_time, 0, 5) > $nowTime);

                $current = $currentSession ? [
                    'type' => 'walkin',
                    'state' => $currentSession->status === 'active' ? 'in_use' : 'scheduled',
                    'customer' => $currentSession->transaction?->user?->name ?? $currentSession->transaction?->guest_name ?? 'Pelanggan umum',
                    'start_time' => $currentSession->start_time?->format('H:i'),
                    'end_time' => $currentSession->end_time?->format('H:i'),
                ] : ($currentBooking ? [
                    'type' => 'booking',
                    'state' => ((int) ($currentBooking->scan_count ?? 0)) > 0 ? 'in_use' : 'scheduled',
                    'customer' => $currentBooking->user?->name ?? $currentBooking->guest_name ?? 'Umum',
                    'start_time' => substr((string) $currentBooking->start_time, 0, 5),
                    'end_time' => substr((string) $currentBooking->end_time, 0, 5),
                ] : null);

                $upcomingItems = collect();
                foreach ($unitBookings->filter(fn (Booking $booking) => substr((string) $booking->start_time, 0, 5) > $nowTime) as $booking) {
                    $upcomingItems->push([
                        'type' => 'booking',
                        'customer' => $booking->user?->name ?? $booking->guest_name ?? 'Umum',
                        'start_time' => substr((string) $booking->start_time, 0, 5),
                        'end_time' => substr((string) $booking->end_time, 0, 5),
                        'status' => $booking->status,
                        'sort_time' => substr((string) $booking->start_time, 0, 5),
                    ]);
                }
                foreach ($unitSessions->filter(fn (FacilityUsageSession $session) => $session->status === 'pending'
                    && $session->start_time?->format('H:i') > $nowTime) as $session) {
                    $upcomingItems->push([
                        'type' => 'walkin',
                        'customer' => $session->transaction?->user?->name ?? $session->transaction?->guest_name ?? 'Pelanggan umum',
                        'start_time' => $session->start_time?->format('H:i'),
                        'end_time' => $session->end_time?->format('H:i'),
                        'status' => 'confirmed',
                        'sort_time' => $session->start_time?->format('H:i'),
                    ]);
                }
                $upcoming = $upcomingItems->sortBy('sort_time')->first();

                return [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'sport' => $unit->sport?->name,
                    'sport_id' => $unit->sport_id,
                    'status' => $unit->status,
                    'in_use' => ($current['state'] ?? null) === 'in_use',
                    'current' => $current,
                    'upcoming' => $upcoming ? [
                        'type' => $upcoming['type'],
                        'customer' => $upcoming['customer'],
                        'start_time' => $upcoming['start_time'],
                        'end_time' => $upcoming['end_time'],
                        'status' => $upcoming['status'],
                    ] : null,
                    'scan_count' => (int) ($unitScanCounts[$unit->id]->scan_count ?? 0),
                    'successful_scan_count' => (int) ($unitScanCounts[$unit->id]->successful_scan_count ?? 0),
                ];
            })
            ->values();

        $bookings = $selectedBookings->map(fn (Booking $booking) => [
            'id' => $booking->id,
            'court' => $booking->court?->name,
            'customer' => $booking->user?->name ?? $booking->guest_name ?? 'Umum',
            'start_time' => substr((string) $booking->start_time, 0, 5),
            'end_time' => substr((string) $booking->end_time, 0, 5),
            'status' => $booking->status,
        ])->values();

        $recentTransactions = Transaction::with('user:id,name')
            ->whereDate('created_at', $selectedDate)
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'customer' => $transaction->user?->name ?? $transaction->guest_name ?? 'Pelanggan umum',
                'amount' => (float) $transaction->total_amount,
                'payment_status' => $transaction->payment_status,
                'created_at' => $transaction->created_at?->format('H:i:s'),
            ]);

        return Inertia::render('Monitoring', [
            'generatedAt' => now()->format('H:i:s'),
            'courtMonitor' => $unitMonitor,
            'sportWideScanCounts' => $sportWideScanCounts->map(fn ($count) => (int) $count),
            'bookings' => $bookings,
            'todaysClasses' => $selectedClasses,
            'recentTransactions' => $recentTransactions,
        ]);
    }
}
