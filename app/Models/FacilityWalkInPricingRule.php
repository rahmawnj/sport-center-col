<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityWalkInPricingRule extends Model
{
    protected $fillable = [
        'facility_id', 'court_id', 'day_type', 'date_start', 'date_end',
        'start_time', 'end_time', 'price', 'priority',
    ];

    protected function casts(): array
    {
        return [
            'date_start' => 'date',
            'date_end' => 'date',
            'price' => 'decimal:2',
            'priority' => 'integer',
        ];
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }
}