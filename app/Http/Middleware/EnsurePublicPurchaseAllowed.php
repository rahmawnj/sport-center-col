<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsurePublicPurchaseAllowed
{
    /**
     * Trainer accounts cannot use customer-facing purchase flows.
     * Admin and Superadmin may also create purchases through the cashier flow.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $role = $request->user()?->role?->name;

        if ($role === 'Trainer') {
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
                'reason' => 'Trainer accounts are not allowed to use customer-facing purchase routes.',
            ]);

            return redirect()
                ->route('home')
                ->with('error', 'Akun trainer tidak dapat melakukan pembelian melalui halaman pelanggan.');
        }

        return $next($request);
    }
}
