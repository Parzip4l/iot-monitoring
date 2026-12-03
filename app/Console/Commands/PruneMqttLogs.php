<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Hapus data log yang melewati masa retensi supaya database tidak terus membesar:
 * - mqtt_logs   : iot.log_retention_days (IOT_LOG_RETENTION_DAYS)
 * - system_logs : iot.system_log_retention_days (default = mqtt_logs)
 * - broker_logs : iot.broker_log_retention_days (default = mqtt_logs);
 *                 baris terakhir per broker selalu disimpan untuk status dashboard.
 *
 * Dihapus per batch agar tidak mengunci tabel lama. Anomali tetap disimpan
 * (mqtt_log_id menjadi NULL lewat FK nullOnDelete).
 */
class PruneMqttLogs extends Command
{
    protected $signature = 'iot:prune-logs
                            {--days= : Override jumlah hari retensi untuk semua tabel}
                            {--batch=5000 : Jumlah baris per batch}
                            {--dry-run : Hanya hitung, tidak menghapus}';

    protected $description = 'Hapus log sensor, aktivitas & broker yang melewati masa retensi';

    public function handle(): int
    {
        $override = $this->option('days');
        $default  = (int) config('iot.log_retention_days');

        $targets = [
            'mqtt_logs'   => $default,
            'system_logs' => config('iot.system_log_retention_days') ?? $default,
            'broker_logs' => config('iot.broker_log_retention_days') ?? $default,
        ];

        foreach ($targets as $table => $days) {
            $days = (int) ($override ?? $days);

            if ($days <= 0) {
                $this->info("{$table}: retensi tidak diaktifkan, tidak ada yang dihapus.");
                continue;
            }

            $this->prune($table, now()->subDays($days));
        }

        return self::SUCCESS;
    }

    private function prune(string $table, \DateTimeInterface $cutoff): void
    {
        $query = fn(): Builder => $this->candidates($table, $cutoff);

        if ($this->option('dry-run')) {
            $this->info("{$table}: ".$query()->count()." baris lebih tua dari {$cutoff->format('Y-m-d H:i:s')} akan dihapus.");

            return;
        }

        $batch = max(1, (int) $this->option('batch'));
        $total = 0;

        do {
            $ids = $query()->orderBy('id')->limit($batch)->pluck('id');
            $deleted = $ids->isEmpty() ? 0 : DB::table($table)->whereIn('id', $ids)->delete();
            $total += $deleted;
        } while ($deleted > 0);

        $this->info("{$table}: {$total} baris lebih tua dari {$cutoff->format('Y-m-d H:i:s')} dihapus.");
    }

    private function candidates(string $table, \DateTimeInterface $cutoff): Builder
    {
        $query = DB::table($table)->where('created_at', '<', $cutoff);

        // Dashboard membaca status terakhir per broker: jangan hapus baris terakhirnya.
        if ($table === 'broker_logs') {
            $query->whereNotIn('id', DB::table('broker_logs')
                ->selectRaw('MAX(id)')
                ->groupBy('broker_ip', 'broker_port'));
        }

        return $query;
    }
}
