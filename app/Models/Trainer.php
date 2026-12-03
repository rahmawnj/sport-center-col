<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Trainer extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'name', 'specialty'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function sports(): BelongsToMany
    {
        return $this->belongsToMany(Sport::class, 'sport_trainer', 'trainer_id', 'sport_id')->withTimestamps();
    }

    public function addonPackages(): BelongsToMany
    {
        return $this->belongsToMany(Package::class, 'package_trainer_addons')
            ->withPivot('price')
            ->withTimestamps();
    }

    public function bookingAddons(): HasMany
    {
        return $this->hasMany(BookingTrainerAddon::class);
    }

    public function memberPackages(): HasMany
    {
        return $this->hasMany(MemberTrainerPackage::class);
    }

    public function classSchedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }
}
