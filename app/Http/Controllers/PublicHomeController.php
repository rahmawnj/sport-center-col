<?php

namespace App\Http\Controllers;

use App\Models\Sport;
use App\Models\Package;
use App\Models\SportClass;
use App\Models\Trainer;
use App\Models\TrainerPackage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PublicHomeController extends Controller
{
    public function showTrainer(Trainer $trainer): Response
    {
        $trainer->load(['user:id,image_profile', 'sports' => fn ($query) => $query
            ->where('sports.status', 'active')
            ->select('sports.id', 'sports.name')]);

        $sportIds = $trainer->sports->pluck('id');

        $packages = TrainerPackage::query()
            ->where('is_active', true)
            ->whereIn('sport_id', $sportIds)
            ->whereHas('sport', fn ($query) => $query
                ->where('status', 'active')
                ->where('has_membership', true))
            ->with('sport:id,name')
            ->orderBy('price')
            ->get(['id', 'sport_id', 'name', 'total_sessions', 'duration_days', 'price', 'description'])
            ->map(fn ($package) => [
                'id' => $package->id,
                'sport_id' => $package->sport_id,
                'name' => $package->name,
                'total_sessions' => $package->total_sessions,
                'duration_days' => $package->duration_days,
                'price' => (float) $package->price,
                'description' => $package->description,
                'sports' => ($package->sport ? collect([$package->sport->name]) : collect()),
            ])->values();

        return Inertia::render('PublicTrainerShow', [
            'trainer' => [
                'id' => $trainer->id,
                'name' => $trainer->name,
                'specialty' => $trainer->specialty,
                'image' => $trainer->user?->image_profile ? '/storage/'.ltrim($trainer->user->image_profile, '/') : null,
                'sports' => $trainer->sports->pluck('name')->values(),
            ],
            'packages' => $packages,
        ]);
    }

    public function index(): Response
    {
        $sports = Sport::query()
            ->where('status', 'active')
            ->withCount(['units' => fn ($query) => $query->where('status', 'available')])
            ->with([
                'packages' => fn ($query) => $query
                    ->where('type', '!=', 'membership')
                    ->with(['pricingRules' => fn ($rules) => $rules->orderBy('price')])
                    ->orderBy('name'),
                'walkInPricingRules' => fn ($query) => $query
                    ->where('is_active', true)
                    ->where('pricing_type', 'regular')
                    ->where('day_of_week', strtolower(now()->format('l')))
                    ->whereTime('start_time', '<=', now()->format('H:i:s'))
                    ->whereTime('end_time', '>', now()->format('H:i:s'))
                    ->orderBy('price'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Sport $sport) => [
                'id' => $sport->id,
                'name' => $sport->name,
                'image' => $sport->image
                    ? (Str::startsWith($sport->image, ['http://', 'https://'])
                        ? $sport->image
                        : Storage::disk('public')->url($sport->image))
                    : null,
                'slug' => $sport->slug,
                'can_book' => (bool) ($sport->has_booking && $sport->is_bookable_online),
                'can_walk_in' => (bool) $sport->has_walk_in,
                'current_regular_price' => $sport->walkInPricingRules->first() ? (float) $sport->walkInPricingRules->first()->price : null,
                'available_units' => $sport->units_count,
                'unit_label' => match ($sport->unit_type) {
                    'court' => 'lapangan',
                    'table' => 'meja',
                    'area' => 'area',
                    'rink' => 'lintasan',
                    'room' => 'ruangan',
                    'bike' => 'sepeda',
                    default => 'unit',
                },
                'packages' => $sport->packages->map(fn ($package) => [
                    'id' => $package->id,
                    'name' => $package->name,
                    'type' => $package->type,
                    'duration_minutes' => $package->duration_minutes,
                    'duration_days' => $package->duration_days,
                    'pricing_rules' => $package->pricingRules->map(fn ($rule) => [
                        'price' => (float) $rule->price,
                        'day_type' => $rule->day_type,
                        'start_time' => $rule->start_time ? substr((string) $rule->start_time, 0, 5) : null,
                        'end_time' => $rule->end_time ? substr((string) $rule->end_time, 0, 5) : null,
                    ])->values(),
                ])->values(),
            ])->values();

        $classes = SportClass::query()
            ->where('is_active', true)
            ->whereHas('sport', fn ($query) => $query
                ->where('status', 'active')
                ->where('has_session', true)
                ->where('is_bookable_online', true))
            ->with([
                'sport:id,name',
                'schedules' => fn ($query) => $query
                    ->where('is_active', true)
                    ->with('trainer:id,name')
                    ->orderByRaw("FIELD(day, 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday')")
                    ->orderBy('start_time'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (SportClass $class) => [
                'id' => $class->id,
                'name' => $class->name,
                'description' => $class->description,
                'sport' => $class->sport?->name,
                'duration_minutes' => (int) $class->duration_minutes,
                'schedules' => $class->schedules->map(fn ($schedule) => [
                    'id' => $schedule->id,
                    'day' => $schedule->day,
                    'start_time' => substr((string) $schedule->start_time, 0, 5),
                    'end_time' => substr((string) $schedule->end_time, 0, 5),
                    'trainer' => $schedule->trainer?->name,
                    'capacity' => (int) ($schedule->capacity ?? $class->default_capacity),
                    'price' => (float) $schedule->price,
                ])->values(),
            ])
            ->filter(fn ($class) => $class['schedules']->isNotEmpty())
            ->values();

        $trainers = Trainer::query()
            ->whereNull('deleted_at')
            ->with(['user:id,image_profile', 'sports' => fn ($query) => $query
                ->where('sports.status', 'active')
                ->select('sports.id', 'sports.name')])
            ->orderBy('name')
            ->get(['id', 'user_id', 'name', 'specialty'])
            ->map(fn (Trainer $trainer) => [
                'id' => $trainer->id,
                'name' => $trainer->name,
                'specialty' => $trainer->specialty,
                'image' => $trainer->user?->image_profile ? '/storage/'.ltrim($trainer->user->image_profile, '/') : null,
                'sports' => $trainer->sports->pluck('name')->values(),
            ]);

        $trainerPackages = TrainerPackage::query()
            ->where('is_active', true)
            ->whereHas('sport', fn ($query) => $query
                ->where('status', 'active'))
            ->with(['sport:id,name', 'sport.trainers:id,name,specialty'])
            ->orderBy('price')
            ->get(['id', 'sport_id', 'name', 'total_sessions', 'duration_days', 'price', 'description'])
            ->map(fn (TrainerPackage $package) => [
                'id' => $package->id,
                'sport_id' => $package->sport_id,
                'name' => $package->name,
                'total_sessions' => $package->total_sessions,
                'duration_days' => $package->duration_days,
                'price' => (float) $package->price,
                'description' => $package->description,
                'sports' => ($package->sport ? collect([$package->sport->name]) : collect()),
                'trainers' => $package->sport?->trainers->map(fn ($trainer) => ['id' => $trainer->id, 'name' => $trainer->name, 'specialty' => $trainer->specialty])->values() ?? collect(),
            ])->values();

        $membershipPackages = Package::query()
            ->where('type', 'membership')
            ->whereNotNull('duration_days')
            ->whereHas('sport', fn ($query) => $query
                ->where('status', 'active')
                ->where('has_membership', true))
            ->with('sport:id,name,slug')
            ->orderBy('duration_days')
            ->get()
            ->map(fn (Package $package) => [
                'id' => $package->id,
                'sport_id' => $package->sport_id,
                'name' => $package->name,
                'sport' => $package->sport?->name,
                'duration_days' => $package->duration_days,
                'price' => (float) $package->price,
                'description' => 'Membership '.$package->sport?->name.' selama '.$package->duration_days.' hari.',
            ])->values();

        return Inertia::render('landing-page/Welcome', [
            'sports' => $sports,
            'classes' => $classes,
            'trainers' => $trainers,
            'membershipPackages' => $membershipPackages,
            'trainerPackages' => $trainerPackages,
            'stats' => [
                'sports' => $sports->count(),
                'units' => DB::table('units')
                    ->where('status', 'available')
                    ->whereIn('sport_id', $sports->pluck('id'))
                    ->count(),
                'trainers' => Trainer::query()->whereNull('deleted_at')->count(),
                'membershipPackages' => Package::query()
                    ->where('type', 'membership')
                    ->whereNotNull('duration_days')
                    ->whereHas('sport', fn ($query) => $query->where('status', 'active')->where('has_membership', true))
                    ->count(),
            ],
        ]);
    }
}
