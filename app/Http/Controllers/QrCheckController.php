<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\DeviceAccessController;
use App\Models\Device;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QrCheckController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/operations/QrCheck', [
            'devices' => $this->availableDevices(),
        ]);
    }

    public function check(Request $request, DeviceAccessController $deviceAccess): Response|RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:255'],
        ]);

        $code = trim($validated['code']);
        $devices = Device::query()
            ->with(['sport:id,name', 'unit:id,name'])
            ->where('type', 'qrcode')
            ->where('connection_type', 'api')
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        if ($devices->isEmpty()) {
            return back()->withErrors([
                'code' => 'Belum ada perangkat QR Code dengan koneksi API yang aktif.',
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
            if ($payload === null || ($candidate['status'] ?? false)) {
                $payload = $candidate;
            }

            if ($candidate['status'] ?? false) {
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
            'devices' => $this->availableDevices(),
            'searchedCode' => $code,
            'result' => [
                'device' => $matchedDevice ? [
                    'name' => $matchedDevice->name,
                    'device_code' => $matchedDevice->device_code,
                    'sport' => $matchedDevice->sport?->name,
                    'unit' => $matchedDevice->unit?->name,
                ] : null,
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

    private function availableDevices()
    {
        return Device::query()
            ->with(['sport:id,name', 'unit:id,name'])
            ->where('type', 'qrcode')
            ->where('connection_type', 'api')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'sport_id', 'unit_id', 'name', 'device_code'])
            ->map(fn (Device $device) => [
                'id' => $device->id,
                'name' => $device->name,
                'device_code' => $device->device_code,
                'sport' => $device->sport?->name,
                'unit' => $device->unit?->name,
            ])
            ->values();
    }
}
