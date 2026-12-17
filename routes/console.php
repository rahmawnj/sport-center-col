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

Artisan::command('orders:dispatch-scheduled', function () {
    $now = now();
    $publisher = app(MqttDevicePublisher::class);
    $walkInCount = 0;
    $bookingCount = 0;

    $sessions = FacilityUsageSession::query()
        ->with(['transaction:id,payment_status,invoice_number', 'device'])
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
                'source' => 'scheduled-order-check',
            ]);

            FacilityUsageSession::query()
                ->whereKey($session->id)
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
        ->whereNotNull('booking_id')
        ->with('booking')
        ->get(['id', 'booking_id']);

    foreach ($cashierTransactions as $transaction) {
        $booking = Booking::query()
            ->whereKey($transaction->booking_id)
            ->where('status', 'confirmed')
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
                    'source' => 'scheduled-order-check',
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
                ->update(['device_dispatched_at' => now()]);
            $bookingCount++;
        }
    }

    $classCount = 0;
    $classSessions = App\\Models\\SessionParticipant::query()
        ->with(['schedule.sportClass.sport'])
        ->whereIn('status', ['pending', 'confirmed'])
        ->whereHas('transaction', fn ($query) => $query
            ->where('payment_status', 'fully_paid')
            ->where('transactionable_type', 'class'))
        ->whereHas('schedule', fn ($query) => $query->whereDate('session_date', $now->toDateString()))
        ->get()
        ->groupBy(fn ($participant) => $participant->class_schedule_id.'|'.$participant->session_date->toDateString());

    foreach ($classSessions as $participants) {
        $participant = $participants->first();
        $schedule = $participant?->schedule;
        $sport = $schedule?->sportClass?->sport;

        if (! $participant || ! $schedule || ! $sport) {
            continue;
        }

        $sessionDate = $participant->session_date->toDateString();
        $startAt = \\Illuminate\\Support\\Carbon::parse($sessionDate.' '.$schedule->start_time);
        $endAt = \\Illuminate\\Support\\Carbon::parse($sessionDate.' '.$schedule->end_time);

        if ($startAt->isFuture() || $endAt->lessThanOrEqualTo($now)) {
            continue;
        }

        $devices = Device::query()
            ->where('sport_id', $sport->id)
            ->whereNull('unit_id')
            ->where('connection_type', 'mqtt')
            ->where('status', 'active')
            ->get();

        foreach ($devices as $device) {
            $dispatch = DB::table('class_session_device_dispatches')
                ->where('class_schedule_id', $schedule->id)
                ->whereDate('session_date', $sessionDate)
                ->where('device_id', $device->id)
                ->first();

            if ($dispatch?->dispatched_at !== null) {
                continue;
            }

            try {
                $publisher->publish($device, [
                    'action' => 'access',
                    'type' => 'class',
                    'remaining_minutes' => (int) ceil(max(0, now()->diffInSeconds($endAt, false)) / 60),
                    'end_time' => $endAt->toIso8601String(),
                    'source' => 'scheduled-order-check',
                ]);

                DB::table('class_session_device_dispatches')->updateOrInsert(
                    [
                        'class_schedule_id' => $schedule->id,
                        'session_date' => $sessionDate,
                        'device_id' => $device->id,
                    ],
                    [
                        'dispatched_at' => now(),
                        'updated_at' => now(),
                        'created_at' => $dispatch?->created_at ?? now(),
                    ]
                );
                $classCount++;
            } catch (\\Throwable $exception) {
                Log::error('Scheduled class MQTT dispatch failed.', [
                    'class_schedule_id' => $schedule->id,
                    'session_date' => $sessionDate,
                    'device_id' => $device->id,
                    'message' => $exception->getMessage(),
                ]);
                report($exception);
            }
        }
    }

    $this->info("Scheduled device dispatch: {$walkInCount} walk-in, {$bookingCount} booking, {$classCount} class.");
})->purpose('Redispatch access commands every minute for all currently active paid services');

Schedule::command('orders:dispatch-scheduled')->everyMinute()->withoutOverlapping();
