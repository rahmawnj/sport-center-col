<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class FacilityUsageSession extends Model
{
    protected $fillable = [
        'transaction_id', 'facility_id', 'facility_unit_id', 'court_id', 'device_id',
        'start_time', 'end_time', 'duration_minutes', 'subtotal', 'pricing_breakdown',
        'started_at', 'finished_at', 'status',
    ];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'pricing_breakdown' => 'array',
            'duration_minutes' => 'integer',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(FacilityUnit::class, 'facility_unit_id');
    }
}