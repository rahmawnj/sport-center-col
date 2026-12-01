<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityWalkInPricingRule extends Model
{
    protected $fillable = [
        'facility_id',
        'day_of_week',
        'regular_start_time',
        'regular_end_time',
        'regular_price',
        'promo_start_time',
        'promo_end_time',
        'promo_price',
    ];

    protected function casts(): array
    {
        return [
            'regular_price' => 'decimal:2',
            'promo_price' => 'decimal:2',
        ];
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }
}
