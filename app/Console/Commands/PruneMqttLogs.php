<?php

namespace App\Console\Commands;

use App\Models\General\MqttLog;
use Illuminate\Console\Command;

/**
 * Hapus mqtt_logs yang lebih tua dari iot.log_retention_days (env IOT_LOG_RETENTION_DAYS).
 * Dihapus per batch agar tidak mengunci tabel lama. Anomali tetap disimpan
 * (mqtt_log_id menjadi NULL).
 */
class PruneMqttLogs extends Command
{
    protected $signature = 'iot:prune-logs
                            {--days= : Override jumlah hari retensi}
                            {--batch=5000 : Jumlah baris per batch}
                            {--dry-run : Hanya hitung, tidak menghapus}';

    protected $description = 'Hapus log sensor yang melewati masa retensi';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('iot.log_retention_days'));

        if ($days <= 0) {
            $this->info('Retensi tidak diaktifkan (IOT_LOG_RETENTION_DAYS kosong/0). Tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days);
        $query  = MqttLog::where('created_at', '<', $cutoff);

        if ($this->option('dry-run')) {
            $this->info($query->count()." log lebih tua dari {$cutoff} akan dihapus.");

            return self::SUCCESS;
        }

        $batch = max(1, (int) $this->option('batch'));
        $total = 0;

        do {
            $ids = (clone $query)->orderBy('id')->limit($batch)->pluck('id');
            $deleted = $ids->isEmpty() ? 0 : MqttLog::whereIn('id', $ids)->delete();
            $total += $deleted;
        } while ($deleted > 0);

        $this->info("{$total} log lebih tua dari {$cutoff} dihapus.");

        return self::SUCCESS;
    }
}
