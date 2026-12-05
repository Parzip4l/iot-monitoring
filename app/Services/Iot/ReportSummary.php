<?php

namespace App\Services\Iot;

use App\Models\General\Anomaly;
use App\Models\General\Device;
use App\Models\General\SensorThreshold;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan eksekutif untuk laporan harian/bulanan.
 *
 * Sumber nilai sensor: sensor_rollups_hourly (permanen, diperbarui tiap 5 menit),
 * sehingga laporan bulan lama tetap tersedia walau data mentah sudah dipangkas.
 */
class ReportSummary
{
    public const SENSORS = ['temperature', 'humidity', 'noise', 'voltage'];

    /**
     * @param string $step 'hour' (laporan harian) atau 'day' (laporan bulanan)
     */
    public function build(Carbon $start, Carbon $end, string $step): array
    {
        $devices = Device::with(['train:id,name', 'cars:id,car_number'])->get(['id', 'name', 'serial_number', 'train_id', 'car_id', 'last_seen_at']);
        $length  = $start->diffInSeconds($end);
        $prev    = [$start->copy()->subSeconds($length), $start->copy()];

        $current  = $this->totals($start, $end);
        $previous = $this->totals(...$prev);

        $perDevice = $this->perDevice($start, $end);
        $anomalies = $this->anomalyCounts($devices, $start, $end);

        return [
            'period'    => ['start' => $start->toDateTimeString(), 'end' => $end->toDateTimeString(), 'step' => $step],
            'devices'   => ['total' => $devices->count(), 'active' => $perDevice->where('samples', '>', 0)->count(),
                            'active_prev' => $this->activeCount(...$prev)],
            'readings'  => ['current' => $current['samples'], 'previous' => $previous['samples']],
            'metrics'   => collect(self::SENSORS)->mapWithKeys(fn($s) => [$s => [
                'avg' => $current[$s]['avg'], 'min' => $current[$s]['min'], 'max' => $current[$s]['max'],
                'avg_prev' => $previous[$s]['avg'],
            ]])->all(),
            'anomalies' => [
                'threshold'      => $anomalies['threshold'],
                'offline'        => $anomalies['offline'],
                'total'          => $anomalies['threshold'] + $anomalies['offline'],
                'total_prev'     => Anomaly::whereBetween('created_at', $prev)->count(),
                'by_sensor'      => $anomalies['by_sensor'],
                'series'         => $this->anomalySeries($start, $end, $step),
                'top_devices'    => $this->topDevices($devices, $anomalies['per_device'], $perDevice),
                'latest'         => $this->latestAnomalies($start, $end),
            ],
            'series'     => $this->series($start, $end, $step),
            'trains'     => $this->trains($devices, $perDevice, $anomalies['per_device']),
            'thresholds' => $this->commonThresholds($devices->pluck('id')),
        ];
    }

    /** Rata-rata tertimbang (jumlah sampel) + min/maks per sensor untuk satu rentang. */
    private function totals(Carbon $start, Carbon $end): array
    {
        $select = ['COALESCE(SUM(samples), 0) AS samples'];
        foreach (self::SENSORS as $s) {
            $select[] = "SUM({$s}_avg * samples) / NULLIF(SUM(CASE WHEN {$s}_avg IS NOT NULL THEN samples END), 0) AS {$s}_avg, MIN({$s}_min) AS {$s}_min, MAX({$s}_max) AS {$s}_max";
        }

        $row = DB::table('sensor_rollups_hourly')
            ->where('bucket', '>=', $start)->where('bucket', '<', $end)
            ->selectRaw(implode(', ', $select))
            ->first();

        $out = ['samples' => (int) $row->samples];
        foreach (self::SENSORS as $s) {
            $out[$s] = ['avg' => $this->num($row->{"{$s}_avg"}), 'min' => $this->num($row->{"{$s}_min"}), 'max' => $this->num($row->{"{$s}_max"})];
        }

        return $out;
    }

    private function activeCount(Carbon $start, Carbon $end): int
    {
        return (int) DB::table('sensor_rollups_hourly')
            ->where('bucket', '>=', $start)->where('bucket', '<', $end)
            ->where('samples', '>', 0)
            ->distinct()->count('device_id');
    }

    /** Per serial: jumlah sampel dan rata-rata tiap sensor. */
    private function perDevice(Carbon $start, Carbon $end): Collection
    {
        $select = ['device_id', 'SUM(samples) AS samples'];
        foreach (self::SENSORS as $s) {
            $select[] = "SUM({$s}_avg * samples) / NULLIF(SUM(CASE WHEN {$s}_avg IS NOT NULL THEN samples END), 0) AS {$s}";
        }

        return DB::table('sensor_rollups_hourly')
            ->where('bucket', '>=', $start)->where('bucket', '<', $end)
            ->groupBy('device_id')
            ->selectRaw(implode(', ', $select))
            ->get()
            ->keyBy('device_id');
    }

    /** Rata-rata + min/maks seluruh sensor per jam/hari, termasuk slot kosong (null). */
    private function series(Carbon $start, Carbon $end, string $step): array
    {
        $select = ["date_trunc('{$step}', bucket) AS t"];
        foreach (self::SENSORS as $s) {
            $select[] = "SUM({$s}_avg * samples) / NULLIF(SUM(CASE WHEN {$s}_avg IS NOT NULL THEN samples END), 0) AS {$s}_avg, MIN({$s}_min) AS {$s}_min, MAX({$s}_max) AS {$s}_max";
        }

        $rows = DB::table('sensor_rollups_hourly')
            ->where('bucket', '>=', $start)->where('bucket', '<', $end)
            ->groupByRaw("date_trunc('{$step}', bucket)")
            ->selectRaw(implode(', ', $select))
            ->get()
            ->keyBy(fn($r) => Carbon::parse($r->t)->format('Y-m-d H:i'));

        return collect(CarbonPeriod::create($start, "1 {$step}", $end->copy()->subSecond()))
            ->map(function (Carbon $t) use ($rows) {
                $r = $rows->get($t->format('Y-m-d H:i'));
                $point = ['t' => $t->format('Y-m-d H:i:s')];
                foreach (self::SENSORS as $s) {
                    $point[$s] = $r ? ['avg' => $this->num($r->{"{$s}_avg"}), 'min' => $this->num($r->{"{$s}_min"}), 'max' => $this->num($r->{"{$s}_max"})] : null;
                }

                return $point;
            })
            ->values()
            ->all();
    }

    private function anomalyCounts(Collection $devices, Carbon $start, Carbon $end): array
    {
        $rows = Anomaly::query()
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('device_id', 'type', 'sensor_type')
            ->selectRaw('device_id, type, sensor_type, COUNT(*) AS c')
            ->get();

        $threshold = $rows->where('type', Anomaly::TYPE_THRESHOLD);

        return [
            'threshold'  => (int) $threshold->sum('c'),
            'offline'    => (int) $rows->where('type', Anomaly::TYPE_OFFLINE)->sum('c'),
            'by_sensor'  => collect(self::SENSORS)->mapWithKeys(fn($s) => [$s => (int) $threshold->where('sensor_type', $s)->sum('c')])->all(),
            'per_device' => $rows->groupBy('device_id')->map(fn($g) => [
                'threshold' => (int) $g->where('type', Anomaly::TYPE_THRESHOLD)->sum('c'),
                'offline'   => (int) $g->where('type', Anomaly::TYPE_OFFLINE)->sum('c'),
            ]),
        ];
    }

    private function anomalySeries(Carbon $start, Carbon $end, string $step): array
    {
        $rows = Anomaly::query()
            ->whereBetween('created_at', [$start, $end])
            ->groupByRaw("date_trunc('{$step}', created_at), type")
            ->selectRaw("date_trunc('{$step}', created_at) AS t, type, COUNT(*) AS c")
            ->get()
            ->groupBy(fn($r) => Carbon::parse($r->t)->format('Y-m-d H:i'));

        return collect(CarbonPeriod::create($start, "1 {$step}", $end->copy()->subSecond()))
            ->map(function (Carbon $t) use ($rows) {
                $g = $rows->get($t->format('Y-m-d H:i'), collect());

                return [
                    't'         => $t->format('Y-m-d H:i:s'),
                    'threshold' => (int) $g->where('type', Anomaly::TYPE_THRESHOLD)->sum('c'),
                    'offline'   => (int) $g->where('type', Anomaly::TYPE_OFFLINE)->sum('c'),
                ];
            })
            ->values()
            ->all();
    }

    private function topDevices(Collection $devices, Collection $perDevice, Collection $stats): array
    {
        return $devices
            ->map(function (Device $d) use ($perDevice, $stats) {
                $a = $perDevice->get($d->id, ['threshold' => 0, 'offline' => 0]);

                return [
                    'serial'    => $d->serial_number,
                    'place'     => $this->place($d),
                    'threshold' => $a['threshold'],
                    'offline'   => $a['offline'],
                    'samples'   => (int) ($stats->get($d->serial_number)->samples ?? 0),
                ];
            })
            ->filter(fn($r) => $r['threshold'] + $r['offline'] > 0)
            ->sortByDesc(fn($r) => [$r['threshold'] + $r['offline'], $r['threshold']])
            ->take(5)
            ->values()
            ->all();
    }

    private function latestAnomalies(Carbon $start, Carbon $end): array
    {
        return Anomaly::with(['device.train:id,name', 'device.cars:id,car_number'])
            ->whereBetween('created_at', [$start, $end])
            ->latest('id')
            ->take(6)
            ->get()
            ->map(fn(Anomaly $a) => [
                'at'      => $a->created_at->toIso8601String(),
                'type'    => $a->type === Anomaly::TYPE_OFFLINE ? 'offline' : 'threshold',
                'place'   => $a->device ? $this->place($a->device) : '-',
                'message' => $a->displayMessage(),
            ])
            ->all();
    }

    /** Per kereta: sensor aktif, rata-rata tiap nilai, dan jumlah anomali. */
    private function trains(Collection $devices, Collection $stats, Collection $perDevice): array
    {
        return $devices
            ->groupBy(fn(Device $d) => $d->train->name ?? 'Tanpa kereta')
            ->map(function (Collection $group, string $name) use ($stats, $perDevice) {
                $rows = $group->map(fn(Device $d) => $stats->get($d->serial_number))->filter();
                $weighted = function (string $s) use ($rows) {
                    $n = $rows->sum(fn($r) => $r->{$s} !== null ? (int) $r->samples : 0);

                    return $n ? $this->num($rows->sum(fn($r) => $r->{$s} !== null ? (float) $r->{$s} * (int) $r->samples : 0) / $n) : null;
                };

                return [
                    'name'      => $name,
                    'sensors'   => $group->count(),
                    'active'    => $rows->where('samples', '>', 0)->count(),
                    'temperature' => $weighted('temperature'),
                    'humidity'  => $weighted('humidity'),
                    'noise'     => $weighted('noise'),
                    'voltage'   => $weighted('voltage'),
                    'threshold' => (int) $group->sum(fn($d) => $perDevice->get($d->id)['threshold'] ?? 0),
                    'offline'   => (int) $group->sum(fn($d) => $perDevice->get($d->id)['offline'] ?? 0),
                ];
            })
            ->sortBy('name', SORT_NATURAL)
            ->values()
            ->all();
    }

    /** Batas per sensor bila sama untuk semua device yang memilikinya; null jika berbeda. */
    private function commonThresholds(Collection $deviceIds): array
    {
        $rows = SensorThreshold::whereIn('device_id', $deviceIds->map(fn($id) => (string) $id))->get(['sensor_type', 'min_value', 'max_value']);

        return collect(self::SENSORS)->mapWithKeys(function ($sensor) use ($rows) {
            $set = $rows->where('sensor_type', $sensor)
                ->map(fn($r) => ['min' => $r->min_value !== null ? (float) $r->min_value : null, 'max' => $r->max_value !== null ? (float) $r->max_value : null])
                ->unique(fn($v) => json_encode($v));

            return [$sensor => $set->count() === 1 ? $set->first() : null];
        })->all();
    }

    private function place(Device $d): string
    {
        return ($d->train->name ?? 'Tanpa kereta').($d->cars?->car_number ? ' · Gerbong '.$d->cars->car_number : '');
    }

    private function num($v): ?float
    {
        return $v === null ? null : round((float) $v, 2);
    }
}
