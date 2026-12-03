<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ringkasan per jam per device. Diisi `php artisan iot:rollup` (terjadwal tiap 5 menit).
 * Analytics rentang panjang membaca tabel ini (±24 baris/device/hari) daripada mqtt_logs.
 * Tidak terpengaruh retensi mqtt_logs, jadi tren jangka panjang tetap tersedia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sensor_rollups_hourly', function (Blueprint $table) {
            $table->id();
            $table->string('device_id');          // serial_number, sama seperti mqtt_logs.device_id
            $table->timestamp('bucket');          // awal jam (waktu server)
            $table->unsignedInteger('samples');
            foreach (['temperature', 'humidity', 'noise', 'voltage'] as $s) {
                $table->float("{$s}_avg")->nullable();
                $table->float("{$s}_min")->nullable();
                $table->float("{$s}_max")->nullable();
            }
            $table->timestamps();

            $table->unique(['device_id', 'bucket']);
            $table->index('bucket');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensor_rollups_hourly');
    }
};
