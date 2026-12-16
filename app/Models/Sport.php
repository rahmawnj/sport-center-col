<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Sport extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'unit_type',
        'booking_mode',
        'image',
        'is_bookable_online',
        'has_membership',
        'has_booking',
        'has_walk_in',
        'has_session',
        'turnaround_minutes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_bookable_online' => 'boolean',
            'has_membership' => 'boolean',
            'has_booking' => 'boolean',
            'has_walk_in' => 'boolean',
            'has_session' => 'boolean',
            'turnaround_minutes' => 'integer',
        ];
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class, 'sport_id');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class, 'sport_id');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'sport_id');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(SportClass::class, 'sport_id');
    }

    public function walkInPricingRules(): HasMany
    {
        return $this->hasMany(FacilityWalkInPricingRule::class, 'sport_id');
    }

    public function trainers(): BelongsToMany
    {
        return $this->belongsToMany(Trainer::class, 'sport_trainer', 'sport_id', 'trainer_id')->withTimestamps();
    }
}
