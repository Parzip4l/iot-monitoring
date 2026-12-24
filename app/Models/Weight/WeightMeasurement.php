<?php

namespace App\Models\Weight;

use Illuminate\Database\Eloquent\Model;

class WeightMeasurement extends Model
{
    protected $fillable = ['device_id', 'measured_at', 'loads', 'payload', 'payload_hash'];

    protected $casts = [
        'measured_at' => 'datetime',
        'loads'       => 'array',
    ];
}
