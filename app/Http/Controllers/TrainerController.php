<?php

namespace App\Http\Controllers;

use App\Models\Sport;
use App\Models\Role;
use App\Models\Trainer;
use App\Models\TrainerSessionSchedule;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class TrainerController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));

        $items = Trainer::query()
            ->with(['sports' => fn ($query) => $query->where('has_membership', true)->select('sports.id', 'sports.name'), 'user:id,name,email,image_profile'])
            ->when($search !== '', fn ($query) => $query
                ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                    ->orWhere('specialty', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('email', 'like', "%{$search}%"))))
            ->latest()
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Trainer $trainer) => [
                'id' => $trainer->id,
                'name' => $trainer->name,
                'user_id' => $trainer->user_id,
                'user_name' => $trainer->user?->name,
                'user_email' => $trainer->user?->email,
                'image_profile_url' => $trainer->user?->image_profile ? '/storage/'.ltrim($trainer->user->image_profile, '/') : null,
                'specialty' => $trainer->specialty,
                'sport_ids' => $trainer->sports->pluck('id')->map(fn ($id) => (int) $id)->all(),
                'sports' => $trainer->sports->pluck('name')->all(),
            ]);

        return Inertia::render('admin/trainers/Index', [
            'trainers' => $items,
            'sports' => Sport::query()->where('status', 'active')->where('has_membership', true)->orderBy('name')->get(['id', 'name']),
            'filters' => ['search' => $search],
            'stats' => ['total' => Trainer::count()],
        ]);
    }

    public function show(Trainer $trainer): Response
    {
        $trainer->load(['sports:id,name', 'user:id,name,email,image_profile']);

        $memberPackages = $trainer->memberPackages()
            ->with(['user:id,name,email', 'trainerPackage:id,name,price', 'sport:id,name'])
            ->latest()
            ->get();

        $completedSessions = TrainerSessionSchedule::query()
            ->whereIn('member_trainer_package_id', $memberPackages->pluck('id'))
            ->where('status', 'completed')
            ->where('member_attended', true)
            ->where('trainer_attended', true)
            ->selectRaw('member_trainer_package_id, COUNT(*) as completed_count')
            ->groupBy('member_trainer_package_id')
            ->pluck('completed_count', 'member_trainer_package_id');

        $packageHistory = $memberPackages->map(function ($item) use ($completedSessions) {
            $completed = min(
                (int) ($completedSessions[$item->id] ?? 0),
                (int) $item->total_sessions,
            );
            $price = (float) ($item->trainerPackage?->price ?? 0);
            $percentage = (float) ($item->trainer_share_percentage ?? $item->trainerPackage?->trainer_share_percentage ?? 0);
            $maximumShare = $price * $percentage / 100;
            $earned = $item->total_sessions > 0
                ? $maximumShare * $completed / $item->total_sessions
                : 0;

            return [
                'id' => $item->id,
                'member_name' => $item->user?->name ?? 'Member',
                'package_name' => $item->trainerPackage?->name ?? 'Paket trainer',
                'sport_name' => $item->sport?->name ?? '—',
                'start_date' => $item->start_date?->toDateString(),
                'expires_at' => $item->expires_at?->toDateString(),
                'status' => $item->status,
                'total_sessions' => (int) $item->total_sessions,
                'completed_sessions' => $completed,
                'share_percentage' => $percentage,
                'earned_amount' => round($earned, 2),
            ];
        })->values();

        return Inertia::render('admin/trainers/Show', [
            'trainer' => [
                'id' => $trainer->id,
                'name' => $trainer->name,
                'specialty' => $trainer->specialty,
                'created_at' => $trainer->created_at?->toISOString(),
                'updated_at' => $trainer->updated_at?->toISOString(),
                'user_name' => $trainer->user?->name,
                'user_email' => $trainer->user?->email,
                'image' => $trainer->user?->image_profile ? Storage::disk('public')->url($trainer->user->image_profile) : null,
                'sports' => $trainer->sports->pluck('name')->values(),
                'stats' => [
                    'packages_count' => $packageHistory->count(),
                    'completed_sessions' => $packageHistory->sum('completed_sessions'),
                    'earned_total' => round($packageHistory->sum('earned_amount'), 2),
                ],
                'packages' => $packageHistory,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'image_profile' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'sport_ids' => ['required', 'array', 'min:1'],
            'sport_ids.*' => ['integer', 'distinct', Rule::exists('sports', 'id')->where('has_membership', true)],
        ]);

        DB::transaction(function () use ($data, $request) {
            $role = Role::where('name', 'Trainer')->firstOrFail();

            $user = new User();
            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->password = $data['password'];
            if ($request->hasFile('image_profile')) {
                $user->image_profile = $request->file('image_profile')->store('trainer-profiles', 'public');
            }
            $user->role_id = $role->id;
            $user->save();

            $trainer = Trainer::create([
                'user_id' => $user->id,
                'name' => $data['name'],
                'specialty' => $data['specialty'] ?? null,
            ]);
            $trainer->sports()->sync($data['sport_ids']);
        });

        return back()->with('success', 'Trainer berhasil dibuat.');
    }

    public function update(Request $request, Trainer $trainer): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($trainer->user_id)],
            'password' => [Rule::requiredIf(! $trainer->user_id), 'nullable', 'string', 'min:8'],
            'image_profile' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'sport_ids' => ['required', 'array', 'min:1'],
            'sport_ids.*' => ['integer', 'distinct', 'exists:sports,id'],
        ]);

        DB::transaction(function () use ($data, $trainer, $request) {
            $role = Role::where('name', 'Trainer')->firstOrFail();
            $user = $trainer->user;

            if (! $user) {
                $user = new User();
                $user->password = $data['password'];
            } elseif (! empty($data['password'])) {
                $user->password = $data['password'];
            }

            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->role_id = $role->id;
            if ($request->hasFile('image_profile')) {
                $oldImage = $user->image_profile;
                $user->image_profile = $request->file('image_profile')->store('trainer-profiles', 'public');
                if ($oldImage) {
                    Storage::disk('public')->delete($oldImage);
                }
            }
            $user->save();

            $trainer->update([
                'user_id' => $user->id,
                'name' => $data['name'],
                'specialty' => $data['specialty'] ?? null,
            ]);
            $trainer->sports()->sync($data['sport_ids']);
        });

        return back()->with('success', 'Trainer berhasil diperbarui.');
    }

    public function destroy(Trainer $trainer): RedirectResponse
    {
        if ($trainer->memberPackages()->exists()) {
            return back()->with('error', 'Trainer sudah memiliki riwayat paket member dan tidak dapat dihapus.');
        }

        $trainer->sports()->detach();
        $trainer->delete();

        return back()->with('success', 'Trainer berhasil dihapus.');
    }
}
