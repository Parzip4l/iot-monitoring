<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SensorThreshold extends Model
{
    protected $table="sensor_thresholds";
    protected $fillable = [
        'device_id',
        'sensor_type',
        'min_value',
        'max_value'
    ];

    public function device()
    {
        return $this->belongsTo(Device::class, 'device_id');
    }

    protected static function booted(): void
    {
        // Threshold di-cache per device; hapus cache saat diubah/dihapus.
        $forget = function (self $t) {
            Cache::forget(static::cacheKey($t->device_id));
            if ($t->isDirty('device_id') && $t->getOriginal('device_id') !== null) {
                Cache::forget(static::cacheKey($t->getOriginal('device_id')));
            }
        };

        static::saved($forget);
        static::deleted($forget);
    }

    public static function cacheKey(int|string $deviceId): string
    {
        return 'sensor_thresholds:device:'.$deviceId;
    }

    /** Threshold milik device, di-key per sensor_type. sensor_thresholds.device_id berisi devices.id (string). */
    public static function forDevice(int|string $deviceId): Collection
    {
        return Cache::remember(
            static::cacheKey($deviceId),
            config('iot.threshold_cache_seconds', 300),
            fn() => static::where('device_id', (string) $deviceId)->get()->keyBy('sensor_type'),
        );
    }
}
