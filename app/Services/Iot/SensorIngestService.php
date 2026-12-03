<?php

namespace App\Services\Iot;

use App\Events\MonitoringUpdated;
use App\Jobs\ProcessSensorReading;
use App\Models\General\Device;
use App\Models\General\MqttLog;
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

        $device = Device::where('serial_number', $reading->serial)->first(['id', 'serial_number', 'train_id']);
        if (! $device) {
            return IngestResult::unknownDevice();
        }

        // Device terbukti hidup (mengirim data) meskipun nilai sensornya mungkin rusak.
        $now = now();
        Device::whereKey($device->id)->update(['last_seen_at' => $now, 'status' => 'online']);

        if (! $reading->isValid()) {
            Log::warning('Payload sensor ditolak', [
                'device'  => $reading->serial,
                'errors'  => $reading->errors,
                'payload' => $payload,
            ]);

            return IngestResult::invalidValues($reading->errors);
        }

        $log = MqttLog::create([
            'topic'         => $topic,
            'payload'       => $payload,
            'device_id'     => $reading->serial,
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
}
