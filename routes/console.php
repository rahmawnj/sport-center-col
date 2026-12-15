<?php

use App\Models\Booking;
use App\Models\Device;
use App\Models\FacilityUsageSession;
use App\Models\Transaction;
use App\Models\Unit;
use App\Services\MqttDevicePublisher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('walk-in:dispatch-queued', function () {
    $now = now();
    $publisher = app(MqttDevicePublisher::class);
    $walkInCount = 0;
    $bookingCount = 0;

    $sessions = FacilityUsageSession::query()
        ->with(['transaction:id,payment_status,invoice_number', 'device'])
        ->whereNull('device_dispatched_at')
        ->where(function ($query) {
            $query->where('status', 'pending')
                ->orWhere(function ($active) {
                    $active->where('status', 'active')
                        ->whereHas('device', fn ($device) => $device->where('connection_type', 'mqtt'));
                });
        })
        ->whereNotNull('start_time')
        ->whereNotNull('end_time')
        ->where('start_time', '<=', $now)
        ->where('end_time', '>', $now)
        ->whereHas('transaction', fn ($query) => $query->where('payment_status', 'fully_paid'))
        ->get();

    foreach ($sessions as $session) {
        $activated = DB::transaction(function () use ($session) {
            $locked = FacilityUsageSession::query()
                ->with('transaction:id,payment_status')
                ->lockForUpdate()
                ->find($session->id);

            if (! $locked || ! in_array($locked->status, ['pending', 'active'], true)
                || $locked->device_dispatched_at
                || ! $locked->start_time || $locked->start_time->isFuture()
                || ! $locked->end_time || $locked->end_time->lessThanOrEqualTo(now())
                || $locked->transaction?->payment_status !== 'fully_paid') {
                return false;
            }

            if ($locked->status === 'pending') {
                $locked->forceFill([
                    'status' => 'active',
                    'started_at' => $locked->started_at ?? now(),
                ])->save();
            }

            return true;
        });

        if (! $activated) {
            continue;
        }

        $device = $session->device;
        if (! $device || $device->connection_type !== 'mqtt' || $device->status !== 'active') {
            continue;
        }

        try {
            $remainingSeconds = max(0, now()->diffInSeconds($session->end_time, false));
            $publisher->publish($device, [
                'action' => 'access',
                'type' => 'walkin',
                'remaining_minutes' => (int) ceil($remainingSeconds / 60),
                'end_time' => $session->end_time->toIso8601String(),
                'transaction_id' => $session->transaction_id,
                'invoice_number' => $session->transaction?->invoice_number,
                'source' => 'queued-walk-in-start',
            ]);

            FacilityUsageSession::query()
                ->whereKey($session->id)
                ->whereNull('device_dispatched_at')
                ->update(['device_dispatched_at' => now()]);
            $walkInCount++;
        } catch (Throwable $exception) {
            Log::error('Scheduled walk-in MQTT dispatch failed.', [
                'session_id' => $session->id,
                'device_id' => $device->id,
                'message' => $exception->getMessage(),
            ]);
            report($exception);
        }
    }

    $cashierTransactions = Transaction::query()
        ->whereIn('booking_source', ['cashier', 'website'])
        ->where('transactionable_type', 'booking')
        ->where('payment_status', 'fully_paid')
        ->where('invoice_number', 'like', 'BK-%')
        ->get(['id', 'invoice_number']);

    foreach ($cashierTransactions as $transaction) {
        if (! preg_match('/^BK-(\d+)$/', (string) $transaction->invoice_number, $matches)) {
            continue;
        }

        $booking = Booking::query()
            ->whereKey((int) $matches[1])
            ->where('status', 'confirmed')
            ->whereNull('device_dispatched_at')
            ->whereDate('date', $now->toDateString())
            ->first();

        if (! $booking) {
            continue;
        }

        $startAt = \Illuminate\Support\Carbon::parse($booking->date->toDateString().' '.$booking->start_time);
        $endAt = \Illuminate\Support\Carbon::parse($booking->date->toDateString().' '.$booking->end_time);

        if ($startAt->isFuture() || $endAt->lessThanOrEqualTo($now)) {
            continue;
        }

        $sportId = Unit::query()->whereKey($booking->unit_id)->value('sport_id');
        $devices = Device::query()
            ->where('connection_type', 'mqtt')
            ->where('status', 'active')
            ->where(function ($query) use ($booking, $sportId) {
                $query->where('unit_id', $booking->unit_id)
                    ->orWhere(function ($sportWide) use ($sportId) {
                        $sportWide->whereNull('unit_id')->where('sport_id', $sportId);
                    });
            })
            ->get();

        if ($devices->isEmpty()) {
            continue;
        }

        $allPublished = true;
        foreach ($devices as $device) {
            try {
                $publisher->publish($device, [
                    'action' => 'access',
                    'type' => 'booking',
                    'remaining_minutes' => (int) ceil(max(0, now()->diffInSeconds($endAt, false)) / 60),
                    'end_time' => $endAt->toIso8601String(),
                    'transaction_id' => $transaction->id,
                    'invoice_number' => $transaction->invoice_number,
                    'source' => 'queued-booking-start',
                ]);
            } catch (Throwable $exception) {
                $allPublished = false;
                Log::error('Scheduled booking MQTT dispatch failed.', [
                    'booking_id' => $booking->id,
                    'transaction_id' => $transaction->id,
                    'device_id' => $device->id,
                    'message' => $exception->getMessage(),
                ]);
                report($exception);
            }
        }

        if ($allPublished) {
            Booking::query()
                ->whereKey($booking->id)
                ->whereNull('device_dispatched_at')
                ->update(['device_dispatched_at' => now()]);
            $bookingCount++;
        }
    }

    $this->info("Scheduled MQTT dispatch: {$walkInCount} walk-in, {$bookingCount} booking.");
})->purpose('Activate and dispatch paid cashier walk-in and booking sessions at their scheduled start time');

Schedule::command('walk-in:dispatch-queued')->everyMinute()->withoutOverlapping();
