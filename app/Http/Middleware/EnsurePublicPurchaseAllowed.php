<?php

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Symfony\\Component\\HttpFoundation\\Response;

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
            return redirect()
                ->route('home')
                ->with('error', 'Akun admin dan trainer tidak dapat melakukan pembelian melalui halaman pelanggan.');
        }

        return $next($request);
    }
}
