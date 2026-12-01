<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityUnit extends Model
{
    protected $fillable = ['facility_id', 'name', 'code', 'status'];

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }
}