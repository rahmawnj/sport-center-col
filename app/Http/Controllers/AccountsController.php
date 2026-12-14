<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountsController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));

        $accounts = User::query()
            ->with('role:id,name')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('role', fn ($role) => $role->where('name', 'like', "%{$search}%"));
            }))
            ->latest()
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->name ?? 'Tanpa role',
                'image_profile_url' => $user->image_profile
                    ? '/storage/'.ltrim($user->image_profile, '/')
                    : null,
                'created_at' => $user->created_at?->toISOString(),
            ]);

        return Inertia::render('admin/accounts/Index', [
            'accounts' => $accounts,
            'filters' => ['search' => $search],
            'currentUserId' => $request->user()->id,
        ]);
    }
}
