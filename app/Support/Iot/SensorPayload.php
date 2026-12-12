<?php

namespace App\Support\Iot;

use Carbon\Carbon;
use Throwable;

/**
 * Parser payload sensor dari subscriber MQTT.
 *
 * Format: "<serial>,<temperature>,<humidity>[%],<noise_raw>,<timestamp>[,<voltage_raw>]"
 * Contoh: "DEV-003,25.4,61%,2048,2025-11-27 14:00:00,2045"
 * Posisi RAW tegangan diatur iot.voltage.payload_index (opsional).
 */
final class SensorPayload
{
    private function __construct(
        public readonly string $serial,
        public readonly float $temperature,
        public readonly float $humidity,
        public readonly ?float $noiseRaw,
        public readonly ?float $noiseDb,
        public readonly ?float $voltageRaw,
        public readonly ?float $voltage,
        public readonly ?Carbon $deviceTimestamp,
        public readonly string $rawTimestamp,
        /** @var array<string, string> field => pesan error (nilai di luar rentang / bukan angka) */
        public readonly array $errors,
    ) {}

    /** null = format tidak valid (field kurang / serial kosong). */
    public static function parse(string $payload): ?self
    {
        $parts = array_map('trim', explode(',', $payload));

        if (count($parts) < 5 || $parts[0] === '') {
            return null;
        }

        [$serial, $temp, $hum, $noiseRaw, $timestamp] = $parts;
        $hum = rtrim($hum, '%');

        $ranges = config('iot.ranges');
        $errors = [];

        $values = ['temperature' => $temp, 'humidity' => $hum];
        // Firmware LRV mengirim "noise1" saat tidak ada angka kebisingan.
        // RAW "0" tetap valid (30 dB). Teks lain tetap harus lolos validasi.
        if ($noiseRaw !== '' && strcasecmp($noiseRaw, 'noise1') !== 0) {
            $values['noise_raw'] = $noiseRaw;
        }

        foreach ($values as $field => $value) {
            if (! is_numeric($value)) {
                $errors[$field] = "{$field} bukan angka: '{$value}'";
                continue;
            }
            [$min, $max] = $ranges[$field];
            if ((float) $value < $min || (float) $value > $max) {
                $errors[$field] = "{$field} {$value} di luar rentang {$min}..{$max}";
            }
        }

        $noiseRawValue = is_numeric($noiseRaw) ? (float) $noiseRaw : null;

        // Tegangan opsional: hanya diproses jika field-nya ada & tidak kosong.
        $voltageRaw = null;
        $vIndex = (int) config('iot.voltage.payload_index', 5);
        if ($vIndex > 0 && isset($parts[$vIndex]) && $parts[$vIndex] !== '') {
            $v = $parts[$vIndex];
            [$min, $max] = $ranges['voltage_raw'];
            if (! is_numeric($v)) {
                $errors['voltage_raw'] = "voltage_raw bukan angka: '{$v}'";
            } elseif ((float) $v < $min || (float) $v > $max) {
                $errors['voltage_raw'] = "voltage_raw {$v} di luar rentang {$min}..{$max}";
            } else {
                $voltageRaw = (float) $v;
            }
        }

        return new self(
            serial: $serial,
            temperature: is_numeric($temp) ? (float) $temp : 0.0,
            humidity: is_numeric($hum) ? (float) $hum : 0.0,
            noiseRaw: $noiseRawValue,
            noiseDb: $noiseRawValue !== null ? self::noiseDb($noiseRawValue) : null,
            voltageRaw: $voltageRaw,
            voltage: $voltageRaw !== null ? self::voltage($voltageRaw) : null,
            deviceTimestamp: self::parseTimestamp($timestamp),
            rawTimestamp: $timestamp,
            errors: $errors,
        );
    }

    /** Spesifikasi M100: dB = 30 + (RAW x 75) / 4095. */
    public static function noiseDb(float $raw): float
    {
        $cfg = config('iot.noise');

        return round($cfg['offset_db'] + ($raw * $cfg['range_db']) / config('iot.adc_max', 4095), 1);
    }

    /** Spesifikasi M100: Volt = RAW x 1000 / 4095. */
    public static function voltage(float $raw): float
    {
        return round($raw * config('iot.voltage.scale', 1000) / config('iot.adc_max', 4095), 2);
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /** @return array<string, float> Hanya nilai yang terukur untuk pemeriksaan threshold. */
    public function sensorValues(): array
    {
        return array_filter([
            'temperature' => $this->temperature,
            'humidity'    => $this->humidity,
            'noise'       => $this->noiseDb,
            'voltage'     => $this->voltage,
        ], fn($v) => $v !== null);
    }

    private static function parseTimestamp(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }

        try {
            $ts = is_numeric($value)
                ? Carbon::createFromTimestamp((int) $value, config('app.timezone'))
                : Carbon::parse($value, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }

        // Jam device yang ngaco (mis. 1970 karena RTC belum sinkron) tidak dipakai.
        if ($ts->year < 2020 || $ts->gt(now()->addDay())) {
            return null;
        }

        return $ts;
    }
}
