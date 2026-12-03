<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;

class Anomaly extends Model
{
    protected $fillable = [
        'mqtt_log_id',
        'device_id',
        'type',
        'message',
        'sensor_type',
        'value',
        'min_value',
        'max_value',
    ];

    public const TYPE_THRESHOLD = 'threshold';
    public const TYPE_OFFLINE   = 'offline';

    private const SENSOR_LABELS = [
        'temperature' => ['Temperature', '°C'],
        'humidity'    => ['Humidity', '%'],
        'noise'       => ['Noise', 'dB'],
        'voltage'     => ['Tegangan', ' V'],
    ];

    /** Pesan siap tampil untuk notifikasi dashboard. */
    public function displayMessage(): string
    {
        if ($this->message) {
            return $this->message;
        }

        [$label, $unit] = self::SENSOR_LABELS[$this->sensor_type] ?? [ucfirst((string) $this->sensor_type), ''];
        $value = rtrim(rtrim(number_format((float) $this->value, 2, '.', ''), '0'), '.');

        if ($this->max_value !== null && $this->value > $this->max_value) {
            return "{$label} {$value}{$unit} melebihi batas maks {$this->max_value}{$unit}";
        }
        if ($this->min_value !== null && $this->value < $this->min_value) {
            return "{$label} {$value}{$unit} di bawah batas min {$this->min_value}{$unit}";
        }

        return "{$label} {$value}{$unit} di luar batas";
    }

    public function device()
    {
        return $this->belongsTo(Device::class);
    }

    public function mqttLog()
    {
        return $this->belongsTo(MqttLog::class);
    }
}
