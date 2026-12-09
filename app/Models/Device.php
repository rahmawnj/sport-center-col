<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Device extends Model
{
    protected $fillable = [
        'sport_id',
        'venue_id',
        'name',
        'type',
        'device_code',
        'mqtt_topic',
        'connection_type',
        'status',
    ];

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class, 'venue_id');
    }

    /**
     * Device attached to a specific room.
     */
    public static function forVenue(?int $venueId): ?self
    {
        return $venueId
            ? static::query()->where('venue_id', $venueId)->first()
            : null;
    }

    /**
     * Single device that serves the whole sport (no room attached).
     */
    public static function forSport(?int $sportId): ?self
    {
        return $sportId
            ? static::query()->where('sport_id', $sportId)->whereNull('venue_id')->first()
            : null;
    }
}
