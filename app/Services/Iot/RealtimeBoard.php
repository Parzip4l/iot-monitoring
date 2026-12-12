<?php

namespace App\Services\Iot;

use App\Models\General\Anomaly;
use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\General\SensorThreshold;
use App\Models\TrainManagement\TrainConfig;
use Illuminate\Support\Collection;

/**
 * Data halaman Monitoring Realtime: status & pembacaan terakhir tiap sensor,
 * dikelompokkan per kereta, plus ringkasan "apa yang perlu dicek sekarang".
 *
 * Status sensor:
 * - offline : tidak ada pesan dalam iot.online_window_minutes terakhir;
 * - no_data : online, belum ada pembacaan valid dalam rentang tersebut;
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

        $trains = $this->trains($rows, $trainId);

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
                // Waktu terakhir device mengirim pesan (sama dengan dasar status online/offline).
            'last_data_at'    => $rows->pluck('last_seen')->filter()->max(),
            ],
            'trains' => $trains,
        ];
    }

    /**
     * Susun per kereta -> per gerbong (urut nomor gerbong), mengikuti konfigurasi
     * train_cars supaya gerbong tanpa sensor tetap tampil di diagram kereta.
     */
    private function trains(Collection $rows, ?int $trainId): array
    {
        $configs = TrainConfig::query()
            ->with('cars:id,train_id,car_number,car_type')
            ->when($trainId, fn($q) => $q->whereKey($trainId))
            ->get(['id', 'name']);

        $trains = $configs->map(function (TrainConfig $train) use ($rows) {
            $devices = $rows->where('train_id', $train->id);

            $cars = $train->cars
                ->map(fn($car) => ['id' => $car->id, 'number' => $car->car_number, 'type' => $car->car_type])
                ->all();
            $known = collect($cars)->pluck('id')->all();

            // Device yang gerbongnya tidak ada di konfigurasi kereta ini tetap ditampilkan.
            foreach ($devices->reject(fn($d) => in_array($d['car_id'], $known, true))->groupBy(fn($d) => $d['car'] ?? '') as $number => $_) {
                $cars[] = ['id' => null, 'number' => $number === '' ? null : $number, 'type' => null];
            }

            $cars = collect($cars)
                ->map(function (array $car) use ($devices, $known) {
                    $inCar = $car['id'] !== null
                        ? $devices->where('car_id', $car['id'])
                        : $devices->filter(fn($d) => ! in_array($d['car_id'], $known, true) && (string) ($d['car'] ?? '') === (string) ($car['number'] ?? ''));

                    return [
                        'number'  => $car['number'],
                        'type'    => $car['type'],
                        'status'  => $this->worst($inCar),
                        'devices' => $this->clean($inCar),
                    ];
                })
                ->sortBy(fn($c) => ($c['number'] === null ? 'z' : 'a').str_pad((string) $c['number'], 6, '0', STR_PAD_LEFT), SORT_NATURAL)
                ->values()
                ->all();

            return ['id' => $train->id, 'name' => $train->name, 'status' => $this->worst($devices), 'cars' => $cars, 'devices' => $this->clean($devices)];
        });

        $orphans = $rows->whereNull('train_id');
        if (! $trainId && $orphans->isNotEmpty()) {
            $trains->push(['id' => null, 'name' => 'Tanpa kereta', 'status' => $this->worst($orphans),
                'cars' => [['number' => null, 'type' => null, 'status' => $this->worst($orphans), 'devices' => $this->clean($orphans)]],
                'devices' => $this->clean($orphans)]);
        }

        return $trains->sortBy('name', SORT_NATURAL)->values()->all();
    }

    /** Status terburuk dari sekumpulan sensor, null jika tidak ada sensor. */
    private function worst(Collection $devices): ?string
    {
        foreach (['alert', 'offline', 'no_data', 'normal'] as $status) {
            if ($devices->contains('status', $status)) {
                return $status;
            }
        }

        return null;
    }

    private function clean(Collection $devices): array
    {
        return $devices->sortBy('serial', SORT_NATURAL)->values()
            ->map(fn($r) => collect($r)->except(['train_id', 'train', 'car_id'])->all())
            ->all();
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
        $online = $device->isOnline();
        // Pesan yang ditolak tetap memperbarui last_seen_at. Jangan tampilkan
        // pengukuran lama sebagai pembacaan terkini setelah perangkat aktif lagi.
        if ($online && ! $log?->created_at?->gte(Device::onlineSince())) {
            $log = null;
        }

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

        $status = match (true) {
            ! $online => 'offline',
            ! collect($values)->contains(fn($v) => $v['value'] !== null) => 'no_data',
            $breaches !== [] => 'alert',
            default => 'normal',
        };

        return [
            'id'        => $device->id,
            'name'      => $device->name,
            'serial'    => $device->serial_number,
            'train_id'  => $device->train_id,
            'train'     => $device->train->name ?? 'Tanpa kereta',
            'car_id'    => $device->car_id,
            'car'       => $device->cars->car_number ?? null,
            'status'    => $status,
            'breaches'  => $online ? $breaches : [],
            'last_seen' => $device->last_seen_at?->toIso8601String(),
            'reading'   => [
                'at'     => $log?->created_at?->toIso8601String(),
                'values' => $values,
            ],
        ];
    }
}
