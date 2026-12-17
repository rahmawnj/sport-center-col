<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Device;
use App\Models\Sport;
use App\Models\FacilityUsageSession;
use App\Models\Transaction;
use App\Models\SessionParticipant;
use App\Services\MqttDevicePublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PublicWalkInController extends Controller
{
    public function index(Request $request): Response
    {
        $sports = Sport::query()
            ->where('status', 'active')
            ->where('has_walk_in', true)
            ->with([
                'units' => fn ($query) => $query->where('status', 'available')->orderBy('name'),
                'walkInPricingRules' => fn ($query) => $query->where('is_active', true)
                    ->orderByRaw("CASE pricing_type WHEN 'promo' THEN 1 WHEN 'regular' THEN 2 ELSE 3 END")
                    ->orderBy('start_time'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Sport $sport) => [
                'id' => $sport->id,
                'name' => $sport->name,
                'slug' => $sport->slug,
                'unit_type' => $sport->unit_type,
                'image' => $sport->image,
                'units' => $sport->units->map(fn ($court) => [
                    'id' => $court->id,
                    'name' => $court->name,
                    'price_adjustment' => (float) $court->price_adjustment,
                ])->values(),
                'has_pricing' => $sport->walkInPricingRules->contains(fn ($rule) => in_array($rule->pricing_type, ['regular', 'promo'], true)),
                'pricing_rules' => $sport->walkInPricingRules
                    ->map(fn ($rule) => [
                        'day_of_week' => $rule->day_of_week,
                        'start_time' => $rule->start_time ? substr((string) $rule->start_time, 0, 5) : null,
                        'end_time' => $rule->end_time ? substr((string) $rule->end_time, 0, 5) : null,
                        'pricing_type' => $rule->pricing_type,
                        'price' => $rule->price !== null ? (float) $rule->price : null,
                        'min_duration_minutes' => (int) ($rule->min_duration_minutes ?? 60),
                        'duration_threshold_minutes' => $rule->duration_threshold_minutes,
                        'max_duration_minutes' => $rule->max_duration_minutes,
                        'discount_type' => $rule->discount_type,
                        'discount_value' => $rule->discount_value !== null ? (float) $rule->discount_value : null,
                    ])->values(),
            ])->values();

        $requestedSport = trim((string) $request->query('type', $request->query('sport', '')));
        $requestedSportNormalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $requestedSport));
        $sportAliases = match ($requestedSportNormalized) {
            'billiard', 'billiards', 'billiardhall' => ['biliar', 'billiard'],
            default => [$requestedSportNormalized],
        };

        $initialSport = $sports->first(function (array $item) use ($requestedSport, $requestedSportNormalized, $sportAliases) {
            if ($requestedSport === '') {
                return false;
            }

            if (ctype_digit($requestedSport) && $item['id'] === (int) $requestedSport) {
                return true;
            }

            $slug = strtolower(preg_replace('/[^a-z0-9]/i', '', $item['slug']));
            $name = strtolower(preg_replace('/[^a-z0-9]/i', '', $item['name']));

            return $slug === $requestedSportNormalized
                || $name === $requestedSportNormalized
                || collect($sportAliases)->contains(fn ($alias) => $alias !== '' && (str_contains($slug, $alias) || str_contains($name, $alias)));
        });

        $requestedCourt = trim((string) $request->query('unit', $request->query('court', '')));
        $requestedTable = trim((string) $request->query('table', ''));

        $initialCourt = $initialSport && ($requestedCourt !== '' || $requestedTable !== '')
            ? collect($initialSport['units'])->first(function (array $court) use ($requestedCourt, $requestedTable) {
                if ($requestedCourt !== '' && ctype_digit($requestedCourt) && $court['id'] === (int) $requestedCourt) {
                    return true;
                }

                $table = $requestedTable !== '' ? $requestedTable : $requestedCourt;
                if ($table !== '' && strcasecmp($court['name'], $table) === 0) {
                    return true;
                }

                if ($table !== '' && ctype_digit($table)) {
                    return preg_match('/(?:^|\\D)'.preg_quote($table, '/').'$/', $court['name']) === 1;
                }

                return false;
            })
            : null;

        // The checkout step is only accessible with a valid sport and court
        // resolved from the URL. Keep a valid sport selection when redirecting.
        if ($request->routeIs('walk-in.form') && (! $initialSport || ! $initialCourt)) {
            return redirect()->route('walk-in.index', $initialSport ? ['sport' => $initialSport['id']] : []);
        }

        return Inertia::render('landing-page/walk-in/Index', [
            'sports' => $sports,
            'serverNow' => now()->toIso8601String(),
            'activeUsageSessions' => $initialCourt ? FacilityUsageSession::query()
                ->with(['transaction:id,payment_status', 'unit:id,name'])
                ->where('unit_id', $initialCourt['id'])
                ->whereNotNull('start_time')
                ->whereNotNull('end_time')
                ->where('start_time', '<=', now())
                ->where('end_time', '>', now())
                ->whereIn('status', ['pending', 'active'])
                ->whereHas('transaction', fn ($query) => $query->where('payment_status', 'fully_paid'))
                ->orderBy('end_time')
                ->get()
                ->map(fn (FacilityUsageSession $session) => [
                    'unit_name' => $session->unit?->name ?? $initialCourt['name'],
                    'start_time' => $session->start_time->format('H:i'),
                    'end_time' => $session->end_time->format('H:i'),
                ])->values() : [],
            'todayBookings' => $initialCourt ? Booking::query()
                ->where('unit_id', $initialCourt['id'])
                ->whereDate('date', now()->toDateString())
                ->whereNotIn('status', ['cancelled'])
                ->orderBy('start_time')
                ->get(['id', 'start_time', 'end_time', 'status'])
                ->map(fn (Booking $booking) => [
                    'start_time' => substr((string) $booking->start_time, 0, 5),
                    'end_time' => substr((string) $booking->end_time, 0, 5),
                    'status' => $booking->status,
                ])->values() : [],
            'step' => $request->routeIs('walk-in.form') ? 'form' : 'select',
            'initialSportId' => $initialSport['id'] ?? null,
            'initialUnitId' => $initialCourt['id'] ?? null,
            'initialSelectionLabel' => $initialCourt
                ? $initialSport['name'].' · '.$initialCourt['name']
                : null,
            'initialSelectionWarning' => ($requestedTable !== '' || $requestedCourt !== '') && ! $initialCourt
                ? 'Meja dari QR tidak ditemukan pada fasilitas yang dipilih. Silakan pilih meja secara manual.'
                : null,
            'currentUser' => $request->user() ? [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ] : null,
            'canPurchase' => ! in_array($request->user()?->role?->name, ['Admin', 'Superadmin', 'Trainer'], true),
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:300'],
            'start_mode' => ['nullable', 'in:now,scheduled'],
            'scheduled_start_time' => ['nullable', 'date_format:H:i', 'required_if:start_mode,scheduled'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ]);

        $sport = Sport::query()->with('units')->findOrFail($data['sport_id']);
        abort_unless($sport->status === 'active' && $sport->has_walk_in, 422, 'Walk-in untuk fasilitas ini tidak tersedia.');

        $requestedStart = $this->resolveWalkInStart($data['start_mode'] ?? 'now', $data['scheduled_start_time'] ?? null);
        $durationMinutes = (int) $data['duration_minutes'];
        $selectedUnitId = isset($data['unit_id']) ? (int) $data['unit_id'] : null;
        $units = $sport->units->where('status', 'available');
        $selectedUnit = $selectedUnitId ? $units->firstWhere('id', $selectedUnitId) : null;
        try {
            $unitIds = $units->pluck('id')->map(fn ($id) => (int) $id)->all();
            $turnaround = 0;
            $scheduleFrom = now();
            $searchEnd = $scheduleFrom->copy()->addDays(30);

            // Ambil seluruh antrean dalam dua query, bukan mengulang query untuk setiap unit.
            $bookingRows = Booking::query()
                ->whereIn('unit_id', $unitIds)
                ->whereBetween('date', [$scheduleFrom->toDateString(), $searchEnd->toDateString()])
                ->whereNotIn('status', ['cancelled'])
                ->orderBy('date')
                ->orderBy('start_time')
                ->get(['unit_id', 'date', 'start_time', 'end_time']);

            $sessionRows = FacilityUsageSession::query()
                ->whereIn('unit_id', $unitIds)
                ->whereIn('status', ['pending', 'active'])
                ->where(function ($query) {
                    $query->where('status', 'active')
                        ->orWhereHas('transaction', fn ($transaction) => $transaction
                            ->where(function ($payment) {
                                $payment->where('payment_status', 'fully_paid')
                                    ->orWhere(function ($unpaid) {
                                        $unpaid->where('payment_status', 'unpaid')
                                            ->where('created_at', '>=', now()->subMinutes(15));
                                    });
                            }));
                })
                ->whereNotNull('start_time')
                ->whereNotNull('end_time')
                ->where('start_time', '<', $searchEnd->copy()->addMinutes(300 + $turnaround))
                ->where('end_time', '>', $scheduleFrom)
                ->orderBy('start_time')
                ->get(['unit_id', 'start_time', 'end_time']);

            $schedulesByUnit = collect($unitIds)->mapWithKeys(fn ($id) => [$id => []])->all();

            foreach ($bookingRows as $booking) {
                $date = Carbon::parse($booking->date)->toDateString();
                $bookingStart = Carbon::parse($date.' '.(string) $booking->start_time);
                $bookingEnd = Carbon::parse($date.' '.(string) $booking->end_time);
                if ($bookingEnd->lessThanOrEqualTo($bookingStart)) {
                    $bookingEnd->addDay();
                }
                $schedulesByUnit[(int) $booking->unit_id][] = [
                    'start' => $bookingStart,
                    'end' => $bookingEnd,
                    'type' => 'Booking',
                ];
            }

            foreach ($sessionRows as $session) {
                $schedulesByUnit[(int) $session->unit_id][] = [
                    'start' => Carbon::parse($session->start_time),
                    'end' => Carbon::parse($session->end_time),
                    'type' => 'Walk-in',
                ];
            }

            foreach ($schedulesByUnit as &$schedule) {
                usort($schedule, fn (array $left, array $right) => $left['start']->getTimestamp() <=> $right['start']->getTimestamp());
            }
            unset($schedule);

            if ($request->boolean('check_only')) {
                $end = $requestedStart->copy()->addMinutes($durationMinutes);
                $availabilityUnits = $units->map(function ($unit) use ($requestedStart, $end, $schedulesByUnit, $turnaround, $sport) {
                    $schedule = $schedulesByUnit[(int) $unit->id] ?? [];
                    $bookedTimes = collect($schedule)
                        ->filter(fn (array $item) => $item['end']->gt(now()))
                        ->map(fn (array $item) => [
                            'start_time' => $item['start']->format('H:i'),
                            'end_time' => $item['end']->format('H:i'),
                            'date' => $item['start']->toDateString(),
                            'type' => $item['type'],
                        ])->values();

                    return [
                        'id' => (int) $unit->id,
                        'is_available' => $this->isSharedSport($sport) || ! $this->scheduleHasConflict($schedule, $requestedStart, $end, $turnaround),
                        'booked_times' => $bookedTimes,
                    ];
                })->values();

                return response()->json([
                    'start_time' => $requestedStart->format('H:i'),
                    'end_time' => $end->format('H:i'),
                    'units' => $availabilityUnits,
                ]);
            }

            $start = $requestedStart;
            if (($data['start_mode'] ?? 'now') === 'now' && $selectedUnit && ! $this->isSharedSport($sport)) {
                $start = $this->nextAvailableFromSchedule(
                    $schedulesByUnit[(int) $selectedUnit->id] ?? [],
                    $requestedStart,
                    $durationMinutes,
                    $turnaround,
                );
            }

            $pricing = $this->calculatePrice($sport, $start, $durationMinutes);
            $end = $start->copy()->addMinutes($durationMinutes);

            $courts = $units->map(function ($court) use ($requestedStart, $start, $sport, $durationMinutes, $selectedUnitId, $data, $schedulesByUnit, $turnaround) {
                $courtId = (int) $court->id;
                $schedule = $schedulesByUnit[$courtId] ?? [];
                $unitStart = $this->isSharedSport($sport)
                    ? $requestedStart
                    : ((($data['start_mode'] ?? 'now') === 'now')
                        ? ($selectedUnitId === $courtId
                            ? $start
                            : $this->nextAvailableFromSchedule($schedule, $requestedStart, $durationMinutes, $turnaround))
                        : $requestedStart);
                $unitEnd = $unitStart->copy()->addMinutes($durationMinutes);
                $available = $this->isSharedSport($sport) || (($data['start_mode'] ?? 'now') === 'now'
                    ? true
                    : ! $this->scheduleHasConflict($schedule, $unitStart, $unitEnd, $turnaround));

                $bookedTimes = collect($schedule)
                    ->filter(fn (array $item) => $item['end']->gt($requestedStart))
                    ->map(fn (array $item) => [
                        'start_time' => $item['start']->format('H:i'),
                        'end_time' => $item['end']->format('H:i'),
                        'date' => $item['start']->toDateString(),
                        'type' => $item['type'],
                    ])->values();

                return [
                    'id' => $court->id,
                    'name' => $court->name,
                    'capacity' => $court->capacity !== null ? (int) $court->capacity : null,
                    'image' => $court->image ? asset('storage/'.$court->image) : null,
                    'amenities' => $court->amenities ?? [],
                    'price_adjustment' => (float) $court->price_adjustment,
                    'is_available' => $available,
                    'next_start_time' => $unitStart->format('H:i'),
                    'booked_times' => $bookedTimes,
                ];
            })->values();

            $todayBookings = ! empty($data['unit_id'])
                ? $bookingRows->where('unit_id', (int) $data['unit_id'])
                    ->filter(fn (Booking $booking) => Carbon::parse($booking->date)->isSameDay(now()))
                    ->map(fn (Booking $booking) => [
                        'start_time' => substr((string) $booking->start_time, 0, 5),
                        'end_time' => substr((string) $booking->end_time, 0, 5),
                        'status' => $booking->status,
                    ])->values()
                : collect();

        } catch (ValidationException $exception) {
            Log::warning('Walk-in availability validation failed', [
                'sport_id' => $data['sport_id'] ?? null,
                'unit_id' => $data['unit_id'] ?? null,
                'duration_minutes' => $data['duration_minutes'] ?? null,
                'start_mode' => $data['start_mode'] ?? 'now',
                'errors' => $exception->errors(),
            ]);

            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('Walk-in availability calculation failed', [
                'sport_id' => $data['sport_id'] ?? null,
                'unit_id' => $data['unit_id'] ?? null,
                'duration_minutes' => $data['duration_minutes'] ?? null,
                'start_mode' => $data['start_mode'] ?? 'now',
                'exception' => $exception,
            ]);

            return response()->json([
                'message' => 'Kalkulasi harga gagal. Silakan coba lagi. Detail kesalahan sudah dicatat di log aplikasi.',
            ], 500);
        }

        return response()->json([
            'server_now' => now()->toIso8601String(),
            'start_time' => $start->format('H:i'),
            'end_time' => $end->format('H:i'),
            'selected_unit_id' => $selectedUnitId,
            'duration_minutes' => (int) $data['duration_minutes'],
            'subtotal' => $pricing['subtotal'],
            'total' => $pricing['total'],
            'breakdown' => $pricing['breakdown'],
            'min_duration_minutes' => $pricing['min_duration_minutes'],
            'units' => $courts,
            'requires_unit' => $courts->isNotEmpty(),
            'bookings' => $todayBookings,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Log::info('Kasir Walk-in: checkout request diterima.', [
            'url' => $request->fullUrl(),
            'route' => $request->route()?->getName(),
            'user_id' => $request->user()?->getAuthIdentifier(),
            'role' => $request->user()?->role?->name,
            'source' => $request->input('source'),
            'sport_id' => $request->input('sport_id'),
            'unit_id' => $request->input('unit_id'),
            'duration_minutes' => $request->input('duration_minutes'),
            'start_mode' => $request->input('start_mode'),
            'scheduled_start_time' => $request->input('scheduled_start_time'),
            'payment_method' => $request->input('payment_method'),
            'payment_status' => $request->input('payment_status'),
        ]);
        $user = $request->user();
        $data = $request->validate([
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:300'],
            'start_mode' => ['nullable', 'in:now,scheduled'],
            'scheduled_start_time' => ['nullable', 'date_format:H:i', 'required_if:start_mode,scheduled'],
            'guest_name' => ['nullable', 'string', 'max:255'],
            'guest_email' => ['nullable', 'email', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:50'],
            'payment_method' => ['required', 'in:cash,bank_transfer,qris'],
            'terms_accepted' => ['required', 'accepted'],
            'source' => ['nullable', 'in:cashier'],
            'payment_status' => ['nullable', 'in:paid,pending'],
        ]);

        $sport = Sport::query()->with('units')->findOrFail($data['sport_id']);
        abort_unless($sport->status === 'active' && $sport->has_walk_in, 422, 'Walk-in untuk fasilitas ini tidak tersedia.');

        // Mode Now memakai waktu server. Jadwal pilihan pengguna hanya berlaku untuk hari ini.
        $startMode = $data['start_mode'] ?? 'now';
        $requestedStart = $this->resolveWalkInStart($startMode, $data['scheduled_start_time'] ?? null);
        $start = $requestedStart;
        $end = $start->copy()->addMinutes((int) $data['duration_minutes']);
        $isSharedSport = $this->isSharedSport($sport);
        Log::info('Kasir Walk-in: mode fasilitas terbaca.', [
            'sport_id' => $sport->id,
            'booking_mode' => $sport->booking_mode,
            'is_shared' => $isSharedSport,
        ]);

        $hasCourts = $sport->units()->where('status', 'available')->exists();
        $court = null;

        if ($hasCourts) {
            if (empty($data['unit_id'])) {
                throw ValidationException::withMessages(['unit_id' => 'Pilih tipe unit yang tersedia.']);
            }

            $court = $sport->units()->whereKey($data['unit_id'])->where('status', 'available')->lockForUpdate()->first();
            if (! $court) {
                throw ValidationException::withMessages(['unit_id' => 'Unit tidak tersedia untuk fasilitas ini.']);
            }
            if ($startMode === 'now' && ! $this->isSharedSport($sport)) {
                $start = $this->nextAvailableWalkInStart($sport, (int) $court->id, $requestedStart, (int) $data['duration_minutes']);
                $end = $start->copy()->addMinutes((int) $data['duration_minutes']);
            } elseif (! $this->isSharedSport($sport) && $this->courtHasConflict($sport, (int) $court->id, $start, $end)) {
                throw ValidationException::withMessages(['unit_id' => 'Unit sudah terisi pada waktu tersebut. Pilih waktu lain.']);
            }
        } elseif (! empty($data['unit_id'])) {
            throw ValidationException::withMessages(['unit_id' => 'Fasilitas ini tidak menggunakan pilihan unit.']);
        }

        $pricing = $this->calculatePrice($sport, $start, (int) $data['duration_minutes']);
        $courtAdjustment = (float) ($court?->price_adjustment ?? 0);
        $total = max(0, (int) round($pricing['total'] + $courtAdjustment));
        $isCashier = ($data['source'] ?? null) === 'cashier'
            && in_array($user?->role?->name, ['Superadmin', 'Admin'], true);
        $session = DB::transaction(function () use ($request, $user, $data, $sport, $court, $start, $end, $pricing, $courtAdjustment, $total, $isCashier, $startMode) {
            // Baca ulang mode fasilitas di dalam transaksi agar keputusan konflik
            // memakai nilai sports.booking_mode terbaru, bukan data unit atau state lama.
            $lockedSport = Sport::query()->lockForUpdate()->findOrFail($sport->id);

            if ($court) {
                $lockedUnit = $lockedSport->units()->whereKey($court->id)->lockForUpdate()->firstOrFail();
                if ($startMode === 'now' && ! $this->isSharedSport($lockedSport)) {
                    $start = $this->nextAvailableWalkInStart($lockedSport, (int) $lockedUnit->id, now()->startOfMinute(), (int) $data['duration_minutes']);
                    $end = $start->copy()->addMinutes((int) $data['duration_minutes']);
                } elseif (! $this->isSharedSport($lockedSport) && $this->courtHasConflict($lockedSport, (int) $court->id, $start, $end, true)) {
                    throw ValidationException::withMessages(['unit_id' => 'Unit baru saja dibooking pada waktu tersebut. Silakan pilih waktu lain.']);
                }
            }

            $pricing = $this->calculatePrice($sport, $start, (int) $data['duration_minutes']);
            $total = max(0, (int) round($pricing['total'] + $courtAdjustment));

            $transaction = Transaction::query()->create([
                'transactionable_type' => 'walk_in',
                'booking_source' => $isCashier ? 'cashier' : 'website',
                'input_by' => $isCashier ? $user?->id : null,
                'input_by_automatic' => ! $isCashier,
                'handled_by' => null,
                'handled_by_automatic' => true,
                'user_id' => $isCashier ? null : $user?->id,
                'guest_name' => $isCashier ? (($data['guest_name'] ?? null) ?: 'Walk-in') : ($user?->name ?? (($data['guest_name'] ?? null) ?: 'Walk-in')),
                'guest_email' => $isCashier ? (($data['guest_email'] ?? null) ?: null) : ($user?->email ?? (($data['guest_email'] ?? null) ?: null)),
                'guest_phone' => ($data['guest_phone'] ?? null) ?: null,
                'total_amount' => $total,
                'payment_method' => $data['payment_method'],
                'payment_status' => $isCashier && ($data['payment_status'] ?? 'paid') === 'paid' ? 'fully_paid' : 'unpaid',
                'payment_review_status' => $isCashier && ($data['payment_status'] ?? 'paid') === 'paid' ? 'accepted' : ($isCashier ? 'pending' : null),
                'paid_amount' => $isCashier && ($data['payment_status'] ?? 'paid') === 'paid' ? $total : null,
            ]);

            $breakdown = $pricing['breakdown'];
            if ($courtAdjustment != 0.0) {
                $breakdown[] = ['label' => 'Penyesuaian unit', 'amount' => $courtAdjustment];
            }

            return FacilityUsageSession::query()->create([
                'transaction_id' => $transaction->id,
                'sport_id' => $sport->id,
                'unit_id' => $court?->id,
                'device_id' => Device::query()
                    ->where(function ($query) use ($court, $sport) {
                        if ($court) {
                            $query->where('unit_id', $court->id)
                                ->orWhere(function ($sportDevice) use ($sport) {
                                    $sportDevice->where('sport_id', $sport->id)->whereNull('unit_id');
                                });
                        } else {
                            $query->where('sport_id', $sport->id)->whereNull('unit_id');
                        }
                    })
                    ->where('connection_type', 'mqtt')
                    ->where('status', 'active')
                    ->orderByRaw('CASE WHEN unit_id IS NULL THEN 1 ELSE 0 END')
                    ->value('id'),
                'start_time' => $start,
                'end_time' => $end,
                'duration_minutes' => (int) $data['duration_minutes'],
                'subtotal' => $total,
                'pricing_breakdown' => $breakdown,
                'status' => $isCashier && ($data['payment_status'] ?? 'paid') === 'paid' && $start->lessThanOrEqualTo(now()) ? 'active' : 'pending',
                'started_at' => $isCashier && ($data['payment_status'] ?? 'paid') === 'paid' && $start->lessThanOrEqualTo(now()) ? now() : null,
            ]);
        });

        if ($isCashier) {
            if (($data['payment_status'] ?? 'paid') === 'paid' && $session->start_time?->lessThanOrEqualTo(now())) {
                $devices = Device::query()
                    ->where(function ($query) use ($court, $sport) {
                        if ($court) {
                            $query->where('unit_id', $court->id)
                                ->orWhere(function ($sportDevice) use ($sport) {
                                    $sportDevice->where('sport_id', $sport->id)->whereNull('unit_id');
                                });
                        } else {
                            $query->where('sport_id', $sport->id)->whereNull('unit_id');
                        }
                    })
                    ->where('connection_type', 'mqtt')
                    ->where('status', 'active')
                    ->get();

                Log::info('Kasir Walk-in: perangkat MQTT untuk dispatch ditemukan.', [
                    'session_id' => $session->id,
                    'transaction_id' => $session->transaction_id,
                    'sport_id' => $sport->id,
                    'unit_id' => $court?->id,
                    'device_ids' => $devices->pluck('id')->all(),
                    'device_codes' => $devices->pluck('device_code')->all(),
                ]);

                $allPublished = $devices->isNotEmpty();
                foreach ($devices as $device) {
                    try {
                        app(MqttDevicePublisher::class)->publish($device, [
                            'action' => 'access',
                            'type' => 'walkin',
                            'transaction_id' => $session->transaction_id,
                            'invoice_number' => Transaction::query()->whereKey($session->transaction_id)->value('invoice_number'),
                            'remaining_minutes' => (int) ceil(max(0, now()->diffInSeconds($session->end_time, false)) / 60),
                            'end_time' => $session->end_time?->toIso8601String(),
                            'source' => 'cashier',
                        ]);

                        Log::info('Kasir Walk-in: MQTT berhasil dipublish.', [
                            'session_id' => $session->id,
                            'device_id' => $device->id,
                            'device_code' => $device->device_code,
                        ]);
                    } catch (\Throwable $exception) {
                        $allPublished = false;
                        Log::error('Kasir Walk-in: MQTT gagal dipublish.', [
                            'session_id' => $session->id,
                            'device_id' => $device->id,
                            'device_code' => $device->device_code,
                            'message' => $exception->getMessage(),
                        ]);
                        report($exception);
                    }
                }

                if ($allPublished) {
                    $session->forceFill(['device_dispatched_at' => now()])->save();
                } elseif ($devices->isEmpty()) {
                    Log::warning('Kasir Walk-in: tidak ada perangkat MQTT aktif yang cocok dengan sport/unit.', [
                        'session_id' => $session->id,
                        'sport_id' => $sport->id,
                        'unit_id' => $court?->id,
                    ]);
                }
            }

            return redirect()->route('transactions.index')->with('success', 'Transaksi Walk-in berhasil disimpan.');
        }

        if ($data['payment_method'] === 'qris') {
            $transaction = Transaction::query()->findOrFail($session->transaction_id);
            $production = (bool) config('services.midtrans.is_production');
            $serverKey = config('services.midtrans.server_keys.'.($production ? '1' : '2'));

            if (! is_string($serverKey) || trim($serverKey) === '') {
                return redirect()->route('receipt', ['invoice' => $transaction->invoice_number])
                    ->with('payment_error', 'QRIS belum dapat dibuat. Server Key Midtrans untuk lingkungan '.($production ? 'Production' : 'Sandbox').' belum dikonfigurasi.');
            }

            $baseUrl = $production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
            $payload = [
                'payment_type' => 'qris',
                'transaction_details' => [
                    'order_id' => $transaction->invoice_number,
                    'gross_amount' => (int) round((float) $transaction->total_amount),
                ],
                'qris' => ['acquirer' => 'gopay'],
            ];

            if ($transaction->guest_name || $transaction->guest_email || $transaction->guest_phone) {
                $payload['customer_details'] = array_filter([
                    'first_name' => $transaction->guest_name,
                    'email' => $transaction->guest_email,
                    'phone' => $transaction->guest_phone,
                ]);
            }

            try {
                $response = Http::acceptJson()
                    ->withBasicAuth($serverKey, '')
                    ->timeout(25)
                    ->post($baseUrl.'/v2/charge', $payload);

                if (! $response->successful()) {
                    report(new \RuntimeException('Midtrans QRIS charge failed: '.$response->body()));

                    return redirect()->route('receipt', ['invoice' => $transaction->invoice_number])
                        ->with('payment_error', 'Midtrans gagal membuat QRIS. Periksa konfigurasi dan log server, lalu hubungi pengelola.');
                }

                $midtrans = $response->json();
                $qrUrl = collect($midtrans['actions'] ?? [])
                    ->firstWhere('name', 'generate-qr-code')['url'] ?? null;

                if (! $qrUrl) {
                    report(new \RuntimeException('Midtrans QRIS response does not contain generate-qr-code action.'));

                    return redirect()->route('receipt', ['invoice' => $transaction->invoice_number])
                        ->with('payment_error', 'Midtrans tidak mengembalikan tautan QRIS. Silakan hubungi pengelola.');
                }

                $transaction->forceFill([
                    'qris_url' => $qrUrl,
                    'qris_expiry_at' => isset($midtrans['expiry_time']) ? \Illuminate\Support\Carbon::parse($midtrans['expiry_time']) : null,
                    'midtrans_transaction_id' => $midtrans['transaction_id'] ?? null,
                    'midtrans_transaction_status' => $midtrans['transaction_status'] ?? 'pending',
                    'midtrans_environment' => $production ? 'production' : 'sandbox',
                ])->save();
            } catch (\Throwable $exception) {
                report($exception);

                return redirect()->route('receipt', ['invoice' => $transaction->invoice_number])
                    ->with('payment_error', 'Tidak dapat terhubung ke Midtrans untuk membuat QRIS. Silakan coba lagi melalui pengelola.');
            }
        }

        return redirect()->route('receipt', ['invoice' => Transaction::query()->whereKey($session->transaction_id)->value('invoice_number')]);
    }

    public function simulateMidtransNotification(Request $request): JsonResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $data = $request->validate([
            'order_id' => ['required', 'string', 'max:255'],
            'transaction_status' => ['required', 'in:settlement,pending,cancel,expire,deny'],
        ]);

        $transaction = Transaction::query()->where('invoice_number', $data['order_id'])->first();
        if (! $transaction) {
            return response()->json(['message' => 'Transaction not found.'], 404);
        }

        $production = $transaction->midtrans_environment
            ? $transaction->midtrans_environment === 'production'
            : (bool) config('services.midtrans.is_production');
        $serverKey = config('services.midtrans.server_keys.'.($production ? '1' : '2'));
        if (! is_string($serverKey) || trim($serverKey) === '') {
            return response()->json(['message' => 'Midtrans server key is not configured.'], 500);
        }

        $statusCode = match ($data['transaction_status']) {
            'pending' => '201',
            'deny' => '202',
            default => '200',
        };
        $grossAmount = (string) (int) round((float) $transaction->total_amount);
        $payload = [
            'order_id' => $transaction->invoice_number,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => hash('sha512', $transaction->invoice_number.$statusCode.$grossAmount.$serverKey),
            'transaction_id' => $transaction->midtrans_transaction_id ?? 'LOCAL-SIM-'.strtoupper(\Illuminate\Support\Str::random(10)),
            'transaction_status' => $data['transaction_status'],
        ];

        $callbackRequest = Request::create(
            '/payments/midtrans/notification',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR),
        );

        $response = $this->midtransNotification($callbackRequest);
        return response()->json([
            'simulation' => true,
            'message' => $response->getData(true)['message'] ?? 'Callback processed.',
            'transaction' => Transaction::query()->find($transaction->id)?->only([
                'invoice_number', 'payment_status', 'payment_review_status',
                'midtrans_transaction_status',
            ]),
        ], $response->getStatusCode());
    }

    public function midtransNotification(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'string'],
            'status_code' => ['required', 'string'],
            'gross_amount' => ['required', 'string'],
            'signature_key' => ['required', 'string'],
            'transaction_id' => ['nullable', 'string'],
            'transaction_status' => ['required', 'string'],
        ]);

        $transaction = Transaction::query()->where('invoice_number', $data['order_id'])->first();
        if (! $transaction || ! in_array($transaction->transactionable_type, ['walk_in', 'booking', 'class', 'membership', 'trainer_package'], true)) {
            return response()->json(['message' => 'Transaction not found.'], 404);
        }

        $production = $transaction->midtrans_environment === 'production';
        $serverKey = config('services.midtrans.server_keys.'.($production ? '1' : '2'));
        if (! is_string($serverKey) || trim($serverKey) === '') {
            return response()->json(['message' => 'Midtrans server key is not configured.'], 500);
        }

        $expectedSignature = hash('sha512', $data['order_id'].$data['status_code'].$data['gross_amount'].$serverKey);
        if (! hash_equals($expectedSignature, $data['signature_key'])) {
            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        $dispatch = DB::transaction(function () use ($transaction, $data): ?array {
            $locked = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $locked->forceFill([
                'midtrans_transaction_id' => $data['transaction_id'] ?? $locked->midtrans_transaction_id,
                'midtrans_transaction_status' => $data['transaction_status'],
            ])->save();

            if ($locked->payment_review_status === 'accepted') {
                return null;
            }

            if (in_array($data['transaction_status'], ['settlement', 'capture'], true)) {
                $locked->forceFill([
                    'payment_status' => 'fully_paid',
                    'payment_review_status' => 'accepted',
                    'paid_amount' => $locked->total_amount,
                    'booking_status' => $locked->transactionable_type === 'booking' ? 'approved' : $locked->booking_status,
                    'cancelled_at' => null,
                ])->save();

                if ($locked->transactionable_type === 'class') {
                    SessionParticipant::query()
                        ->where('transaction_id', $locked->id)
                        ->where('status', 'pending')
                        ->update(['status' => 'confirmed']);

                    return null;
                }
            } elseif (in_array($data['transaction_status'], ['cancel', 'expire', 'deny'], true)) {
                $locked->forceFill([
                    'payment_status' => 'failed',
                    'payment_review_status' => 'rejected',
                    'booking_status' => $locked->transactionable_type === 'booking' ? 'cancelled' : $locked->booking_status,
                    'cancelled_at' => now(),
                ])->save();

                if ($locked->transactionable_type === 'class') {
                    SessionParticipant::query()
                        ->where('transaction_id', $locked->id)
                        ->where('status', 'pending')
                        ->update(['status' => 'cancelled']);

                    return null;
                }

                if ($locked->transactionable_type === 'booking' && preg_match('/^BK-(\\d+)$/', (string) $locked->invoice_number, $matches)) {
                    Booking::query()->whereKey((int) $matches[1])->where('status', 'pending')->update(['status' => 'cancelled']);
                }

                return null;
            } else {
                return null;
            }

            if ($locked->transactionable_type === 'walk_in') {
                $session = FacilityUsageSession::query()
                    ->where('transaction_id', $locked->id)
                    ->lockForUpdate()
                    ->first();

                if ($session && $session->status === 'pending') {
                    $startedAt = now();
                    if (! $session->start_time) {
                        $session->forceFill([
                            'start_time' => $startedAt,
                            'end_time' => $startedAt->copy()->addMinutes((int) $session->duration_minutes),
                        ])->save();
                    }
                    if ($session->start_time->lessThanOrEqualTo($startedAt)) {
                        $session->forceFill(['status' => 'active', 'started_at' => $session->started_at ?? $startedAt])->save();
                    }
                }

                return $session?->status === 'active' && $session->device_id
                    ? ['type' => 'walkin', 'device_id' => (int) $session->device_id, 'session_id' => $session->id]
                    : null;
            }

            if ($locked->transactionable_type === 'booking' && preg_match('/^BK-(\d+)$/', (string) $locked->invoice_number, $matches)) {
                $booking = Booking::query()->lockForUpdate()->find((int) $matches[1]);
                if (! $booking) {
                    return null;
                }

                $booking->forceFill(['status' => 'confirmed'])->save();
                $startAt = Carbon::parse($booking->date->toDateString().' '.$booking->start_time);
                $endAt = Carbon::parse($booking->date->toDateString().' '.$booking->end_time);

                if ($startAt->lessThanOrEqualTo(now()) && $endAt->greaterThan(now())) {
                    $sportId = \App\Models\Unit::query()->whereKey($booking->unit_id)->value('sport_id');
                    $deviceIds = Device::query()
                        ->where('connection_type', 'mqtt')
                        ->where('status', 'active')
                        ->where(function ($query) use ($booking, $sportId) {
                            $query->where('unit_id', $booking->unit_id)
                                ->orWhere(function ($sportWide) use ($sportId) {
                                    $sportWide->whereNull('unit_id')->where('sport_id', $sportId);
                                });
                        })
                        ->pluck('id')
                        ->all();

                    return $deviceIds
                        ? ['type' => 'booking', 'device_ids' => $deviceIds, 'booking_id' => $booking->id, 'end_at' => $endAt->toIso8601String()]
                        : null;
                }

                return null;
            }

            \App\Models\UserMembership::query()
                ->where('transaction_id', $locked->id)
                ->where('status', 'pending')
                ->update(['status' => 'active']);

            \App\Models\MemberTrainerPackage::query()
                ->where('transaction_id', $locked->id)
                ->where('status', 'pending')
                ->update(['status' => 'active']);

            return null;
        });

        if ($dispatch && ! $request->attributes->get('skip_mqtt_publish')) {
            try {
                if ($dispatch['type'] === 'walkin') {
                    $device = Device::query()->find($dispatch['device_id']);
                    $session = FacilityUsageSession::query()->whereKey($dispatch['session_id'])->first();
                    if ($session?->end_time) {
                        $remainingSeconds = max(0, now()->diffInSeconds($session->end_time, false));
                        app(MqttDevicePublisher::class)->publish($device, [
                            'action' => 'access',
                            'type' => 'walkin',
                            'remaining_minutes' => (int) ceil($remainingSeconds / 60),
                            'end_time' => $session->end_time->toIso8601String(),
                            'transaction_id' => $transaction->id,
                            'invoice_number' => $transaction->invoice_number,
                            'source' => 'payment-callback',
                        ]);
                        $session->forceFill(['device_dispatched_at' => now()])->save();
                    }
                } elseif ($dispatch['type'] === 'booking') {
                    $endAt = Carbon::parse($dispatch['end_at']);
                    $allPublished = true;
                    foreach ($dispatch['device_ids'] as $deviceId) {
                        $device = Device::query()->find($deviceId);
                        if (! $device) {
                            $allPublished = false;
                            continue;
                        }

                        try {
                            app(MqttDevicePublisher::class)->publish($device, [
                                'action' => 'access',
                                'type' => 'booking',
                                'remaining_minutes' => (int) ceil(max(0, now()->diffInSeconds($endAt, false)) / 60),
                                'end_time' => $endAt->toIso8601String(),
                                'transaction_id' => $transaction->id,
                                'invoice_number' => $transaction->invoice_number,
                                'source' => 'payment-callback',
                            ]);
                        } catch (\Throwable $exception) {
                            $allPublished = false;
                            Log::error('Midtrans booking MQTT publish failed.', [
                                'transaction_id' => $transaction->id,
                                'booking_id' => $dispatch['booking_id'],
                                'device_id' => $deviceId,
                                'message' => $exception->getMessage(),
                            ]);
                        }
                    }

                    if ($allPublished) {
                        Booking::query()->whereKey($dispatch['booking_id'])->whereNull('device_dispatched_at')->update(['device_dispatched_at' => now()]);
                    }
                }
            } catch (\Throwable $exception) {
                Log::error('Midtrans callback MQTT dispatch failed.', [
                    'transaction_id' => $transaction->id,
                    'dispatch' => $dispatch,
                    'message' => $exception->getMessage(),
                ]);
                report($exception);
            }
        }

        return response()->json(['message' => 'Notification processed.']);
    }

    public function receipt(string $invoice): Response
    {
        $transaction = Transaction::query()
            ->where('invoice_number', $invoice)
            ->where('transactionable_type', 'walk_in')
            ->firstOrFail();
        $session = FacilityUsageSession::query()->with(['sport:id,name', 'court:id,name'])->where('transaction_id', $transaction->id)->firstOrFail();
        $transaction->load('user:id,name,email');

        return Inertia::render('landing-page/Receipt', [
            'receiptUrl' => route('receipt', ['invoice' => $transaction->invoice_number]),
            'receipt' => [
                'invoice' => $transaction->invoice_number,
                'customer_name' => $transaction->user?->name ?? $transaction->guest_name,
                'customer_email' => $transaction->user?->email ?? $transaction->guest_email,
                'customer_phone' => $transaction->guest_phone,
                'sport' => $session->sport?->name ?? 'Olahraga',
                'court' => $session->court?->name,
                'date' => $session->start_time?->format('d M Y'),
                'start_time' => $session->start_time?->format('H:i'),
                'end_time' => $session->end_time?->format('H:i'),
                'duration_minutes' => (int) $session->duration_minutes,
                'total' => (float) $transaction->total_amount,
                'payment_method' => $transaction->payment_method,
                'payment_status' => $transaction->payment_status,
                'qris_url' => $transaction->qris_url,
                'qris_expiry_at' => $transaction->qris_expiry_at?->toIso8601String(),
                'payment_error' => session('payment_error'),
                'breakdown' => $session->pricing_breakdown ?? [],
            ],
        ]);
    }

    private function resolveWalkInStart(string $mode, ?string $scheduledTime): CarbonInterface
    {
        if ($mode === 'now') {
            return now()->startOfMinute();
        }

        if (! $scheduledTime) {
            throw ValidationException::withMessages(['scheduled_start_time' => 'Pilih jam mulai Walk-in.']);
        }

        $start = now()->startOfDay()->setTimeFromTimeString($scheduledTime);
        if ($start->lessThan(now()->startOfMinute())) {
            throw ValidationException::withMessages(['scheduled_start_time' => 'Jam mulai tidak boleh lebih awal dari waktu sekarang.']);
        }

        return $start;
    }

    private function calculatePrice(Sport $sport, CarbonInterface $start, int $durationMinutes): array
    {
        $days = collect([0, 1])
            ->map(fn (int $offset) => strtolower($start->copy()->addDays($offset)->englishDayOfWeek))
            ->unique()
            ->values();

        $rules = $sport->walkInPricingRules()
            ->whereIn('day_of_week', $days)
            ->where('is_active', true)
            ->get();

        $regularAndPromo = $rules->whereIn('pricing_type', ['regular', 'promo']);
        if ($regularAndPromo->isEmpty()) {
            throw ValidationException::withMessages(['start_time' => 'Tarif Walk-in belum tersedia untuk hari tersebut.']);
        }

        // Validasi tarif pada menit mulai dan minimum durasi tetap mengikuti tarif awal.
        $startRule = $this->ruleForMinute($regularAndPromo, $start);
        if (! $startRule) {
            throw ValidationException::withMessages(['start_time' => 'Jam transaksi berada di luar jam tarif Walk-in.']);
        }

        $minimum = max(1, (int) ($startRule->min_duration_minutes ?? 30));
        if ($durationMinutes < $minimum) {
            throw ValidationException::withMessages(['duration_minutes' => 'Durasi minimum untuk tarif ini adalah '.$minimum.' menit.']);
        }

        // Hitung setiap menit berdasarkan tarif yang aktif pada waktu tersebut.
        // Dengan begitu, tarif otomatis berpindah promo/regular saat melewati batas jam.
        $segments = [];
        for ($offset = 0; $offset < $durationMinutes; $offset++) {
            $minute = $start->copy()->addMinutes($offset);
            $activeRule = $this->ruleForMinute($regularAndPromo, $minute);

            if (! $activeRule) {
                throw ValidationException::withMessages([
                    'start_time' => 'Tarif Walk-in tidak tersedia pada '.$minute->format('d/m/Y H:i').'.',
                ]);
            }

            $key = (string) $activeRule->id;
            if (! isset($segments[$key])) {
                $segments[$key] = [
                    'rule' => $activeRule,
                    'minutes' => 0,
                    'amount' => 0.0,
                ];
            }

            $segments[$key]['minutes']++;
            $segments[$key]['amount'] += (float) $activeRule->price / 60;
        }

        $subtotal = 0.0;
        $breakdown = [];
        foreach ($segments as $segment) {
            $rule = $segment['rule'];
            $amount = round($segment['amount'], 2);
            $subtotal += $amount;

            $breakdown[] = [
                'label' => ucfirst($rule->pricing_type === 'promo' ? 'Promo' : 'Regular')
                    .' · '.substr((string) $rule->start_time, 0, 5)
                    .'-'.substr((string) $rule->end_time, 0, 5),
                'minutes' => $segment['minutes'],
                'amount' => $amount,
            ];
        }
        $subtotal = round($subtotal, 2);

        $discountRule = $rules->first(function ($rule) use ($durationMinutes) {
            if ($rule->pricing_type !== 'duration_promo') {
                return false;
            }

            $threshold = (int) ($rule->duration_threshold_minutes ?? 0);
            $maximum = $rule->max_duration_minutes !== null ? (int) $rule->max_duration_minutes : null;

            return $threshold > 0
                && $durationMinutes >= $threshold
                && ($maximum === null || $durationMinutes <= $maximum);
        });

        $discount = 0.0;
        if ($discountRule) {
            $discount = $discountRule->discount_type === 'percentage'
                ? $subtotal * ((float) $discountRule->discount_value / 100)
                : (float) $discountRule->discount_value;
            $discount = min($subtotal, max(0, $discount));
        }

        $final = max(0, $subtotal - $discount);
        if ($discount > 0) {
            $breakdown[] = [
                'label' => $discountRule->discount_type === 'percentage'
                    ? 'Promo durasi ('.$discountRule->discount_value.'%)'
                    : 'Promo durasi',
                'amount' => -round($discount, 2),
            ];
        }

        return [
            'subtotal' => $subtotal,
            'total' => round($final, 2),
            'breakdown' => $breakdown,
            'min_duration_minutes' => $minimum,
        ];
    }

    private function ruleForMinute($rules, CarbonInterface $minute)
    {
        $minuteOfDay = ($minute->hour * 60) + $minute->minute;

        return $rules
            ->filter(function ($rule) use ($minuteOfDay, $minute) {
                if ($rule->day_of_week !== strtolower($minute->englishDayOfWeek)) {
                    return false;
                }

                if (! $rule->start_time || ! $rule->end_time) {
                    return false;
                }

                $start = $this->toMinutes((string) $rule->start_time);
                $end = $this->toMinutes((string) $rule->end_time);

                return $minuteOfDay >= $start && $minuteOfDay < $end;
            })
            ->sortBy(fn ($rule) => $rule->pricing_type === 'promo' ? 0 : 1)
            ->first();
    }

    private function nextAvailableFromSchedule(array $schedule, CarbonInterface $requestedStart, int $durationMinutes, int $turnaround): Carbon
    {
        $candidate = Carbon::instance($requestedStart);

        foreach ($schedule as $item) {
            $candidateEnd = $candidate->copy()->addMinutes($durationMinutes);
            if ($candidate->lt($item['end']->copy()->addMinutes($turnaround))
                && $candidateEnd->copy()->addMinutes($turnaround)->gt($item['start'])) {
                $candidate = $item['end']->copy()->addMinute()->startOfMinute();
            }
        }

        return $candidate;
    }

    private function scheduleHasConflict(array $schedule, CarbonInterface $start, CarbonInterface $end, int $turnaround): bool
    {
        foreach ($schedule as $item) {
            if ($start->lt($item['end']->copy()->addMinutes($turnaround))
                && $end->copy()->addMinutes($turnaround)->gt($item['start'])) {
                return true;
            }
        }

        return false;
    }

    private function nextAvailableWalkInStart(Sport $sport, int $unitId, CarbonInterface $requestedStart, int $durationMinutes): CarbonInterface
    {
        $candidate = Carbon::instance($requestedStart);
        $turnaround = 0;

        // Fetch the unit's schedule once. The previous implementation repeated
        // both database queries for every conflicting queue item, making a
        // long queue increasingly expensive to calculate.
        $searchEnd = $candidate->copy()->addDays(30);
        $bookings = Booking::query()
            ->where('unit_id', $unitId)
            ->whereBetween('date', [$candidate->toDateString(), $searchEnd->toDateString()])
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('date')
            ->orderBy('start_time')
            ->get(['date', 'start_time', 'end_time'])
            ->map(function (Booking $booking) {
                $date = Carbon::parse($booking->date)->toDateString();
                $start = Carbon::parse($date.' '.(string) $booking->start_time);
                $end = Carbon::parse($date.' '.(string) $booking->end_time);
                if ($end->lessThanOrEqualTo($start)) {
                    $end->addDay();
                }

                return ['start' => $start, 'end' => $end];
            });

        $sessions = FacilityUsageSession::query()
            ->where('unit_id', $unitId)
            ->whereIn('status', ['pending', 'active'])
            ->where(function ($query) {
                $query->where('status', 'active')
                    ->orWhereHas('transaction', fn ($transaction) => $transaction
                        ->where(function ($payment) {
                            $payment->where('payment_status', 'fully_paid')
                                ->orWhere(function ($unpaid) {
                                    $unpaid->where('payment_status', 'unpaid')
                                        ->where('created_at', '>=', now()->subMinutes(15));
                                });
                        }));
            })
            ->whereNotNull('start_time')
            ->whereNotNull('end_time')
            ->where('start_time', '<', $searchEnd->copy()->addMinutes($durationMinutes + $turnaround))
            ->where('end_time', '>', $candidate->copy()->subMinutes($turnaround))
            ->orderBy('start_time')
            ->get(['start_time', 'end_time'])
            ->map(fn (FacilityUsageSession $session) => [
                'start' => $session->start_time,
                'end' => $session->end_time,
            ]);

        $conflicts = $bookings->concat($sessions)
            ->sortBy(fn (array $item) => $item['start']->timestamp)
            ->values();

        foreach ($conflicts as $conflict) {
            $end = $candidate->copy()->addMinutes($durationMinutes);
            if ($candidate->lt($conflict['end']->copy()->addMinutes($turnaround))
                && $end->copy()->addMinutes($turnaround)->gt($conflict['start'])) {
                $candidate = $conflict['end']->copy()->addMinute()->startOfMinute();
            }
        }

        return $candidate;
    }

    private function isSharedSport(Sport $sport): bool
    {
        return strtolower(trim((string) $sport->booking_mode)) === 'shared';
    }

    private function courtHasConflict(Sport $sport, int $courtId, CarbonInterface $start, CarbonInterface $end, bool $lock = false): bool
    {
        if ($this->isSharedSport($sport)) {
            return false;
        }

        $bookings = Booking::query()
            ->where('unit_id', $courtId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereNotIn('status', ['cancelled'])
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['date', 'start_time', 'end_time'])
            ->contains(function (Booking $booking) use ($start, $end, $sport) {
                $bookingDate = Carbon::parse($booking->date)->toDateString();
                $bookingStart = Carbon::parse($bookingDate.' '.(string) $booking->start_time);
                $bookingEnd = Carbon::parse($bookingDate.' '.(string) $booking->end_time);
                if ($bookingEnd->lessThanOrEqualTo($bookingStart)) {
                    $bookingEnd->addDay();
                }
                $turnaround = 0;

                return $start->lt($bookingEnd->copy()->addMinutes($turnaround))
                    && $end->copy()->addMinutes($turnaround)->gt($bookingStart);
            });

        if ($bookings) {
            return true;
        }

        $turnaround = 0;

        return FacilityUsageSession::query()
            ->where('unit_id', $courtId)
            ->whereIn('status', ['pending', 'active'])
                ->where(function ($query) {
                    $query->where('status', 'active')
                        ->orWhereHas('transaction', fn ($transaction) => $transaction
                            ->where(function ($payment) {
                                $payment->where('payment_status', 'fully_paid')
                                    ->orWhere(function ($unpaid) {
                                        $unpaid->where('payment_status', 'unpaid')
                                            ->where('created_at', '>=', now()->subMinutes(15));
                                    });
                            }));
                })
            ->where('start_time', '<', $end->copy()->addMinutes($turnaround))
            ->where('end_time', '>', $start->copy()->subMinutes($turnaround))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->exists();
    }

    private function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_pad(explode(':', $time), 2, '0');

        return ((int) $hours * 60) + (int) $minutes;
    }
}