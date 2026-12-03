<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hitung ulang ringkasan per jam (sensor_rollups_hourly) dari mqtt_logs.
 * Idempoten (upsert), aman dijalankan berulang. Default: 2 jam terakhir.
 * Backfill histori: php artisan iot:rollup --from=2025-01-01
 */
class RollupSensorData extends Command
{
    protected $signature = 'iot:rollup
                            {--from= : Mulai (tanggal/waktu). Default: 2 jam terakhir}
                            {--to= : Sampai (default: sekarang)}';

    protected $description = 'Perbarui ringkasan data sensor per jam';

    public function handle(): int
    {
        $from = $this->option('from') ? Carbon::parse($this->option('from')) : now()->subHours(2);
        $to   = $this->option('to') ? Carbon::parse($this->option('to')) : now();

        $from = $from->startOfHour();
        $total = 0;

        // Diproses per hari supaya backfill panjang tidak menjadi satu query raksasa.
        for ($chunkStart = $from->copy(); $chunkStart->lt($to); $chunkStart->addDay()) {
            $chunkEnd = $chunkStart->copy()->addDay()->min($to);
            $total += $this->rollup($chunkStart, $chunkEnd);
        }

        $this->info("{$total} baris rollup diperbarui ({$from} s/d {$to}).");

        return self::SUCCESS;
    }

    private function rollup(Carbon $from, Carbon $to): int
    {
        return DB::affectingStatement("
            INSERT INTO sensor_rollups_hourly (
                device_id, bucket, samples,
                temperature_avg, temperature_min, temperature_max,
                humidity_avg, humidity_min, humidity_max,
                noise_avg, noise_min, noise_max,
                voltage_avg, voltage_min, voltage_max,
                created_at, updated_at
            )
            SELECT
                device_id, date_trunc('hour', created_at), COUNT(*),
                AVG(temperature), MIN(temperature), MAX(temperature),
                AVG(humidity), MIN(humidity), MAX(humidity),
                AVG(noise), MIN(noise), MAX(noise),
                AVG(voltage), MIN(voltage), MAX(voltage),
                NOW(), NOW()
            FROM mqtt_logs
            WHERE created_at >= ? AND created_at < ? AND device_id IS NOT NULL
            GROUP BY device_id, date_trunc('hour', created_at)
            ON CONFLICT (device_id, bucket) DO UPDATE SET
                samples = EXCLUDED.samples,
                temperature_avg = EXCLUDED.temperature_avg, temperature_min = EXCLUDED.temperature_min, temperature_max = EXCLUDED.temperature_max,
                humidity_avg = EXCLUDED.humidity_avg, humidity_min = EXCLUDED.humidity_min, humidity_max = EXCLUDED.humidity_max,
                noise_avg = EXCLUDED.noise_avg, noise_min = EXCLUDED.noise_min, noise_max = EXCLUDED.noise_max,
                voltage_avg = EXCLUDED.voltage_avg, voltage_min = EXCLUDED.voltage_min, voltage_max = EXCLUDED.voltage_max,
                updated_at = NOW()
        ", [$from, $to->copy()->endOfHour()->addSecond()->startOfHour()]);
    }
}
