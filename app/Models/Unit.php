<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    protected $table = 'units';
    protected $fillable = [
        'sport_id',
        'name',
        'capacity',
        'booking_mode',
        'image',
        'amenities',
        'price_adjustment',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amenities' => 'array',
            'price_adjustment' => 'decimal:2',
        ];
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }
}
