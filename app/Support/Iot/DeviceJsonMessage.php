<?php

namespace App\Support\Iot;

/**
 * Mengubah pesan JSON dari gateway/device menjadi payload CSV standar
 * ("serial,temperature,humidity,noise_raw,timestamp[,voltage_raw]") yang
 * dipahami SensorPayload. Logika ini sama dengan subscriber.js lama:
 *
 *   {"time":"2025-11-27,10:00:00",
 *    "DEV-001":{"Temp":2550,"Hum":6010,"Noise":1234},
 *    "DEV-002":{...}}
 *
 * - Satu pesan bisa berisi banyak sensor (key = serial number).
 * - Temp & Hum dibagi 100, Noise tetap RAW (dikonversi di SensorPayload).
 * - "time" memakai koma antara tanggal & jam, diganti spasi.
 */
final class DeviceJsonMessage
{
    /** Pesan berbentuk JSON? (CSV lama tetap didukung) */
    public static function looksLikeJson(string $message): bool
    {
        return str_starts_with(ltrim($message), '{');
    }

    /**
     * @return array<string, string>|null serial => payload CSV; null jika bukan JSON valid / tanpa "time"
     */
    public static function toCsvPayloads(string $message): ?array
    {
        $data = json_decode($message, true);
        if (! is_array($data) || ! isset($data['time']) || ! is_scalar($data['time'])) {
            return null;
        }

        $keys = config('iot.json_keys');
        $timestamp = trim(preg_replace('/,/', ' ', (string) $data['time'], 1));
        $payloads = [];

        foreach ($data as $serial => $sensor) {
            if ($serial === 'time' || ! is_array($sensor)) {
                continue;
            }

            $fields = [
                (string) $serial,
                self::scaled($sensor, $keys['temperature'], 100),
                self::scaled($sensor, $keys['humidity'], 100),
                self::raw($sensor, $keys['noise_raw']),
                $timestamp,
            ];

            // Tegangan opsional. Teks pengganti dari firmware ("volt", "volt2", "")
            // dianggap belum ada, supaya suhu/kelembapan/noise tetap tersimpan.
            $voltage = self::raw($sensor, $keys['voltage_raw']);
            if (is_numeric($voltage)) {
                $fields[] = $voltage;
            }

            $payloads[(string) $serial] = implode(',', $fields);
        }

        return $payloads;
    }

    /** Nilai dibagi $divisor dan dibulatkan 1 desimal (sama dengan toFixed(1) di subscriber.js). */
    private static function scaled(array $sensor, array $names, int $divisor): string
    {
        $v = self::find($sensor, $names);

        return is_numeric($v) ? (string) round($v / $divisor, 1) : (string) ($v ?? '');
    }

    private static function raw(array $sensor, array $names): string
    {
        $v = self::find($sensor, $names);

        return $v === null ? '' : (string) $v;
    }

    /** Cari key tanpa membedakan huruf besar/kecil. */
    private static function find(array $sensor, array $names): mixed
    {
        $lower = array_change_key_case($sensor, CASE_LOWER);
        foreach ($names as $name) {
            if (array_key_exists(strtolower($name), $lower) && ! is_array($lower[strtolower($name)])) {
                return $lower[strtolower($name)];
            }
        }

        return null;
    }
}
