<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MemberProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemberController extends Controller
{
    /**
     * Public list of member names for the standalone face-registration app.
     */
    public function index(): JsonResponse
    {
        $members = MemberProfile::query()
            ->with(['user:id,name', 'user.userMemberships.package.sport:id,name', 'user.userMemberships.transaction:id,payment_status'])
            ->whereHas('user')
            ->orderBy('id')
            ->get()
            ->map(fn (MemberProfile $profile): array => [
                'id' => $profile->id,
                'name' => $profile->user->name,
                'packages' => $profile->user->userMemberships
                    ->sortByDesc('created_at')
                    ->map(function ($membership): array {
                        $pending = $membership->status === 'pending';
                        $cancelled = $membership->status === 'cancelled';
                        $scheduled = ! $pending && ! $cancelled
                            && $membership->start_date
                            && $membership->start_date->gt(today());
                        $expired = ! $pending && ! $cancelled && ! $scheduled
                            && $membership->end_date
                            && $membership->end_date->lt(today());
                        $active = $membership->isActive();

                        $status = match (true) {
                            $pending => 'pending',
                            $cancelled => 'cancelled',
                            $scheduled => 'scheduled',
                            $expired => 'expired',
                            $active => 'active',
                            default => $membership->status,
                        };

                        return [
                            'membership_id' => $membership->id,
                            'package_id' => $membership->package_id,
                            'package_name' => $membership->package?->name,
                            'sport' => $membership->package?->sport?->name,
                            'status' => $status,
                            'raw_status' => $membership->status,
                            'payment_status' => $membership->transaction?->payment_status,
                            'start_date' => $membership->start_date?->toDateString(),
                            'end_date' => $membership->end_date?->toDateString(),
                            'can_access' => $active,
                        ];
                    })
                    ->values(),
                'has_active_package' => $profile->user->userMemberships->contains(fn ($membership) => $membership->isActive()),
                'has_pending_package' => $profile->user->userMemberships->contains(fn ($membership) => $membership->status === 'pending'),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'count' => $members->count(),
            'data' => $members,
        ]);
    }

}
