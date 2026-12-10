<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsurePublicPurchaseAllowed
{
    /**
     * Prevent staff accounts from using customer-facing purchase flows.
     * Staff can still create and manage transactions from the admin area.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $role = $request->user()?->role?->name;

        if (in_array($role, ['Superadmin', 'Admin', 'Trainer'], true)) {
            Log::warning('Public purchase blocked by EnsurePublicPurchaseAllowed middleware.', [
                'user_id' => $request->user()?->id,
                'user_email' => $request->user()?->email,
                'role' => $role,
                'method' => $request->method(),
                'path' => $request->path(),
                'route_name' => $request->route()?->getName(),
                'source' => $request->input('source'),
                'sport_id' => $request->input('sport_id'),
                'unit_id' => $request->input('unit_id'),
                'duration_minutes' => $request->input('duration_minutes'),
                'scheduled_start_time' => $request->input('scheduled_start_time'),
                'reason' => 'Staff accounts are not allowed to use customer-facing purchase routes.',
            ]);

            return redirect()
                ->route('home')
                ->with('error', 'Akun admin dan trainer tidak dapat melakukan pembelian melalui halaman pelanggan.');
        }

        return $next($request);
    }
}
