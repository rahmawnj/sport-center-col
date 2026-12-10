<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\FacilityUsageSession;
use App\Models\MemberTrainerPackage;
use App\Models\SessionParticipant;
use App\Models\Transaction;
use App\Models\UserMembership;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class MemberDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user()->loadMissing('memberProfile');
        $today = today();
        $needsFaceRegistration = blank($user->memberProfile?->face_photo_path);

        $bookings = Booking::query()
            ->with(['court:id,name,sport_id', 'court.sport:id,name', 'trainerAddon.trainer'])
            ->where('user_id', $user->id)
            ->latest('date')
            ->latest('start_time')
            ->limit(5)
            ->get()
            ->map(fn (Booking $booking) => $this->bookingRow($booking));

        $classBookings = SessionParticipant::query()
            ->with([
                'schedule.sportClass.sport:id,name',
                'schedule.trainer:id,name',
                'transaction:id,payment_status,invoice_number',
            ])
            ->where('user_id', $user->id)
            ->where('status', '!=', 'cancelled')
            ->latest('session_date')
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(fn (SessionParticipant $participant) => [
                'id' => $participant->id,
                'transaction_id' => $participant->transaction_id,
                'class_name' => $participant->schedule?->sportClass?->name ?? 'Kelas',
                'sport' => $participant->schedule?->sportClass?->sport?->name,
                'trainer' => $participant->schedule?->trainer?->name,
                'date' => $participant->session_date?->toDateString(),
                'start_time' => substr((string) $participant->schedule?->start_time, 0, 5),
                'end_time' => substr((string) $participant->schedule?->end_time, 0, 5),
                'status' => $participant->status,
                'payment_status' => $participant->transaction?->payment_status,
                'invoice_number' => $participant->transaction?->invoice_number,
            ]);

        $memberships = UserMembership::query()
            ->with('package:id,name,duration_days,sport_id', 'package.sport:id,name')
            ->where('user_id', $user->id)
            ->latest()
            ->get()
            ->map(fn (UserMembership $membership) => $this->membershipRow($membership));

        $currentMembership = UserMembership::query()
            ->with(['package:id,name,duration_days,sport_id', 'package.sport:id,name'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->latest('start_date')
            ->first();

        $upcomingMemberships = UserMembership::query()
            ->with(['package:id,name,duration_days,sport_id', 'package.sport:id,name'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereDate('start_date', '>', $today)
            ->orderBy('start_date')
            ->get()
            ->map(fn (UserMembership $membership) => [
                'id' => $membership->id,
                'package' => $membership->package?->name ?? 'Membership',
                'sport' => $membership->package?->sport?->name,
                'start_date' => $membership->start_date?->toDateString(),
                'end_date' => $membership->end_date?->toDateString(),
                'duration_days' => $membership->package?->duration_days,
            ]);

        $activeTrainerPackages = MemberTrainerPackage::query()
            ->with(['trainerPackage:id,name,total_sessions,duration_days', 'trainer:id,name,specialty', 'sport:id,name'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('expires_at', '>=', $today)
            ->whereColumn('used_sessions', '<', 'total_sessions')
            ->latest('start_date')
            ->get()
            ->map(fn (MemberTrainerPackage $item) => [
                'id' => $item->id,
                'package' => $item->trainerPackage?->name ?? 'Paket personal trainer',
                'trainer' => $item->trainer?->name ?? 'Trainer belum ditentukan',
                'specialty' => $item->trainer?->specialty,
                'sport' => $item->sport?->name,
                'start_date' => $item->start_date?->toDateString(),
                'expires_at' => $item->expires_at?->toDateString(),
                'total_sessions' => (int) $item->total_sessions,
                'used_sessions' => (int) $item->used_sessions,
                'remaining_sessions' => $item->remaining_sessions,
            ]);

        $trainerSchedules = \App\Models\TrainerSessionSchedule::query()
            ->with(['memberTrainerPackage.trainer:id,name', 'memberTrainerPackage.trainerPackage:id,name'])
            ->whereHas('memberTrainerPackage', fn ($query) => $query->where('user_id', $user->id))
            ->latest('session_date')->latest('start_time')->limit(30)->get()
            ->map(fn ($schedule) => [
                'id' => $schedule->id,
                'trainer' => $schedule->memberTrainerPackage?->trainer?->name,
                'package' => $schedule->memberTrainerPackage?->trainerPackage?->name,
                'date' => $schedule->session_date?->toDateString(),
                'start_time' => substr((string) $schedule->start_time, 0, 5),
                'end_time' => substr((string) $schedule->end_time, 0, 5),
                'member_attended' => (bool) $schedule->member_attended,
                'trainer_attended' => (bool) $schedule->trainer_attended,
                'member_confirmed_at' => $schedule->member_confirmed_at?->toISOString(),
                'trainer_confirmed_at' => $schedule->trainer_confirmed_at?->toISOString(),
                'status' => $schedule->status,
                'can_confirm' => $schedule->status === 'scheduled',
            ]);

        $transactions = Transaction::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(5)
            ->get(['id', 'invoice_number', 'guest_name', 'user_id', 'total_amount', 'payment_method', 'payment_status', 'created_at']);

        return Inertia::render('member/Dashboard', [
            'needsFaceRegistration' => $needsFaceRegistration,
            'stats' => [
                'upcoming_bookings' => Booking::where('user_id', $user->id)
                    ->whereDate('date', '>=', $today)
                    ->whereNotIn('status', ['cancelled', 'completed'])
                    ->count(),
                'completed_bookings' => Booking::where('user_id', $user->id)
                    ->where('status', 'completed')->count(),
                'active_memberships' => UserMembership::where('user_id', $user->id)
                    ->where('status', 'active')
                    ->whereDate('start_date', '<=', $today)
                    ->whereDate('end_date', '>=', $today)->count(),
                'payments_count' => $transactions->count(),
                'payments_total' => (float) $transactions->where('payment_status', 'fully_paid')->sum('total_amount'),
            ],
            'bookings' => $bookings,
            'classBookings' => $classBookings,
            'memberships' => $memberships,
            'currentMembership' => $currentMembership ? [
                'id' => $currentMembership->id,
                'package' => $currentMembership->package?->name ?? 'Membership',
                'sport' => $currentMembership->package?->sport?->name,
                'start_date' => $currentMembership->start_date?->toDateString(),
                'end_date' => $currentMembership->end_date?->toDateString(),
                'duration_days' => $currentMembership->package?->duration_days,
            ] : null,
            'upcomingMemberships' => $upcomingMemberships,
            'activeTrainerPackages' => $activeTrainerPackages,
            'trainerSchedules' => $trainerSchedules,
        ]);
    }

    public function qrCode(Request $request): Response
    {
        $user = $request->user()->loadMissing('memberProfile');
        $profile = $user->memberProfile;

        $membership = UserMembership::query()
            ->with(['package:id,name,sport_id', 'package.sport:id,name'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereDate('start_date', '<=', today())
            ->whereDate('end_date', '>=', today())
            ->latest('end_date')
            ->first();

        return Inertia::render('member/QrCode', [
            'member' => [
                'name' => $user->name,
                'member_code' => $profile?->member_code,
                // The tripod member-access endpoint expects member_code.
                'qr_value' => $profile?->member_code,
            ],
            'membership' => $membership ? [
                'package' => $membership->package?->name ?? 'Membership',
                'sport' => $membership->package?->sport?->name,
                'start_date' => $membership->start_date?->toDateString(),
                'end_date' => $membership->end_date?->toDateString(),
            ] : null,
        ]);
    }

    public function bookings(Request $request): Response
    {
        $userId = $request->user()->id;

        $bookingModels = Booking::query()
            ->with(['court:id,name,sport_id', 'court.sport:id,name', 'trainerAddon.trainer'])
            ->where('user_id', $userId)
            ->latest('date')
            ->latest('start_time')
            ->get();

        $bookingCodes = $bookingModels->map(fn (Booking $booking) => 'BK-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT));
        $bookingTransactions = Transaction::query()
            ->where('user_id', $userId)
            ->where('transactionable_type', 'booking')
            ->whereIn('invoice_number', $bookingCodes)
            ->get(['id', 'invoice_number', 'payment_status']);

        $bookingTransactionsByCode = $bookingTransactions->keyBy('invoice_number');

        $bookings = $bookingModels->map(function (Booking $booking) use ($bookingTransactionsByCode) {
            $row = $this->bookingRow($booking);
            $code = 'BK-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT);
            $transaction = $bookingTransactionsByCode->get($code);

            return [
                ...$row,
                'type' => 'booking',
                'transaction_id' => $transaction?->id,
                'payment_status' => $transaction?->payment_status,
                'title' => $row['sport'] ?: 'Booking',
                'subtitle' => $row['court'],
                'date_label' => $row['date'],
            ];
        })->values();

        $classes = SessionParticipant::query()
            ->with([
                'schedule.sportClass.sport:id,name',
                'schedule.trainer:id,name',
                'transaction:id,payment_status,invoice_number,total_amount',
            ])
            ->where('user_id', $userId)
            ->where('status', '!=', 'cancelled')
            ->whereHas('transaction', fn ($query) => $query
                ->where('transactionable_type', 'class')
                ->where('payment_status', 'fully_paid'))
            ->latest('session_date')
            ->get()
            ->map(function (SessionParticipant $participant) {
                $schedule = $participant->schedule;
                $sportClass = $schedule?->sportClass;

                return [
                    'id' => $participant->id,
                    'type' => 'class',
                    'transaction_id' => $participant->transaction_id,
                    'title' => $sportClass?->name ?? 'Kelas',
                    'subtitle' => $sportClass?->sport?->name,
                    'date' => $participant->session_date?->toDateString(),
                    'start_time' => substr((string) $schedule?->start_time, 0, 5),
                    'end_time' => substr((string) $schedule?->end_time, 0, 5),
                    'status' => $participant->status,
                    'payment_status' => $participant->transaction?->payment_status,
                    'amount' => (float) ($participant->price ?? 0),
                    'trainer' => $schedule?->trainer?->name,
                    'invoice_number' => $participant->transaction?->invoice_number,
                ];
            })->values();

        $walkIns = FacilityUsageSession::query()
            ->with(['sport:id,name', 'unit:id,name', 'transaction:id,invoice_number,payment_status,total_amount'])
            ->whereHas('transaction', fn ($query) => $query
                ->where('user_id', $userId)
                ->where('transactionable_type', 'walk_in'))
            ->latest('start_time')
            ->get()
            ->map(fn (FacilityUsageSession $session) => [
                'id' => $session->id,
                'type' => 'walkin',
                'transaction_id' => $session->transaction?->id,
                'title' => $session->sport?->name ?? 'Walk-in',
                'subtitle' => $session->unit?->name,
                'date' => $session->start_time?->toDateString(),
                'start_time' => $session->start_time?->format('H:i'),
                'end_time' => $session->end_time?->format('H:i'),
                'status' => $session->status,
                'payment_status' => $session->transaction?->payment_status,
                'amount' => (float) ($session->transaction?->total_amount ?? 0),
                'invoice_number' => $session->transaction?->invoice_number,
                'duration_minutes' => (int) $session->duration_minutes,
            ])->values();

        return Inertia::render('member/Activities', [
            'bookings' => $bookings,
            'classes' => $classes,
            'walkIns' => $walkIns,
        ]);
    }

    public function membership(Request $request): Response
    {
        $memberships = UserMembership::query()
            ->with(['package:id,name,duration_days,sport_id', 'package.sport:id,name'])
            ->where('user_id', $request->user()->id)
            ->whereHas('transaction', fn ($query) => $query->where('payment_status', 'fully_paid'))
            ->latest()
            ->paginate(10)
            ->withQueryString()
            ->through(fn (UserMembership $membership) => $this->membershipRow($membership));

        $trainerPackages = MemberTrainerPackage::query()
            ->with(['trainerPackage:id,name,total_sessions,duration_days', 'trainer:id,name,specialty', 'sport:id,name'])
            ->where('user_id', $request->user()->id)
            ->whereHas('transaction', fn ($query) => $query->where('payment_status', 'fully_paid'))
            ->latest()
            ->paginate(10, ['*'], 'trainer_packages_page')
            ->withQueryString()
            ->through(fn (MemberTrainerPackage $item) => [
                'id' => $item->id,
                'package' => $item->trainerPackage?->name ?? 'Paket personal trainer',
                'trainer' => $item->trainer?->name ?? 'Trainer belum tersedia',
                'specialty' => $item->trainer?->specialty,
                'sport' => $item->sport?->name,
                'start_date' => $item->start_date?->toDateString(),
                'expires_at' => $item->expires_at?->toDateString(),
                'total_sessions' => (int) $item->total_sessions,
                'used_sessions' => (int) $item->used_sessions,
                'remaining_sessions' => $item->remaining_sessions,
                'status' => $item->status,
            ]);

        $hasUnpaidMembership = UserMembership::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'pending')
            ->exists()
            || Transaction::query()
                ->where('user_id', $request->user()->id)
                ->where('transactionable_type', 'membership')
                ->where('payment_status', 'unpaid')
                ->exists();

        return Inertia::render('member/Membership', [
            'memberships' => $memberships,
            'trainerPackages' => $trainerPackages,
            'hasUnpaidMembership' => $hasUnpaidMembership,
        ]);
    }


    public function membershipShow(Request $request, UserMembership $membership): Response
    {
        abort_unless($membership->user_id === $request->user()->id, 404);

        $membership->load(['package:id,name,type,duration_days,duration_minutes,sport_id', 'package.sport:id,name']);

        return Inertia::render('member/MembershipShow', [
            'membership' => [
                'id' => $membership->id,
                'package' => $membership->package?->name ?? 'Membership',
                'package_type' => $membership->package?->type,
                'sport' => $membership->package?->sport?->name,
                'start_date' => $membership->start_date?->toDateString(),
                'end_date' => $membership->end_date?->toDateString(),
                'duration_days' => $membership->package?->duration_days,
                'duration_minutes' => $membership->package?->duration_minutes,
                'status' => $this->membershipRow($membership)['status'],
                'registered_at' => $membership->created_at?->toISOString(),
            ],
        ]);
    }

    public function payments(Request $request): Response
    {
        $payments = Transaction::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'reference' => match ($transaction->transactionable_type) { 'membership' => 'Membership + Personal Trainer', 'trainer_package' => 'Personal Trainer', 'class' => 'Kelas', default => 'Booking' },
                'amount' => (float) $transaction->total_amount,
                'payment_method' => $transaction->payment_method,
                'payment_status' => $transaction->payment_status,
                'created_at' => $transaction->created_at?->toISOString(),
            ]);

        $pendingPayments = Transaction::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('payment_status', ['unpaid', 'pending']);

        $pendingPaymentsCount = (clone $pendingPayments)->count();
        $latestPendingPaymentId = (clone $pendingPayments)->latest()->value('id');

        return Inertia::render('member/Payments', [
            'payments' => $payments,
            'pendingPaymentsCount' => $pendingPaymentsCount,
            'latestPendingPaymentId' => $latestPendingPaymentId,
        ]);
    }

    public function paymentShow(Request $request, Transaction $transaction): Response
    {
        abort_unless($transaction->user_id === $request->user()->id, 404);

        $transaction->load(['sessionParticipants.schedule.sportClass.sport', 'sessionParticipants.schedule.trainer']);

        $purchasedItems = collect();

        if ($transaction->transactionable_type === 'membership') {
            $membership = UserMembership::query()
                ->with('package.sport:id,name')
                ->where('transaction_id', $transaction->id)
                ->first();

            if ($membership) {
                $purchasedItems->push([
                    'type' => 'Membership',
                    'name' => $membership->package?->name ?? 'Paket membership',
                    'sport' => $membership->package?->sport?->name,
                    'detail' => $membership->package?->duration_days
                        ? $membership->package->duration_days.' hari'
                        : null,
                ]);
            }
        }

        $trainerPurchases = MemberTrainerPackage::query()
            ->with(['trainerPackage:id,name,total_sessions,duration_days', 'sport:id,name', 'trainer:id,name'])
            ->where('transaction_id', $transaction->id)
            ->get();

        foreach ($trainerPurchases as $trainerPurchase) {
            $purchasedItems->push([
                'type' => 'Personal Trainer',
                'name' => $trainerPurchase->trainerPackage?->name ?? 'Paket personal trainer',
                'sport' => $trainerPurchase->sport?->name,
                'detail' => $trainerPurchase->trainerPackage?->total_sessions
                    ? $trainerPurchase->trainerPackage->total_sessions.' sesi'
                    : null,
                'trainer' => $trainerPurchase->trainer?->name,
            ]);
        }

        $classParticipant = $transaction->sessionParticipants->first();
        $classSchedule = $classParticipant?->schedule;

        return Inertia::render('member/PaymentShow', [
            'payment' => [
                'id' => $transaction->id,
                'purchased_items' => $purchasedItems->values(),
                'invoice_number' => $transaction->invoice_number,
                'customer_name' => $transaction->guest_name,
                'transaction_type' => $transaction->transactionable_type,
                'class_details' => $transaction->transactionable_type === 'class' && $classSchedule ? [
                    'name' => $classSchedule->sportClass?->name,
                    'sport' => $classSchedule->sportClass?->sport?->name,
                    'trainer' => $classSchedule->trainer?->name,
                    'date' => $classParticipant?->session_date?->toDateString(),
                    'start_time' => substr((string) $classSchedule->start_time, 0, 5),
                    'end_time' => substr((string) $classSchedule->end_time, 0, 5),
                ] : null,
                'amount' => (float) $transaction->total_amount,
                'payment_method' => $transaction->payment_method,
                'payment_status' => $transaction->payment_status,
                'qris_url' => $transaction->qris_url,
                'qris_expiry_at' => $transaction->qris_expiry_at?->toISOString(),
                'payment_error' => session('payment_error'),
                'can_cancel' => $transaction->payment_status === 'unpaid',
                'cancelled_at' => $transaction->cancelled_at?->toISOString(),
                'booking_status' => null,
                'created_at' => $transaction->created_at?->toISOString(),
            ],
        ]);
    }

    public function cancelPayment(Request $request, Transaction $transaction): RedirectResponse
    {
        abort_unless($transaction->user_id === $request->user()->id, 404);

        DB::transaction(function () use ($transaction) {
            $locked = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless($locked->payment_status === 'unpaid', 422, 'Hanya pembayaran yang masih pending yang bisa dibatalkan.');

            $locked->update(['payment_status' => 'failed', 'cancelled_at' => now()]);

            $membershipQuery = UserMembership::query()->where('transaction_id', $locked->id);
            $trainerQuery = MemberTrainerPackage::query()->where('transaction_id', $locked->id);

            // Legacy checkouts created before transaction_id was introduced:
            // only link a single unambiguous child record created close to this invoice.
            $from = $locked->created_at->copy()->subMinutes(5);
            $until = $locked->created_at->copy()->addMinutes(5);

            if (! $membershipQuery->exists() && $locked->transactionable_type === 'membership') {
                $legacyMemberships = UserMembership::query()
                    ->where('user_id', $locked->user_id)
                    ->where('status', '!=', 'cancelled')
                    ->whereBetween('created_at', [$from, $until]);
                if ($legacyMemberships->count() === 1) {
                    $legacyMemberships->update(['status' => 'cancelled']);
                }
            } else {
                $membershipQuery->update(['status' => 'cancelled']);
            }

            if ($trainerQuery->exists()) {
                $trainerQuery->where('status', 'pending')->update(['status' => 'cancelled']);
            } elseif (in_array($locked->transactionable_type, ['membership', 'trainer_package'], true)) {
                // Legacy purchases without transaction_id: only cancel a single
                // unambiguous pending trainer package created with this checkout.
                $legacyTrainerPackages = MemberTrainerPackage::query()
                    ->where('user_id', $locked->user_id)
                    ->where('status', 'pending')
                    ->whereBetween('created_at', [$from, $until]);

                if ($legacyTrainerPackages->count() === 1) {
                    $legacyTrainerPackages->update(['status' => 'cancelled']);
                }
            }

            if ($locked->transactionable_type === 'class') {
                SessionParticipant::query()
                    ->where('transaction_id', $locked->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled']);
            }
        });

        return redirect()->route('member.payments.show', $transaction->id)->with('success', 'Pembayaran berhasil dibatalkan.');
    }

    public function profile(Request $request): Response
    {
        $user = $request->user()->loadMissing('memberProfile');

        return Inertia::render('member/Profile', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'image_profile_url' => $user->image_profile ? '/storage/'.ltrim($user->image_profile, '/') : null,
                'phone' => $user->phone ?? $user->memberProfile?->phone,
                'member_code' => $user->memberProfile?->member_code,
                'face_photo_url' => $user->memberProfile?->face_photo_path ? '/storage/'.ltrim($user->memberProfile->face_photo_path, '/') : null,
            ],
        ]);
    }

    private function bookingRow(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'date' => $booking->date?->toDateString(),
            'start_time' => $booking->start_time ? substr((string) $booking->start_time, 0, 5) : null,
            'end_time' => $booking->end_time ? substr((string) $booking->end_time, 0, 5) : null,
            'court' => $booking->court?->name,
            'sport' => $booking->court?->sport?->name,
            'trainer' => $booking->trainerAddon?->trainer?->name,
            'trainer_addon_price' => (float) ($booking->trainerAddon?->price ?? 0),
            'status' => $booking->status,
            'scan_count' => (int) $booking->scan_count,
        ];
    }

    private function membershipRow(UserMembership $membership): array
    {
        $pending = $membership->status === 'pending';
        $cancelled = $membership->status === 'cancelled';
        $scheduled = ! $pending && ! $cancelled && $membership->start_date && $membership->start_date->gt(today());
        $expired = ! $pending && ! $cancelled && ! $scheduled && $membership->end_date && $membership->end_date->lt(today());

        return [
            'id' => $membership->id,
            'package' => $membership->package?->name ?? 'Membership',
            'sport' => $membership->package?->sport?->name,
            'start_date' => $membership->start_date?->toDateString(),
            'end_date' => $membership->end_date?->toDateString(),
            'duration_days' => $membership->package?->duration_days,
            'status' => $pending ? 'pending' : ($cancelled ? 'cancelled' : ($scheduled ? 'scheduled' : ($expired ? 'expired' : 'active'))),
            'scan_count' => (int) $membership->scan_count,
        ];
    }
}
