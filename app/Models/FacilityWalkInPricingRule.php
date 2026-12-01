<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityWalkInPricingRule extends Model
{
    protected $fillable = [
        'facility_id',
        'day_of_week',
        'pricing_type',
        'start_time',
        'end_time',
        'price',
        'min_duration_minutes',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'min_duration_minutes' => 'integer',
        ];
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }
}
