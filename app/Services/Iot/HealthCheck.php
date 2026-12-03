<?php

namespace App\Services\Iot;

use App\Models\General\MqttLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Pemeriksaan kesehatan sistem monitoring. Dipakai oleh /api/health dan iot:watchdog.
 */
class HealthCheck
{
    public const SCHEDULER_HEARTBEAT_KEY = 'iot:scheduler:heartbeat';

    /**
     * @return array{status: string, checks: array<string, array{ok: bool, detail: string}>}
     */
    public function run(): array
    {
        $checks = [
            'database'  => $this->database(),
            'scheduler' => $this->scheduler(),
            'data'      => $this->data(),
            'queue'     => $this->queue(),
            'config'    => $this->config(),
            'disk'      => $this->disk(),
        ];

        foreach ($this->subscribers() as $name => $check) {
            $checks[$name] = $check;
        }

        $ok = collect($checks)->every(fn($c) => $c['ok']);

        return ['status' => $ok ? 'ok' : 'degraded', 'checks' => $checks];
    }

    private function database(): array
    {
        try {
            DB::select('SELECT 1');

            return $this->pass('terhubung');
        } catch (Throwable $e) {
            return $this->fail('tidak bisa terhubung: '.$e->getMessage());
        }
    }

    private function scheduler(): array
    {
        $at = Cache::get(self::SCHEDULER_HEARTBEAT_KEY);
        if (! $at) {
            return $this->fail('belum pernah berjalan (cron `schedule:run` belum dipasang?)');
        }

        $age = Carbon::parse($at)->diffInSeconds(now(), true);
        $limit = config('iot.health.scheduler_stale_minutes', 3) * 60;

        return $age <= $limit
            ? $this->pass('heartbeat '.(int) $age.' detik lalu')
            : $this->fail('heartbeat terakhir '.(int) ($age / 60).' menit lalu');
    }

    private function data(): array
    {
        try {
            $last = MqttLog::max('created_at');
        } catch (Throwable) {
            return $this->fail('tidak bisa membaca mqtt_logs');
        }

        if (! $last) {
            return $this->pass('belum ada data sensor');
        }

        $ageMin = (int) Carbon::parse($last)->diffInMinutes(now(), true);
        $limit  = (int) config('iot.health.no_data_alert_minutes', 0);
        $detail = "data terakhir {$ageMin} menit lalu ({$last})";

        return ($limit <= 0 || $ageMin <= $limit) ? $this->pass($detail) : $this->fail($detail);
    }

    private function queue(): array
    {
        try {
            $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
            $pending = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        } catch (Throwable) {
            return $this->fail('tidak bisa membaca tabel queue');
        }

        $detail = "{$pending} job antri, {$failed} gagal (24 jam)";
        $limit  = (int) config('iot.health.failed_jobs_alert', 1);

        return ($limit <= 0 || $failed < $limit) ? $this->pass($detail) : $this->fail($detail);
    }

    private function config(): array
    {
        if (app()->isProduction() && config('app.debug')) {
            return $this->fail('APP_DEBUG=true di production (detail error terlihat publik)');
        }

        return $this->pass('env '.app()->environment());
    }

    private function disk(): array
    {
        $path  = config('iot.health.disk_path') ?: base_path();
        $total = @disk_total_space($path);
        $free  = @disk_free_space($path);

        if (! $total || $free === false) {
            return $this->pass("ukuran disk {$path} tidak terbaca");
        }

        $pct    = round($free / $total * 100, 1);
        $detail = sprintf('sisa %.1f GB dari %.1f GB (%s%%)', $free / 1073741824, $total / 1073741824, $pct);
        $limit  = (int) config('iot.health.disk_min_free_percent', 15);

        return ($limit <= 0 || $pct >= $limit) ? $this->pass($detail) : $this->fail($detail.", di bawah batas {$limit}%");
    }

    /** Satu check per subscriber MQTT bawaan yang pernah berjalan. */
    private function subscribers(): array
    {
        $result = [];
        $stale = (int) config('iot.health.subscriber_stale_seconds', 120);

        foreach (Cache::get('iot:subscribers', []) as $key) {
            $hb = Cache::get("iot:subscriber:{$key}");
            $name = "subscriber:{$key}";

            if (! $hb) {
                $result[$name] = $this->fail('tidak ada heartbeat');
                continue;
            }

            $age = (int) Carbon::parse($hb['at'])->diffInSeconds(now(), true);
            $detail = ($hb['connected'] ? 'terhubung' : 'TERPUTUS').", heartbeat {$age} detik lalu, "
                .count($hb['topics'] ?? []).' topic, '.($hb['stored'] ?? 0).' pesan tersimpan';

            $result[$name] = ($hb['connected'] && $age <= $stale) ? $this->pass($detail) : $this->fail($detail);
        }

        return $result;
    }

    private function pass(string $detail): array
    {
        return ['ok' => true, 'detail' => $detail];
    }

    private function fail(string $detail): array
    {
        return ['ok' => false, 'detail' => $detail];
    }
}
