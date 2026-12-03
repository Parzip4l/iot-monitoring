<?php

namespace App\Console\Commands;

use App\Events\MonitoringUpdated;
use App\Models\General\Anomaly;
use App\Models\General\Device;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Tandai device yang berhenti mengirim data sebagai offline dan catat anomali
 * "offline" SATU kali per kejadian (saat status berubah online -> offline).
 */
class CheckOfflineDevices extends Command
{
    protected $signature = 'iot:check-offline';

    protected $description = 'Tandai device yang tidak mengirim data sebagai offline dan buat notifikasi';

    public function handle(): int
    {
        $count = 0;

        Device::query()
            ->where('status', 'online')
            ->offline()
            ->lazyById(500)   // aman walau status berubah selama iterasi
            ->each(function (Device $device) use (&$count) {
                DB::transaction(function () use ($device) {
                    // Update bersyarat: jika ada proses lain yang sudah mengubah status, lewati.
                    $updated = Device::whereKey($device->id)
                        ->where('status', 'online')
                        ->offline()
                        ->update(['status' => 'offline']);

                    if ($updated === 0) {
                        return;
                    }

                    $since = $device->last_seen_at?->format('d M Y H:i') ?? 'belum pernah';

                    Anomaly::create([
                        'device_id' => $device->id,
                        'type'      => Anomaly::TYPE_OFFLINE,
                        'message'   => "Device {$device->serial_number} offline (data terakhir: {$since})",
                    ]);

                    MonitoringUpdated::dispatchIfEnabled(MonitoringUpdated::ALERT, $device->train_id, $device->serial_number);
                });

                $count++;
            });

        $this->info("{$count} device ditandai offline.");

        return self::SUCCESS;
    }
}
