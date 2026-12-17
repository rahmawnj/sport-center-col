<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Device extends Model
{
    protected $casts = [
        'last_seen_at' => 'datetime',
    ];
    protected $fillable = [
        'sport_id',
        'unit_id',
        'name',
        'type',
        'device_code',
        'connection_type',
        'status',
        'last_seen_at',
    ];

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /**
     * Device attached to a specific room.
     */
    public static function forUnit(?int $unitId): ?self
    {
        return $unitId
            ? static::query()->where('unit_id', $unitId)->first()
            : null;
    }

    /**
     * Single device that serves the whole sport (no room attached).
     */
    public static function forSport(?int $sportId): ?self
    {
        return $sportId
            ? static::query()->where('sport_id', $sportId)->whereNull('unit_id')->first()
            : null;
    }
}
