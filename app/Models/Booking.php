<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    protected $table = 'transaction_bookings';
    protected $fillable = [
        'user_id',
        'guest_name',
        'guest_email',
        'guest_phone',
        'unit_id',
        'device_id',
        'date',
        'start_time',
        'end_time',
        'status',
        'device_dispatched_at',
        'last_accessed_at',
        'last_access_device_id',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'device_dispatched_at' => 'datetime',
            'last_accessed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function trainerAddon(): HasOne
    {
        return $this->hasOne(BookingTrainerAddon::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function lastAccessDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'last_access_device_id');
    }
}
