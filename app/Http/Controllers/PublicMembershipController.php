<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Models\TrainerPackage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicMembershipController extends Controller
{
    public function index(Request $request): Response
    {
        $packages = $this->availablePackages()
            ->get()
            ->map(fn (Package $package) => $this->packageData($package));

        return Inertia::render('landing-page/membership/Index', [
            'packages' => $packages,
            'trainerPackages' => $this->availableTrainerPackages(),
            'currentUser' => $request->user()
                ? [
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                ]
                : null,
        ]);
    }

    public function show(Request $request, int $package): Response
    {
        $item = $this->availablePackages()
            ->whereKey($package)
            ->firstOrFail();

        $trainerPackages = TrainerPackage::query()
            ->where('sport_id', $item->sport_id)
            ->where('is_active', true)
            ->whereHas('sport.trainers')
            ->with(['sport:id,name', 'sport.trainers:id,name,specialty'])
            ->orderBy('price')
            ->get()
            ->map(fn (TrainerPackage $trainerPackage) => [
                'id' => $trainerPackage->id,
                'name' => $trainerPackage->name,
                'total_sessions' => (int) $trainerPackage->total_sessions,
                'duration_days' => (int) $trainerPackage->duration_days,
                'price' => (float) $trainerPackage->price,
                'description' => $trainerPackage->description,
                'trainers' => $trainerPackage->sport?->trainers
                    ->map(fn ($trainer) => [
                        'id' => $trainer->id,
                        'name' => $trainer->name,
                        'specialty' => $trainer->specialty,
                    ])->values() ?? collect(),
            ])->values();

        return Inertia::render('landing-page/membership/Show', [
            'package' => $this->packageData($item),
            'trainerPackages' => $trainerPackages,
            'canPurchase' => ! in_array($request->user()?->role?->name, ['Admin', 'Superadmin', 'Trainer'], true),
        ]);
    }

    private function availablePackages()
    {
        return Package::query()
            ->with('sport:id,name,slug,status,is_bookable_online,has_membership')
            ->where('type', 'membership')
            ->whereNotNull('duration_days')
            ->whereHas('sport', fn ($query) => $query
                ->where('status', 'active')
                ->where('has_membership', true));
    }

    private function availableTrainerPackages()
    {
        return TrainerPackage::query()
            ->where('is_active', true)
            ->whereHas('sport', fn ($query) => $query
                ->where('status', 'active')
                ->where('is_bookable_online', true)
                ->where('has_membership', true))
            ->with(['sport:id,name', 'sport.trainers:id,name,specialty'])
            ->orderBy('price')
            ->get()
            ->map(fn (TrainerPackage $trainerPackage) => [
                'id' => $trainerPackage->id,
                'sport_id' => (int) $trainerPackage->sport_id,
                'sport' => $trainerPackage->sport?->name,
                'name' => $trainerPackage->name,
                'total_sessions' => (int) $trainerPackage->total_sessions,
                'duration_days' => (int) $trainerPackage->duration_days,
                'price' => (float) $trainerPackage->price,
                'description' => $trainerPackage->description,
                'trainers' => $trainerPackage->sport?->trainers
                    ->map(fn ($trainer) => [
                        'id' => $trainer->id,
                        'name' => $trainer->name,
                        'specialty' => $trainer->specialty,
                    ])->values() ?? collect(),
            ])->values();
    }

    private function packageData(Package $package): array
    {
        return [
            'id' => $package->id,
            'sport_id' => (int) $package->sport_id,
            'name' => $package->name,
            'duration_days' => $package->duration_days,
            'sport' => $package->sport?->name,
            'sport_slug' => $package->sport?->slug,
            'price' => (float) $package->price,
            'description' => 'Membership '.$package->sport?->name.' selama '.$package->duration_days.' hari untuk mendukung rutinitas olahragamu.',
        ];
    }
}
