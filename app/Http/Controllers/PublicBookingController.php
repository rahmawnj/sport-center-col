<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingTimeSlot;
use App\Models\Unit;
use App\Models\Device;
use App\Models\FacilityUsageSession;
use App\Models\Sport;
use App\Models\Package;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PublicBookingController extends Controller
{
    private const DEFAULT_OPEN = '08:00';

    private const DEFAULT_CLOSE = '23:00';

    public function index(Request $request): Response
    {
        $sports = Sport::query()
            ->where('status', 'active')
            ->where('has_booking', true)
            ->where('is_bookable_online', true)
            ->with(['units' => fn ($query) => $query->where('status', 'available')->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->map(fn (Sport $sport) => [
                'id' => $sport->id,
                'name' => $sport->name,
                'slug' => $sport->slug,
                'unit_type' => $sport->unit_type,
                'image' => $sport->image,
            ]);

        $requestedSport = (string) $request->query('sport', '');
        $initialSport = $sports->first(
            fn ($sport) => $sport['slug'] === $requestedSport
                || (string) $sport['id'] === $requestedSport
        );

        return Inertia::render('landing-page/booking/Index', [
            'sports' => $sports,
            'currentUser' => $request->user() ? [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ] : null,
            'canPurchase' => ! in_array($request->user()?->role?->name, ['Admin', 'Superadmin', 'Trainer'], true),
            'initialSportId' => $initialSport['id'] ?? null,
            'success' => $request->session()->get('success'),
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sport_id' => ['nullable', 'required_without:package_id', 'integer', 'exists:sports,id'],
            'package_id' => ['nullable', 'required_without:sport_id', 'integer', 'exists:packages,id'],
            'date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->addDays(7)->toDateString()],
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:16'],
        ]);

        // Availability can be requested by sport and duration without a package.
        $package = ! empty($data['package_id'])
            ? Package::with('sport')->findOrFail($data['package_id'])
            : null;
        $sport = Sport::with('units')->findOrFail($data['sport_id'] ?? $package?->sport_id);
        abort_unless($sport->status === 'active' && $sport->has_booking && $sport->is_bookable_online, 422, 'Olahraga ini tidak tersedia untuk booking online.');
        $slotDuration = $package
            ? max(1, (int) $package->duration_minutes)
            : max(1, (int) ($data['duration_hours'] ?? 1)) * 60;
        $date = Carbon::parse($data['date']);
        $hasOperationalSchedule = BookingTimeSlot::query()
            ->where('sport_id', $sport->id)
            ->where('day', strtolower($date->englishDayOfWeek))
            ->where('is_active', true)
            ->exists();

        $exclusiveUnitIds = $sport->booking_mode === 'shared'
            ? collect()
            : $sport->units->pluck('id');

        $bookings = Booking::with(['court:id,name', 'user:id,name'])
            ->whereIn('unit_id', $exclusiveUnitIds)
            ->whereDate('date', $date->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('start_time')
            ->get()
            ->map(fn (Booking $booking) => [
                'unit_id' => $booking->unit_id,
                'unit_name' => $booking->court?->name,
                'start_time' => substr((string) $booking->start_time, 0, 5),
                'end_time' => substr((string) $booking->end_time, 0, 5),
                'status' => $booking->status,
                'customer_name' => $booking->user?->name ?? $booking->guest_name,
            ])->values();

        $courts = $sport->units
            ->where('status', 'available')
            ->map(fn ($court) => [
                'id' => $court->id,
                'name' => $court->name,
                'capacity' => $court->capacity !== null ? (int) $court->capacity : null,
                'amenities' => $court->amenities ?? [],
                'price_adjustment' => (float) $court->price_adjustment,
                'status' => $court->status,
            ])->values();

        return response()->json([
            'slots' => $this->buildSlots($sport, $date, $slotDuration),
            'has_operational_schedule' => $hasOperationalSchedule,
            'bookings' => $bookings,
            'units' => $courts,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $contactRules = [
            'guest_name' => $request->user()
                ? ['nullable', 'string', 'max:255']
                : ['required', 'string', 'max:255'],
            'guest_email' => $request->user()
                ? ['nullable', 'email', 'max:255']
                : ['required', 'email', 'max:255'],
            'guest_phone' => ['required', 'string', 'max:50'],
        ];

        $data = $request->validate(array_merge([
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->addDays(7)->toDateString()],
            'start_time' => ['required', 'date_format:H:i'],
            'duration_hours' => ['required', 'integer', 'min:1', 'max:16'],
            'selected_slots' => ['required', 'array', 'min:1', 'max:16'],
            'selected_slots.*.start_time' => ['required', 'date_format:H:i'],
            'selected_slots.*.end_time' => ['required', 'date_format:H:i'],
            'payment_method' => ['required', 'in:qris'],
            'terms_accepted' => ['required', 'accepted'],
        ], $contactRules));

        $sport = Sport::query()->findOrFail($data['sport_id']);
        abort_unless($sport->status === 'active' && $sport->has_booking && $sport->is_bookable_online, 422, 'Olahraga ini tidak tersedia untuk booking online.');

        $total = (int) round($this->bookingPrice($sport, $data));

        $booking = DB::transaction(function () use ($request, $sport, $data, $total) {
            $booking = $this->storeBooking($request, $sport, $data);
            $user = $request->user();
            $transaction = Transaction::query()->create([
                'booking_id' => $booking->id,
                'transactionable_type' => 'booking',
                'booking_source' => 'website',
                'input_by' => null,
                'input_by_automatic' => true,
                'handled_by' => null,
                'handled_by_automatic' => true,
                'user_id' => $user?->id,
                'guest_name' => $user ? $user->name : $data['guest_name'],
                'guest_email' => $user ? $user->email : $data['guest_email'],
                'guest_phone' => $data['guest_phone'],
                'total_amount' => $total,
                'payment_method' => 'qris',
                'payment_status' => 'unpaid',
                'booking_status' => 'pending',
            ]);

            return ['booking' => $booking, 'transaction' => $transaction];
        });

        $created = $booking;
        $booking = $created['booking'];
        $transaction = $created['transaction'];
        $bookingCode = $transaction->invoice_number;
        $production = (bool) config('services.midtrans.is_production');
        $serverKey = config('services.midtrans.server_keys.'.($production ? '1' : '2'));

        if (! is_string($serverKey) || trim($serverKey) === '') {
            return redirect()->route('receipt', ['invoice' => $bookingCode])
                ->with('payment_error', 'QRIS belum dapat dibuat karena Server Key Midtrans belum dikonfigurasi.');
        }

        $baseUrl = $production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $payload = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $transaction->midtransOrderId(),
                'gross_amount' => (int) round((float) $transaction->total_amount),
            ],
            'qris' => ['acquirer' => 'gopay'],
            'customer_details' => array_filter([
                'first_name' => $transaction->guest_name,
                'email' => $transaction->guest_email,
                'phone' => $transaction->guest_phone,
            ]),
        ];

        try {
            $response = Http::acceptJson()
                ->withBasicAuth($serverKey, '')
                ->timeout(25)
                ->post($baseUrl.'/v2/charge', $payload);

            if (! $response->successful()) {
                report(new \RuntimeException('Midtrans booking QRIS charge failed: '.$response->body()));
                return redirect()->route('receipt', ['invoice' => $bookingCode])
                    ->with('payment_error', 'Midtrans gagal membuat QRIS. Periksa konfigurasi dan log server.');
            }

            $midtrans = $response->json();
            $qrUrl = collect($midtrans['actions'] ?? [])->firstWhere('name', 'generate-qr-code')['url'] ?? null;
            if (! $qrUrl) {
                report(new \RuntimeException('Midtrans booking response does not contain generate-qr-code action.'));
                return redirect()->route('receipt', ['invoice' => $bookingCode])
                    ->with('payment_error', 'Midtrans tidak mengembalikan tautan gambar QRIS.');
            }

            $transaction->forceFill([
                'qris_url' => $qrUrl,
                'qris_expiry_at' => isset($midtrans['expiry_time']) ? Carbon::parse($midtrans['expiry_time']) : null,
                'midtrans_transaction_id' => $midtrans['transaction_id'] ?? null,
                'midtrans_transaction_status' => $midtrans['transaction_status'] ?? 'pending',
                'midtrans_environment' => $production ? 'production' : 'sandbox',
            ])->save();
        } catch (\Throwable $exception) {
            report($exception);
            return redirect()->route('receipt', ['invoice' => $bookingCode])
                ->with('payment_error', 'Tidak dapat terhubung ke Midtrans untuk membuat QRIS. Silakan coba lagi.');
        }

        Cache::put('booking_receipt_'.$booking->id, ['total' => $total], now()->addDays(30));

        return redirect()->route('receipt', ['invoice' => $bookingCode]);
    }

    public function receipt(Request $request, string $invoice): Response
    {
        $transaction = Transaction::query()
            ->where('invoice_number', $invoice)
            ->where('transactionable_type', 'booking')
            ->firstOrFail();

        $booking = Booking::query()->findOrFail($transaction->booking_id);
        $booking->load(['court.sport', 'user', 'trainerAddon.trainer']);
        $receiptDetails = Cache::get('booking_receipt_'.$booking->id, []);

        return Inertia::render('landing-page/Receipt', [
            'receiptUrl' => route('receipt', ['invoice' => $invoice]),
            'receipt' => [
                'code' => $invoice,
                'customerName' => $booking->user?->name ?? $booking->guest_name,
                'customerEmail' => $booking->guest_email,
                'customerPhone' => $booking->guest_phone,
                'sport' => $booking->court?->sport?->name ?? 'Olahraga',
                'court' => $booking->court?->name ?? '—',
                'trainer' => $booking->trainerAddon?->trainer?->name,
                'trainerAddonPrice' => (int) ($booking->trainerAddon?->price ?? 0),
                'date' => $booking->date?->format('d M Y'),
                'startTime' => substr((string) $booking->start_time, 0, 5),
                'endTime' => substr((string) $booking->end_time, 0, 5),
                'status' => (string) $booking->status,
                'total' => (int) ($transaction->total_amount ?? $receiptDetails['total'] ?? 0),
                'paymentMethod' => (string) ($transaction->payment_method ?? 'qris'),
                'paymentStatus' => (string) ($transaction->payment_status ?? 'unpaid'),
                'qrisUrl' => $transaction->qris_url,
                'qrisExpiryAt' => $transaction->qris_expiry_at?->toIso8601String(),
                'paymentError' => session('payment_error'),
            ],
        ]);
    }

    /**
     * Calculate the server-side total for the selected continuous booking hours.
     *
     * @param  array<string, mixed>  $data
     */
    private function bookingPrice(Sport $sport, array $data): float
    {
        $date = Carbon::parse($data['date']);
        $selectedSlots = collect($data['selected_slots'] ?? [])->sortBy('start_time')->values();
        $turnaround = max(1, (int) $sport->turnaround_minutes);
        $windows = BookingTimeSlot::query()
            ->where('sport_id', $sport->id)
            ->where('day', strtolower($date->englishDayOfWeek))
            ->where('is_active', true)
            ->get();

        $total = 0.0;
        $previousEnd = null;
        $step = 60 + $turnaround;
        foreach ($selectedSlots as $selected) {
            $slotStart = $this->toMinutes($selected['start_time']);
            $slotEnd = $this->toMinutes($selected['end_time']);
            if ($slotEnd - $slotStart !== 60 || ($previousEnd !== null && $slotStart !== $previousEnd + $turnaround)) {
                throw ValidationException::withMessages(['selected_slots' => 'Pilih jam secara berurutan seperti booking kasir.']);
            }
            $window = $windows->first(function (BookingTimeSlot $window) use ($slotStart, $slotEnd, $step) {
                $windowStart = $this->toMinutes((string) $window->start_time);
                $windowEnd = $this->toMinutes((string) $window->end_time);
                return $slotStart >= $windowStart && $slotEnd <= $windowEnd
                    && ($slotStart - $windowStart) % $step === 0;
            });
            if (! $window) {
                throw ValidationException::withMessages(['selected_slots' => 'Ada jam yang tidak sesuai Master Jam Booking.']);
            }
            $total += (float) $window->price;
            $previousEnd = $slotEnd;
        }

        return $total + $this->courtAdjustment($data['unit_id'] ?? null);
    }

    private function courtAdjustment(mixed $courtId): float
    {
        return $courtId
            ? (float) Unit::query()->whereKey($courtId)->value('price_adjustment')
            : 0.0;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeBooking(Request $request, Sport $sport, array $data): Booking
    {
        $date = Carbon::parse($data['date']);
        $selectedSlots = collect($data['selected_slots'] ?? [])->sortBy('start_time')->values();
        $startMinutes = $this->toMinutes($selectedSlots->first()['start_time'] ?? $data['start_time']);
        $endMinutes = $this->toMinutes($selectedSlots->last()['end_time'] ?? $data['start_time']);
        $durationMinutes = $endMinutes - $startMinutes;
        $turnaround = max(1, (int) $sport->turnaround_minutes);

        $courtIsBookable = $sport->units()
            ->whereKey($data['unit_id'])
            ->where('status', 'available')
            ->exists();

        if (! $courtIsBookable) {
            throw ValidationException::withMessages([
                'unit_id' => 'Tipe unit yang dipilih tidak tersedia untuk olahraga ini. Silakan pilih tipe unit lain.',
            ]);
        }

        if ($selectedSlots->isEmpty() || $selectedSlots->count() !== (int) $data['duration_hours']) {
            throw ValidationException::withMessages(['selected_slots' => 'Pilih minimal satu jam booking.']);
        }

        if ($date->isToday() && $endMinutes <= (now()->hour * 60 + now()->minute)) {
            throw ValidationException::withMessages(['start_time' => 'Jam yang dipilih sudah lewat.']);
        }

        return DB::transaction(function () use ($request, $sport, $data, $date, $startMinutes, $endMinutes, $turnaround) {
            $unit = Unit::query()
                ->whereKey($data['unit_id'])
                ->where('sport_id', $data['sport_id'])
                ->where('status', 'available')
                ->lockForUpdate()
                ->firstOrFail();

            // Shared units are common-use areas: concurrent bookings are allowed.
            $conflict = false;

            if ($sport->booking_mode !== 'shared') {
                $conflict = Booking::query()
                    ->where('unit_id', $unit->id)
                    ->whereDate('date', $date->toDateString())
                    ->whereNotIn('status', ['cancelled'])
                    ->lockForUpdate()
                    ->get(['start_time', 'end_time'])
                    ->contains(fn (Booking $booking) => $this->windowsOverlap(
                        $startMinutes,
                        $endMinutes,
                        $this->toMinutes((string) $booking->start_time),
                        $this->toMinutes((string) $booking->end_time),
                        $turnaround,
                    ));

                if (! $conflict) {
                    $requestedStart = $date->copy()->startOfDay()->addMinutes($startMinutes);
                    $requestedEnd = $date->copy()->startOfDay()->addMinutes($endMinutes);
                    $conflict = FacilityUsageSession::query()
                        ->where('unit_id', $unit->id)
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
                        ->where('start_time', '<', $requestedEnd->copy()->addMinutes($turnaround))
                        ->where('end_time', '>', $requestedStart->copy()->subMinutes($turnaround))
                        ->lockForUpdate()
                        ->exists();
                }
            }

            if ($conflict) {
                throw ValidationException::withMessages(['start_time' => 'Jadwal tersebut baru saja dibooking. Silakan pilih jam lain.']);
            }

            $user = $request->user();

            return Booking::create([
                'user_id' => $user?->id,
                'guest_name' => $user ? $user->name : $data['guest_name'],
                'guest_email' => $user ? $user->email : $data['guest_email'],
                'guest_phone' => $data['guest_phone'],
                'unit_id' => $unit->id,
                'device_id' => Device::forUnit($unit->id)?->id,
                'date' => $date->toDateString(),
                'start_time' => $this->toTime($startMinutes),
                'end_time' => $this->toTime($endMinutes),
                'status' => 'pending',
            ]);
        });
    }

    /**
     * @return array<int, array{start_time: string, end_time: string, price: float, courts: array<int, array{id: int, name: string}>}>
     */
    private function buildSlots(Sport $sport, Carbon $date, int $duration = 60): array
    {
        $turnaround = max(1, (int) $sport->turnaround_minutes);
        $day = strtolower($date->englishDayOfWeek);

        $courts = $sport->units()
            ->where('status', 'available')
            ->orderBy('name')
            ->get();

        $bookings = Booking::query()
            ->whereIn('unit_id', $courts->pluck('id'))
            ->whereDate('date', $date->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->get(['unit_id', 'start_time', 'end_time']);

        // Paid/active walk-in sessions also reserve exclusive units, just like bookings.
        $sessions = FacilityUsageSession::query()
            ->whereIn('unit_id', $courts->pluck('id'))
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
            ->where('start_time', '<', $date->copy()->endOfDay())
            ->where('end_time', '>', $date->copy()->startOfDay())
            ->get(['unit_id', 'start_time', 'end_time']);

        $windows = BookingTimeSlot::query()
            ->where('sport_id', $sport->id)
            ->where('day', $day)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get();

        $slots = [];
        foreach ($windows as $window) {
            $windowStart = $this->toMinutes((string) $window->start_time);
            $windowEnd = $this->toMinutes((string) $window->end_time);
            $step = $duration > 0 ? $duration + $turnaround : 0;
            $starts = $duration > 0
                ? range($windowStart, max($windowStart, $windowEnd - $duration), max(1, $step))
                : [$windowStart];

            foreach ($starts as $cursor) {
                $slotEnd = $duration > 0 ? $cursor + $duration : $windowEnd;
                if ($slotEnd > $windowEnd) {
                    continue;
                }

                $courtOptions = $courts
                    ->map(function ($court) use ($bookings, $sessions, $cursor, $slotEnd, $turnaround, $sport, $date) {
                        $bookingConflict = $bookings->contains(
                            fn ($booking) => (int) $booking->unit_id === $court->id
                                && $this->windowsOverlap(
                                    $cursor,
                                    $slotEnd,
                                    $this->toMinutes((string) $booking->start_time),
                                    $this->toMinutes((string) $booking->end_time),
                                    $turnaround,
                                )
                        );

                        $requestedStart = $date->copy()->startOfDay()->addMinutes($cursor);
                        $requestedEnd = $date->copy()->startOfDay()->addMinutes($slotEnd);
                        $walkInConflict = $sessions->contains(fn ($session) => (int) $session->unit_id === $court->id
                            && $requestedStart->lt($session->end_time->copy()->addMinutes($turnaround))
                            && $requestedEnd->copy()->addMinutes($turnaround)->gt($session->start_time));

                        $isAvailable = $sport->booking_mode === 'shared' || (! $bookingConflict && ! $walkInConflict);

                        return [
                            'id' => $court->id,
                            'name' => $court->name,
                            'capacity' => $court->capacity !== null ? (int) $court->capacity : null,
                            'image' => $court->image ? asset('storage/'.$court->image) : null,
                            'amenities' => $court->amenities ?? [],
                            'price_adjustment' => (float) $court->price_adjustment,
                            'is_available' => $isAvailable,
                        ];
                    })
                    ->values();

                $slots[] = [
                    'window_id' => $window->id,
                    'start_time' => $this->toTime($cursor),
                    'end_time' => $this->toTime($slotEnd),
                    'price' => (float) $window->price * (($slotEnd - $cursor) / 60),
                    'units' => $courtOptions,
                ];
            }
        }

        return $slots;
    }

    private function isMasterSlotStart(int $sportId, Carbon $date, int $startMinutes, int $durationMinutes): bool
    {
        $day = strtolower($date->englishDayOfWeek);
        $turnaround = max(0, (int) Sport::query()->whereKey($sportId)->value('turnaround_minutes'));
        $step = 60 + $turnaround;
        $windows = BookingTimeSlot::query()
            ->where('sport_id', $sportId)
            ->where('day', $day)
            ->where('is_active', true)
            ->get();

        $startWindow = $windows->first(function (BookingTimeSlot $window) use ($startMinutes, $step) {
            $windowStart = $this->toMinutes((string) $window->start_time);
            $windowEnd = $this->toMinutes((string) $window->end_time);

            return $startMinutes >= $windowStart
                && $startMinutes < $windowEnd
                && ($startMinutes - $windowStart) % $step === 0;
        });

        if (! $startWindow) {
            return false;
        }

        $endMinutes = $startMinutes + $durationMinutes;
        for ($cursor = $startMinutes; $cursor < $endMinutes; $cursor += 60) {
            if (! $windows->contains(fn (BookingTimeSlot $window) => $cursor >= $this->toMinutes((string) $window->start_time)
                && $cursor + 60 <= $this->toMinutes((string) $window->end_time))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Two bookings clash when their occupied windows overlap. Each booking occupies
     * [start, end] for play plus `turnaround` minutes afterwards for preparation.
     */
    private function windowsOverlap(int $start, int $end, int $otherStart, int $otherEnd, int $turnaround): bool
    {
        return $start < ($otherEnd + $turnaround) && ($end + $turnaround) > $otherStart;
    }

    private function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_pad(explode(':', $time), 2, '0');

        return ((int) $hours) * 60 + (int) $minutes;
    }

    private function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }
}
