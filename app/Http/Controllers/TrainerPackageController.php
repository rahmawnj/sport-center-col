<?php

namespace App\Http\Controllers;

use App\Models\Sport;
use App\Models\MemberTrainerPackage;
use App\Models\Trainer;
use App\Models\TrainerPackage;
use App\Models\TrainerSessionSchedule;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserMembership;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TrainerPackageController extends Controller
{
    public function index(): Response
    {
        $packages = TrainerPackage::query()
            ->whereHas('sport', fn ($query) => $query->where('has_membership', true))
            ->with('sport:id,name')
            ->latest()
            ->paginate(10)
            ->through(fn (TrainerPackage $package) => [
                'id' => $package->id,
                'sport' => $package->sport ? ['id' => $package->sport->id, 'name' => $package->sport->name] : null,
                'sport_id' => $package->sport_id,
                'name' => $package->name,
                'total_sessions' => $package->total_sessions,
                'duration_days' => $package->duration_days,
                'price' => (float) $package->price,
                'trainer_share_percentage' => (float) $package->trainer_share_percentage,
                'description' => $package->description,
                'is_active' => (bool) $package->is_active,
            ]);

        $sports = Sport::query()->where('status', 'active')->where('has_membership', true)->orderBy('name')->get(['id', 'name']);

        return Inertia::render('admin/trainer-packages/Index', [
            'packages' => $packages,
            'sports' => $sports,
            'stats' => [
                'total' => TrainerPackage::whereHas('sport', fn ($query) => $query->where('has_membership', true))->count(),
                'active' => TrainerPackage::where('is_active', true)->whereHas('sport', fn ($query) => $query->where('has_membership', true))->count(),
                'inactive' => TrainerPackage::where('is_active', false)->whereHas('sport', fn ($query) => $query->where('has_membership', true))->count(),
            ],
        ]);
    }


    public function membershipTrainers(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));

        $activeTrainers = MemberTrainerPackage::query()
            ->where('status', 'active')
            ->whereDate('start_date', '<=', today())
            ->whereDate('expires_at', '>=', today())
            ->whereColumn('used_sessions', '<', 'total_sessions');

        $rows = (clone $activeTrainers)
            ->with([
                'user:id,name',
                'user.userMemberships' => fn ($query) => $query->with('package:id,name,sport_id'),
                'trainer:id,name',
                'trainerPackage:id,name',
                'sport:id,name',
            ])
            ->when($search !== '', fn ($query) => $query->where(function ($q) use ($search) {
                $q->whereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('trainer', fn ($trainer) => $trainer->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('trainerPackage', fn ($package) => $package->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('sport', fn ($sport) => $sport->where('name', 'like', "%{$search}%"));
            }))
            ->orderBy('expires_at')
            ->paginate(15)
            ->withQueryString()
            ->through(function (MemberTrainerPackage $item) {
                $membership = $item->user?->userMemberships
                    ->filter(fn ($record) => (int) $record->package?->sport_id === (int) $item->sport_id)
                    ->sortByDesc(fn ($record) => $record->end_date?->timestamp ?? 0)
                    ->first();

                $membershipStatus = 'none';
                if ($membership) {
                    if (
                        $membership->status === 'active'
                        && $membership->start_date?->lte(today())
                        && $membership->end_date?->gte(today())
                    ) {
                        $membershipStatus = 'active';
                    } elseif (
                        $membership->status === 'active'
                        && $membership->start_date?->gt(today())
                    ) {
                        $membershipStatus = 'upcoming';
                    } else {
                        $membershipStatus = 'expired';
                    }
                }

                return [
                    'id' => $item->id,
                    'member_name' => $item->user?->name,
                    'trainer_name' => $item->trainer?->name,
                    'trainer_package' => $item->trainerPackage?->name,
                    'sport_name' => $item->sport?->name,
                    'trainer_start' => $item->start_date?->toDateString(),
                    'trainer_end' => $item->expires_at?->toDateString(),
                    'remaining_sessions' => $item->remaining_sessions,
                    'total_sessions' => $item->total_sessions,
                    'membership_package' => $membership?->package?->name,
                    'membership_end' => $membership?->end_date?->toDateString(),
                    'membership_status' => $membershipStatus,
                ];
            });

        $withoutMembership = (clone $activeTrainers)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('transaction_memberships')
                    ->join('packages', 'packages.id', '=', 'transaction_memberships.package_id')
                    ->whereColumn('transaction_memberships.user_id', 'transaction_trainer_packages.user_id')
                    ->whereColumn('packages.sport_id', 'transaction_trainer_packages.sport_id')
                    ->where('transaction_memberships.status', 'active')
                    ->whereDate('transaction_memberships.start_date', '<=', today())
                    ->whereDate('transaction_memberships.end_date', '>=', today());
            })
            ->count();

        $membershipExpired = (clone $activeTrainers)
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('transaction_memberships')
                    ->join('packages', 'packages.id', '=', 'transaction_memberships.package_id')
                    ->whereColumn('transaction_memberships.user_id', 'transaction_trainer_packages.user_id')
                    ->whereColumn('packages.sport_id', 'transaction_trainer_packages.sport_id')
                    ->whereRaw('transaction_memberships.end_date = (
                        SELECT MAX(latest_memberships.end_date)
                        FROM transaction_memberships AS latest_memberships
                        INNER JOIN packages AS latest_packages ON latest_packages.id = latest_memberships.package_id
                        WHERE latest_memberships.user_id = transaction_trainer_packages.user_id
                            AND latest_packages.sport_id = transaction_trainer_packages.sport_id
                    )')
                    ->where(function ($statusQuery) {
                        $statusQuery
                            ->where('transaction_memberships.status', '!=', 'active')
                            ->orWhereNull('transaction_memberships.status')
                            ->orWhereDate('transaction_memberships.end_date', '<', today())
                            ->orWhereNull('transaction_memberships.end_date')
                            ->orWhere(function ($dateQuery) {
                                $dateQuery
                                    ->whereDate('transaction_memberships.start_date', '>', today())
                                    ->whereDate('transaction_memberships.end_date', '<', today());
                            });
                    })
                    ->where(function ($notUpcoming) {
                        $notUpcoming
                            ->where('transaction_memberships.status', '!=', 'active')
                            ->orWhereNull('transaction_memberships.status')
                            ->orWhereDate('transaction_memberships.start_date', '<=', today())
                            ->orWhereNull('transaction_memberships.start_date');
                    });
            })
            ->count();

        return Inertia::render('admin/membership-trainers/Index', [
            'rows' => $rows,
            'filters' => ['search' => $search],
            'stats' => [
                'active_trainers' => (clone $activeTrainers)->count(),
                'membership_ended' => $withoutMembership,
                'membership_expired' => $membershipExpired,
                'membership_active' => (clone $activeTrainers)->count() - $withoutMembership,
            ],
        ]);
    }

    public function membershipTrainerShow(MemberTrainerPackage $memberTrainerPackage): Response
    {
        $memberTrainerPackage->load(['user:id,name,email', 'trainer:id,name', 'trainerPackage:id,name,total_sessions,duration_days,price', 'sport:id,name']);

        $membership = UserMembership::query()
            ->with('package:id,name,sport_id')
            ->where('user_id', $memberTrainerPackage->user_id)
            ->whereHas('package', fn ($query) => $query->where('sport_id', $memberTrainerPackage->sport_id))
            ->orderByDesc('end_date')
            ->first();

        $membershipActive = $membership
            && $membership->status === 'active'
            && $membership->start_date?->lte(today())
            && $membership->end_date?->gte(today());

        // A session is valid for trainer-share calculation once admin marks it completed.
        $completedSessions = TrainerSessionSchedule::query()
            ->where('member_trainer_package_id', $memberTrainerPackage->id)
            ->where('status', 'completed')
            ->count();

        $packagePrice = (float) ($memberTrainerPackage->trainerPackage?->price ?? 0);
        $sharePercentage = (float) ($memberTrainerPackage->trainer_share_percentage ?? $memberTrainerPackage->trainerPackage?->trainer_share_percentage ?? 0);
        $maximumTrainerShare = $packagePrice * $sharePercentage / 100;
        $eligibleSessions = min($completedSessions, (int) $memberTrainerPackage->total_sessions);
        $earnedTrainerShare = $memberTrainerPackage->total_sessions > 0
            ? $maximumTrainerShare * $eligibleSessions / $memberTrainerPackage->total_sessions
            : 0;

        $schedules = TrainerSessionSchedule::query()
            ->where('member_trainer_package_id', $memberTrainerPackage->id)
            ->orderByDesc('session_date')
            ->orderByDesc('start_time')
            ->get()
            ->map(fn ($schedule) => [
                'id' => $schedule->id,
                'date' => $schedule->session_date?->toDateString(),
                'start_time' => substr((string) $schedule->start_time, 0, 5),
                'end_time' => substr((string) $schedule->end_time, 0, 5),
                'member_attended' => (bool) $schedule->member_attended,
                'trainer_attended' => (bool) $schedule->trainer_attended,
                'member_confirmed_at' => $schedule->member_confirmed_at?->toISOString(),
                'trainer_confirmed_at' => $schedule->trainer_confirmed_at?->toISOString(),
                'status' => $schedule->status,
            ]);

        return Inertia::render('admin/membership-trainers/Show', [
            'item' => [
                'id' => $memberTrainerPackage->id,
                'member_name' => $memberTrainerPackage->user?->name,
                'member_email' => $memberTrainerPackage->user?->email,
                'trainer_name' => $memberTrainerPackage->trainer?->name,
                'package_name' => $memberTrainerPackage->trainerPackage?->name,
                'sport_name' => $memberTrainerPackage->sport?->name,
                'start_date' => $memberTrainerPackage->start_date?->toDateString(),
                'expires_at' => $memberTrainerPackage->expires_at?->toDateString(),
                'total_sessions' => $memberTrainerPackage->total_sessions,
                'used_sessions' => $memberTrainerPackage->used_sessions,
                'remaining_sessions' => $memberTrainerPackage->remaining_sessions,
                'status' => $memberTrainerPackage->status,
                'package_price' => $packagePrice,
                'trainer_share_percentage' => $sharePercentage,
                'maximum_trainer_share' => round($maximumTrainerShare, 2),
                'completed_sessions' => $eligibleSessions,
                'earned_trainer_share' => round($earnedTrainerShare, 2),
                'membership_active' => (bool) $membershipActive,
                'membership_package' => $membership?->package?->name,
                'membership_end' => $membership?->end_date?->toDateString(),
                'membership_status' => ! $membership
                    ? 'none'
                    : ($membershipActive ? 'active' : ($membership->status === 'active' && $membership->start_date?->gt(today()) ? 'upcoming' : 'expired')),
            ],
            'schedules' => $schedules,
        ]);
    }

    public function updateTrainerShare(Request $request, MemberTrainerPackage $memberTrainerPackage): RedirectResponse
    {
        $data = $request->validate([
            'trainer_share_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $memberTrainerPackage->update([
            'trainer_share_percentage' => $data['trainer_share_percentage'],
        ]);

        return back()->with('success', 'Persentase bagian trainer untuk paket member ini berhasil diperbarui.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sport_id' => ['required', 'integer', Rule::exists('sports', 'id')->where('has_membership', true)],
            'total_sessions' => ['required', 'integer', 'min:1'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'numeric', 'min:0'],
            'trainer_share_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);

        TrainerPackage::create($data);

        return back()->with('success', 'Paket trainer berhasil ditambahkan.');
    }

    public function update(Request $request, TrainerPackage $trainerPackage): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sport_id' => ['required', 'integer', Rule::exists('sports', 'id')->where('has_membership', true)->where('status', 'active')],
            'total_sessions' => ['required', 'integer', 'min:1'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'numeric', 'min:0'],
            'trainer_share_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string'],
            'is_active' => ['required', 'boolean'],
        ]);

        $trainerPackage->update($data);

        return back()->with('success', 'Paket trainer berhasil diperbarui.');
    }

    public function destroy(TrainerPackage $trainerPackage): RedirectResponse
    {
        if ($trainerPackage->memberPackages()->exists()) {
            return back()->with('error', 'Paket sudah pernah dibeli dan tidak dapat dihapus. Nonaktifkan paket saja.');
        }

        $trainerPackage->delete();

        return back()->with('success', 'Paket trainer berhasil dihapus.');
    }

    public function useSession(MemberTrainerPackage $memberTrainerPackage): RedirectResponse
    {
        DB::transaction(function () use ($memberTrainerPackage) {
            $item = MemberTrainerPackage::query()->lockForUpdate()->findOrFail($memberTrainerPackage->id);

            if ($item->status !== 'active' || $item->start_date->gt(today()) || $item->expires_at->lt(today())) {
                abort(422, 'Paket tidak aktif atau sudah expired.');
            }

            if ($item->used_sessions >= $item->total_sessions) {
                abort(422, 'Semua sesi paket sudah digunakan.');
            }

            $item->used_sessions++;
            if ($item->used_sessions >= $item->total_sessions) {
                $item->status = 'completed';
            }
            $item->save();
        });

        return back()->with('success', 'Satu sesi personal trainer berhasil digunakan.');
    }

    public function purchase(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('member_profiles', 'user_id')],
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'trainer_id' => ['required', 'integer', 'exists:trainers,id'],
            'trainer_package_id' => ['required', 'integer', 'exists:trainer_packages,id'],
            'payment_method' => ['required', Rule::in(['cash', 'bank_transfer', 'qris'])],
            'payment_status' => ['required', Rule::in(['paid', 'pending'])],
        ]);

        $package = TrainerPackage::query()->where('is_active', true)->whereHas('sport', fn ($query) => $query->where('has_membership', true))->findOrFail($data['trainer_package_id']);
        abort_unless((int) $package->sport_id === (int) $data['sport_id'], 422, 'Olahraga tidak sesuai dengan paket yang dipilih.');
        Trainer::query()->whereHas('sports', fn ($query) => $query->where('sports.id', $data['sport_id']))->findOrFail($data['trainer_id']);
        $paid = $data['payment_status'] === 'paid';

        DB::transaction(function () use ($data, $package, $paid) {
            $member = User::query()->lockForUpdate()->findOrFail($data['user_id']);

            $latestPackage = MemberTrainerPackage::query()
                ->where('user_id', $member->id)
                ->where('sport_id', $data['sport_id'])
                ->where('status', 'active')
                ->whereColumn('used_sessions', '<', 'total_sessions')
                ->whereDate('expires_at', '>=', today())
                ->orderByDesc('expires_at')
                ->lockForUpdate()
                ->first();

            $start = $latestPackage
                ? $latestPackage->expires_at->copy()->addDay()
                : today();
            $expires = $start->copy()->addDays(max(1, (int) $package->duration_days) - 1);

            $memberPackage = MemberTrainerPackage::create([
                'user_id' => $member->id,
                'trainer_package_id' => $package->id,
                'trainer_id' => $data['trainer_id'],
                'sport_id' => $data['sport_id'],
                'start_date' => $start->toDateString(),
                'expires_at' => $expires->toDateString(),
                'total_sessions' => $package->total_sessions,
                'used_sessions' => 0,
                'trainer_share_percentage' => $package->trainer_share_percentage,
                'status' => $paid ? 'active' : 'pending',
            ]);

            Transaction::create([
                'user_id' => $member->id,
                'transactionable_type' => 'membership',
                'customer_name' => $member->name,
                'amount' => $package->price,
                'payment_method' => $data['payment_method'],
                'payment_status' => $paid ? 'fully_paid' : 'unpaid',
            ]);
        });

        return back()->with('success', 'Pembelian paket personal trainer berhasil dicatat.');
    }
}
