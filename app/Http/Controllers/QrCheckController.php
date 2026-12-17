<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\DeviceAccessController;
use App\Models\Booking;
use App\Models\Device;
use App\Models\Transaction;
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

    public function check(Request $request, DeviceAccessController $deviceAccess): Response|RedirectResponse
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
            ],
        ]);
    }
}
