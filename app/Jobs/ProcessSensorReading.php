<?php

namespace App\Jobs;

use App\Events\MonitoringUpdated;
use App\Models\General\Anomaly;
use App\Models\General\Device;
use App\Models\General\SensorThreshold;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Cek threshold untuk satu pembacaan sensor dan catat anomali.
 *
 * Dijalankan lewat queue supaya endpoint ingest cepat merespons.
 * Dengan QUEUE_CONNECTION=sync job tetap berjalan langsung (perilaku lama).
 */
class ProcessSensorReading implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [5, 30];

    /**
     * @param array{temperature: float, humidity: float, noise?: float, voltage?: float} $values
     */
    public function __construct(
        public int $mqttLogId,
        public int $deviceId,
        public array $values,
    ) {}

    public function handle(): void
    {
        $thresholds = SensorThreshold::forDevice($this->deviceId);

        foreach ($this->values as $type => $value) {
            $threshold = $thresholds->get($type);
            if (! $threshold) {
                continue;
            }

            $belowMin = $threshold->min_value !== null && $value < (float) $threshold->min_value;
            $aboveMax = $threshold->max_value !== null && $value > (float) $threshold->max_value;

            if (! $belowMin && ! $aboveMax) {
                continue;
            }

            // firstOrCreate: aman jika job di-retry (tidak membuat anomali ganda).
            $anomaly = Anomaly::firstOrCreate(
                [
                    'mqtt_log_id' => $this->mqttLogId,
                    'sensor_type' => $type,
                ],
                [
                    'device_id'   => $this->deviceId,
                    'type'        => Anomaly::TYPE_THRESHOLD,
                    'value'       => $value,
                    'min_value'   => $threshold->min_value,
                    'max_value'   => $threshold->max_value,
                ],
            );

            if ($anomaly->wasRecentlyCreated) {
                $device = Device::find($this->deviceId, ['id', 'serial_number', 'train_id']);
                MonitoringUpdated::dispatchIfEnabled(MonitoringUpdated::ALERT, $device?->train_id, $device?->serial_number);
            }
        }
    }
}
