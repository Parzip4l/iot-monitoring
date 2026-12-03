<?php

namespace App\Console\Commands;

use App\Services\Iot\HealthCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Jalankan health check dan kirim notifikasi HANYA saat status berubah
 * (masalah baru muncul / sudah pulih), supaya tidak spam.
 * Notifikasi: log level critical + webhook opsional (IOT_ALERT_WEBHOOK_URL).
 */
class Watchdog extends Command
{
    protected $signature = 'iot:watchdog';

    protected $description = 'Pantau kesehatan sistem dan kirim notifikasi saat ada masalah/pulih';

    private const STATE_KEY = 'iot:watchdog:failing';

    public function handle(HealthCheck $health): int
    {
        $report  = $health->run();
        $failing = collect($report['checks'])->reject(fn($c) => $c['ok'])->map(fn($c) => $c['detail'])->all();
        $before  = Cache::get(self::STATE_KEY, []);

        $new       = array_diff_key($failing, $before);
        $recovered = array_diff_key($before, $failing);

        foreach ($new as $name => $detail) {
            Log::critical("[IoT watchdog] MASALAH {$name}: {$detail}");
            $this->notify("🔴 IoT Monitoring — masalah pada *{$name}*: {$detail}");
        }

        foreach ($recovered as $name => $detail) {
            Log::info("[IoT watchdog] PULIH {$name}");
            $this->notify("🟢 IoT Monitoring — *{$name}* sudah normal kembali");
        }

        Cache::forever(self::STATE_KEY, $failing);

        $this->info("Status: {$report['status']}".($failing ? ' — '.implode(', ', array_keys($failing)) : ''));

        return self::SUCCESS;
    }

    private function notify(string $text): void
    {
        $url = config('iot.health.alert_webhook_url');
        if (! $url) {
            return;
        }

        try {
            Http::timeout(5)->post($url, ['text' => $text]);
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim webhook watchdog: '.$e->getMessage());
        }
    }
}
