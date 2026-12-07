<?php

namespace App\\Http\\Controllers;

use App\\Models\\User;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Auth;

class ImpersonationController extends Controller
{
    public function start(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->role?->name === 'Superadmin', 403);
        abort_if($request->session()->has('impersonator_id'), 409, 'Impersonation is already active.');
        abort_if($request->user()->is($user), 422, 'Tidak bisa impersonate akun sendiri.');
        abort_if($user->role?->name === 'Superadmin', 403, 'Akun Superadmin tidak dapat di-impersonate.');

        $destination = match ($user->role?->name) {
            'Member' => route('member.dashboard'),
            'Trainer' => route('trainer.dashboard'),
            'Admin' => route('dashboard'),
            default => abort(403, 'Role akun ini belum memiliki dashboard.'),
        };

        $request->session()->put('impersonator_id', $request->user()->id);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->to($destination);
    }

    public function stop(Request $request): RedirectResponse
    {
        $originalAdminId = $request->session()->get('impersonator_id');
        abort_unless($originalAdminId, 403, 'Tidak ada sesi impersonation yang aktif.');

        $admin = User::query()->with('role')->find($originalAdminId);

        if (! $admin || $admin->role?->name !== 'Superadmin') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        Auth::login($admin);
        $request->session()->forget('impersonator_id');
        $request->session()->regenerate();

        return redirect()->route('accounts.index');
    }
}
