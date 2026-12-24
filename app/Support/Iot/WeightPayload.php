<?php

namespace App\Support\Iot;

use Carbon\Carbon;
use Throwable;

/**
 * Parser pesan penimbangan:
 *   {"deviceId":"lrv#1F","time":"2026-12-19,15:40:30","L1":10086,"R1":10070,...,"L6":10023,"R6":10024}
 * L = sisi kiri, R = sisi kanan, angka = nomor titik. Setiap titik harus punya L dan R.
 */
final class WeightPayload
{
    /** @param array<string, float> $loads */
    private function __construct(
        public readonly string $deviceId,
        public readonly ?Carbon $deviceTime,
        public readonly array $loads,
    ) {}

    /** @return self|string pesan error jika payload ditolak */
    public static function parse(string $payload): self|string
    {
        $data = json_decode($payload, true);
        if (! is_array($data)) {
            return 'Payload bukan JSON valid';
        }

        $id = $data['deviceId'] ?? null;
        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9][\w#:.\- ]{0,99}$/', $id = trim($id))) {
            return 'deviceId kosong atau tidak valid';
        }

        $points = [];
        foreach ($data as $key => $value) {
            if (! preg_match('/^([LR])([1-9]\d?)$/i', (string) $key, $m)) {
                continue;
            }
            if (! is_numeric($value) || (float) $value < 0) {
                return "Nilai {$key} bukan angka positif";
            }
            $points[(int) $m[2]][strtoupper($m[1])] = (float) $value;
        }

        if ($points === []) {
            return 'Tidak ada nilai L1/R1 dan seterusnya';
        }

        ksort($points);
        $loads = [];
        foreach ($points as $n => $sides) {
            if (count($sides) !== 2) {
                return "Titik {$n} tidak lengkap, harus ada L{$n} dan R{$n}";
            }
            $loads["L{$n}"] = $sides['L'];
            $loads["R{$n}"] = $sides['R'];
        }

        return new self($id, self::time($data['time'] ?? null), $loads);
    }

    private static function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $t = Carbon::parse(str_replace(',', ' ', $value), config('app.timezone'));
        } catch (Throwable) {
            return null;
        }

        // Jam alat yang belum sinkron tidak dipakai.
        return $t->year < 2020 || $t->gt(now()->addDay()) ? null : $t;
    }
}
