<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Status online device
    |--------------------------------------------------------------------------
    | Device dianggap online jika devices.last_seen_at berada dalam N menit
    | terakhir. Satu definisi ini dipakai dashboard, realtime & scheduler.
    */
    'online_window_minutes' => (int) env('IOT_ONLINE_WINDOW_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Konversi sensor (spesifikasi "M100 backend")
    |--------------------------------------------------------------------------
    | ADC 12-bit: RAW 0..4095 setara 0..10 V.
    | Noise : dB   = 30 + (RAW x 75) / 4095   -> rentang 30..105 dB
    */
    'adc_max' => 4095,

    'noise' => [
        'offset_db' => 30,
        'range_db'  => 75,
    ],

    // Tegangan: Volt = RAW x 1000 / 4095 (spesifikasi M100, dikonfirmasi).
    'voltage' => [
        'scale' => 1000,
        // Posisi field RAW tegangan di payload (0 = serial). Default: field ke-6, setelah timestamp.
        // Jika field tidak ada di payload, tegangan disimpan NULL.
        'payload_index' => (int) env('IOT_PAYLOAD_VOLTAGE_INDEX', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Format JSON dari device (dipakai subscriber MQTT bawaan)
    |--------------------------------------------------------------------------
    | Nama key per nilai di dalam objek sensor. Temp & Hum dibagi 100.
    | Key tegangan BELUM dikonfirmasi dari pesan asli device: sesuaikan lewat
    | IOT_JSON_VOLTAGE_KEYS (dipisah koma) bila berbeda.
    */
    'json_keys' => [
        'temperature' => ['Temp'],
        'humidity'    => ['Hum'],
        'noise_raw'   => ['Noise'],
        'voltage_raw' => array_filter(array_map('trim', explode(',', (string) env('IOT_JSON_VOLTAGE_KEYS', 'Volt,Voltage,Tegangan')))),
    ],

    /**
     * Satuan penimbangan depo (topic sensor/weight), mis. "kg". Kosong = belum dikonfirmasi
     * vendor, angka ditampilkan apa adanya sebagai nilai mentah.
     */
    'weight_unit' => (string) env('IOT_WEIGHT_UNIT', ''),

    /** Jeda kirim default per sensor (detik) jika topic tidak punya interval di mqtt_settings. */
    'default_interval_seconds' => 30,

    /*
    |--------------------------------------------------------------------------
    | Validasi nilai sensor
    |--------------------------------------------------------------------------
    | Nilai di luar rentang fisik sensor ditolak (HTTP 422) supaya data rusak
    | tidak masuk ke grafik/report. Device tetap ditandai "terlihat" (last_seen_at).
    */
    'ranges' => [
        'temperature' => [-40, 125],   // °C
        'humidity'    => [0, 100],     // %
        'noise_raw'   => [0, 4095],    // RAW ADC
        'voltage_raw' => [0, 4095],    // RAW ADC
    ],

    /*
    |--------------------------------------------------------------------------
    | Retensi data
    |--------------------------------------------------------------------------
    | Hapus mqtt_logs yang lebih tua dari N hari (dijalankan harian oleh
    | scheduler). Kosong/0 = tidak pernah menghapus.
    | Anomali TIDAK ikut terhapus (mqtt_log_id menjadi NULL).
    */
    'log_retention_days' => (int) env('IOT_LOG_RETENTION_DAYS', 0),

    // Log aktivitas user (system_logs) & status broker (broker_logs).
    // Kosong = ikut IOT_LOG_RETENTION_DAYS; 0 = tidak pernah menghapus.
    // Baris status terakhir per broker selalu disimpan.
    'system_log_retention_days' => is_numeric(env('IOT_SYSTEM_LOG_RETENTION_DAYS')) ? (int) env('IOT_SYSTEM_LOG_RETENTION_DAYS') : null,
    'broker_log_retention_days' => is_numeric(env('IOT_BROKER_LOG_RETENTION_DAYS')) ? (int) env('IOT_BROKER_LOG_RETENTION_DAYS') : null,

    /*
    |--------------------------------------------------------------------------
    | Analytics
    |--------------------------------------------------------------------------
    | Jika jumlah titik data melebihi batas ini, data dirata-rata per bucket
    | waktu supaya browser tidak menerima puluhan ribu baris.
    */
    'analytics_max_points' => (int) env('IOT_ANALYTICS_MAX_POINTS', 2000),

    /** Cache threshold per device (detik). Di-reset otomatis saat threshold diubah. */
    'threshold_cache_seconds' => 300,

    /*
    |--------------------------------------------------------------------------
    | Subscriber MQTT bawaan (php artisan iot:mqtt-subscribe)
    |--------------------------------------------------------------------------
    | Topic diambil dari tabel mqtt_settings (+ IOT_MQTT_TOPICS, dipisah koma).
    | Jalankan satu proses per broker lewat Supervisor/systemd.
    */
    'mqtt' => [
        'host'               => env('IOT_MQTT_HOST'),
        'port'               => (int) env('IOT_MQTT_PORT', 1883),
        'username'           => env('IOT_MQTT_USERNAME'),
        'password'           => env('IOT_MQTT_PASSWORD'),
        'client_id'          => env('IOT_MQTT_CLIENT_ID'),
        'use_tls'            => (bool) env('IOT_MQTT_TLS', false),
        'qos'                => (int) env('IOT_MQTT_QOS', 0),
        'keep_alive'         => 30,
        'extra_topics'       => array_filter(array_map('trim', explode(',', (string) env('IOT_MQTT_TOPICS', '')))),
        // Cek perubahan topic di mqtt_settings & tulis heartbeat setiap N detik.
        'refresh_seconds'    => 30,
        // Jeda reconnect bertahap (detik) saat koneksi broker putus.
        'reconnect_backoff'  => [1, 2, 5, 10, 30],
    ],

    /*
    |--------------------------------------------------------------------------
    | Health check & watchdog
    |--------------------------------------------------------------------------
    | no_data_alert_minutes: status "degraded" bila tidak ada data sensor
    | selama N menit. 0 = nonaktif (mis. kereta tidak beroperasi malam hari).
    */
    'health' => [
        'no_data_alert_minutes'     => (int) env('IOT_NO_DATA_ALERT_MINUTES', 0),
        'scheduler_stale_minutes'   => 3,
        'subscriber_stale_seconds'  => 120,
        'failed_jobs_alert'         => (int) env('IOT_FAILED_JOBS_ALERT', 1),
        // "degraded" bila sisa ruang disk aplikasi di bawah N persen. 0 = nonaktif.
        'disk_min_free_percent'     => (int) env('IOT_DISK_MIN_FREE_PERCENT', 15),
        // Folder yang dicek (default: folder aplikasi). Isi dengan folder data PostgreSQL bila beda disk.
        'disk_path'                 => env('IOT_DISK_PATH'),
        // Webhook (format Slack/Teams/Discord-compatible {"text": ...}) untuk notifikasi watchdog.
        'alert_webhook_url'         => env('IOT_ALERT_WEBHOOK_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rollup per jam
    |--------------------------------------------------------------------------
    | Analytics untuk rentang >= N hari membaca tabel sensor_rollups_hourly
    | (diperbarui tiap 5 menit) daripada memindai mqtt_logs.
    */
    'rollup_min_days' => (int) env('IOT_ROLLUP_MIN_DAYS', 2),
];
