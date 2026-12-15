<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsurePublicPurchaseAllowed
{
    /**
     * Staff may create purchases through the cashier.
     * Only prevent staff from opening customer-facing purchase pages.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $role = $request->user()?->role?->name;

        $isStaff = in_array($role, ['Trainer', 'Admin', 'Superadmin'], true);
        $isPublicPurchasePage = $request->is('walk-in', 'walk-in/form', 'book', 'kelas');
        $isPageRequest = $request->isMethod('GET') || $request->isMethod('HEAD');

        if ($isStaff && $isPublicPurchasePage && $isPageRequest) {
            Log::warning('Public purchase page blocked by EnsurePublicPurchaseAllowed middleware.', [
                'user_id' => $request->user()?->id,
                'user_email' => $request->user()?->email,
                'role' => $role,
                'method' => $request->method(),
                'path' => $request->path(),
                'route_name' => $request->route()?->getName(),
                'reason' => 'Staff accounts are not allowed to open customer-facing purchase pages.',
            ]);

            return redirect()
                ->route('home')
                ->with('error', 'Halaman pembelian publik hanya dapat diakses oleh member dan pengunjung.');
        }

        return $next($request);
    }
}
