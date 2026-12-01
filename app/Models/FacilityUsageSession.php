<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityUsageSession extends Model
{
    protected $fillable = [
        'transaction_id',
        'facility_id',
        'court_id',
        'device_id',
        'start_time',
        'end_time',
        'duration_minutes',
        'subtotal',
        'pricing_breakdown',
        'started_at',
        'finished_at',
        'status',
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

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
