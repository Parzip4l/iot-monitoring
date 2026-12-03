<?php

namespace App\Console\Commands;

use App\Models\General\MqttLog;
use App\Support\Iot\SensorPayload;
use Illuminate\Console\Command;

/**
 * Hitung ulang kolom noise dari RAW di payload memakai rumus M100
 * (dB = 30 + RAW x 75 / 4095). Data lama dihitung dengan rumus lama
 * (30 + 4.5 x RAW / 1000).
 *
 * Tanpa --force hanya menampilkan contoh & jumlah (tidak mengubah data).
 */
class RecalculateNoise extends Command
{
    protected $signature = 'iot:recalculate-noise
                            {--from= : Tanggal mulai (created_at), mis. 2025-11-01}
                            {--to= : Tanggal akhir (created_at)}
                            {--force : Benar-benar update database}';

    protected $description = 'Hitung ulang nilai noise (dB) dari payload memakai rumus M100';

    public function handle(): int
    {
        $query = MqttLog::query()
            ->when($this->option('from'), fn($q, $v) => $q->where('created_at', '>=', $v))
            ->when($this->option('to'), fn($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'));

        $total = $query->count();
        $this->info("{$total} log dalam rentang.");

        $preview = $query->clone()->latest('id')->limit(5)->get(['id', 'payload', 'noise']);
        $this->table(['id', 'noise lama', 'noise baru'], $preview->map(fn($l) => [
            $l->id, $l->noise, $this->newNoise($l->payload) ?? '(payload rusak)',
        ]));

        if (! $this->option('force')) {
            $this->warn('Dry-run: tidak ada data yang diubah. Tambahkan --force untuk update.');

            return self::SUCCESS;
        }

        $updated = 0;
        $query->select(['id', 'payload'])->lazyById(2000)->each(function ($log) use (&$updated) {
            $noise = $this->newNoise($log->payload);
            if ($noise !== null) {
                MqttLog::whereKey($log->id)->update(['noise' => $noise]);
                $updated++;
            }
        });

        $this->info("{$updated} log diperbarui.");

        return self::SUCCESS;
    }

    private function newNoise(?string $payload): ?float
    {
        $parts = array_map('trim', explode(',', (string) $payload));

        return isset($parts[3]) && is_numeric($parts[3]) ? SensorPayload::noiseDb((float) $parts[3]) : null;
    }
}
