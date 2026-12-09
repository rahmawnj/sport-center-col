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
use Illuminate\Validation\ValidationException;

class DeviceAccessController extends Controller
{
    /**
     * Unified endpoint for member-code access, ticket QR access and face-device callbacks.
     *
     * Face device mapping:
     * - info.IdCard is the member_code.
     * - info.DeviceID is matched against devices.device_code.
     * - SanpPic is intentionally ignored (never logged or persisted here).
     */
    public function __invoke(Request $request): JsonResponse
    {
        $isFaceCallback = $request->input('operator') === 'VerifyPush';

        if ($isFaceCallback) {
            $info = $request->input('info');

            if (! is_array($info)) {
                throw ValidationException::withMessages([
                    'info' => ['Payload VerifyPush wajib memiliki object info.'],
                ]);
            }

            $deviceIdentifier = $info['DeviceID'] ?? null;
            $identifier = isset($info['IdCard']) ? trim((string) $info['IdCard']) : '';
            $similarity = is_numeric($info['Similarity1'] ?? null)
                ? (float) $info['Similarity1']
                : null;
            $verified = (string) ($info['VerifyStatus'] ?? '') === '1';

            if ($deviceIdentifier === null || $identifier === '') {
                throw ValidationException::withMessages([
                    'info.IdCard' => ['info.IdCard dan info.DeviceID wajib diisi.'],
                ]);
            }

            $device = $this->findDevice((string) $deviceIdentifier);
            $minimumSimilarity = (float) config('services.face_device.minimum_similarity', 80);
            $source = 'face';
            $type = 'member';

            if (! $verified || $similarity === null || $similarity < $minimumSimilarity) {
                return $this->deny(
                    $device,
                    $type,
                    $identifier,
                    $source,
                    ! $verified ? 'Verifikasi wajah ditolak oleh perangkat.' : 'Similarity wajah di bawah batas minimum.',
                    $similarity
                );
            }
        } else {
            $validated = $request->validate([
                'device_id' => ['required', 'string', 'max:100'],
                'device_type' => ['required', 'in:member,qrcode,walkin,class'],
                'member_code' => ['required_if:device_type,member', 'nullable', 'string', 'max:100'],
                'scan_code' => ['required_unless:device_type,member', 'nullable', 'string', 'max:255'],
                'test_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
                'test_time' => ['sometimes', 'nullable', 'date_format:H:i:s'],
            ]);

            $device = $this->findDevice($validated['device_id']);
            $type = $validated['device_type'];
            $identifier = trim((string) ($type === 'member'
                ? $validated['member_code']
                : $validated['scan_code']));
            $source = 'api';
            $similarity = null;
        }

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

            $membership->increment('scan_count');
            $this->recordScan($device, 'member', true, $profile->user);

            return response()->json([
                'status' => 'success',
                'allowed' => true,
                'message' => 'Akses diberikan.',
                'data' => [
                    'type' => 'member',
                    'device_id' => $device->id,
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
            $sessionCanStart = $session && in_array($session->status, ['pending', 'active'], true);
            $scheduledStartReached = ! $session?->start_time || $session->start_time->lte(now());
            $sessionNotExpired = ! $session?->end_time || $session->end_time->gte(now());

            if (! $transaction || ! $session || ! $paymentIsPaid || ! $sessionCanStart || ! $scheduledStartReached || ! $sessionNotExpired || ! $deviceMatches) {
                return $this->deny(
                    $device, 'walkin', $identifier, $source,
                    'QR Walk-in tidak valid, pembayaran belum lunas, sesi tidak aktif, di luar jadwal, atau bukan untuk perangkat ini.'
                );
            }

            if ($session->status === 'pending') {
                $startedAt = now();
                $session->forceFill([
                    'started_at' => $startedAt,
                    'start_time' => $session->start_time ?? $startedAt,
                    'end_time' => $session->end_time ?? $startedAt->copy()->addMinutes((int) $session->duration_minutes),
                    'status' => 'active',
                ])->save();
            }

            $session->refresh();
            $this->recordScan($device, 'walkin', true, $transaction->user, $session->unit_id, $session->sport_id, $transaction->id);

            return response()->json([
                'status' => 'success',
                'allowed' => true,
                'message' => 'Akses Walk-in diberikan.',
                'data' => [
                    'type' => 'walkin',
                    'device_id' => $device->id,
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
            $participantConfirmed = in_array($participant?->status, ['confirmed', 'attended'], true);
            $scheduleMatchesDevice = $classSportId && (int) $device->sport_id === (int) $classSportId;
            $insideSchedule = $startAt && $endAt && now()->gte($startAt) && now()->lte($endAt);

            if (! $transaction || ! $participant || ! $paymentIsPaid || ! $participantConfirmed || ! $scheduleMatchesDevice || ! $insideSchedule) {
                return $this->deny(
                    $device, 'class', $identifier, $source,
                    'QR Sesi Kelas tidak valid, pembayaran belum lunas, peserta belum dikonfirmasi, di luar jadwal, atau bukan untuk fasilitas perangkat ini.'
                );
            }

            $this->recordScan($device, 'class', true, $participant->user ?? $transaction->user, null, $classSportId, $transaction->id);

            return response()->json([
                'status' => 'success',
                'allowed' => true,
                'message' => 'Akses Sesi Kelas diberikan.',
                'data' => [
                    'type' => 'class',
                    'device_id' => $device->id,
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
                ],
            ]);
        }

        $transaction = Transaction::query()
            ->with('user')
            ->where('invoice_number', $identifier)
            ->where('transactionable_type', 'booking')
            ->first();

        // Public booking QR uses BK-{booking_id}; its matching payment row lives in transactions.
        $bookingId = preg_match('/^BK-(\\d{6,})$/i', $identifier, $matches)
            ? (int) $matches[1]
            : null;
        $booking = $bookingId ? Booking::query()->with('user')->find($bookingId) : null;

        $actualServerReceivedAt = now();
        $hasDeviceTimestamp = ! $isFaceCallback
            && ($request->filled('test_date') || $request->filled('test_time'));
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
            $bookingDeviceMatches = ! $booking?->device_id
                || (int) $booking->device_id === (int) $device->id;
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
                'device_id' => $device->id,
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

        $booking?->increment('scan_count');
        $this->recordScan($device, 'qrcode', true, $customer, $booking?->unit_id, $device->sport_id, $transaction?->id, $booking?->id);

        return response()->json([
            'status' => 'success',
            'allowed' => true,
            'message' => 'Akses tiket diberikan.',
            'data' => [
                'type' => 'qrcode',
                'device_id' => $device->id,
                'booking_code' => $transaction->invoice_number,
                'customer_name' => $customerName,
                'transaction_id' => $transaction->id,
                'booking_id' => $booking?->id,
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
            ->with('unit:id,sport_id')
            ->where('device_code', $identifier)
            ->when(ctype_digit($identifier), fn ($query) => $query->orWhere('id', (int) $identifier))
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

    private function recordScan(?Device $device, string $type, bool $allowed, ?User $user = null, ?int $unitId = null, ?int $sportId = null, ?int $transactionId = null, ?int $bookingId = null): void
    {
        if (! $device) { return; }
        DB::table('device_access_logs')->insert([
            'device_id' => $device->id,
            'unit_id' => $unitId ?? $device->unit_id,
            'sport_id' => $sportId ?? $device->sport_id,
            'user_id' => $user?->id,
            'transaction_id' => $transactionId,
            'booking_id' => $bookingId,
            'access_type' => $type,
            'allowed' => $allowed,
            'scanned_at' => now(),
        ]);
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

        $this->recordScan($device, $type, false, $user);

        // Business-level denials return HTTP 200 so simple gate controllers can read allowed=false.
        return response()->json([
            'status' => 'success',
            'allowed' => false,
            'message' => $reason,
            'data' => [
                'type' => $type,
                'device_id' => $device?->id,
                ...$extraData,
            ],
        ]);
    }


}
