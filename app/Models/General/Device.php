<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

use App\Models\TrainManagement\TrainConfig;
use App\Models\TrainManagement\TrainCars;

class Device extends Model
{
    protected $table="devices";
    protected $fillable = [
        'name',
        'serial_number',
        'status',
        'topic',
        'user_id',
        'car_id',
        'train_id',
        'broker_ip',
        'broker_port',
        'type',
        'last_seen_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];

    /** Batas waktu: data terakhir setelah titik ini = online. */
    public static function onlineSince(): \Illuminate\Support\Carbon
    {
        return now()->subMinutes(config('iot.online_window_minutes', 5));
    }

    /** Satu-satunya definisi "device online" di aplikasi. */
    public function scopeOnline(Builder $query): Builder
    {
        return $query->where('last_seen_at', '>=', static::onlineSince());
    }

    public function scopeOffline(Builder $query): Builder
    {
        return $query->where(fn($q) => $q->whereNull('last_seen_at')
            ->orWhere('last_seen_at', '<', static::onlineSince()));
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gte(static::onlineSince());
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function train()
    {
        return $this->belongsTo(TrainConfig::class,'train_id');
    }

    public function cars()
    {
        return $this->belongsTo(TrainCars::class,'car_id');
    }

    public function trainCar()
    {
        return $this->belongsTo(TrainCars::class, 'car_id');
    }
}
