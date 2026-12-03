<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Index untuk query dashboard, analytics, log & deteksi anomali.
 *
 * Di PostgreSQL index dibuat dengan CREATE INDEX CONCURRENTLY supaya tabel
 * mqtt_logs tetap bisa menerima data sensor selama migration berjalan.
 * CONCURRENTLY tidak boleh di dalam transaksi, karena itu $withinTransaction = false.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** nama index => [tabel, kolom[]] */
    private array $indexes = [
        // Log terbaru per device (realtime, summary) & status online per device
        'mqtt_logs_device_id_id_index'         => ['mqtt_logs', ['device_id', 'id']],
        'mqtt_logs_device_id_created_at_index' => ['mqtt_logs', ['device_id', 'created_at']],
        // Filter rentang waktu (status online 5 menit terakhir, summary 1 hari)
        'mqtt_logs_created_at_index'           => ['mqtt_logs', ['created_at']],
        // Halaman log & analytics
        'mqtt_logs_last_saved_at_index'        => ['mqtt_logs', ['last_saved_at']],

        // Notifikasi & hitungan anomali per device/hari
        'anomalies_device_id_created_at_index' => ['anomalies', ['device_id', 'created_at']],
        'anomalies_created_at_index'           => ['anomalies', ['created_at']],
        // FK cascade dari mqtt_logs (PostgreSQL tidak membuat index FK otomatis)
        'anomalies_mqtt_log_id_index'          => ['anomalies', ['mqtt_log_id']],

        // Status broker terakhir per IP:PORT (DashboardController)
        'broker_logs_ip_port_created_at_index' => ['broker_logs', ['broker_ip', 'broker_port', 'created_at']],

        // Relasi kereta/gerbong -> device
        'devices_car_id_index'                 => ['devices', ['car_id']],
        'devices_train_id_index'               => ['devices', ['train_id']],
    ];

    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        foreach ($this->indexes as $name => [$table, $columns]) {
            if ($isPgsql) {
                $cols = implode(', ', array_map(fn($c) => '"'.$c.'"', $columns));
                DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS \"{$name}\" ON \"{$table}\" ({$cols})");
            } elseif (! Schema::hasIndex($table, $name)) {
                Schema::table($table, fn($t) => $t->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        foreach ($this->indexes as $name => [$table]) {
            if ($isPgsql) {
                DB::statement("DROP INDEX CONCURRENTLY IF EXISTS \"{$name}\"");
            } elseif (Schema::hasIndex($table, $name)) {
                Schema::table($table, fn($t) => $t->dropIndex($name));
            }
        }
    }
};
