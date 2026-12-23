<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\Transaction;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $memberCode = null;
        $pendingPaymentsCount = 0;
        $authUser = null;

        if ($user) {
            $user->loadMissing('role');
            $authUser = $user->toArray();
            $authUser['role'] = $user->role?->only('name');
            $authUser['image_profile_url'] = $user->image_profile
                ? '/storage/'.ltrim($user->image_profile, '/')
                : null;
            unset($authUser['image_profile']);
        }

        $impersonator = $request->session()->get('impersonator_id')
            ? User::query()->with('role')->find($request->session()->get('impersonator_id'))
            : null;

        if ($user && $user->role?->name === 'Member') {
            $memberCode = $user->loadMissing('memberProfile')->memberProfile?->member_code;
            $pendingPaymentsCount = Transaction::query()
                ->where('user_id', $user->id)
                ->whereIn('payment_status', ['unpaid', 'pending'])
                ->count();
        }

        $siteSettings = Schema::hasTable('setting')
            ? Setting::query()->pluck('value', 'key')->all()
            : [];

        return [
            ...parent::share($request),
            'settings' => $siteSettings,
            'name' => config('app.name'),
            'memberCode' => $memberCode,
            'pendingPaymentsCount' => $pendingPaymentsCount,
            'auth' => [
                'user' => $authUser,
                'impersonation' => $impersonator ? [
                    'active' => true,
                    'original_user_name' => $impersonator->name,
                    'original_user_role' => $impersonator->role?->name,
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
