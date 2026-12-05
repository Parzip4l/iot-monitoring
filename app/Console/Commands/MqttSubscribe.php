<?php

namespace App\Console\Commands;

use App\Models\General\BrokerLog;
use App\Models\General\MqttSetting;
use App\Services\Iot\IngestResult;
use App\Services\Iot\SensorIngestService;
use App\Support\Iot\DeviceJsonMessage;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Exceptions\MqttClientException;
use PhpMqtt\Client\MqttClient;
use Throwable;

/**
 * Subscriber MQTT bawaan aplikasi (long-running). Menggantikan subscriber eksternal
 * yang mengirim 1 HTTP request per pesan: pesan langsung diproses oleh
 * SensorIngestService yang sama dengan endpoint /api/mqtt/store.
 *
 * - Topic dibaca dari mqtt_settings (+ IOT_MQTT_TOPICS) dan disinkronkan berkala,
 *   jadi topic baru dari halaman admin aktif tanpa restart.
 * - Pesan JSON device ({"time":..., "<serial>":{"Temp","Hum","Noise"}}) diurai
 *   seperti subscriber.js lama; format CSV lama tetap didukung.
 * - Sama seperti subscriber.js: per sensor hanya NILAI TERAKHIR yang disimpan
 *   setiap `interval` detik (kolom interval di mqtt_settings untuk topic tsb).
 * - Reconnect otomatis dengan backoff, status dicatat ke broker_logs.
 * - Heartbeat ditulis ke cache untuk health check.
 * - Berhenti dengan rapi pada SIGTERM/SIGINT (Supervisor stop/restart).
 *
 * Jalankan lewat Supervisor/systemd, satu proses per broker.
 */
class MqttSubscribe extends Command
{
    protected $signature = 'iot:mqtt-subscribe
                            {--host= : Host broker (default IOT_MQTT_HOST)}
                            {--port= : Port broker (default IOT_MQTT_PORT)}';

    protected $description = 'Subscribe ke broker MQTT dan simpan data sensor (proses long-running)';

    private bool $shouldStop = false;

    private ?MqttClient $client = null;

    /** @var array<string, true> topic yang sedang di-subscribe */
    private array $subscribed = [];

    private int $received = 0;

    private int $stored = 0;

    /** @var array<string, array{topic: string, payload: string}> pembacaan terakhir per serial, menunggu disimpan */
    private array $pending = [];

    /** @var array<string, int> serial => unix time terakhir disimpan */
    private array $lastStored = [];

    /** @var array<string, int> topic => interval simpan (detik) */
    private array $topicIntervals = [];

    public function handle(SensorIngestService $ingest): int
    {
        $host = $this->option('host') ?: config('iot.mqtt.host');
        $port = (int) ($this->option('port') ?: config('iot.mqtt.port', 1883));

        if (! $host) {
            $this->error('Host broker belum diatur. Isi IOT_MQTT_HOST atau gunakan --host.');

            return self::FAILURE;
        }

        $this->registerSignalHandlers();

        $backoff = config('iot.mqtt.reconnect_backoff', [1, 2, 5, 10, 30]);
        $attempt = 0;
        $wasConnected = false;

        while (! $this->shouldStop) {
            try {
                $this->client = new MqttClient($host, $port, $this->clientId(), MqttClient::MQTT_3_1_1);
                $this->client->connect($this->connectionSettings(), true);

                $attempt = 0;
                $wasConnected = true;
                $this->subscribed = [];
                $this->info("Terhubung ke {$host}:{$port}");
                $this->logBroker($host, $port, 'connected');

                $this->syncTopics($ingest);
                $this->heartbeat($host, $port, true);

                $lastRefresh = time();
                $refreshEvery = max(5, (int) config('iot.mqtt.refresh_seconds', 30));

                $this->client->registerLoopEventHandler(function (MqttClient $client) use (&$lastRefresh, $refreshEvery, $ingest, $host, $port) {
                    if ($this->shouldStop) {
                        $client->interrupt();

                        return;
                    }

                    $this->flushDue($ingest);

                    if (time() - $lastRefresh >= $refreshEvery) {
                        $lastRefresh = time();
                        $this->syncTopics($ingest);
                        $this->heartbeat($host, $port, true);
                    }
                });

                $this->client->loop(true);

                if ($this->client->isConnected()) {
                    $this->client->disconnect();
                }
            } catch (MqttClientException $e) {
                $this->heartbeat($host, $port, false);

                if ($wasConnected) {
                    $wasConnected = false;
                    $this->logBroker($host, $port, 'disconnected');
                }

                $delay = $backoff[min($attempt, count($backoff) - 1)];
                $attempt++;

                Log::warning("MQTT {$host}:{$port} terputus/gagal connect, coba lagi dalam {$delay}s", ['error' => $e->getMessage()]);
                $this->warn("Koneksi gagal: {$e->getMessage()} (retry {$delay}s)");

                $this->sleepInterruptibly($delay);
            }
        }

        // Simpan pembacaan yang masih menunggu sebelum keluar.
        $this->flushDue($ingest, force: true);

        if ($wasConnected) {
            $this->logBroker($host, $port, 'disconnected');
        }
        $this->heartbeat($host, $port, false);
        $this->info("Berhenti. Pesan diterima: {$this->received}, tersimpan: {$this->stored}");

        return self::SUCCESS;
    }

    /**
     * Terima satu pesan MQTT: urai lalu simpan ke antrean (nilai terakhir per serial).
     * Public agar bisa diuji tanpa broker. Mengembalikan jumlah pembacaan yang diantrekan.
     */
    public function handleMessage(SensorIngestService $ingest, string $topic, string $message, bool $retained = false): int
    {
        // Pesan retained adalah pembacaan lama yang dikirim ulang broker setiap reconnect.
        if ($retained) {
            return 0;
        }

        $this->received++;

        if (DeviceJsonMessage::looksLikeJson($message)) {
            $payloads = DeviceJsonMessage::toCsvPayloads($message);
            if ($payloads === null) {
                Log::warning('Pesan MQTT bukan JSON valid / tanpa field "time", diabaikan', ['topic' => $topic, 'payload' => $message]);

                return 0;
            }
        } else {
            $serial = trim(explode(',', $message, 2)[0]);
            $payloads = $serial === '' ? [] : [$serial => $message];
        }

        // Kunci antrean = topic + nama sensor: nama yang sama di kereta lain tidak saling menimpa.
        foreach ($payloads as $serial => $payload) {
            $this->pending["{$topic}|{$serial}"] = ['topic' => $topic, 'payload' => $payload];
        }

        $this->flushDue($ingest);

        return count($payloads);
    }

    /**
     * Simpan pembacaan yang sudah melewati interval-nya (atau semua jika $force).
     *
     * @return array<string, IngestResult> "topic|serial" => hasil
     */
    public function flushDue(SensorIngestService $ingest, bool $force = false): array
    {
        $results = [];
        $now = time();

        foreach ($this->pending as $key => $item) {
            $interval = $this->topicIntervals[$item['topic']] ?? (int) config('iot.default_interval_seconds', 30);

            if (! $force && isset($this->lastStored[$key]) && $now - $this->lastStored[$key] < $interval) {
                continue;
            }

            unset($this->pending[$key]);
            $this->lastStored[$key] = $now;

            try {
                $result = $this->ingestWithReconnect($ingest, $item['topic'], $item['payload']);
            } catch (Throwable $e) {
                report($e);
                continue;
            }

            if ($result->ok()) {
                $this->stored++;
            } elseif ($result->status !== IngestResult::INVALID_VALUES) {
                // INVALID_VALUES sudah di-log oleh service.
                Log::warning("Pembacaan MQTT diabaikan ({$result->status})", ['topic' => $item['topic'], 'payload' => $item['payload']]);
            }

            $results[$key] = $result;
        }

        return $results;
    }

    /** Interval simpan per topic dari mqtt_settings (ambil yang terkecil bila topic dipakai beberapa baris). */
    public function loadTopicIntervals(): void
    {
        $this->topicIntervals = MqttSetting::query()
            ->whereNotNull('topic')
            ->groupBy('topic')
            ->selectRaw('topic, MIN(interval) AS interval')
            ->pluck('interval', 'topic')
            ->map(fn($v) => max(0, (int) $v))
            ->all();
    }

    /** Topic aktif: mqtt_settings + IOT_MQTT_TOPICS. */
    public function desiredTopics(): array
    {
        $topics = MqttSetting::query()->whereNotNull('topic')->distinct()->pluck('topic')->all();

        return array_values(array_unique(array_filter(array_map('trim', [
            ...$topics,
            ...config('iot.mqtt.extra_topics', []),
        ]))));
    }

    private function ingestWithReconnect(SensorIngestService $ingest, string $topic, string $message): IngestResult
    {
        try {
            return $ingest->ingest($topic, $message);
        } catch (QueryException $e) {
            // Koneksi database bisa putus pada proses yang berjalan berhari-hari.
            DB::reconnect();

            return $ingest->ingest($topic, $message);
        }
    }

    private function syncTopics(SensorIngestService $ingest): void
    {
        try {
            $desired = array_fill_keys($this->desiredTopics(), true);
            $this->loadTopicIntervals();
        } catch (QueryException $e) {
            DB::reconnect();
            Log::warning('Gagal membaca mqtt_settings, topic tidak disinkronkan', ['error' => $e->getMessage()]);

            return;
        }

        foreach (array_diff_key($desired, $this->subscribed) as $topic => $_) {
            $this->client->subscribe(
                $topic,
                fn(string $t, string $m, bool $retained) => $this->handleMessage($ingest, $t, $m, $retained),
                (int) config('iot.mqtt.qos', 0),
            );
            $this->subscribed[$topic] = true;
            $this->line("Subscribe: {$topic}");
        }

        foreach (array_diff_key($this->subscribed, $desired) as $topic => $_) {
            $this->client->unsubscribe($topic);
            unset($this->subscribed[$topic]);
            $this->line("Unsubscribe: {$topic}");
        }

        if ($desired === []) {
            Log::warning('Subscriber MQTT tidak punya topic (mqtt_settings kosong & IOT_MQTT_TOPICS kosong).');
        }
    }

    private function heartbeat(string $host, int $port, bool $connected): void
    {
        $key = "{$host}:{$port}";

        try {
            Cache::put("iot:subscriber:{$key}", [
                'at'        => now()->toIso8601String(),
                'connected' => $connected,
                'topics'    => array_keys($this->subscribed),
                'received'  => $this->received,
                'stored'    => $this->stored,
                'pid'       => getmypid(),
            ], now()->addDay());

            $known = Cache::get('iot:subscribers', []);
            if (! in_array($key, $known, true)) {
                Cache::forever('iot:subscribers', [...$known, $key]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function logBroker(string $host, int $port, string $status): void
    {
        try {
            BrokerLog::create([
                'broker_ip'       => $host,
                'broker_port'     => $port,
                'status'          => $status,
                'connected_at'    => $status === 'connected' ? now() : null,
                'disconnected_at' => $status === 'disconnected' ? now() : null,
            ]);
        } catch (Throwable $e) {
            DB::reconnect();
            report($e);
        }
    }

    private function connectionSettings(): ConnectionSettings
    {
        return (new ConnectionSettings())
            ->setUsername(config('iot.mqtt.username'))
            ->setPassword(config('iot.mqtt.password'))
            ->setUseTls((bool) config('iot.mqtt.use_tls'))
            ->setKeepAliveInterval((int) config('iot.mqtt.keep_alive', 30))
            ->setConnectTimeout(10)
            ->setSocketTimeout(5)
            // Reconnect ditangani loop di atas agar bisa dicatat & di-backoff.
            ->setReconnectAutomatically(false);
    }

    private function clientId(): string
    {
        return config('iot.mqtt.client_id') ?: 'iot-monitoring-'.gethostname().'-'.getmypid();
    }

    private function registerSignalHandlers(): void
    {
        if (! extension_loaded('pcntl')) {
            return;
        }

        pcntl_async_signals(true);
        $stop = function () {
            $this->shouldStop = true;
            $this->client?->interrupt();
        };
        pcntl_signal(SIGTERM, $stop);
        pcntl_signal(SIGINT, $stop);
    }

    private function sleepInterruptibly(int $seconds): void
    {
        for ($i = 0; $i < $seconds && ! $this->shouldStop; $i++) {
            sleep(1);
        }
    }
}
