<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionParticipant extends Model
{
    protected $table = 'transaction_class_registrations';
    protected $fillable = [
        'class_schedule_id',
        'session_date',
        'user_id',
        'guest_name',
        'guest_email',
        'guest_phone',
        'transaction_id',
        'device_dispatched_at',
        'price',
        'status',
        'last_accessed_at',
        'last_access_device_id',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'price' => 'decimal:2',
            'device_dispatched_at' => 'datetime',
            'last_accessed_at' => 'datetime',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ClassSchedule::class, 'class_schedule_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function lastAccessDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'last_access_device_id');
    }
}
