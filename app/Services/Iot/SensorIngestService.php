<?php

namespace App\Services\Iot;

use App\Events\MonitoringUpdated;
use App\Jobs\ProcessSensorReading;
use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\General\MqttSetting;
use App\Support\Iot\SensorPayload;
use Illuminate\Support\Facades\Log;

/**
 * Satu jalur ingest untuk semua sumber data sensor:
 * endpoint HTTP (/api/mqtt/store) dan subscriber MQTT bawaan (iot:mqtt-subscribe).
 */
class SensorIngestService
{
    public function ingest(string $topic, string $payload): IngestResult
    {
        $reading = SensorPayload::parse($payload);
        if (! $reading) {
            return IngestResult::invalidFormat();
        }

        $device = $this->resolveDevice($topic, $reading->serial);
        if (! $device) {
            return IngestResult::unknownDevice();
        }

        // Device terbukti hidup (mengirim data) meskipun nilai sensornya mungkin rusak.
        $now = now();
        Device::whereKey($device->id)->update(['last_seen_at' => $now, 'status' => 'online']);

        if (! $reading->isValid()) {
            Log::warning('Payload sensor ditolak', [
                'device'  => $device->serial_number,
                'errors'  => $reading->errors,
                'payload' => $payload,
            ]);

            return IngestResult::invalidValues($reading->errors);
        }

        $log = MqttLog::create([
            'topic'         => $topic,
            'payload'       => $payload,
            'device_id'     => $device->serial_number,
            'temperature'   => $reading->temperature,
            'humidity'      => $reading->humidity,
            'noise'         => $reading->noiseDb,
            'voltage'       => $reading->voltage,
            // Waktu menurut device (null jika jam device tidak valid).
            // Waktu acuan untuk semua fitur adalah created_at (waktu server).
            'timestamp'     => $reading->deviceTimestamp,
            'last_saved_at' => $now,
        ]);

        // Cek threshold & catat anomali di queue (langsung jalan jika QUEUE_CONNECTION=sync).
        ProcessSensorReading::dispatch($log->id, $device->id, $reading->sensorValues());

        MonitoringUpdated::dispatchIfEnabled(MonitoringUpdated::READING, $device->train_id, $device->serial_number);

        return IngestResult::stored($log);
    }

    /**
     * Cari device untuk satu pembacaan.
     *
     * Firmware memakai nama sensor yang sama di setiap kereta ("train1-1" ada di
     * sensor/lrt1, sensor/lrt2, ...). Identitas unik = topic + nama sensor:
     * 1. serial "<segmen terakhir topic>:<nama>", mis. "lrt6:train1-1";
     * 2. serial "<nama>" dengan topic kosong, topic perangkat yang sesuai,
     *    atau langganan MQTT yang terikat langsung ke perangkat tersebut.
     */
    public function resolveDevice(string $topic, string $serial): ?Device
    {
        $columns = ['id', 'serial_number', 'train_id', 'topic'];
        $segment = trim((string) strrchr('/'.trim($topic, '/'), '/'), '/');

        if ($segment !== '' && ! str_contains($serial, ':')) {
            $device = Device::where('serial_number', "{$segment}:{$serial}")->first($columns);
            if ($device) {
                return $device;
            }
        }

        $device = Device::where('serial_number', $serial)->first($columns);
        if (! $device || blank($device->topic) || trim($device->topic, '/') === trim($topic, '/')) {
            return $device;
        }

        // Subscriber Node memakai mqtt_settings.topic yang bisa berbeda dari devices.topic.
        $subscribed = MqttSetting::where('device_id', (string) $device->id)
            ->where('topic', $topic)
            ->exists();

        return $subscribed ? $device : null;
    }
}
