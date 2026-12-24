<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hasil penimbangan kereta kosong di depo (topic sensor/weight).
 * Sengaja terpisah dari mqtt_logs: bukan data operasional, tidak ikut retensi,
 * anomali, status online, maupun laporan harian/bulanan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weight_measurements', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 100);
            $table->timestamp('measured_at');       // waktu alat, atau waktu terima jika jam alat tidak valid
            $table->json('loads');                  // {"L1":10086,"R1":10070,...} nilai mentah
            $table->text('payload');
            $table->char('payload_hash', 64);       // pesan yang sama terkirim ulang tidak disimpan dua kali
            $table->timestamps();

            $table->unique(['device_id', 'payload_hash']);
            $table->index(['device_id', 'measured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weight_measurements');
    }
};
