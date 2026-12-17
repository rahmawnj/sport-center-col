<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityUsageSession extends Model
{
    protected $table = 'transaction_walk_ins';
    protected $fillable = [
        'transaction_id',
        'sport_id',
        'unit_id',
        'device_id',
        'start_time',
        'end_time',
        'duration_minutes',
        'subtotal',
        'pricing_breakdown',
        'started_at',
        'finished_at',
        'status',
        'device_dispatched_at',
        'last_accessed_at',
        'last_access_device_id',
    ];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'device_dispatched_at' => 'datetime',
            'last_accessed_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'pricing_breakdown' => 'array',
            'duration_minutes' => 'integer',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function court(): BelongsTo
    {
        return $this->unit();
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
