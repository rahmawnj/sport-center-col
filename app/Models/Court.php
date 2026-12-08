<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Court extends Model
{
    protected $table = 'venues';
    protected $fillable = [
        'sport_id',
        'name',
        'capacity',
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
        return $this->hasMany(Booking::class, 'venue_id');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'venue_id');
    }
}
