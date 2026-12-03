<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Device extends Model
{
    protected $fillable = [
        'sport_id',
        'court_id',
        'name',
        'type',
        'device_code',
        'mqtt_topic',
        'status',
    ];

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }

    /**
     * Device attached to a specific room.
     */
    public static function forCourt(?int $courtId): ?self
    {
        return $courtId
            ? static::query()->where('court_id', $courtId)->first()
            : null;
    }

    /**
     * Single device that serves the whole sport (no room attached).
     */
    public static function forSport(?int $sportId): ?self
    {
        return $sportId
            ? static::query()->where('sport_id', $facilityId)->whereNull('court_id')->first()
            : null;
    }
}
