<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\FacilityUsageSession;
use App\Models\MemberTrainerPackage;
use App\Models\SessionParticipant;
use App\Models\Transaction;
use App\Models\UserMembership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    private const TYPES = [
        'membership' => 'Pembelian Membership',
        'trainer' => 'Pembelian Paket Trainer',
        'booking' => 'Pembelian Booking Lapangan',
        'class' => 'Pembelian Kelas',
        'walkin' => 'Walk-in',
    ];

    public function index(Request $request, ?string $type = null): Response
    {
        $type ??= 'membership';
        abort_unless(array_key_exists($type, self::TYPES), 404);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = $filters['from'] ?? now()->subDays(6)->toDateString();
        $to = $filters['to'] ?? today()->toDateString();

        try {
            return match ($type) {
                'membership' => $this->membershipReport($type, $from, $to),
                'trainer' => $this->trainerReport($type, $from, $to),
                'booking' => $this->bookingReport($type, $from, $to),
                'class' => $this->classReport($type, $from, $to),
                'walkin' => $this->walkInReport($type, $from, $to),
            };
        } catch (Throwable $exception) {
            Log::error('Report page failed to load.', [
                'report_type' => $type,
                'user_id' => $request->user()?->id,
                'url' => $request->fullUrl(),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            throw $exception;
        }
    }

    private function membershipReport(string $type, ?string $from, ?string $to): Response
    {
        $base = UserMembership::query()
            ->with([
                'user.memberProfile',
                'package.sport',
                'transaction',
            ])
            ->when($from, fn (Builder $query) => $query->whereDate('transaction_memberships.created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('transaction_memberships.created_at', '<=', $to));

        $aggregate = DB::table('transaction_memberships')
            ->leftJoin('transactions', 'transactions.id', '=', 'transaction_memberships.transaction_id')
            ->leftJoin('packages', 'packages.id', '=', 'transaction_memberships.package_id');
        $this->applyJoinedDateFilter($aggregate, $from, $to, 'transaction_memberships.created_at');
        $paymentStatus = "COALESCE(transactions.payment_status, CASE WHEN transaction_memberships.status = 'active' THEN 'fully_paid' ELSE 'unpaid' END)";
        $summary = [
            'count' => (clone $aggregate)->count('transaction_memberships.id'),
            'paid' => (float) (clone $aggregate)->whereRaw("$paymentStatus = 'fully_paid'")->sum('packages.price'),
            'pending' => (float) (clone $aggregate)->whereRaw("$paymentStatus IN ('unpaid', 'dp_paid')")->sum('packages.price'),
        ];

        $rows = $base->latest('transaction_memberships.created_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (UserMembership $membership) => [
                'id' => $membership->id,
                'transaction_id' => $membership->transaction?->id,
                'invoice_number' => $membership->transaction?->invoice_number,
                'customer_name' => $membership->user?->name ?? $membership->transaction?->guest_name ?? '—',
                'member_code' => $membership->user?->memberProfile?->member_code,
                'package_name' => $membership->package?->name ?? '—',
                'sport_name' => $membership->package?->sport?->name ?? '—',
                'start_date' => $membership->start_date?->toDateString(),
                'end_date' => $membership->end_date?->toDateString(),
                'membership_status' => $membership->status,
                'payment_status' => $this->paymentStatus($membership->transaction?->payment_status ?? ($membership->status === 'active' ? 'fully_paid' : 'unpaid')),
                'payment_method' => $membership->transaction?->payment_method,
                'amount' => (float) ($membership->package?->price ?? 0),
                'created_at' => $membership->created_at?->toISOString(),
            ]);

        return $this->render($type, $rows, $summary, $from, $to);
    }

    private function trainerReport(string $type, ?string $from, ?string $to): Response
    {
        $base = MemberTrainerPackage::query()
            ->with(['transaction', 'trainer', 'trainerPackage', 'sport', 'user.memberProfile'])
            ->when($from, fn (Builder $query) => $query->whereDate('transaction_trainer_packages.created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('transaction_trainer_packages.created_at', '<=', $to));

        $aggregate = DB::table('transaction_trainer_packages')
            ->leftJoin('transactions', 'transactions.id', '=', 'transaction_trainer_packages.transaction_id')
            ->leftJoin('trainer_packages', 'trainer_packages.id', '=', 'transaction_trainer_packages.trainer_package_id');
        $this->applyJoinedDateFilter($aggregate, $from, $to, 'transaction_trainer_packages.created_at');
        $summary = [
            'count' => (clone $aggregate)->count('transaction_trainer_packages.id'),
            'paid' => (float) (clone $aggregate)->where('transactions.payment_status', 'fully_paid')->sum('trainer_packages.price'),
            'pending' => (float) (clone $aggregate)->whereIn('transactions.payment_status', ['unpaid', 'dp_paid'])->sum('trainer_packages.price'),
        ];

        $rows = $base->latest('transaction_trainer_packages.created_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (MemberTrainerPackage $item) => [
                'id' => $item->id,
                'transaction_id' => $item->transaction?->id,
                'invoice_number' => $item->transaction?->invoice_number,
                'customer_name' => $item->user?->name ?? '—',
                'member_code' => $item->user?->memberProfile?->member_code,
                'trainer_name' => $item->trainer?->name ?? '—',
                'package_name' => $item->trainerPackage?->name ?? '—',
                'sport_name' => $item->sport?->name ?? '—',
                'purchase_status' => $item->status,
                'payment_status' => $this->paymentStatus($item->transaction?->payment_status),
                'payment_method' => $item->transaction?->payment_method,
                'amount' => (float) ($item->trainerPackage?->price ?? 0),
                'created_at' => $item->created_at?->toISOString(),
            ]);

        return $this->render($type, $rows, $summary, $from, $to);
    }

    private function bookingReport(string $type, ?string $from, ?string $to): Response
    {
        $base = Booking::query()
            ->with(['court.sport', 'user.memberProfile'])
            ->when($from, fn (Builder $query) => $query->whereDate('transaction_bookings.created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('transaction_bookings.created_at', '<=', $to));

        $bookingIds = (clone $base)->pluck('transaction_bookings.id');
        $invoiceNumbers = $bookingIds->map(fn ($id) => 'BK-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT));
        $transactions = Transaction::query()
            ->whereIn('invoice_number', $invoiceNumbers)
            ->get()
            ->keyBy('invoice_number');

        $summary = [
            'count' => (clone $base)->count(),
            'paid' => (float) $transactions->where('payment_status', 'fully_paid')->sum('total_amount'),
            'pending' => (float) $transactions->whereIn('payment_status', ['unpaid', 'dp_paid'])->sum('total_amount'),
        ];

        $rows = $base->latest('transaction_bookings.created_at')
            ->paginate(10)
            ->withQueryString()
            ->through(function (Booking $booking) use ($transactions) {
                $invoice = 'BK-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT);
                $transaction = $transactions->get($invoice);

                return [
                    'id' => $booking->id,
                    'transaction_id' => $transaction?->id,
                    'invoice_number' => $transaction?->invoice_number ?? $invoice,
                    'customer_name' => $booking->user?->name ?? $booking->guest_name ?? 'Umum',
                    'member_code' => $booking->user?->memberProfile?->member_code,
                    'sport_name' => $booking->court?->sport?->name ?? '—',
                    'unit_name' => $booking->court?->name ?? '—',
                    'booking_date' => $booking->date?->toDateString(),
                    'start_time' => substr((string) $booking->start_time, 0, 5),
                    'end_time' => substr((string) $booking->end_time, 0, 5),
                    'booking_status' => $booking->status,
                    'payment_status' => $this->paymentStatus($transaction?->payment_status),
                    'payment_method' => $transaction?->payment_method,
                    'amount' => (float) ($transaction?->total_amount ?? 0),
                    'created_at' => $booking->created_at?->toISOString(),
                ];
            });

        return $this->render($type, $rows, $summary, $from, $to);
    }

    private function classReport(string $type, ?string $from, ?string $to): Response
    {
        $base = SessionParticipant::query()
            ->with([
                'user.memberProfile',
                'schedule.sportClass.sport',
                'schedule.trainer',
                'transaction',
            ])
            ->when($from, fn (Builder $query) => $query->whereDate('transaction_class_registrations.created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('transaction_class_registrations.created_at', '<=', $to));

        $aggregate = DB::table('transaction_class_registrations')
            ->leftJoin('transactions', 'transactions.id', '=', 'transaction_class_registrations.transaction_id');
        $this->applyJoinedDateFilter($aggregate, $from, $to, 'transaction_class_registrations.created_at');
        $summary = [
            'count' => (clone $aggregate)->count('transaction_class_registrations.id'),
            'paid' => (float) (clone $aggregate)->where('transactions.payment_status', 'fully_paid')->sum('transaction_class_registrations.price'),
            'pending' => (float) (clone $aggregate)->whereIn('transactions.payment_status', ['unpaid', 'dp_paid'])->sum('transaction_class_registrations.price'),
        ];

        $rows = $base->latest('transaction_class_registrations.created_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (SessionParticipant $participant) => [
                'id' => $participant->id,
                'transaction_id' => $participant->transaction?->id,
                'invoice_number' => $participant->transaction?->invoice_number,
                'customer_name' => $participant->user?->name ?? $participant->guest_name ?? $participant->transaction?->guest_name ?? 'Umum',
                'member_code' => $participant->user?->memberProfile?->member_code,
                'class_name' => $participant->schedule?->sportClass?->name ?? '—',
                'sport_name' => $participant->schedule?->sportClass?->sport?->name ?? '—',
                'trainer_name' => $participant->schedule?->trainer?->name ?? '—',
                'session_date' => $participant->session_date?->toDateString(),
                'start_time' => substr((string) $participant->schedule?->start_time, 0, 5),
                'end_time' => substr((string) $participant->schedule?->end_time, 0, 5),
                'participant_status' => $participant->status,
                'payment_status' => $this->paymentStatus($participant->transaction?->payment_status),
                'payment_method' => $participant->transaction?->payment_method,
                'amount' => (float) $participant->price,
                'created_at' => $participant->created_at?->toISOString(),
            ]);

        return $this->render($type, $rows, $summary, $from, $to);
    }

    private function walkInReport(string $type, ?string $from, ?string $to): Response
    {
        $base = FacilityUsageSession::query()
            ->with(['transaction.user', 'sport', 'court'])
            ->whereHas('transaction', fn (Builder $query) => $query->where('transactionable_type', 'walk_in'))
            ->when($from, fn (Builder $query) => $query->whereDate('transaction_walk_ins.created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('transaction_walk_ins.created_at', '<=', $to));

        $aggregate = DB::table('transaction_walk_ins')
            ->join('transactions', 'transactions.id', '=', 'transaction_walk_ins.transaction_id')
            ->where('transactions.transactionable_type', 'walk_in');
        $this->applyJoinedDateFilter($aggregate, $from, $to, 'transaction_walk_ins.created_at');
        $summary = [
            'count' => (clone $aggregate)->count('transaction_walk_ins.id'),
            'paid' => (float) (clone $aggregate)->whereIn('transactions.payment_status', ['fully_paid', 'paid'])->sum('transactions.total_amount'),
            'pending' => (float) (clone $aggregate)->whereIn('transactions.payment_status', ['unpaid', 'dp_paid'])->sum('transactions.total_amount'),
        ];

        $rows = $base->latest('transaction_walk_ins.created_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (FacilityUsageSession $session) => [
                'id' => $session->id,
                'transaction_id' => $session->transaction?->id,
                'invoice_number' => $session->transaction?->invoice_number,
                'customer_name' => $session->transaction?->user?->name ?? $session->transaction?->guest_name ?? 'Umum',
                'sport_name' => $session->sport?->name ?? '—',
                'unit_name' => $session->court?->name ?? 'Tanpa tipe unit',
                'start_date' => $session->start_time?->toDateString(),
                'start_time' => $session->start_time?->format('H:i'),
                'end_time' => $session->end_time?->format('H:i'),
                'duration_minutes' => (int) $session->duration_minutes,
                'session_status' => $session->status,
                'payment_status' => $this->paymentStatus($session->transaction?->payment_status),
                'payment_method' => $session->transaction?->payment_method,
                'amount' => (float) ($session->transaction?->total_amount ?? $session->subtotal),
                'created_at' => $session->created_at?->toISOString(),
            ]);

        return $this->render($type, $rows, $summary, $from, $to);
    }
    private function render(string $type, $rows, array $summary, ?string $from, ?string $to): Response
    {
        return Inertia::render('admin/reports/Index', [
            'type' => $type,
            'types' => collect(self::TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'transactions' => $rows,
            'summary' => $summary,
            'filters' => ['from' => $from, 'to' => $to],
        ]);
    }

    private function applyDateFilter(Builder $query, ?string $from, ?string $to, string $column = 'created_at'): void
    {
        $query->when($from, fn (Builder $query) => $query->whereDate($column, '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate($column, '<=', $to));
    }

    private function applyJoinedDateFilter($query, ?string $from, ?string $to, string $column): void
    {
        $query->when($from, fn ($query) => $query->whereRaw("DATE($column) >= ?", [$from]))
            ->when($to, fn ($query) => $query->whereRaw("DATE($column) <= ?", [$to]));
    }

    private function paymentStatus(?string $status): string
    {
        return match ($status) {
            'fully_paid', 'paid' => 'paid',
            'dp_paid' => 'partial',
            'unpaid', null => 'pending',
            default => $status,
        };
    }
}
