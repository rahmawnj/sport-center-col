<?php

namespace App\Http\Controllers;

use App\Models\ClassSchedule;
use App\Models\Sport;
use App\Models\SessionParticipant;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MemberClassController extends Controller
{
    public function index(): Response
    {
        $participants = SessionParticipant::query()
            ->with([
                'schedule.sportClass.sport:id,name',
                'schedule.trainer:id,name,specialty',
                'transaction:id,payment_status,payment_method,invoice_number',
            ])
            ->where('user_id', auth()->id())
            ->where('status', '!=', 'cancelled')
            ->whereHas('transaction', fn ($query) => $query
                ->where('transactionable_type', 'class')
                ->where('payment_status', 'fully_paid'))
            ->orderByDesc('session_date')
            ->get()
            ->map(function (SessionParticipant $participant) {
                $schedule = $participant->schedule;
                $sportClass = $schedule?->sportClass;

                return [
                    'id' => $participant->id,
                    'transaction_id' => $participant->transaction_id,
                    'session_date' => $participant->session_date?->toDateString(),
                    'class_name' => $sportClass?->name ?? 'Kelas',
                    'description' => $sportClass?->description,
                    'sport' => $sportClass?->sport?->name,
                    'trainer' => $schedule?->trainer?->name,
                    'start_time' => substr((string) $schedule?->start_time, 0, 5),
                    'end_time' => substr((string) $schedule?->end_time, 0, 5),
                    'price' => (float) ($participant->price ?? 0),
                    'status' => $participant->status,
                    'payment_method' => $participant->transaction?->payment_method,
                    'invoice_number' => $participant->transaction?->invoice_number,
                ];
            })
            ->values();

        return Inertia::render('landing-page/dashboard-member/Classes', ['schedules' => $participants]);
    }

    public function publicIndex(Request $request): Response
    {
        $sports = Sport::query()
            ->where('status', 'active')
            ->where('has_session', true)
            ->where('is_bookable_online', true)
            ->with(['classes' => fn ($query) => $query
                ->where('is_active', true)
                ->with(['schedules' => fn ($schedules) => $schedules
                    ->where('is_active', true)
                    ->with('trainer:id,name,specialty')
                    ->orderBy('day')
                    ->orderBy('start_time')])])
            ->orderBy('name')
            ->get()
            ->map(function ($sport) {
                $classes = $sport->classes->map(function ($sportClass) {
                    $sessions = $sportClass->schedules->flatMap(function (ClassSchedule $schedule) use ($sportClass) {
                        return collect(range(0, 6))
                            ->map(fn (int $offset) => today()->copy()->addDays($offset))
                            ->filter(function ($date) use ($schedule) {
                                return strtolower($date->englishDayOfWeek) === strtolower($schedule->day);
                            })
                            ->map(function ($date) use ($schedule, $sportClass) {
                                $registered = SessionParticipant::query()
                                    ->where('class_schedule_id', $schedule->id)
                                    ->whereDate('session_date', $date->toDateString())
                                    ->whereIn('status', ['pending', 'confirmed'])
                                    ->count();
                                $capacity = (int) ($schedule->capacity ?? $sportClass->default_capacity ?? 1);

                                return [
                                    'id' => $schedule->id,
                                    'session_date' => $date->toDateString(),
                                    'day' => strtolower($date->englishDayOfWeek),
                                    'start_time' => substr((string) $schedule->start_time, 0, 5),
                                    'end_time' => substr((string) $schedule->end_time, 0, 5),
                                    'trainer' => $schedule->trainer?->name,
                                    'trainer_specialty' => $schedule->trainer?->specialty,
                                    'capacity' => $capacity,
                                    'registered_count' => $registered,
                                    'available_count' => max(0, $capacity - $registered),
                                    'is_past' => $date->isSameDay(today()) && substr((string) $schedule->end_time, 0, 8) <= now()->format('H:i:s'),
                                    'price' => (float) $schedule->price,
                                ];
                            });
                    })->sortBy(fn ($session) => $session['session_date'].' '.$session['start_time'])->values();

                    return [
                        'id' => $sportClass->id,
                        'name' => $sportClass->name,
                        'description' => $sportClass->description,
                        'duration_minutes' => (int) $sportClass->duration_minutes,
                        'schedules' => $sessions,
                    ];
                })->filter(fn ($sportClass) => $sportClass['schedules']->isNotEmpty())->values();

                return [
                    'id' => $sport->id,
                    'name' => $sport->name,
                    'slug' => $sport->slug,
                    'image' => $sport->image,
                    'classes' => $classes,
                ];
            })
            ->filter(fn ($sport) => $sport['classes']->isNotEmpty())
            ->values();

        return Inertia::render('landing-page/classes/PublicIndex', [
            'sports' => $sports,
            'currentUser' => $request->user() ? [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ] : null,
            'canPurchase' => ! in_array($request->user()?->role?->name, ['Admin', 'Superadmin', 'Trainer'], true),
            'success' => $request->session()->get('success'),
            'selectedScheduleId' => $request->integer('schedule') ?: null,
        ]);
    }

    public function storePublic(Request $request, ClassSchedule $schedule): RedirectResponse
    {
        $contactRules = $request->user()
            ? [
                'guest_name' => ['nullable', 'string', 'max:255'],
                'guest_email' => ['nullable', 'email', 'max:255'],
                'guest_phone' => ['nullable', 'string', 'max:50'],
            ]
            : [
                'guest_name' => ['required', 'string', 'max:255'],
                'guest_email' => ['required', 'email', 'max:255'],
                'guest_phone' => ['required', 'string', 'max:50'],
            ];

        $data = $request->validate(array_merge([
            'session_date' => ['required', 'date', 'after_or_equal:today'],
            'payment_method' => ['nullable', 'in:qris'],
        ], $contactRules));

        $transaction = DB::transaction(function () use ($request, $schedule, $data) {
            $lockedSchedule = ClassSchedule::query()
                ->with('sportClass.sport')
                ->lockForUpdate()
                ->findOrFail($schedule->id);

            abort_unless($lockedSchedule->is_active, 422, 'Jadwal kelas sedang tidak aktif.');
            abort_unless(
                $lockedSchedule->sportClass?->is_active
                    && $lockedSchedule->sportClass?->sport?->status === 'active'
                    && $lockedSchedule->sportClass?->sport?->has_session
                    && $lockedSchedule->sportClass?->sport?->is_bookable_online,
                422,
                'Kelas atau fasilitas sedang tidak tersedia untuk pendaftaran online.'
            );

            $sessionDate = Carbon::parse($data['session_date'])->startOfDay();
            abort_unless(strtolower($sessionDate->englishDayOfWeek) === $lockedSchedule->day, 422, 'Tanggal tidak sesuai dengan hari jadwal kelas.');
            abort_if($sessionDate->isToday() && $lockedSchedule->start_time <= now()->format('H:i:s'), 422, 'Pendaftaran untuk sesi yang sudah lewat tidak tersedia.');

            $user = $request->user();
            $guestPhone = $user ? ($data['guest_phone'] ?? null) : $data['guest_phone'];
            $duplicate = SessionParticipant::query()
                ->where('class_schedule_id', $lockedSchedule->id)
                ->whereDate('session_date', $sessionDate->toDateString())
                ->where('status', '!=', 'cancelled')
                ->where(function ($query) use ($user, $guestPhone) {
                    if ($user) {
                        $query->where('user_id', $user->id);
                    } else {
                        $query->whereNull('user_id')->where('guest_phone', $guestPhone);
                    }
                })
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'guest_phone' => 'Peserta ini sudah terdaftar untuk sesi kelas pada tanggal tersebut.',
                ]);
            }

            $capacity = (int) ($lockedSchedule->capacity ?? $lockedSchedule->sportClass->default_capacity ?? 1);
            $registered = SessionParticipant::query()
                ->where('class_schedule_id', $lockedSchedule->id)
                ->whereDate('session_date', $sessionDate->toDateString())
                ->whereIn('status', ['pending', 'confirmed'])
                ->count();

            if ($registered >= $capacity) {
                throw ValidationException::withMessages([
                    'schedule' => 'Kuota sesi kelas sudah penuh. Silakan pilih tanggal lain.',
                ]);
            }

            $price = (float) $lockedSchedule->price;
            $participantName = $user?->name ?? $data['guest_name'];
            $transaction = Transaction::query()->create([
                'user_id' => $user?->id,
                'guest_name' => $participantName,
                'transactionable_type' => 'class',
                'booking_source' => 'website',
                'input_by' => null,
                'input_by_automatic' => true,
                'handled_by' => null,
                'handled_by_automatic' => true,
                'total_amount' => $price,
                'payment_method' => 'qris',
                'payment_status' => 'unpaid',
            ]);

            SessionParticipant::query()->create([
                'class_schedule_id' => $lockedSchedule->id,
                'session_date' => $sessionDate->toDateString(),
                'user_id' => $user?->id,
                'guest_name' => $participantName,
                'guest_email' => $user?->email ?? ($data['guest_email'] ?? null),
                'guest_phone' => $guestPhone,
                'transaction_id' => $transaction->id,
                'price' => $price,
                'status' => 'pending',
            ]);

            return $transaction;
        });

        $production = (bool) config('services.midtrans.is_production');
        $serverKey = config('services.midtrans.server_keys.'.($production ? '1' : '2'));
        if (! is_string($serverKey) || trim($serverKey) === '') {
            return redirect()->route('receipt', ['invoice' => $transaction->invoice_number])->with('payment_error', 'QRIS belum dapat dibuat karena Server Key Midtrans belum dikonfigurasi.');
        }
        $baseUrl = $production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $payload = [
            'payment_type' => 'qris',
            'transaction_details' => ['order_id' => $transaction->invoice_number, 'gross_amount' => (int) round((float) $transaction->total_amount)],
            'qris' => ['acquirer' => 'gopay'],
            'customer_details' => array_filter([
                'first_name' => $transaction->guest_name,
                'email' => $request->user()?->email ?? $data['guest_email'] ?? null,
                'phone' => $data['guest_phone'] ?? null,
            ]),
        ];
        try {
            $response = Http::acceptJson()->withBasicAuth($serverKey, '')->timeout(25)->post($baseUrl.'/v2/charge', $payload);
            if (! $response->successful()) {
                report(new \RuntimeException('Midtrans class QRIS charge failed: '.$response->body()));
                return redirect()->route('receipt', ['invoice' => $transaction->invoice_number])->with('payment_error', 'Midtrans gagal membuat QRIS. Periksa konfigurasi dan log server.');
            }
            $midtrans = $response->json();
            $qrUrl = collect($midtrans['actions'] ?? [])->firstWhere('name', 'generate-qr-code')['url'] ?? null;
            if (! $qrUrl) {
                report(new \RuntimeException('Midtrans class response does not contain generate-qr-code action.'));
                return redirect()->route('receipt', ['invoice' => $transaction->invoice_number])->with('payment_error', 'Midtrans tidak mengembalikan tautan gambar QRIS.');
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
            return redirect()->route('receipt', ['invoice' => $transaction->invoice_number])->with('payment_error', 'Tidak dapat terhubung ke Midtrans untuk membuat QRIS. Silakan coba lagi.');
        }
        return redirect()->route('receipt', ['invoice' => $transaction->invoice_number]);
    }


    public function receipt(string $invoice): Response
    {
        $transaction = Transaction::query()
            ->where('invoice_number', $invoice)
            ->where('transactionable_type', 'class')
            ->firstOrFail();

        $transaction->load([
            'user:id,name,email',
            'sessionParticipants.schedule.sportClass.sport',
            'sessionParticipants.schedule.trainer',
        ]);

        $participant = $transaction->sessionParticipants->first();
        abort_unless($participant, 404);

        $schedule = $participant->schedule;
        $sportClass = $schedule?->sportClass;

        return Inertia::render('landing-page/classes/Receipt', [
            'receiptUrl' => route('receipt', ['invoice' => $transaction->invoice_number]),
            'receipt' => [
                'code' => $transaction->invoice_number,
                'customerName' => $participant->user?->name ?? $participant->guest_name ?? $transaction->user?->name ?? $transaction->guest_name,
                'customerEmail' => $participant->user?->email ?? $participant->guest_email ?? $transaction->user?->email,
                'customerPhone' => $participant->guest_phone,
                'sport' => $sportClass?->sport?->name ?? 'Sport Center',
                'className' => $sportClass?->name ?? 'Kelas',
                'description' => $sportClass?->description,
                'trainer' => $schedule?->trainer?->name,
                'date' => $participant->session_date?->translatedFormat('l, d F Y'),
                'day' => ucfirst((string) $schedule?->day),
                'startTime' => substr((string) $schedule?->start_time, 0, 5),
                'endTime' => substr((string) $schedule?->end_time, 0, 5),
                'duration' => (int) ($sportClass?->duration_minutes ?? 0),
                'participantStatus' => $transaction->payment_status === 'fully_paid' && $participant->status === 'pending' ? 'confirmed' : (string) $participant->status,
                'paymentMethod' => (string) $transaction->payment_method,
                'paymentStatus' => (string) $transaction->payment_status,
                'qrisUrl' => $transaction->qris_url,
                'qrisExpiryAt' => $transaction->qris_expiry_at?->toIso8601String(),
                'paymentError' => session('payment_error'),
                'total' => (int) ($transaction->total_amount ?? $participant->price ?? 0),
            ],
        ]);
    }

    public function store(Request $request, ClassSchedule $schedule): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', 'in:cash,bank_transfer'],
            'session_date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $transaction = DB::transaction(function () use ($request, $schedule, $data) {
            $lockedSchedule = ClassSchedule::query()
                ->with('sportClass.sport')
                ->lockForUpdate()
                ->findOrFail($schedule->id);

            abort_unless($lockedSchedule->is_active, 422, 'Jadwal kelas sedang tidak aktif.');
            abort_unless($lockedSchedule->sportClass?->is_active && $lockedSchedule->sportClass?->sport?->status === 'active' && $lockedSchedule->sportClass?->sport?->has_session, 422, 'Sesi pada olahraga ini sedang dinonaktifkan.');

            $sessionDate = Carbon::parse($data['session_date'])->startOfDay();
            abort_unless(strtolower($sessionDate->englishDayOfWeek) === $lockedSchedule->day, 422, 'Tanggal tidak sesuai dengan hari jadwal kelas.');
            abort_if($sessionDate->isToday() && $lockedSchedule->start_time <= now()->format('H:i:s'), 422, 'Pendaftaran untuk sesi yang sudah lewat tidak tersedia.');

            $participant = SessionParticipant::query()
                ->where('class_schedule_id', $lockedSchedule->id)
                ->where('session_date', $sessionDate->toDateString())
                ->where('user_id', $request->user()->id)
                ->whereIn('status', ['pending', 'confirmed', 'attended', 'no_show'])
                ->lockForUpdate()
                ->first();

            if ($participant && $participant->status !== 'cancelled') {
                throw ValidationException::withMessages([
                    'schedule' => 'Kamu sudah terdaftar atau memiliki pendaftaran yang menunggu pembayaran untuk sesi ini.',
                ]);
            }

            $capacity = (int) ($lockedSchedule->capacity ?? $lockedSchedule->sportClass->default_capacity ?? 1);
            $registered = SessionParticipant::query()
                ->where('class_schedule_id', $lockedSchedule->id)
                ->where('session_date', $sessionDate->toDateString())
                ->whereIn('status', ['pending', 'confirmed'])
                ->count();

            if ($registered >= $capacity) {
                throw ValidationException::withMessages([
                    'schedule' => 'Kuota sesi kelas sudah penuh. Silakan pilih tanggal lain.',
                ]);
            }

            $user = $request->user();
            $price = (float) $lockedSchedule->price;
            $transaction = Transaction::query()->create([
                'user_id' => $user->id,
                'guest_name' => $user->name,
                'transactionable_type' => 'class',
                'booking_source' => 'website',
                'input_by' => null,
                'input_by_automatic' => true,
                'handled_by' => null,
                'handled_by_automatic' => true,
                'total_amount' => $price,
                'payment_method' => $data['payment_method'],
                'payment_status' => 'unpaid',
            ]);

            SessionParticipant::query()->create([
                'class_schedule_id' => $lockedSchedule->id,
                'session_date' => $sessionDate->toDateString(),
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'price' => $price,
                'status' => 'pending',
            ]);

            return $transaction;
        });

        return redirect()->route('member.payments.show', $transaction->id)
            ->with('success', 'Pendaftaran kelas berhasil dibuat. Selesaikan pembayaran untuk mengonfirmasi tempatmu.');
    }
}
