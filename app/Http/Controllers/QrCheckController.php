<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\DeviceAccessController;
use App\Models\Booking;
use App\Models\Device;
use App\Models\Transaction;
use App\Models\UserMembership;
use App\Models\MemberProfile;
use App\Models\FacilityUsageSession;
use App\Models\SessionParticipant;
use App\Services\MqttDevicePublisher;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QrCheckController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/operations/QrCheck');
    }

    public function check(Request $request, DeviceAccessController $deviceAccess, MqttDevicePublisher $mqttPublisher): Response|RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:255'],
        ]);

        $code = trim($validated['code']);
        $transaction = Transaction::query()
            ->where('invoice_number', $code)
            ->where('transactionable_type', 'booking')
            ->first();

        $bookingId = preg_match('/^BK-(\d+)$/i', $code, $matches)
            ? (int) $matches[1]
            : ($transaction?->transactionable_id ? (int) $transaction->transactionable_id : null);

        $booking = $bookingId
            ? Booking::query()->with('court:id,sport_id')->find($bookingId)
            : null;

        // Untuk booking, perangkat harus dicari dari relasi unit booking,
        // bukan dari seluruh perangkat API atau dari sport secara umum.
        $deviceQuery = Device::query()
            ->with(['sport:id,name', 'unit:id,name,sport_id'])
            ->where('type', 'qrcode')
            ->where('status', 'active');

        if ($booking?->device_id) {
            $deviceQuery->whereKey($booking->device_id);
        } elseif ($booking?->unit_id) {
            $deviceQuery->where('unit_id', $booking->unit_id);
        } elseif ($booking?->court?->sport_id) {
            $deviceQuery->where('sport_id', $booking->court->sport_id)
                ->whereNull('unit_id');
        }

        $devices = $deviceQuery->orderBy('name')->get();

        if ($devices->isEmpty()) {
            return back()->withErrors([
                'code' => $booking
                    ? 'Belum ada perangkat QR Code aktif yang terhubung dengan unit booking ini.'
                    : 'Tidak ditemukan perangkat QR Code aktif untuk memeriksa kode tersebut.',
            ])->withInput();
        }

        $payload = null;
        $matchedDevice = null;

        foreach ($devices as $device) {
            $apiResponse = $deviceAccess->preview(new Request([
                'device_code' => $device->device_code,
                'device_type' => 'qrcode',
                'scan_code' => $code,
            ]));

            $candidate = $apiResponse->getData(true);

            // Simpan hasil pertama sebagai fallback jika semua perangkat menolak.
            if ($payload === null) {
                $payload = $candidate;
                $matchedDevice = $device;
            }

            if ($candidate['status'] ?? false) {
                $payload = $candidate;
                $matchedDevice = $device;
                break;
            }
        }

        $data = $payload['data'] ?? [];
        $valid = (bool) ($payload['status'] ?? false);
        $kind = $data['type'] ?? 'unknown';

        $detail = match ($kind) {
            'member' => 'Membership',
            'walkin' => 'Walk-in',
            'class' => 'Pendaftaran kelas',
            'qrcode' => 'Booking',
            default => 'QR Code',
        };

        $name = $data['member']['name']
            ?? $data['customer_name']
            ?? null;

        $period = null;
        if ($kind === 'member') {
            $period = $data['member']['member_code'] ?? null;
        } elseif (! empty($data['start_time_display']) || ! empty($data['end_time_display'])) {
            $period = trim(($data['start_time_display'] ?? '').' - '.($data['end_time_display'] ?? ''));
        } elseif (! empty($data['start_time']) || ! empty($data['end_time'])) {
            $period = trim(($data['start_time'] ?? '').' - '.($data['end_time'] ?? ''));
        } elseif (! empty($data['class_start']) || ! empty($data['class_end'])) {
            $period = trim(($data['class_start'] ?? '').' - '.($data['class_end'] ?? ''));
        } elseif (! empty($data['access_date'])) {
            $period = trim(($data['access_date'] ?? '').' '.($data['access_start_time'] ?? '').' - '.($data['access_end_time'] ?? ''));
        }


        $orderTransaction = ! empty($data['transaction_id'])
            ? Transaction::query()->find((int) $data['transaction_id'])
            : Transaction::query()->where('invoice_number', $code)->first();

        $membership = null;
        if ($kind === 'member' && ! empty($data['member']['id'])) {
            $profile = MemberProfile::query()->where('user_id', (int) $data['member']['id'])->first();
            $sportId = $matchedDevice?->sport_id ?: $matchedDevice?->unit?->sport_id;
            $membership = $profile
                ? UserMembership::query()
                    ->with('transaction')
                    ->where('user_id', $profile->user_id)
                    ->where('status', 'active')
                    ->whereDate('start_date', '<=', today())
                    ->whereDate('end_date', '>=', today())
                    ->whereHas('package', fn ($query) => $query->where('sport_id', $sportId)->where('type', 'membership'))
                    ->latest('end_date')
                    ->first()
                : null;
            $orderTransaction ??= $membership?->transaction;
        }

        $mqttDispatch = ['attempted' => false, 'sent' => false, 'message' => null];

        if ($valid && $matchedDevice?->connection_type === 'mqtt') {
            $mqttDispatch['attempted'] = true;

            try {
                $endAt = match ($kind) {
                    'walkin', 'class' => ! empty($data['end_time']) ? Carbon::parse($data['end_time']) : null,
                    'qrcode' => ! empty($data['access_date']) && ! empty($data['access_end_time'])
                        ? Carbon::parse($data['access_date'].' '.$data['access_end_time'])
                        : null,
                    'member' => $membership?->end_date?->copy()->endOfDay(),
                    default => null,
                };

                if (! $endAt || $endAt->lessThanOrEqualTo(now())) {
                    throw new \RuntimeException('Waktu akses sudah berakhir atau tidak dapat ditentukan.');
                }

                $mqttPublisher->publish($matchedDevice, [
                    'action' => 'access',
                    'type' => match ($kind) {
                        'walkin' => 'walkin',
                        'class' => 'class',
                        'member' => 'member',
                        default => 'booking',
                    },
                    'remaining_minutes' => (int) ceil(max(0, now()->diffInSeconds($endAt, false)) / 60),
                    'end_time' => $endAt->toIso8601String(),
                    'source' => 'manual-retry',
                ]);

                if ($kind === 'walkin' && ! empty($data['session_id'])) {
                    $session = FacilityUsageSession::query()->find((int) $data['session_id']);
                    if ($session) {
                        $updates = ['last_accessed_at' => now(), 'last_access_device_id' => $matchedDevice->id];
                        if ($session->status === 'pending') {
                            $updates['started_at'] = now();
                            $updates['start_time'] = $session->start_time ?? now();
                            $updates['status'] = 'active';
                        }
                        $session->increment('access_count');
                        $session->forceFill($updates)->save();
                    }
                } elseif ($kind === 'class' && ! empty($data['participant_id'])) {
                    $participant = SessionParticipant::query()->find((int) $data['participant_id']);
                    if ($participant) {
                        $participant->increment('access_count');
                        $participant->forceFill(['last_accessed_at' => now(), 'last_access_device_id' => $matchedDevice->id])->save();
                    }
                } elseif ($kind === 'qrcode' && ! empty($data['booking_id'])) {
                    $bookingRecord = Booking::query()->find((int) $data['booking_id']);
                    if ($bookingRecord) {
                        $bookingRecord->increment('access_count');
                        $bookingRecord->forceFill(['last_accessed_at' => now(), 'last_access_device_id' => $matchedDevice->id])->save();
                    }
                } elseif ($kind === 'member' && $membership) {
                    $membership->increment('access_count');
                    $membership->forceFill(['last_accessed_at' => now(), 'last_access_device_id' => $matchedDevice->id])->save();
                }

                $mqttDispatch['sent'] = true;
                $mqttDispatch['message'] = 'Perintah akses MQTT berhasil dikirim.';
            } catch (\Throwable $exception) {
                report($exception);
                $mqttDispatch['message'] = 'QR valid, tetapi perintah MQTT gagal dikirim: '.$exception->getMessage();
            }
        } elseif ($valid && $matchedDevice?->connection_type === 'api') {
            $mqttDispatch['message'] = 'QR valid. Perangkat menggunakan API, tidak ada perintah MQTT yang dikirim.';
        }

        $reason = $payload['message'] ?? ($valid ? 'Akses diberikan.' : 'Akses ditolak.');
        $reasons = $data['reasons'] ?? [];

        return Inertia::render('admin/operations/QrCheck', [
            'searchedCode' => $code,
            'result' => [
                'device' => ($data['device'] ?? null) ?: ($matchedDevice ? [
                    'name' => $matchedDevice->name,
                    'device_code' => $matchedDevice->device_code,
                    'sport' => $matchedDevice->sport?->name ?? $matchedDevice->unit?->sport?->name,
                    'unit' => $matchedDevice->unit?->name,
                    'connection_type' => strtoupper((string) $matchedDevice->connection_type),
                ] : null),
                'kind' => $kind,
                'valid' => $valid,
                'status' => $valid ? 'BOLEH MASUK' : 'AKSES DITOLAK',
                'name' => $name,
                'identifier' => $code,
                'detail' => $valid ? $detail : (count($reasons) ? implode(' ', $reasons) : $reason),
                'period' => $period,
                'mqtt_dispatch' => $mqttDispatch,
                'order' => $orderTransaction ? [
                    'id' => (int) $orderTransaction->id,
                    'invoice_number' => $orderTransaction->invoice_number,
                    'type' => $orderTransaction->transactionable_type,
                    'type_label' => match ($orderTransaction->transactionable_type) {
                        'booking' => 'Booking',
                        'walk_in' => 'Walk-in',
                        'class' => 'Kelas',
                        'membership' => 'Membership',
                        'trainer_package' => 'Paket Trainer',
                        default => 'Transaksi',
                    },
                    'url' => route('transactions.show', $orderTransaction),
                ] : null,
            ],
        ]);
    }
}
