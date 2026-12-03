<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) Satu sumber status online: waktu terakhir device mengirim data.
        Schema::table('devices', function (Blueprint $table) {
            $table->timestamp('last_seen_at')->nullable()->after('status');
            $table->index('last_seen_at');
        });

        // Isi dari histori log yang sudah ada.
        DB::statement('
            UPDATE devices d
            SET last_seen_at = l.last_seen
            FROM (SELECT device_id, MAX(created_at) AS last_seen FROM mqtt_logs GROUP BY device_id) l
            WHERE l.device_id = d.serial_number
        ');

        // 2) Anomali bisa berupa pelanggaran threshold ATAU device offline.
        //    - type     : threshold | offline
        //    - message  : teks siap tampil (dipakai untuk offline)
        //    - mqtt_log_id & value nullable (anomali offline tidak punya log)
        //    - FK mqtt_log_id: nullOnDelete, supaya retensi log TIDAK menghapus histori anomali
        Schema::table('anomalies', function (Blueprint $table) {
            $table->dropForeign(['mqtt_log_id']);
        });

        Schema::table('anomalies', function (Blueprint $table) {
            $table->string('type', 20)->default('threshold')->after('device_id');
            $table->string('message')->nullable()->after('max_value');
            $table->unsignedBigInteger('mqtt_log_id')->nullable()->change();
            $table->string('sensor_type')->nullable()->change();
            $table->decimal('value', 8, 2)->nullable()->change();

            $table->foreign('mqtt_log_id')->references('id')->on('mqtt_logs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('anomalies')->where('type', 'offline')->delete();

        Schema::table('anomalies', function (Blueprint $table) {
            $table->dropForeign(['mqtt_log_id']);
        });

        DB::table('anomalies')->whereNull('mqtt_log_id')->delete();

        Schema::table('anomalies', function (Blueprint $table) {
            $table->dropColumn(['type', 'message']);
            $table->unsignedBigInteger('mqtt_log_id')->nullable(false)->change();
            $table->string('sensor_type')->nullable(false)->change();
            $table->decimal('value', 8, 2)->nullable(false)->change();

            $table->foreign('mqtt_log_id')->references('id')->on('mqtt_logs')->cascadeOnDelete();
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropIndex(['last_seen_at']);
            $table->dropColumn('last_seen_at');
        });
    }
};
