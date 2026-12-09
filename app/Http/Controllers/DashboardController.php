<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Unit;
use App\Models\Transaction;
use App\Models\SessionParticipant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
            ->map(function (Unit $unit) use ($selectedBookings, $nowTime) {
                $unitBookings = $selectedBookings->where('unit_id', $unit->id);
                $current = $unitBookings->first(fn (Booking $booking) => substr((string) $booking->start_time, 0, 5) <= $nowTime
                    && substr((string) $booking->end_time, 0, 5) > $nowTime);
                $upcoming = $unitBookings->first(fn (Booking $booking) => substr((string) $booking->start_time, 0, 5) > $nowTime);

                return [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'sport' => $unit->sport?->name,
                    'status' => $unit->status,
                    'in_use' => (bool) $current,
                    'current' => $current ? [
                        'customer' => $current->user?->name ?? $current->guest_name ?? 'Umum',
                        'start_time' => substr((string) $current->start_time, 0, 5),
                        'end_time' => substr((string) $current->end_time, 0, 5),
                    ] : null,
                    'upcoming' => $upcoming ? [
                        'customer' => $upcoming->user?->name ?? $upcoming->guest_name ?? 'Umum',
                        'start_time' => substr((string) $upcoming->start_time, 0, 5),
                        'end_time' => substr((string) $upcoming->end_time, 0, 5),
                        'status' => $upcoming->status,
                    ] : null,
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
            'bookings' => $bookings,
            'todaysClasses' => $selectedClasses,
            'recentTransactions' => $recentTransactions,
        ]);
    }
}
