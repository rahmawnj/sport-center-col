<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\FacilityUsageSession;
use App\Services\MqttDevicePublisher;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Artisan::command('walk-in:dispatch-queued', function () {
    $sessions = FacilityUsageSession::query()
        ->with(['transaction:id,payment_status,invoice_number', 'device'])
        ->where('status', 'pending')
        ->whereNotNull('start_time')
        ->whereNotNull('end_time')
        ->where('start_time', '<=', now())
        ->where('end_time', '>', now())
        ->whereHas('transaction', fn ($query) => $query->where('payment_status', 'fully_paid'))
        ->get();

    foreach ($sessions as $session) {
        $started = \Illuminate\Support\Facades\DB::transaction(function () use ($session) {
            $locked = FacilityUsageSession::query()->lockForUpdate()->find($session->id);
            if (! $locked || $locked->status !== 'pending'
                || ! $locked->start_time || $locked->start_time->isFuture()
                || ! $locked->end_time || $locked->end_time->lessThanOrEqualTo(now())
                || $locked->transaction?->payment_status !== 'fully_paid') {
                return false;
            }

            $locked->forceFill([
                'status' => 'active',
                'started_at' => $locked->started_at ?? now(),
            ])->save();

            return true;
        });

        if (! $started || ! $session->device) {
            continue;
        }

        try {
            $remainingSeconds = max(0, now()->diffInSeconds($session->end_time, false));
            app(MqttDevicePublisher::class)->publish($session->device, [
                'event' => 'transaction.paid',
                'action' => 'access',
                'remaining_minutes' => (int) ceil($remainingSeconds / 60),
                'end_time' => $session->end_time->toIso8601String(),
                'transaction_id' => $session->transaction_id,
                'invoice_number' => $session->transaction?->invoice_number,
                'source' => 'queued-walk-in-start',
            ]);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    $this->info('Queued walk-in sessions dispatched: '.$sessions->count());
})->purpose('Activate paid queued walk-in sessions when their start time arrives');

Schedule::command('walk-in:dispatch-queued')->everyMinute()->withoutOverlapping();
