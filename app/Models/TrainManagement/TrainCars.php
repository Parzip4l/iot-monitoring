<?php

namespace App\Models\TrainManagement;

use Illuminate\Database\Eloquent\Model;
use App\Models\General\Device;

class TrainCars extends Model
{
    protected $table="train_cars";
    protected $fillable = [
        'train_id',
        'car_number',
        'car_type',
    ];

    public function TrainConfig()
    {
        return $this->belongsTo(TrainConfig::class,'train_id');
    }

    public function devices()
    {
        // devices.car_id -> train_cars.id (sebelumnya salah memakai 'train_id')
        return $this->hasMany(Device::class, 'car_id');
    }
}
