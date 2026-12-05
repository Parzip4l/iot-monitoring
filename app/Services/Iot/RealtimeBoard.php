<?php

namespace App\Services\Iot;

use App\Models\General\Anomaly;
use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\General\SensorThreshold;
use Illuminate\Support\Collection;

/**
 * Data halaman Monitoring Realtime: status & pembacaan terakhir tiap sensor,
 * dikelompokkan per kereta, plus ringkasan "apa yang perlu dicek sekarang".
 *
 * Status sensor:
 * - offline : tidak ada data dalam iot.online_window_minutes terakhir;
 * - alert   : online, ada nilai di luar batas (threshold) device itu;
 * - normal  : online, semua nilai dalam batas.
 */
class RealtimeBoard
{
    public const SENSORS = ['temperature', 'humidity', 'noise', 'voltage'];

    public function build(?int $trainId = null): array
    {
        $devices = Device::query()
            ->with(['train:id,name', 'cars:id,car_number'])
            ->when($trainId, fn($q) => $q->where('train_id', $trainId))
            ->get(['id', 'name', 'serial_number', 'train_id', 'car_id', 'last_seen_at']);

        $latest     = $this->latestReadings($devices->pluck('serial_number'));
        $thresholds = SensorThreshold::whereIn('device_id', $devices->pluck('id')->map(fn($id) => (string) $id))
            ->get()
            ->groupBy('device_id');

        $rows = $devices->map(fn(Device $d) => $this->row($d, $latest->get($d->serial_number), $thresholds->get((string) $d->id, collect())));

        $trains = $rows->groupBy('train_id')->map(fn(Collection $items) => [
            'id'      => $items->first()['train_id'],
            'name'    => $items->first()['train'],
            'devices' => $items->sortBy([['car', 'asc'], ['serial', 'asc']])->values()->map(fn($r) => collect($r)->except(['train_id', 'train'])->all())->all(),
        ])->sortBy('name', SORT_NATURAL)->values();

        $anomalies = Anomaly::query()
            ->where('created_at', '>=', today())
            ->when($trainId, fn($q) => $q->whereIn('device_id', $devices->pluck('id')))
            ->count();

        return [
            'generated_at' => now()->toIso8601String(),
            'summary'      => [
                'total'           => $rows->count(),
                'online'          => $rows->where('status', '!=', 'offline')->count(),
                'offline'         => $rows->where('status', 'offline')->count(),
                'alert'           => $rows->where('status', 'alert')->count(),
                'anomalies_today' => $anomalies,
                'last_data_at'    => $rows->pluck('reading.at')->filter()->max(),
            ],
            'trains' => $trains->all(),
        ];
    }

    /** Pembacaan terakhir per serial (memakai index mqtt_logs(device_id, id)). */
    private function latestReadings(Collection $serials): Collection
    {
        if ($serials->isEmpty()) {
            return collect();
        }

        return MqttLog::query()
            ->whereIn('id', MqttLog::query()->selectRaw('MAX(id)')->whereIn('device_id', $serials)->groupBy('device_id'))
            ->get(['device_id', 'temperature', 'humidity', 'noise', 'voltage', 'created_at'])
            ->keyBy('device_id');
    }

    private function row(Device $device, ?MqttLog $log, Collection $limits): array
    {
        $values = [];
        $breaches = [];

        foreach (self::SENSORS as $sensor) {
            $value = $log?->{$sensor};
            $limit = $limits->firstWhere('sensor_type', $sensor);
            $min = $limit?->min_value !== null ? (float) $limit->min_value : null;
            $max = $limit?->max_value !== null ? (float) $limit->max_value : null;

            $out = $value !== null && (($min !== null && $value < $min) || ($max !== null && $value > $max));
            if ($out) {
                $breaches[] = $sensor;
            }

            $values[$sensor] = [
                'value' => $value !== null ? round((float) $value, 1) : null,
                'min'   => $min,
                'max'   => $max,
                'out'   => $out,
            ];
        }

        $online = $device->isOnline();

        return [
            'id'        => $device->id,
            'name'      => $device->name,
            'serial'    => $device->serial_number,
            'train_id'  => $device->train_id,
            'train'     => $device->train->name ?? 'Tanpa kereta',
            'car'       => $device->cars->car_number ?? null,
            'status'    => ! $online ? 'offline' : ($breaches ? 'alert' : 'normal'),
            'breaches'  => $online ? $breaches : [],
            'last_seen' => $device->last_seen_at?->toIso8601String(),
            'reading'   => [
                'at'     => $log?->created_at?->toIso8601String(),
                'values' => $values,
            ],
        ];
    }
}
