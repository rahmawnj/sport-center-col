<?php

namespace App\Http\Controllers;

use App\Models\Sport;
use App\Models\BookingTimeSlot;
use App\Models\ClassSchedule;
use App\Models\SessionParticipant;
use App\Models\TrainerPackage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FacilityController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status', 'all');

        $sports = Sport::query()
            ->withCount(['units', 'packages'])
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Sport $sport) => [
                'id' => $sport->id,
                'name' => $sport->name,
                'slug' => $sport->slug,
                'unit_type' => $sport->unit_type,
                'image' => $this->sportImageUrl($sport->image),
                'booking_mode' => $sport->booking_mode ?? 'exclusive',
                'is_bookable_online' => (bool) $sport->is_bookable_online,
                'has_membership' => (bool) $sport->has_membership,
                'has_booking' => (bool) $sport->has_booking,
                'has_walk_in' => (bool) $sport->has_walk_in,
                'has_session' => (bool) $sport->has_session,
                'turnaround_minutes' => $sport->turnaround_minutes,
                'status' => $sport->status,
                'units_count' => $sport->units_count,
                'packages_count' => $sport->packages_count,
                'created_at' => $sport->created_at?->toISOString(),
            ]);

        return Inertia::render('admin/sports/Index', [
            'sports' => $sports,
            'filters' => ['search' => $search, 'status' => $status],
            'stats' => [
                'total' => Sport::count(),
                'active' => Sport::where('status', 'active')->count(),
                'maintenance' => Sport::where('status', 'maintenance')->count(),
            ],
        ]);
    }

    public function show(Sport $sport): Response
    {
        $sport->load([
            'walkInPricingRules' => fn ($query) => $query->orderByRaw("CASE day_of_week WHEN 'monday' THEN 1 WHEN 'tuesday' THEN 2 WHEN 'wednesday' THEN 3 WHEN 'thursday' THEN 4 WHEN 'friday' THEN 5 WHEN 'saturday' THEN 6 WHEN 'sunday' THEN 7 END")->orderByRaw("CASE pricing_type WHEN 'promo' THEN 1 WHEN 'regular' THEN 2 ELSE 3 END")->orderBy('start_time'),
            'units' => fn ($query) => $query->orderBy('name'),
            'packages' => fn ($query) => $query->orderBy('name'),
            'packages.pricingRules',
            'packages.trainerAddons.sports',
            'trainers' => fn ($query) => $query->orderBy('name'),
            'devices' => fn ($query) => $query->with('unit:id,name')->orderBy('name'),
            'classes' => fn ($query) => $query->with(['schedules' => fn ($schedules) => $schedules
                ->with(['trainer:id,name', 'participants.user:id,name'])
                ->withCount(['participants as registered_count' => fn ($participants) => $participants->whereIn('status', ['pending', 'confirmed'])])
                ->orderBy('day')->orderBy('start_time')]),
        ]);

        return Inertia::render('admin/sports/Show', [
            'sport' => [
                'id' => $sport->id,
                'name' => $sport->name,
                'slug' => $sport->slug,
                'unit_type' => $sport->unit_type,
                'is_bookable_online' => (bool) $sport->is_bookable_online,
                'has_booking' => (bool) $sport->has_booking,
                'has_walk_in' => (bool) $sport->has_walk_in,
                'has_session' => (bool) $sport->has_session,
                'has_membership' => (bool) $sport->has_membership,
                'turnaround_minutes' => $sport->turnaround_minutes,
                'status' => $sport->status,
                'created_at' => $sport->created_at?->toISOString(),
                'units' => $sport->units->map(fn ($court) => [
                    'id' => $court->id,
                    'name' => $court->name,
                    'capacity' => $court->capacity,
                    'image' => $court->image ? asset('storage/'.$court->image) : null,
                    'amenities' => $court->amenities ?? [],
                    'price_adjustment' => (float) $court->price_adjustment,
                    'status' => $court->status,
                    'walk_in_url' => url('/walk-in/form?'.http_build_query(['sport' => $sport->id, 'unit' => $court->id])),
                ])->values(),
                'packages' => $sport->packages->map(fn ($package) => [
                    'id' => $package->id,
                    'name' => $package->name,
                    'type' => $package->type,
                    'duration_minutes' => $package->duration_minutes,
                    'duration_days' => $package->duration_days,
                    'trainer_addons' => $package->trainerAddons
                        ->filter(fn ($trainer) => $sport->trainers->contains('id', $trainer->id))
                        ->map(fn ($trainer) => [
                        'trainer_id' => $trainer->id,
                        'trainer_name' => $trainer->name,
                        'price' => (float) $trainer->pivot->price,
                    ])->values(),
                    'pricing_rules' => $package->pricingRules->map(fn ($rule) => [
                        'id' => $rule->id,
                        'day_type' => $rule->day_type,
                        'date_start' => $rule->date_start?->toDateString(),
                        'date_end' => $rule->date_end?->toDateString(),
                        'start_time' => $rule->start_time ? substr((string) $rule->start_time, 0, 5) : null,
                        'end_time' => $rule->end_time ? substr((string) $rule->end_time, 0, 5) : null,
                        'price' => (float) $rule->price,
                        'priority' => $rule->priority,
                    ])->values(),
                ])->values(),
                'trainer_packages' => TrainerPackage::query()->where('sport_id', $sport->id)->orderBy('name')->get()->map(fn ($package) => [
                    'id' => $package->id,
                    'name' => $package->name,
                    'total_sessions' => $package->total_sessions,
                    'duration_days' => $package->duration_days,
                    'price' => (float) $package->price,
                    'trainer_share_percentage' => (float) $package->trainer_share_percentage,
                    'description' => $package->description,
                    'is_active' => (bool) $package->is_active,
                ])->values(),
                'trainers' => $sport->trainers->map(fn ($trainer) => [
                    'id' => $trainer->id,
                    'name' => $trainer->name,
                    'specialty' => $trainer->specialty,
                ])->values(),
                'classes' => $sport->classes->map(fn ($class) => [
                    'id' => $class->id,
                    'sport_id' => $class->sport_id,
                    'name' => $class->name,
                    'description' => $class->description,
                    'duration_minutes' => $class->duration_minutes,
                    'default_capacity' => $class->default_capacity,
                    'is_active' => (bool) $class->is_active,
                    'schedules' => $class->schedules->map(fn (ClassSchedule $schedule) => [
                        'id' => $schedule->id,
                        'trainer_id' => $schedule->trainer_id,
                        'trainer' => $schedule->trainer?->name,
                        'day' => $schedule->day,
                        'start_time' => substr((string) $schedule->start_time, 0, 5),
                        'end_time' => substr((string) $schedule->end_time, 0, 5),
                        'capacity' => $schedule->capacity,
                        'effective_capacity' => (int) ($schedule->capacity ?? $class->default_capacity),
                        'registered_count' => (int) $schedule->registered_count,
                        'price' => (float) $schedule->price,
                        'is_active' => (bool) $schedule->is_active,
                        'participants' => $schedule->participants->map(fn (SessionParticipant $participant) => [
                            'id' => $participant->id,
                            'name' => $participant->user?->name ?? 'Member',
                            'session_date' => $participant->session_date?->toDateString(),
                            'status' => $participant->status,
                        ])->values(),
                    ])->values(),
                ])->values(),
                'walk_in_pricing_rules' => $sport->walkInPricingRules->map(fn ($rule) => [
                    'id' => $rule->id,
                    'day_of_week' => $rule->day_of_week,
                    'pricing_type' => $rule->pricing_type,
                    'start_time' => $rule->start_time ? substr((string) $rule->start_time, 0, 5) : null,
                    'end_time' => $rule->end_time ? substr((string) $rule->end_time, 0, 5) : null,
                    'price' => $rule->price !== null ? (float) $rule->price : null,
                    'min_duration_minutes' => $rule->min_duration_minutes !== null ? (int) $rule->min_duration_minutes : null,
                    'duration_threshold_minutes' => $rule->duration_threshold_minutes !== null ? (int) $rule->duration_threshold_minutes : null,
                    'max_duration_minutes' => $rule->max_duration_minutes !== null ? (int) $rule->max_duration_minutes : null,
                    'discount_type' => $rule->discount_type,
                    'discount_value' => $rule->discount_value !== null ? (float) $rule->discount_value : null,
                    'is_active' => (bool) $rule->is_active,
                ])->values(),
                'booking_time_slots' => BookingTimeSlot::query()
                    ->where('sport_id', $sport->id)
                    ->orderBy('start_time')
                    ->get()
                    ->map(fn (BookingTimeSlot $slot) => [
                        'id' => $slot->id,
                        'day' => $slot->day,
                        'start_time' => substr((string) $slot->start_time, 0, 5),
                        'end_time' => substr((string) $slot->end_time, 0, 5),
                        'price' => (float) $slot->price,
                        'is_active' => (bool) $slot->is_active,
                    ])->values(),
                'devices' => $sport->devices->map(fn ($device) => [
                    'id' => $device->id,
                    'name' => $device->name,
                    'type' => $device->type,
                    'device_code' => $device->device_code,
                    'connection_type' => $device->connection_type ?? 'api',
                    'unit_id' => $device->unit_id,
                    'unit_name' => $device->unit?->name,
                    'status' => $device->status,
                ])->values(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());
        $data['slug'] = $this->uniqueSlug($data['name']);
        $imagePath = $request->file('image')?->store('sports', 'public');
        $data['image'] = $imagePath ? Storage::disk('public')->url($imagePath) : null;
        $data['is_bookable_online'] = (bool) ($data['is_bookable_online'] ?? false);
        $data['has_membership'] = (bool) ($data['has_membership'] ?? false);
        $data['has_booking'] = (bool) ($data['has_booking'] ?? false);
        $data['has_walk_in'] = (bool) ($data['has_walk_in'] ?? false);
        $data['has_session'] = (bool) ($data['has_session'] ?? false);

        Sport::create($data);

        return back()->with('success', 'Olahraga berhasil dibuat.');
    }

    public function update(Request $request, Sport $sport): RedirectResponse
    {
        $data = $request->validate($this->rules());
        $data['slug'] = $this->uniqueSlug($data['name'], $sport->id);
        if ($request->hasFile('image')) {
            $this->deleteSportImage($sport->image);
            $imagePath = $request->file('image')->store('sports', 'public');
            $data['image'] = Storage::disk('public')->url($imagePath);
        } else {
            unset($data['image']);
        }
        $data['is_bookable_online'] = (bool) ($data['is_bookable_online'] ?? false);
        $data['has_membership'] = (bool) ($data['has_membership'] ?? $sport->has_membership);
        $data['has_booking'] = (bool) ($data['has_booking'] ?? $sport->has_booking);
        $data['has_walk_in'] = (bool) ($data['has_walk_in'] ?? $sport->has_walk_in);
        $data['has_session'] = (bool) ($data['has_session'] ?? $sport->has_session);

        $sport->update($data);

        return back()->with('success', 'Olahraga berhasil diperbarui.');
    }

    public function updateCapabilities(Request $request, Sport $sport): RedirectResponse
    {
        $data = $request->validate([
            'capability' => ['required', Rule::in(['has_booking', 'has_walk_in', 'has_membership', 'has_session', 'status'])],
            'enabled' => ['required_unless:capability,status', 'boolean'],
            'status' => ['required_if:capability,status', Rule::in(['active', 'maintenance', 'inactive'])],
        ]);

        if ($data['capability'] === 'status') {
            $sport->update(['status' => $data['status']]);
        } else {
            $sport->update([$data['capability'] => (bool) $data['enabled']]);
        }

        return back()->with('success', 'Status olahraga berhasil diperbarui.');
    }

    public function destroy(Sport $sport): RedirectResponse
    {
        abort_if(
            $sport->units()->exists() || $sport->packages()->exists(),
            422,
            'Olahraga tidak dapat dihapus karena masih memiliki unit atau paket.',
        );

        $sport->delete();

        return back()->with('success', 'Olahraga berhasil dihapus.');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'booking_mode' => ['required', Rule::in(['exclusive', 'shared'])],
            'unit_type' => ['required', Rule::in(['court', 'table', 'area', 'rink', 'room', 'bike'])],
            'status' => ['required', Rule::in(['active', 'maintenance', 'inactive'])],
            'is_bookable_online' => ['boolean'],
            'has_membership' => ['boolean'],
            'has_booking' => ['boolean'],
            'has_walk_in' => ['sometimes', 'boolean'],
            'has_session' => ['boolean'],
            'turnaround_minutes' => ['required', 'integer', 'min:0', 'max:120'],
        ];
    }


    private function sportImageUrl(?string $image): ?string
    {
        if (!$image) {
            return null;
        }

        return Str::startsWith($image, ['http://', 'https://'])
            ? $image
            : asset('storage/'.$image);
    }

    private function deleteSportImage(?string $image): void
    {
        if (!$image) {
            return;
        }

        $path = parse_url($image, PHP_URL_PATH) ?: $image;
        $path = Str::after($path, '/storage/');

        if ($path !== $image && $path !== '') {
            Storage::disk('public')->delete($path);
        } elseif (!Str::startsWith($image, ['http://', 'https://'])) {
            Storage::disk('public')->delete($image);
        }
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'sport';
        $slug = $base;
        $suffix = 1;

        while (Sport::where('slug', $slug)->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.++$suffix;
        }

        return $slug;
    }
}
