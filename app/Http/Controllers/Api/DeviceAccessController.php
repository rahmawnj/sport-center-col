<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Device;
use App\Models\FacilityUsageSession;
use App\Models\MemberProfile;
use App\Models\SessionParticipant;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class DeviceAccessController extends Controller
{
    /** Unified endpoint for gym member Face ID access and QR ticket access. */
    public function __invoke(Request $request): JsonResponse
    {
        return $this->handle($request, false);
    }

    /**
     * Run the exact access rules for the admin QR checker without granting
     * access or changing scan/session counters.
     */
    public function preview(Request $request): JsonResponse
    {
        return $this->handle($request, true);
    }

    private function handle(Request $request, bool $preview): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'device_code' => ['required', 'string', 'max:100'],
            'device_id' => ['prohibited'],
            'device_type' => ['required', 'in:member,qrcode'],
            'member_code' => ['required_if:device_type,member', 'nullable', 'string', 'max:100'],
            'scan_code' => ['required_if:device_type,qrcode', 'nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Payload tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();
        $device = $this->findDevice($validated['device_code']);

        // Record every real API request received from a known device, even when
        // its access payload is later rejected. Admin preview calls are excluded.
        if ($device && ! $preview) {
            $device->forceFill(['last_seen_at' => now()])->save();
        }

        $type = $validated['device_type'];
        $identifier = trim((string) ($type === 'member'
            ? $validated['member_code']
            : $validated['scan_code']));
        $source = 'api';
        $similarity = null;

        if (! $device || $device->status !== 'active') {
            return $this->deny(
                $device,
                $type,
                $identifier,
                $source,
                'Perangkat tidak ditemukan atau tidak aktif.',
                $similarity
            );
        }

        $expectedDeviceType = $type === 'member' ? 'faceid' : 'qrcode';

        if ((! $preview && $device->connection_type !== 'api') || $device->type !== $expectedDeviceType) {
            return $this->deny(
                $device,
                $type,
                $identifier,
                $source,
                $device->connection_type !== 'api'
                    ? 'Perangkat tidak dikonfigurasi menggunakan koneksi API.'
                    : 'Jenis perangkat tidak sesuai dengan jenis payload.'
            );
        }

        if ($type === 'qrcode') {
            // Member QR contains the canonical member_code used by Face ID/RFID.
            $memberProfile = MemberProfile::query()->where('member_code', $identifier)->first();
            if ($memberProfile) {
                $type = 'member';
            }
        }

        if ($type === 'qrcode' && ! isset($memberProfile)) {
            $ticketTransaction = Transaction::query()
                ->where('invoice_number', $identifier)
                ->first();

            $type = match ($ticketTransaction?->transactionable_type) {
                'walk_in' => 'walkin',
                'class' => 'class',
                default => 'qrcode',
            };
        }

        if ($type === 'member') {
            $profile = MemberProfile::query()
                ->with('user')
                ->where('member_code', $identifier)
                ->first();

            $membership = $profile?->user
                ? $this->activeMembership($profile->user, $device)
                : null;

            if (! $profile || ! $profile->user || ! $membership) {
                return $this->deny(
                    $device,
                    $type,
                    $identifier,
                    $source,
                    ! $profile ? 'Kode member tidak ditemukan.' : 'Membership tidak aktif atau bukan untuk fasilitas perangkat ini.',
                    $similarity,
                    $profile?->user
                );
            }

            if (! $preview) {
                $membership->increment('access_count');
                $membership->forceFill([
                    'last_accessed_at' => now(),
                    'last_access_device_id' => $device->id,
                ])->save();
            }

            return response()->json([
                'status' => true,
                'message' => 'Akses diberikan.',
                'data' => [
                    'type' => 'member',
                    'device_code' => $device->device_code,
                    'member' => [
                        'id' => $profile->user->id,
                        'name' => $profile->user->name,
                        'member_code' => $profile->member_code,
                    ],
                    'similarity' => $similarity,
                ],
            ]);
        }

        if ($type === 'walkin') {
            $transaction = Transaction::query()
                ->with('user')
                ->where('invoice_number', $identifier)
                ->where('transactionable_type', 'walk_in')
                ->first();
            $session = $transaction
                ? FacilityUsageSession::query()->with(['sport:id,name', 'unit:id,name'])
                    ->where('transaction_id', $transaction->id)->first()
                : null;

            $deviceMatches = $session && ($session->device_id
                ? (int) $session->device_id === (int) $device->id
                : (int) $session->sport_id === (int) $device->sport_id);
            $paymentIsPaid = $transaction?->payment_status === 'fully_paid';
            // QR Walk-in dapat dipindai berulang selama sesi masih aktif.
            // Setiap scan valid memperbarui last_accessed_at.
            $accessNow = now();
            $sessionCanAccess = $session && in_array($session->status, ['pending', 'active'], true);
            $scheduledStartReached = ! $session?->start_time || $session->start_time->lte($accessNow);
            $sessionNotExpired = ! $session?->end_time || $session->end_time->gte($accessNow);

            if (! $transaction || ! $session || ! $paymentIsPaid || ! $sessionCanAccess || ! $scheduledStartReached || ! $sessionNotExpired || ! $deviceMatches) {
                return $this->deny(
                    $device, 'walkin', $identifier, $source,
                    ! $sessionCanAccess && $session
                        ? 'Sesi Walk-in sudah berakhir atau tidak aktif.'
                        : 'QR Walk-in tidak valid, pembayaran belum lunas, di luar jam aktif, atau bukan untuk perangkat ini.'
                );
            }

            $sessionUpdates = [
                'last_accessed_at' => $accessNow,
                'last_access_device_id' => $device->id,
            ];

            if ($session->status === 'pending') {
                $sessionUpdates['started_at'] = $accessNow;
                $sessionUpdates['start_time'] = $session->start_time ?? $accessNow;
                $sessionUpdates['end_time'] = $session->end_time ?? $accessNow->copy()->addMinutes((int) $session->duration_minutes);
                $sessionUpdates['status'] = 'active';
            }

            if (! $preview) {
                $session->increment('access_count');
                $session->forceFill($sessionUpdates)->save();
                $session->refresh();
            }

            return response()->json([
                'status' => true,
                'allowed' => true,
                'message' => 'Akses Walk-in diberikan.',
                'data' => [
                    'type' => 'walkin',
                    'device_code' => $device->device_code,
                    'invoice_number' => $transaction->invoice_number,
                    'customer_name' => $transaction->user?->name ?? $transaction->guest_name,
                    'transaction_id' => $transaction->id,
                    'session_id' => $session->id,
                    'sport' => $session->sport?->name,
                    'unit' => $session->unit?->name,
                    // Keep ISO timestamps for integrations that need machine-readable values.
                    'start_time' => $session->start_time?->toISOString(),
                    'end_time' => $session->end_time?->toISOString(),
                    // Provide local, human-readable values for dashboards and device logs.
                    'start_time_display' => $session->start_time?->format('d-m-Y H:i').' WIB',
                    'end_time_display' => $session->end_time?->format('d-m-Y H:i').' WIB',
                    'session_status' => $session->status,
                    'access_count' => (int) $session->access_count,
                    'last_accessed_at' => $session->last_accessed_at?->toISOString(),
                    'last_accessed_at_display' => $session->last_accessed_at?->format('d-m-Y H:i:s').' WIB',
                    'last_access_device_id' => $session->last_access_device_id,
                ],
            ]);
        }

        if ($type === 'class') {
            $transaction = Transaction::query()
                ->with('user')
                ->where('invoice_number', $identifier)
                ->where('transactionable_type', 'class')
                ->first();
            $participant = $transaction
                ? SessionParticipant::query()
                    ->with(['user', 'schedule.sportClass.sport', 'schedule.trainer'])
                    ->where('transaction_id', $transaction->id)->first()
                : null;
            $schedule = $participant?->schedule;
            $classSportId = $schedule?->sportClass?->sport_id;
            $sessionDate = $participant?->session_date?->toDateString();
            $startAt = $schedule && $sessionDate ? Carbon::parse($sessionDate.' '.$schedule->start_time) : null;
            $endAt = $schedule && $sessionDate ? Carbon::parse($sessionDate.' '.$schedule->end_time) : null;
            $paymentIsPaid = $transaction?->payment_status === 'fully_paid';
            // Sama dengan tampilan dashboard kelas: peserta berstatus pending
            // dianggap terkonfirmasi setelah transaksi benar-benar lunas.
            $participantConfirmed = in_array($participant?->status, ['confirmed', 'attended'], true)
                || ($paymentIsPaid && $participant?->status === 'pending');
            // Device dapat terhubung langsung ke sport atau melalui unit.
            $deviceSportId = $device->sport_id ?: $device->unit?->sport_id;
            $scheduleMatchesDevice = $classSportId && (int) $deviceSportId === (int) $classSportId;
            $accessNow = now();
            $insideSchedule = $startAt && $endAt && $accessNow->gte($startAt) && $accessNow->lte($endAt);

            if (! $transaction || ! $participant || ! $paymentIsPaid || ! $participantConfirmed || ! $scheduleMatchesDevice || ! $insideSchedule) {
                $reasons = [];
                if (! $transaction) {
                    $reasons[] = 'Transaksi kelas tidak ditemukan.';
                } elseif (! $paymentIsPaid) {
                    $reasons[] = 'Pembayaran kelas belum lunas.';
                }
                if (! $participant) {
                    $reasons[] = 'Data peserta kelas tidak ditemukan.';
                } elseif (! $participantConfirmed) {
                    $reasons[] = 'Status peserta belum dikonfirmasi.';
                }
                if (! $scheduleMatchesDevice) {
                    $reasons[] = 'Perangkat tidak terhubung dengan fasilitas kelas ini.';
                }
                if (! $insideSchedule) {
                    $reasons[] = 'Akses hanya berlaku pada jam kelas: '.($startAt?->format('d-m-Y H:i') ?? '—').' sampai '.($endAt?->format('H:i') ?? '—').'.';
                }

                return $this->deny(
                    $device, 'class', $identifier, $source,
                    implode(' ', $reasons) ?: 'QR Sesi Kelas tidak valid.',
                    null,
                    $participant?->user,
                    [
                        'payment_status' => $transaction?->payment_status,
                        'participant_status' => $participant?->status,
                        'access_time' => $accessNow->toDateTimeString(),
                        'class_start' => $startAt?->toDateTimeString(),
                        'class_end' => $endAt?->toDateTimeString(),
                        'device_sport_id' => $deviceSportId,
                        'class_sport_id' => $classSportId,
                    ]
                );
            }

            if (! $preview) {
                $participant->increment('access_count');
                $participant->forceFill([
                    'last_accessed_at' => $accessNow,
                    'last_access_device_id' => $device->id,
                ])->save();
                $participant->refresh();
            }

            return response()->json([
                'status' => true,
                'allowed' => true,
                'message' => 'Akses Sesi Kelas diberikan.',
                'data' => [
                    'type' => 'class',
                    'device_code' => $device->device_code,
                    'invoice_number' => $transaction->invoice_number,
                    'customer_name' => $participant->user?->name ?? $participant->guest_name ?? $transaction->guest_name,
                    'transaction_id' => $transaction->id,
                    'participant_id' => $participant->id,
                    'class_name' => $schedule->sportClass?->name,
                    'sport' => $schedule->sportClass?->sport?->name,
                    'trainer' => $schedule->trainer?->name,
                    'session_date' => $sessionDate,
                    'start_time' => $startAt->toISOString(),
                    'end_time' => $endAt->toISOString(),
                    'participant_status' => $participant->status,
                    'access_count' => (int) $participant->access_count,
                    'last_accessed_at' => $participant->last_accessed_at?->toISOString(),
                    'last_access_device_id' => $participant->last_access_device_id,
                ],
            ]);
        }

        $transaction = Transaction::query()
            ->with('user')
            ->where('invoice_number', $identifier)
            ->where('transactionable_type', 'booking')
            ->first();

        // New and legacy booking QR tickets both resolve through the transaction relation.
        $bookingId = $transaction?->booking_id;
        if (! $booking && $bookingId) {
            $booking = Booking::query()->with(['user', 'court.sport'])->find($bookingId);
        }

        $actualServerReceivedAt = now();
        $hasDeviceTimestamp = $request->filled('test_date') || $request->filled('test_time');
        $effectiveDate = $request->filled('test_date')
            ? $request->input('test_date')
            : $actualServerReceivedAt->toDateString();
        $effectiveTime = $request->filled('test_time')
            ? $request->input('test_time')
            : $actualServerReceivedAt->format('H:i:s');
        $now = $hasDeviceTimestamp
            ? Carbon::parse($effectiveDate.' '.$effectiveTime, config('app.timezone'))
            : $actualServerReceivedAt->copy();

        $accessTiming = [
            'access_date' => null,
            'access_start_time' => null,
            'access_end_time' => null,
            'server_received_at' => $now->toDateTimeString(),
            'actual_server_received_at' => $actualServerReceivedAt->toDateTimeString(),
            'timestamp_source' => $hasDeviceTimestamp ? 'device_request' : 'server',
            'server_timezone' => config('app.timezone'),
        ];
        $denialReasons = [];

        if ($bookingId !== null) {
            $today = today();
            $currentTime = $now->format('H:i:s');
            $bookingDate = $booking?->date?->toDateString();
            $bookingStartTime = $booking?->start_time;
            $bookingEndTime = $booking?->end_time;

            $dateMatches = $bookingDate === $today->toDateString();
            $startTimeMatches = $bookingStartTime !== null
                && (string) $bookingStartTime <= $currentTime;
            $endTimeMatches = $bookingEndTime !== null
                && (string) $bookingEndTime >= $currentTime;
            // QR Booking mengikuti status operasional transaksi. Pembayaran lunas
            // tidak otomatis berarti tiket sudah disetujui untuk masuk.
            $transactionBookingApproved = $transaction?->booking_status === 'approved';
            $bookingDeviceMatches = false;
            if ($booking) {
                if ($booking->device_id) {
                    $bookingDeviceMatches = (int) $booking->device_id === (int) $device->id;
                } elseif ($booking->unit_id) {
                    $bookingDeviceMatches = (int) $booking->unit_id === (int) $device->unit_id;
                } else {
                    $bookingDeviceMatches = ! $device->unit_id
                        && (int) $booking->court?->sport_id === (int) $device->sport_id;
                }
            }
            // Device ownership is stored on the booking, not on transactions.
            $bookingIsInSchedule = $booking
                && $dateMatches
                && $startTimeMatches
                && $endTimeMatches;

            $validTicket = $transaction
                && $booking
                && $transactionBookingApproved
                && $bookingIsInSchedule
                && $bookingDeviceMatches;

            $denialReasons = [];
            if (! $transaction) {
                $denialReasons[] = 'Transaksi booking tidak ditemukan.';
            } elseif (! $transactionBookingApproved) {
                $denialReasons[] = 'Status transaksi belum disetujui.';
            }
            if (! $booking) {
                $denialReasons[] = 'Data booking tidak ditemukan.';
            } else {
                if (! $dateMatches) {
                    $denialReasons[] = 'Tanggal akses tidak sesuai dengan tanggal booking.';
                }
                if (! $startTimeMatches) {
                    $denialReasons[] = 'Waktu scan belum memasuki jam mulai booking.';
                }
                if (! $endTimeMatches) {
                    $denialReasons[] = 'Waktu scan sudah melewati jam selesai booking.';
                }
                if (! $bookingDeviceMatches) {
                    $denialReasons[] = 'Booking tidak terhubung dengan perangkat yang digunakan.';
                }
            }

            $accessTiming = [
                'access_date' => $bookingDate,
                'access_start_time' => $bookingStartTime ? (string) $bookingStartTime : null,
                'access_end_time' => $bookingEndTime ? (string) $bookingEndTime : null,
                'server_received_at' => $now->toDateTimeString(),
                'actual_server_received_at' => $actualServerReceivedAt->toDateTimeString(),
                'timestamp_source' => $hasDeviceTimestamp ? 'device_request' : 'server',
                'server_timezone' => config('app.timezone'),
            ];

            Log::info('Device QR access validation', [
                'booking_id' => $bookingId,
                'transaction_id' => $transaction?->id,
                'device_code' => $device->device_code,
                'app_timezone' => config('app.timezone'),
                'now_local' => $now->toDateTimeString(),
                'now_utc' => $now->copy()->setTimezone('UTC')->toDateTimeString(),
                'today_local' => $today->toDateString(),
                'booking_date' => $bookingDate,
                'current_time' => $currentTime,
                'booking_start_time' => $bookingStartTime,
                'booking_end_time' => $bookingEndTime,
                'transaction_found' => (bool) $transaction,
                'booking_found' => (bool) $booking,
                'payment_status' => $transaction?->payment_status,
                'transaction_booking_status' => $transaction?->booking_status,
                'transaction_booking_approved' => $transactionBookingApproved,
                'date_matches_today' => $dateMatches,
                'start_time_matches' => $startTimeMatches,
                'end_time_matches' => $endTimeMatches,
                'booking_device_id' => $booking?->device_id,
                'booking_device_matches' => $bookingDeviceMatches,
                'allowed' => (bool) $validTicket,
            ]);

            $customerName = $booking?->user?->name ?? $booking?->guest_name ?? $transaction?->guest_name;
            $customer = $booking?->user ?? $transaction?->user;
        } else {
            // Backward compatibility for legacy tickets created from transaction details.
            $validTicket = $transaction
                && $transaction->booking_status === 'approved'
                && DB::table('transaction_details')
                    ->where('transaction_id', $transaction->id)
                    ->where('start_time', '<=', $now)
                    ->where('end_time', '>=', $now)
                    ->exists()
                && (! $transaction->device_id || (int) $transaction->device_id === (int) $device->id);
            $customerName = $transaction?->user?->name ?? $transaction?->guest_name;
            $customer = $transaction?->user;
        }

        if (! $validTicket) {
            return $this->deny(
                $device,
                'qrcode',
                $identifier,
                $source,
                'Akses QR booking ditolak.',
                null,
                $customer ?? $transaction?->user,
                [
                    'reasons' => $denialReasons ?: ['Validasi QR booking gagal.'],
                    'transaction_status' => $transaction?->booking_status,
                    'payment_status' => $transaction?->payment_status,
                    ...$accessTiming,
                    'server_current_time' => $now->format('H:i:s'),
                ]
            );
        }

        if ($booking && ! $preview) {
            $booking->increment('access_count');
            $booking->forceFill([
                'last_accessed_at' => $now,
                'last_access_device_id' => $device->id,
            ])->save();
            $booking->refresh();
        }

        return response()->json([
            'status' => true,
            'allowed' => true,
            'message' => 'Akses tiket diberikan.',
            'data' => [
                'type' => 'qrcode',
                'device_code' => $device->device_code,
                'device' => [
                    'name' => $device->name,
                    'device_code' => $device->device_code,
                    'sport' => $device->sport?->name ?? $device->unit?->sport?->name,
                    'unit' => $device->unit?->name,
                ],
                'booking_code' => $transaction->invoice_number,
                'customer_name' => $customerName,
                'transaction_id' => $transaction->id,
                'booking_id' => $booking?->id,
                'access_count' => (int) ($booking?->access_count ?? 0),
                'last_accessed_at' => $booking?->last_accessed_at?->toISOString(),
                'last_access_device_id' => $booking?->last_access_device_id,
                'transaction_status' => $transaction->booking_status,
                'payment_status' => $transaction->payment_status,
                ...($bookingId !== null ? $accessTiming : [
                    'server_received_at' => $now->toDateTimeString(),
                    'actual_server_received_at' => $actualServerReceivedAt->toDateTimeString(),
                    'timestamp_source' => $hasDeviceTimestamp ? 'device_request' : 'server',
                    'server_timezone' => config('app.timezone'),
                ]),
            ],
        ]);
    }

    private function findDevice(string $identifier): ?Device
    {
        return Device::query()
            ->with(['unit:id,name,sport_id', 'sport:id,name'])
            ->where('device_code', $identifier)
            ->first();
    }

    private function activeMembership(User $user, Device $device): ?UserMembership
    {
        // Membership mengikuti sport, bukan device tertentu. Sport dapat berasal
        // langsung dari device atau dari court tempat device dipasang.
        $deviceSportId = $device->sport_id ?: $device->unit?->sport_id;

        if (! $deviceSportId) {
            return null;
        }

        return $user->userMemberships()
            ->with('package.sport:id,name')
            ->where('status', 'active')
            ->whereDate('start_date', '<=', today())
            ->whereDate('end_date', '>=', today())
            ->whereHas('package', fn ($query) => $query
                ->where('sport_id', $deviceSportId)
                ->where('type', 'membership'))
            ->latest('end_date')
            ->first();
    }

    private function deny(
        ?Device $device,
        string $type,
        string $identifier,
        string $source,
        string $reason,
        ?float $similarity = null,
        ?User $user = null,
        array $extraData = []
    ): JsonResponse {

        // Business-level denials return HTTP 200 with a boolean status=false.
        return response()->json([
            'status' => false,
            'message' => $reason,
            'data' => [
                'type' => $type,
                'device_code' => $device?->device_code,
                'device' => $device ? [
                    'name' => $device->name,
                    'device_code' => $device->device_code,
                    'sport' => $device->sport?->name ?? $device->unit?->sport?->name,
                    'unit' => $device->unit?->name,
                    'connection_type' => strtoupper((string) $device->connection_type),
                ] : null,
                ...$extraData,
            ],
        ]);
    }


}
