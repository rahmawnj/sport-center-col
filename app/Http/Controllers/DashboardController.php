<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Device;
use App\Models\FacilityUsageSession;
use App\Models\Unit;
use App\Models\Transaction;
use App\Models\UserMembership;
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
            'walk_in' => 'Walk-in',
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

        return Inertia::render('admin/dashboard/Index', [
            'summary' => $summary,
            'categoryRows' => $categoryRows,
            'dailyRows' => $dailyRows,
            'paymentMethods' => $paymentMethods,
            'filters' => ['from' => $from, 'to' => $to, 'group_by' => $groupBy],
        ]);
    }

    public function monitoring(): Response
    {
        return Inertia::render('admin/monitoring/Index', $this->buildMonitoringData());
    }

    public function monitoringData(): \Illuminate\Http\JsonResponse
    {
        return response()->json($this->buildMonitoringData());
    }

    private function buildMonitoringData(): array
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
            ->groupBy('class_schedule_id')
            ->map(function ($participants) {
                $participant = $participants->first();
                $schedule = $participant->schedule;
                $classNames = $participants
                    ->map(fn (SessionParticipant $item) => $item->user?->name ?? $item->guest_name ?? 'Peserta')
                    ->unique()
                    ->values();

                return [
                    'id' => $participant->id,
                    'class_name' => $schedule?->sportClass?->name ?? 'Kelas',
                    'sport' => $schedule?->sportClass?->sport?->name,
                    'trainer' => $schedule?->trainer?->name,
                    'customer' => $classNames->implode(', '),
                    'participant_count' => $participants->count(),
                    'capacity' => (int) ($schedule?->capacity ?? $schedule?->sportClass?->default_capacity ?? 0),
                    'start_time' => substr((string) $schedule?->start_time, 0, 5),
                    'end_time' => substr((string) $schedule?->end_time, 0, 5),
                    'status' => $participant->status,
                    'payment_status' => $participant->transaction?->payment_status,
                    'invoice_number' => $participant->transaction?->invoice_number,
                ];
            })
            ->sortBy('start_time')
            ->values();

        $trainerSchedules = \App\Models\TrainerSessionSchedule::query()
            ->with([
                'memberTrainerPackage.trainer.user:id,name,image_profile',
                'memberTrainerPackage.trainerPackage:id,name',
                'memberTrainerPackage.sport:id,name,icon',
                'memberTrainerPackage.user:id,name,image_profile',
            ])
            ->whereDate('session_date', $selectedDate)
            ->where('status', '!=', 'cancelled')
            ->get()
            ->groupBy(fn ($schedule) => $schedule->memberTrainerPackage?->trainer_id ?? 0)
            ->map(function ($schedules) use ($nowTime) {
                $first = $schedules->first();
                $package = $first->memberTrainerPackage;
                $trainer = $package?->trainer;
                $trainerUser = $trainer?->user;

                $items = $schedules->sortBy('start_time')->map(function ($schedule) use ($nowTime) {
                    $start = substr((string) $schedule->start_time, 0, 5);
                    $end = substr((string) $schedule->end_time, 0, 5);
                    $status = $schedule->status === 'completed' || $end <= $nowTime
                        ? 'completed'
                        : ($start <= $nowTime && $end > $nowTime ? 'in_progress' : 'upcoming');

                    return [
                        'id' => $schedule->id,
                        'member' => $schedule->memberTrainerPackage?->user?->name ?? 'Member',
                        'sport' => $schedule->memberTrainerPackage?->sport?->name ?? 'Personal Training',
                        'package' => $schedule->memberTrainerPackage?->trainerPackage?->name,
                        'start_time' => $start,
                        'end_time' => $end,
                        'status' => $status,
                        'member_attended' => (bool) $schedule->member_attended,
                        'trainer_attended' => (bool) $schedule->trainer_attended,
                    ];
                })->values();

                return [
                    'id' => $package?->trainer_id ?? $first->id,
                    'trainer_name' => $trainer?->name ?? $trainerUser?->name ?? 'Trainer',
                    'image_profile_url' => $trainerUser?->image_profile ? '/storage/'.ltrim($trainerUser->image_profile, '/') : null,
                    'session_count' => $items->count(),
                    'schedules' => $items,
                ];
            })
            ->sortBy('trainer_name')
            ->values();

        $unitMonitor = Unit::with('sport:id,name,icon,unit_type')
            ->orderBy('name')
            ->get()
            ->map(function (Unit $unit) use ($selectedBookings, $usageSessions, $nowTime) {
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
                    'state' => ((int) ($currentBooking->access_count ?? 0)) > 0 ? 'in_use' : 'scheduled',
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
                $upcoming = $upcomingItems
                    ->sortBy('sort_time')
                    ->map(fn (array $item) => [
                        'type' => $item['type'],
                        'customer' => $item['customer'],
                        'start_time' => $item['start_time'],
                        'end_time' => $item['end_time'],
                        'status' => $item['status'],
                    ])
                    ->values();

                return [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'capacity' => $unit->capacity,
                    'sport' => $unit->sport?->name,
                    'sport_icon' => $unit->sport?->icon,
                    'sport_unit_type' => $unit->sport?->unit_type,
                    'sport_id' => $unit->sport_id,
                    'status' => $unit->status,
                    'in_use' => ($current['state'] ?? null) === 'in_use',
                    'current' => $current,
                    'upcoming' => $upcoming,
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

        $todayMembershipAccesses = UserMembership::query()
            ->with([
                'user:id,name,image_profile',
                'package.sport:id,name,icon',
                'lastAccessDevice:id,name',
            ])
            ->whereNotNull('last_accessed_at')
            ->whereDate('last_accessed_at', $selectedDate)
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $selectedDate)
            ->whereDate('end_date', '>=', $selectedDate)
            ->orderByDesc('last_accessed_at')
            ->get()
            ->map(fn (UserMembership $membership) => [
                'id' => $membership->id,
                'user_id' => $membership->user_id,
                'sport_id' => $membership->package?->sport?->id,
                'member_name' => $membership->user?->name ?? 'Member',
                'image_profile_url' => $membership->user?->image_profile ? '/storage/'.ltrim($membership->user->image_profile, '/') : null,
                'sport' => $membership->package?->sport?->name ?? '—',
                'sport_icon' => $membership->package?->sport?->icon,
                'device' => $membership->lastAccessDevice?->name ?? 'Perangkat tidak tercatat',
                'accessed_at' => $membership->last_accessed_at?->format('H:i:s'),
            ])
            ->unique(fn (array $item) => $item['user_id'].'-'.($item['sport_id'] ?? 'none'))
            ->values();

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

        $devices = Device::query()
            ->with(['sport:id,name', 'unit:id,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (Device $device) => [
                'id' => $device->id,
                'name' => $device->name,
                'device_code' => $device->device_code,
                'type' => $device->type,
                'connection_type' => $device->connection_type,
                'status' => $device->status,
                'sport' => $device->sport?->name ?? $device->unit?->sport?->name,
                'unit' => $device->unit?->name,
                'last_seen_at' => $device->last_seen_at?->format('Y-m-d H:i:s'),
            ])
            ->values();

        return [
            'generatedAt' => now()->format('H:i:s'),
            'devices' => $devices,
            'courtMonitor' => $unitMonitor,
            'bookings' => $bookings,
            'todaysClasses' => $selectedClasses,
            'recentTransactions' => $recentTransactions,
            'todayMembershipAccesses' => $todayMembershipAccesses,
            'todayTrainerSchedules' => $trainerSchedules,
        ];
    }
}
