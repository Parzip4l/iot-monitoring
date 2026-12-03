<?php

namespace App\Http\Controllers\Log;

use App\Http\Controllers\Controller;
use App\Models\General\Anomaly;
use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\TrainManagement\TrainConfig;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    /** Ukuran bucket (detik) yang dipakai saat data perlu dirata-rata. */
    private const BUCKETS = [60, 300, 900, 1800, 3600, 10800, 21600, 43200, 86400];

    /** Rentang default jika tanggal tidak diisi. */
    private const DEFAULT_DAYS = 7;

    public function index()
    {
        // Bisa juga ambil device list untuk filter dropdown
        $devices = Device::all();
        $trains = TrainConfig::all();
        return view('pages.dashboard.analytics', compact('devices','trains'));
    }

    public function getData(Request $request)
    {
        $request->validate([
            'train_id' => 'nullable|integer',
            'start'    => 'nullable|date',
            'end'      => 'nullable|date',
        ]);

        // Semua filter waktu memakai created_at (waktu server, ter-index).
        $end   = $request->filled('end') ? Carbon::parse($request->end)->endOfDay() : now();
        $start = $request->filled('start')
            ? Carbon::parse($request->start)->startOfDay()
            : $end->copy()->subDays(self::DEFAULT_DAYS)->startOfDay();

        // Device dalam cakupan: per kereta, atau semua jika "Semua" dipilih
        // (sebelumnya "Semua" selalu menghasilkan data kosong).
        $devices = Device::query()
            ->when($request->filled('train_id'), fn($q) => $q->where('train_id', $request->train_id))
            ->get(['id', 'serial_number']);

        $useRollup = $start->diffInDays($end) >= config('iot.rollup_min_days', 2);

        if ($useRollup) {
            // Rentang panjang: baca ringkasan per jam, bukan memindai mqtt_logs.
            [$kpi, $logs, $bucketSeconds] = $this->fromRollup($devices->pluck('serial_number'), $devices->count(), $start, $end);

            // Rollup belum terisi (mis. backfill belum dijalankan): pakai data mentah.
            $useRollup = (int) $kpi->total > 0;
        }

        if (! $useRollup) {
            $logQuery = MqttLog::query()
                ->whereIn('device_id', $devices->pluck('serial_number'))
                ->whereBetween('created_at', [$start, $end]);

            // KPI dihitung di database, bukan dengan memuat semua baris ke PHP.
            $kpi = $logQuery->clone()
                ->selectRaw('COUNT(*) AS total, AVG(temperature) AS t, AVG(humidity) AS h, AVG(noise) AS n')
                ->first();

            [$logs, $bucketSeconds] = $this->chartRows($logQuery, (int) $kpi->total, $devices->count(), $start, $end);
        }

        // Anomali: hitungan & persentase per sensor dihitung di database.
        $anomalyQuery = Anomaly::query()
            ->whereIn('device_id', $devices->pluck('id'))
            ->whereBetween('created_at', [$start, $end]);

        $anomalyCount = $anomalyQuery->clone()->count();
        $bySensor = $anomalyQuery->clone()
            ->where('type', Anomaly::TYPE_THRESHOLD)
            ->groupBy('sensor_type')
            ->selectRaw('sensor_type, COUNT(*) AS c')
            ->pluck('c', 'sensor_type');
        $thresholdTotal = $bySensor->sum();

        $anomalyPieData = [];
        foreach (['temperature', 'humidity', 'noise'] as $cat) {
            $anomalyPieData[$cat] = $thresholdTotal > 0 ? round(($bySensor[$cat] ?? 0) / $thresholdTotal * 100, 2) : 0;
        }

        return response()->json([
            'avg_temperature' => round((float) $kpi->t, 2),
            'avg_humidity'    => round((float) $kpi->h, 2),
            'avg_noise'       => round((float) $kpi->n, 2),
            'anomaly_count'   => $anomalyCount,
            'anomaly_pie'     => $anomalyPieData,
            'logs'            => $logs,
            'total_points'    => (int) $kpi->total,
            // null = data mentah; angka = data dirata-rata per N detik
            'bucket_seconds'  => $bucketSeconds,
            'source'          => $useRollup ? 'rollup' : 'raw',
            'range'           => ['start' => $start->toDateTimeString(), 'end' => $end->toDateTimeString()],
        ]);
    }

    /**
     * Baris untuk grafik & tabel. Jika titik data lebih dari batas, dirata-rata per bucket waktu per device.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: int|null}
     */
    private function chartRows($logQuery, int $total, int $deviceCount, Carbon $start, Carbon $end): array
    {
        $maxPoints = max(100, (int) config('iot.analytics_max_points', 2000));

        $format = fn($row, $time) => [
            'timestamp'   => Carbon::parse($time)->format('Y-m-d H:i:s'),
            'temperature' => $row->temperature !== null ? round((float) $row->temperature, 2) : null,
            'humidity'    => $row->humidity !== null ? round((float) $row->humidity, 2) : null,
            'noise'       => $row->noise !== null ? round((float) $row->noise, 2) : null,
            'device'      => ['serial_number' => $row->device_id],
        ];

        if ($total <= $maxPoints) {
            $rows = $logQuery->clone()
                ->orderBy('created_at')
                ->get(['device_id', 'temperature', 'humidity', 'noise', 'created_at'])
                ->map(fn($r) => $format($r, $r->created_at));

            return [$rows, null];
        }

        $bucket = $this->pickBucket($deviceCount, $start, $end, 60);

        // Pembulatan waktu ke awal bucket, tetap bertipe timestamp (tanpa timezone).
        $bucketExpr = "(TIMESTAMP '1970-01-01' + FLOOR(EXTRACT(EPOCH FROM created_at) / {$bucket}) * {$bucket} * INTERVAL '1 second')";

        $rows = $logQuery->clone()
            ->selectRaw("device_id, {$bucketExpr} AS bucket, AVG(temperature) AS temperature, AVG(humidity) AS humidity, AVG(noise) AS noise")
            ->groupBy('device_id', DB::raw($bucketExpr))
            ->orderBy('bucket')
            ->get()
            ->map(fn($r) => $format($r, $r->bucket));

        return [$rows, $bucket];
    }

    /**
     * KPI & baris grafik dari sensor_rollups_hourly (rata-rata tertimbang jumlah sampel).
     *
     * @return array{0: object, 1: \Illuminate\Support\Collection, 2: int}
     */
    private function fromRollup($serials, int $deviceCount, Carbon $start, Carbon $end): array
    {
        $base = DB::table('sensor_rollups_hourly')
            ->whereIn('device_id', $serials)
            ->whereBetween('bucket', [$start->copy()->startOfHour(), $end]);

        $weighted = fn($col) => "SUM({$col}_avg * samples) / NULLIF(SUM(samples), 0)";

        $kpi = $base->clone()
            ->selectRaw("COALESCE(SUM(samples), 0) AS total, {$weighted('temperature')} AS t, {$weighted('humidity')} AS h, {$weighted('noise')} AS n")
            ->first();

        $bucket = $this->pickBucket($deviceCount, $start, $end, 3600);
        $bucketExpr = "(TIMESTAMP '1970-01-01' + FLOOR(EXTRACT(EPOCH FROM bucket) / {$bucket}) * {$bucket} * INTERVAL '1 second')";

        $rows = $base->clone()
            ->selectRaw("device_id, {$bucketExpr} AS b, {$weighted('temperature')} AS temperature, {$weighted('humidity')} AS humidity, {$weighted('noise')} AS noise")
            ->groupBy('device_id', DB::raw($bucketExpr))
            ->orderBy('b')
            ->get()
            ->map(fn($r) => [
                'timestamp'   => Carbon::parse($r->b)->format('Y-m-d H:i:s'),
                'temperature' => $r->temperature !== null ? round((float) $r->temperature, 2) : null,
                'humidity'    => $r->humidity !== null ? round((float) $r->humidity, 2) : null,
                'noise'       => $r->noise !== null ? round((float) $r->noise, 2) : null,
                'device'      => ['serial_number' => $r->device_id],
            ]);

        return [$kpi, $rows, $bucket];
    }

    /** Bucket terkecil (>= $minimum) yang membuat jumlah titik <= batas. */
    private function pickBucket(int $deviceCount, Carbon $start, Carbon $end, int $minimum): int
    {
        $maxPoints = max(100, (int) config('iot.analytics_max_points', 2000));
        $span      = max(1, $end->getTimestamp() - $start->getTimestamp());
        $needed    = max($minimum, (int) ceil($span * max(1, $deviceCount) / $maxPoints));

        return collect(self::BUCKETS)->first(fn($b) => $b >= $needed) ?? (int) (ceil($needed / 86400) * 86400);
    }
}
