<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Device;
use App\Models\Facility;
use App\Models\FacilityUsageSession;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PublicWalkInController extends Controller
{
    public function index(Request $request): Response
    {
        $facilities = Facility::query()
            ->where('status', 'active')
            ->where('has_walk_in', true)
            ->with([
                'courts' => fn ($query) => $query->where('status', 'available')->orderBy('name'),
                'walkInPricingRules' => fn ($query) => $query->where('is_active', true)
                    ->orderByRaw("CASE pricing_type WHEN 'promo' THEN 1 WHEN 'regular' THEN 2 ELSE 3 END")
                    ->orderBy('start_time'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Facility $facility) => [
                'id' => $facility->id,
                'name' => $facility->name,
                'slug' => $facility->slug,
                'courts' => $facility->courts->map(fn ($court) => [
                    'id' => $court->id,
                    'name' => $court->name,
                    'price_adjustment' => (float) $court->price_adjustment,
                ])->values(),
                'has_pricing' => $facility->walkInPricingRules->contains(fn ($rule) => in_array($rule->pricing_type, ['regular', 'promo'], true)),
                'pricing_rules' => $facility->walkInPricingRules
                    ->whereIn('pricing_type', ['regular', 'promo'])
                    ->map(fn ($rule) => [
                        'day_of_week' => $rule->day_of_week,
                        'start_time' => substr((string) $rule->start_time, 0, 5),
                        'end_time' => substr((string) $rule->end_time, 0, 5),
                        'pricing_type' => $rule->pricing_type,
                        'min_duration_minutes' => (int) ($rule->min_duration_minutes ?? 60),
                    ])->values(),
            ])->values();

        $requestedFacility = trim((string) $request->query('type', $request->query('facility', '')));
        $requestedFacilityNormalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $requestedFacility));
        $facilityAliases = match ($requestedFacilityNormalized) {
            'billiard', 'billiards', 'billiardhall' => ['biliar', 'billiard'],
            default => [$requestedFacilityNormalized],
        };

        $initialFacility = $facilities->first(function (array $item) use ($requestedFacility, $requestedFacilityNormalized, $facilityAliases) {
            if ($requestedFacility === '') {
                return false;
            }

            if (ctype_digit($requestedFacility) && $item['id'] === (int) $requestedFacility) {
                return true;
            }

            $slug = strtolower(preg_replace('/[^a-z0-9]/i', '', $item['slug']));
            $name = strtolower(preg_replace('/[^a-z0-9]/i', '', $item['name']));

            return $slug === $requestedFacilityNormalized
                || $name === $requestedFacilityNormalized
                || collect($facilityAliases)->contains(fn ($alias) => $alias !== '' && (str_contains($slug, $alias) || str_contains($name, $alias)));
        });

        $requestedTable = trim((string) $request->query('table', ''));
        $initialCourt = $initialFacility && $requestedTable !== ''
            ? collect($initialFacility['courts'])->first(function (array $court) use ($requestedTable) {
                if (strcasecmp($court['name'], $requestedTable) === 0) {
                    return true;
                }

                if (ctype_digit($requestedTable)) {
                    return preg_match('/(?:^|\\D)'.preg_quote($requestedTable, '/').'$/', $court['name']) === 1;
                }

                return false;
            })
            : null;

        return Inertia::render('walk-in/Index', [
            'facilities' => $facilities,
            'serverNow' => now()->toIso8601String(),
            'initialFacilityId' => $initialFacility['id'] ?? null,
            'initialCourtId' => $initialCourt['id'] ?? null,
            'initialSelectionLabel' => $initialCourt
                ? $initialFacility['name'].' · '.$initialCourt['name']
                : null,
            'initialSelectionWarning' => $requestedTable !== '' && ! $initialCourt
                ? 'Meja dari QR tidak ditemukan pada fasilitas yang dipilih. Silakan pilih meja secara manual.'
                : null,
            'currentUser' => $request->user() ? [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ] : null,
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'facility_id' => ['required', 'integer', 'exists:facilities,id'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:300'],
        ]);

        $facility = Facility::query()->with('courts')->findOrFail($data['facility_id']);
        abort_unless($facility->status === 'active' && $facility->has_walk_in, 422, 'Walk-in untuk fasilitas ini tidak tersedia.');

        // Walk-in selalu dimulai berdasarkan waktu server, dibulatkan ke awal menit.
        $start = now()->startOfMinute();

        $pricing = $this->calculatePrice($facility, $start, (int) $data['duration_minutes']);
        $end = $start->copy()->addMinutes((int) $data['duration_minutes']);
        $courts = $facility->courts->where('status', 'available')->map(function ($court) use ($start, $end, $facility) {
            $available = ! $this->courtHasConflict($facility, (int) $court->id, $start, $end);

            return [
                'id' => $court->id,
                'name' => $court->name,
                'price_adjustment' => (float) $court->price_adjustment,
                'is_available' => $available,
            ];
        })->values();

        return response()->json([
            'server_now' => now()->toIso8601String(),
            'start_time' => $start->format('H:i'),
            'end_time' => $end->format('H:i'),
            'duration_minutes' => (int) $data['duration_minutes'],
            'subtotal' => $pricing['subtotal'],
            'total' => $pricing['total'],
            'breakdown' => $pricing['breakdown'],
            'min_duration_minutes' => $pricing['min_duration_minutes'],
            'courts' => $courts,
            'requires_court' => $courts->isNotEmpty(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'facility_id' => ['required', 'integer', 'exists:facilities,id'],
            'court_id' => ['nullable', 'integer', 'exists:courts,id'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:300'],
            'guest_name' => ['nullable', 'string', 'max:255'],
            'guest_email' => ['nullable', 'email', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:50'],
            'payment_method' => ['required', 'in:cash,bank_transfer,qris'],
            'terms_accepted' => ['required', 'accepted'],
            'source' => ['nullable', 'in:cashier'],
            'payment_status' => ['nullable', 'in:paid,pending'],
        ]);

        $facility = Facility::query()->with('courts')->findOrFail($data['facility_id']);
        abort_unless($facility->status === 'active' && $facility->has_walk_in, 422, 'Walk-in untuk fasilitas ini tidak tersedia.');

        // Waktu mulai ditentukan server saat transaksi dibuat, bukan dari input browser.
        $start = now()->startOfMinute();

        $end = $start->copy()->addMinutes((int) $data['duration_minutes']);
        $hasCourts = $facility->courts()->where('status', 'available')->exists();
        $court = null;

        if ($hasCourts) {
            if (empty($data['court_id'])) {
                throw ValidationException::withMessages(['court_id' => 'Pilih lapangan yang tersedia.']);
            }

            $court = $facility->courts()->whereKey($data['court_id'])->where('status', 'available')->first();
            if (! $court) {
                throw ValidationException::withMessages(['court_id' => 'Lapangan tidak tersedia untuk fasilitas ini.']);
            }
        } elseif (! empty($data['court_id'])) {
            throw ValidationException::withMessages(['court_id' => 'Fasilitas ini tidak menggunakan pilihan lapangan.']);
        }

        $pricing = $this->calculatePrice($facility, $start, (int) $data['duration_minutes']);
        $courtAdjustment = (float) ($court?->price_adjustment ?? 0);
        $total = max(0, (int) round($pricing['total'] + $courtAdjustment));
        $isCashier = ($data['source'] ?? null) === 'cashier' && $user?->role?->name === 'Superadmin';
        $session = DB::transaction(function () use ($request, $user, $data, $facility, $court, $start, $end, $pricing, $courtAdjustment, $total, $isCashier) {
            if ($court && $this->courtHasConflict($facility, (int) $court->id, $start, $end, true)) {
                throw ValidationException::withMessages(['court_id' => 'Lapangan baru saja digunakan atau dibooking. Silakan pilih jadwal atau lapangan lain.']);
            }

            $transaction = Transaction::query()->create([
                'transactionable_type' => 'walk_in',
                'booking_source' => $isCashier ? 'cashier' : 'website',
                'input_by' => $isCashier ? $user?->id : null,
                'input_by_automatic' => ! $isCashier,
                'handled_by' => null,
                'handled_by_automatic' => true,
                'user_id' => $isCashier ? null : $user?->id,
                'guest_name' => $isCashier ? ($data['guest_name'] ?: 'Walk-in') : ($user?->name ?? ($data['guest_name'] ?: 'Walk-in')),
                'guest_email' => $isCashier ? ($data['guest_email'] ?: null) : ($user?->email ?? ($data['guest_email'] ?: null)),
                'guest_phone' => $data['guest_phone'] ?: null,
                'total_amount' => $total,
                'payment_method' => $data['payment_method'],
                'payment_status' => $isCashier && ($data['payment_status'] ?? 'paid') === 'paid' ? 'fully_paid' : 'unpaid',
                'payment_review_status' => $isCashier && ($data['payment_status'] ?? 'paid') === 'paid' ? 'accepted' : ($isCashier ? 'pending' : null),
                'paid_amount' => $isCashier && ($data['payment_status'] ?? 'paid') === 'paid' ? $total : 0,
            ]);

            $breakdown = $pricing['breakdown'];
            if ($courtAdjustment != 0.0) {
                $breakdown[] = ['label' => 'Penyesuaian lapangan', 'amount' => $courtAdjustment];
            }

            return FacilityUsageSession::query()->create([
                'transaction_id' => $transaction->id,
                'facility_id' => $facility->id,
                'court_id' => $court?->id,
                'device_id' => $court ? Device::forCourt($court->id)?->id : null,
                'start_time' => null,
                'end_time' => null,
                'duration_minutes' => (int) $data['duration_minutes'],
                'subtotal' => $total,
                'pricing_breakdown' => $breakdown,
                'status' => 'pending',
            ]);
        });

        if ($isCashier) {
            return redirect()->route('transactions.index')->with('success', 'Transaksi Walk-in berhasil disimpan.');
        }

        if ($data['payment_method'] === 'qris') {
            $transaction = Transaction::query()->findOrFail($session->transaction_id);
            $production = (bool) config('services.midtrans.is_production');
            $serverKey = config('services.midtrans.server_keys.'.($production ? '1' : '2'));

            if (! is_string($serverKey) || trim($serverKey) === '') {
                return redirect()->route('walk-in.receipt', ['transaction' => $transaction->id])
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

                    return redirect()->route('walk-in.receipt', ['transaction' => $transaction->id])
                        ->with('payment_error', 'Midtrans gagal membuat QRIS. Periksa konfigurasi dan log server, lalu hubungi pengelola.');
                }

                $midtrans = $response->json();
                $qrUrl = collect($midtrans['actions'] ?? [])
                    ->firstWhere('name', 'generate-qr-code')['url'] ?? null;

                if (! $qrUrl) {
                    report(new \RuntimeException('Midtrans QRIS response does not contain generate-qr-code action.'));

                    return redirect()->route('walk-in.receipt', ['transaction' => $transaction->id])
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

                return redirect()->route('walk-in.receipt', ['transaction' => $transaction->id])
                    ->with('payment_error', 'Tidak dapat terhubung ke Midtrans untuk membuat QRIS. Silakan coba lagi melalui pengelola.');
            }
        }

        return redirect()->route('walk-in.receipt', ['transaction' => $session->transaction_id]);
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
        if (! $transaction || ! in_array($transaction->transactionable_type, ['walk_in', 'membership', 'trainer_package'], true)) {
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

        DB::transaction(function () use ($transaction, $data) {
            $locked = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $locked->forceFill([
                'midtrans_transaction_id' => $data['transaction_id'] ?? $locked->midtrans_transaction_id,
                'midtrans_transaction_status' => $data['transaction_status'],
            ])->save();

            if (! in_array($data['transaction_status'], ['settlement', 'capture'], true)
                || $locked->payment_review_status === 'accepted') {
                return;
            }

            $locked->forceFill([
                'payment_status' => 'fully_paid',
                'payment_review_status' => 'accepted',
                'paid_amount' => $locked->total_amount,
            ])->save();

            if ($locked->transactionable_type === 'walk_in') {
                $session = FacilityUsageSession::query()
                    ->where('transaction_id', $locked->id)
                    ->lockForUpdate()
                    ->first();

                if ($session && $session->status === 'pending') {
                    $startedAt = now();
                    $session->forceFill([
                        'start_time' => $startedAt,
                        'end_time' => $startedAt->copy()->addMinutes((int) $session->duration_minutes),
                        'started_at' => $startedAt,
                        'status' => 'active',
                    ])->save();
                }

                return;
            }

            \App\Models\UserMembership::query()
                ->where('transaction_id', $locked->id)
                ->where('status', 'pending')
                ->update(['status' => 'active']);

            \App\Models\MemberTrainerPackage::query()
                ->where('transaction_id', $locked->id)
                ->where('status', 'pending')
                ->update(['status' => 'active']);
        });

        return response()->json(['message' => 'Notification processed.']);
    }

    public function receipt(Transaction $transaction): Response
    {
        abort_unless($transaction->transactionable_type === 'walk_in', 404);
        $session = FacilityUsageSession::query()->with(['facility:id,name', 'court:id,name'])->where('transaction_id', $transaction->id)->firstOrFail();
        $transaction->load('user:id,name,email');

        return Inertia::render('walk-in/Receipt', [
            'receiptUrl' => route('walk-in.receipt', ['transaction' => $transaction->id]),
            'receipt' => [
                'invoice' => $transaction->invoice_number,
                'customer_name' => $transaction->user?->name ?? $transaction->guest_name,
                'customer_email' => $transaction->user?->email ?? $transaction->guest_email,
                'customer_phone' => $transaction->guest_phone,
                'facility' => $session->facility?->name ?? 'Olahraga',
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

    private function calculatePrice(Facility $facility, CarbonInterface $start, int $durationMinutes): array
    {
        $days = collect([0, 1])
            ->map(fn (int $offset) => strtolower($start->copy()->addDays($offset)->englishDayOfWeek))
            ->unique()
            ->values();

        $rules = $facility->walkInPricingRules()
            ->whereIn('day_of_week', $days)
            ->where('is_active', true)
            ->get();

        $regularAndPromo = $rules->whereIn('pricing_type', ['regular', 'promo']);
        if ($regularAndPromo->isEmpty()) {
            throw ValidationException::withMessages(['start_time' => 'Tarif Walk-in belum tersedia untuk hari tersebut.']);
        }

        // Harga dikunci memakai tarif yang aktif saat pembelian dibuat.
        // Tarif ini berlaku untuk seluruh durasi yang dibeli.
        $startRule = $this->ruleForMinute($regularAndPromo, $start);
        if (! $startRule) {
            throw ValidationException::withMessages(['start_time' => 'Jam transaksi berada di luar jam tarif Walk-in.']);
        }

        $minimum = (int) ($startRule->min_duration_minutes ?? 60);
        if ($durationMinutes < $minimum) {
            throw ValidationException::withMessages(['duration_minutes' => 'Durasi minimum untuk tarif ini adalah '.$minimum.' menit.']);
        }

        $subtotal = ((float) $startRule->price / 60) * $durationMinutes;
        $label = ucfirst($startRule->pricing_type === 'promo' ? 'Promo' : 'Regular')
            .' · '.substr((string) $startRule->start_time, 0, 5)
            .'-'.substr((string) $startRule->end_time, 0, 5);
        $breakdown = [[
            'label' => $label,
            'minutes' => $durationMinutes,
            'amount' => $subtotal,
        ]];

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
                'amount' => -$discount,
            ];
        }

        return [
            'subtotal' => round($subtotal, 2),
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

    private function courtHasConflict(Facility $facility, int $courtId, CarbonInterface $start, CarbonInterface $end, bool $lock = false): bool
    {
        $bookings = Booking::query()
            ->where('court_id', $courtId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereNotIn('status', ['cancelled'])
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['date', 'start_time', 'end_time'])
            ->contains(function (Booking $booking) use ($start, $end, $facility) {
                $bookingDate = Carbon::parse($booking->date)->toDateString();
                $bookingStart = Carbon::parse($bookingDate.' '.(string) $booking->start_time);
                $bookingEnd = Carbon::parse($bookingDate.' '.(string) $booking->end_time);
                if ($bookingEnd->lessThanOrEqualTo($bookingStart)) {
                    $bookingEnd->addDay();
                }
                $turnaround = max(0, (int) $facility->turnaround_minutes);

                return $start->lt($bookingEnd->copy()->addMinutes($turnaround))
                    && $end->copy()->addMinutes($turnaround)->gt($bookingStart);
            });

        if ($bookings) {
            return true;
        }

        $turnaround = max(0, (int) $facility->turnaround_minutes);

        return FacilityUsageSession::query()
            ->where('court_id', $courtId)
            ->whereIn('status', ['pending', 'active'])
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