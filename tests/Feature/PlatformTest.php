<?php

namespace Tests\Feature;

use App\Console\Commands\MqttSubscribe;
use App\Events\MonitoringUpdated;
use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\General\MqttSetting;
use App\Services\Iot\HealthCheck;
use App\Services\Iot\IngestResult;
use App\Services\Iot\SensorIngestService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ingest.key' => self::KEY, 'iot.health.disk_min_free_percent' => 0]);
        $train = \App\Models\TrainManagement\TrainConfig::create(['name' => 'T1']);
        Device::create(['name' => 'D1', 'serial_number' => 'DEV-001', 'train_id' => $train->id]);
    }

    // ---------- Subscriber MQTT ----------

    public function test_subscriber_decodes_device_json_like_old_node_subscriber(): void
    {
        Device::create(['name' => 'D2', 'serial_number' => 'DEV-002', 'train_id' => Device::first()->train_id]);
        $cmd = app(MqttSubscribe::class);
        $ingest = app(SensorIngestService::class);

        $json = json_encode([
            'time'    => '2025-11-27,10:00:00',
            'DEV-001' => ['Temp' => 2550, 'Hum' => 6010, 'Noise' => 4095, 'Volt' => 2045],
            'DEV-002' => ['Temp' => 2600, 'Hum' => 5500, 'Noise' => 0],
            'DEV-404' => ['Temp' => 2600, 'Hum' => 5500, 'Noise' => 0],
        ]);

        $this->assertSame(3, $cmd->handleMessage($ingest, 'lrt/gw1', $json));

        $logs = MqttLog::orderBy('device_id')->get()->keyBy('device_id');
        $this->assertCount(2, $logs); // DEV-404 tidak terdaftar
        $this->assertEquals(25.5, $logs['DEV-001']->temperature);
        $this->assertEquals(60.1, $logs['DEV-001']->humidity);
        $this->assertEquals(105.0, $logs['DEV-001']->noise);
        $this->assertEquals(499.39, $logs['DEV-001']->voltage);
        $this->assertSame('2025-11-27 10:00:00', $logs['DEV-001']->timestamp);
        $this->assertNull($logs['DEV-002']->voltage);
        $this->assertSame('DEV-001,25.5,60.1,4095,2025-11-27 10:00:00,2045', $logs['DEV-001']->payload);

        // Pesan rusak / retained diabaikan.
        $this->assertSame(0, $cmd->handleMessage($ingest, 'lrt/gw1', '{"tanpa_time":1}'));
        $this->assertSame(0, $cmd->handleMessage($ingest, 'lrt/gw1', $json, retained: true));
    }

    public function test_device_json_with_string_values_and_placeholder_voltage(): void
    {
        // Format firmware Desember 2026: nilai string, Volt berisi teks pengganti, ada field GPS kosong.
        $msg = '{"DEV-001":{"Temp":"2210","Hum":"5870","Noise":"0","Volt":"volt","longitude":"","Latitude":""},"time":"2026-12-04,10:12:29"}';
        $this->assertSame(['DEV-001' => 'DEV-001,22.1,58.7,0,2026-12-04 10:12:29'], \App\Support\Iot\DeviceJsonMessage::toCsvPayloads($msg));

        $cmd = app(MqttSubscribe::class);
        $ingest = app(SensorIngestService::class);
        $this->assertSame(1, $cmd->handleMessage($ingest, 'sensor/lrt2', $msg));
        $cmd->flushDue($ingest, true);

        $log = MqttLog::sole();
        $this->assertEquals(22.1, $log->temperature);
        $this->assertEquals(58.7, $log->humidity);
        $this->assertNull($log->voltage);
    }

    public function test_same_sensor_name_on_different_trains_maps_to_separate_devices(): void
    {
        $train = Device::first()->train_id;
        Device::create(['name' => 'K6-1', 'serial_number' => 'lrt6:train1-1', 'topic' => 'sensor/lrt6', 'train_id' => $train]);
        Device::create(['name' => 'K2-1', 'serial_number' => 'lrt2:train1-1', 'topic' => 'sensor/lrt2', 'train_id' => $train]);
        $msg = fn($temp) => '{"train1-1":{"Temp":"'.$temp.'","Hum":"5000","Noise":"0","Volt":"volt"},"time":"2026-12-05,09:45:00"}';

        $cmd = app(MqttSubscribe::class);
        $ingest = app(SensorIngestService::class);
        $cmd->handleMessage($ingest, 'sensor/lrt6', $msg(2240));
        $cmd->handleMessage($ingest, 'sensor/lrt2', $msg(2550));   // nama sama, kereta lain: tidak menimpa
        $cmd->handleMessage($ingest, 'sensor/lrt1', $msg(2990));   // kereta yang belum didaftarkan
        $cmd->flushDue($ingest, force: true);

        $logs = MqttLog::get()->keyBy('device_id');
        $this->assertSame(['lrt2:train1-1', 'lrt6:train1-1'], $logs->keys()->sort()->values()->all());
        $this->assertEquals(22.4, $logs['lrt6:train1-1']->temperature);
        $this->assertEquals(25.5, $logs['lrt2:train1-1']->temperature);
    }

    public function test_plain_sensor_name_only_accepted_from_its_own_topic(): void
    {
        Device::create(['name' => 'lrv 3', 'serial_number' => 'train1-4', 'topic' => 'sensor/lrt3', 'train_id' => Device::first()->train_id]);
        $ingest = app(SensorIngestService::class);
        $payload = 'train1-4,22.7,56.3,867,2026-12-05 09:46:02';

        // subscriber.js lama mengirim semua sensor dalam satu pesan: train1-4 dari lrt2 bukan milik device ini.
        $this->assertSame(IngestResult::UNKNOWN_DEVICE, $ingest->ingest('sensor/lrt2', $payload)->status);
        $this->assertSame(IngestResult::STORED, $ingest->ingest('sensor/lrt3', $payload)->status);

        // Device tanpa topic (data lama / input manual) tetap menerima dari topic mana pun.
        $this->assertSame(IngestResult::STORED, $ingest->ingest('lrt/sensor', 'DEV-001,25,60,100,2026-12-05 09:46:02')->status);
        $this->assertSame(2, MqttLog::count());
    }

    public function test_device_add_command_registers_all_sensors_of_a_train(): void
    {
        $train = \App\Models\TrainManagement\TrainConfig::create(['name' => 'LRV 1']);
        $car1 = \App\Models\TrainManagement\TrainCars::create(['train_id' => $train->id, 'car_number' => 1]);
        $car2 = \App\Models\TrainManagement\TrainCars::create(['train_id' => $train->id, 'car_number' => 2]);

        $this->artisan('iot:device-add', ['kereta' => 'lrt1', '--train' => 'lrv 1', '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, Device::where('topic', 'sensor/lrt1')->count());

        $this->artisan('iot:device-add', ['kereta' => 'LRT1', '--train' => 'LRV 1'])->assertSuccessful();
        $devices = Device::where('topic', 'sensor/lrt1')->orderBy('serial_number')->get();
        $this->assertSame(['lrt1:train1-1', 'lrt1:train1-2', 'lrt1:train1-3', 'lrt1:train1-4'], $devices->pluck('serial_number')->all());
        // 2 sensor per gerbong: train1-1 & train1-2 di Gerbong 1, train1-3 & train1-4 di Gerbong 2.
        $this->assertSame([$car1->id, $car1->id, $car2->id, $car2->id], $devices->pluck('car_id')->all());
        $this->assertSame(1, MqttSetting::where('topic', 'sensor/lrt1')->count());

        // Dijalankan ulang: tidak ada duplikat.
        $this->artisan('iot:device-add', ['kereta' => 'lrt1', '--train' => (string) $train->id, '--sensors' => 'train1-1,train1-5'])->assertSuccessful();
        $this->assertSame(5, Device::where('topic', 'sensor/lrt1')->count());
        $this->assertSame(1, MqttSetting::where('topic', 'sensor/lrt1')->count());

        // Data dari kereta itu langsung masuk ke device yang benar.
        $result = app(SensorIngestService::class)->ingest('sensor/lrt1', 'train1-2,22.5,41.7,470,2026-12-05 09:46:22');
        $this->assertSame('lrt1:train1-2', $result->log->device_id);

        $this->artisan('iot:device-add', ['kereta' => 'lrt9', '--train' => 'tidak-ada'])->assertFailed();
    }

    public function test_subscriber_keeps_only_latest_reading_per_interval(): void
    {
        MqttSetting::create(['topic' => 'lrt/gw1', 'interval' => 30]);
        $cmd = app(MqttSubscribe::class);
        $cmd->loadTopicIntervals();
        $ingest = app(SensorIngestService::class);
        $msg = fn($temp) => json_encode(['time' => '2025-11-27,10:00:00', 'DEV-001' => ['Temp' => $temp, 'Hum' => 6000, 'Noise' => 100]]);

        $cmd->handleMessage($ingest, 'lrt/gw1', $msg(2000)); // pertama: langsung disimpan
        $cmd->handleMessage($ingest, 'lrt/gw1', $msg(2100)); // dalam interval: ditahan
        $cmd->handleMessage($ingest, 'lrt/gw1', $msg(2200)); // menggantikan yang ditahan
        $this->assertSame(1, MqttLog::count());

        // Saat berhenti / interval lewat: hanya nilai terakhir yang disimpan.
        $cmd->flushDue($ingest, force: true);
        $this->assertSame(2, MqttLog::count());
        $this->assertEquals(22.0, MqttLog::latest('id')->first()->temperature);
    }

    public function test_subscriber_still_accepts_legacy_csv(): void
    {
        $cmd = app(MqttSubscribe::class);
        $cmd->handleMessage(app(SensorIngestService::class), 'lrt/s', 'DEV-001,25,60,4095,');

        $this->assertEquals(105.0, MqttLog::sole()->noise);
    }

    public function test_subscriber_topics_come_from_settings_and_env(): void
    {
        MqttSetting::create(['topic' => 'lrt/train1', 'interval' => 5]);
        MqttSetting::create(['topic' => 'lrt/train1', 'interval' => 5]);
        config(['iot.mqtt.extra_topics' => ['lrt/extra', ' ']]);

        $this->assertEqualsCanonicalizing(['lrt/train1', 'lrt/extra'], app(MqttSubscribe::class)->desiredTopics());
    }

    public function test_subscriber_requires_host(): void
    {
        config(['iot.mqtt.host' => null]);

        $this->artisan('iot:mqtt-subscribe')->assertFailed();
    }

    // ---------- Realtime broadcast ----------

    public function test_ingest_broadcasts_only_when_realtime_driver_enabled(): void
    {
        Event::fake([MonitoringUpdated::class]);

        config(['broadcasting.default' => 'log']);
        app(SensorIngestService::class)->ingest('t', 'DEV-001,25,60,1,');
        Event::assertNotDispatched(MonitoringUpdated::class);

        config(['broadcasting.default' => 'reverb']);
        app(SensorIngestService::class)->ingest('t', 'DEV-001,25,60,1,');
        Event::assertDispatched(MonitoringUpdated::class, fn($e) => $e->type === 'reading' && $e->device === 'DEV-001');
    }

    public function test_dashboard_loads_realtime_client_only_when_reverb_enabled(): void
    {
        $user = $this->admin();

        $this->actingAs($user)->get('/dashboard')->assertOk()->assertDontSee('echo.iife.js');

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.options.host' => 'ws.example.test',
        ]);
        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('echo.iife.js')
            ->assertSee('"host":"ws.example.test"', false);
    }

    public function test_monitoring_channel_requires_login(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);

        $this->postJson('/broadcasting/auth', ['channel_name' => 'private-monitoring', 'socket_id' => '1.1'])
            ->assertStatus(403);
    }

    // ---------- Rollup ----------

    public function test_rollup_aggregates_hourly_and_analytics_uses_it_for_long_ranges(): void
    {
        $this->logsAt(now()->subDays(3)->startOfHour()->addMinutes(5), [20, 30]);
        $this->logsAt(now()->subDays(1)->startOfHour()->addMinutes(5), [40]);

        $user = $this->admin();
        $params = ['start' => now()->subDays(5)->toDateString(), 'end' => today()->toDateString()];

        // Sebelum rollup terisi: fallback ke data mentah.
        $this->actingAs($user)->getJson(route('analytics.iot.data', $params))
            ->assertOk()->assertJsonPath('source', 'raw')->assertJsonPath('total_points', 3);

        $this->artisan('iot:rollup', ['--from' => now()->subDays(5)->toDateString()])->assertSuccessful();
        $this->artisan('iot:rollup', ['--from' => now()->subDays(5)->toDateString()])->assertSuccessful(); // idempoten

        $rows = DB::table('sensor_rollups_hourly')->orderBy('bucket')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(2, (int) $rows[0]->samples);
        $this->assertEqualsWithDelta(25, $rows[0]->temperature_avg, 0.01);
        $this->assertEqualsWithDelta(30, $rows[0]->temperature_max, 0.01);

        $res = $this->actingAs($user)->getJson(route('analytics.iot.data', $params))->assertOk();
        $this->assertSame('rollup', $res->json('source'));
        $this->assertSame(3, $res->json('total_points'));
        // Rata-rata tertimbang: (20+30+40)/3
        $this->assertEqualsWithDelta(30, $res->json('avg_temperature'), 0.01);
        $this->assertGreaterThanOrEqual(3600, $res->json('bucket_seconds'));
    }

    // ---------- Health & watchdog ----------

    public function test_health_endpoint_hides_details_without_key(): void
    {
        $this->getJson('/api/health')->assertStatus(503)->assertExactJson(['status' => 'degraded']);

        $this->getJson('/api/health', ['X-API-Key' => self::KEY])
            ->assertStatus(503)
            ->assertJsonPath('checks.scheduler.ok', false)
            ->assertJsonPath('checks.database.ok', true);
    }

    public function test_health_is_ok_when_scheduler_and_subscribers_are_alive(): void
    {
        Cache::forever(HealthCheck::SCHEDULER_HEARTBEAT_KEY, now()->toIso8601String());
        Cache::forever('iot:subscribers', ['broker:1883']);
        Cache::put('iot:subscriber:broker:1883', ['at' => now()->toIso8601String(), 'connected' => true, 'topics' => ['a'], 'stored' => 3], 60);

        $this->getJson('/api/health', ['X-API-Key' => self::KEY])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.subscriber:broker:1883.ok', true);

        Cache::put('iot:subscriber:broker:1883', ['at' => now()->subMinutes(10)->toIso8601String(), 'connected' => true, 'topics' => []], 60);
        $this->getJson('/api/health')->assertStatus(503);
    }

    public function test_health_flags_missing_data_only_when_enabled(): void
    {
        Cache::forever(HealthCheck::SCHEDULER_HEARTBEAT_KEY, now()->toIso8601String());
        $this->logsAt(now()->subHour(), [25]);

        $this->getJson('/api/health')->assertOk();

        config(['iot.health.no_data_alert_minutes' => 15]);
        $this->getJson('/api/health')->assertStatus(503);
    }

    public function test_watchdog_notifies_only_on_state_changes(): void
    {
        Http::fake();
        config(['iot.health.alert_webhook_url' => 'https://hooks.example.test/x']);

        $this->artisan('iot:watchdog')->assertSuccessful();   // scheduler mati -> notifikasi
        $this->artisan('iot:watchdog')->assertSuccessful();   // masih mati -> tidak spam
        Http::assertSentCount(1);
        Http::assertSent(fn($r) => str_contains($r['text'], 'scheduler'));

        Cache::forever(HealthCheck::SCHEDULER_HEARTBEAT_KEY, now()->toIso8601String());
        $this->artisan('iot:watchdog')->assertSuccessful();   // pulih -> notifikasi
        Http::assertSentCount(2);
        Http::assertSent(fn($r) => str_contains($r['text'], 'normal kembali'));
    }

    public function test_health_flags_low_disk_space(): void
    {
        Cache::forever(HealthCheck::SCHEDULER_HEARTBEAT_KEY, now()->toIso8601String());
        config(['iot.health.disk_min_free_percent' => 0]);
        $this->assertTrue(app(HealthCheck::class)->run()['checks']['disk']['ok']);

        config(['iot.health.disk_min_free_percent' => 101]);
        $res = app(HealthCheck::class)->run();
        $this->assertSame('degraded', $res['status']);
        $this->assertFalse($res['checks']['disk']['ok']);
    }

    // ---------- Retensi log ----------

    public function test_prune_cleans_system_and_broker_logs_but_keeps_last_broker_status(): void
    {
        config(['iot.log_retention_days' => 90]);
        $old = now()->subDays(120);
        $row = fn($ip, $at) => ['broker_ip' => $ip, 'broker_port' => 1883, 'status' => 'connected', 'connected_at' => $at, 'created_at' => $at, 'updated_at' => $at];

        DB::table('system_logs')->insert([
            ['action' => 'lama', 'created_at' => $old, 'updated_at' => $old],
            ['action' => 'baru', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('broker_logs')->insert([
            $row('10.0.0.1', $old->copy()->subDay()), $row('10.0.0.1', $old), $row('10.0.0.1', now()),
            $row('10.0.0.2', $old->copy()->subDay()), $row('10.0.0.2', $old),   // broker yang sudah lama diam
        ]);

        $this->artisan('iot:prune-logs')->assertSuccessful();

        $this->assertSame(['baru'], DB::table('system_logs')->pluck('action')->all());
        $this->assertSame(1, DB::table('broker_logs')->where('broker_ip', '10.0.0.1')->count());
        $this->assertSame(1, DB::table('broker_logs')->where('broker_ip', '10.0.0.2')->count());

        config(['iot.system_log_retention_days' => 0]);   // 0 = simpan selamanya
        DB::table('system_logs')->insert(['action' => 'lama2', 'created_at' => $old, 'updated_at' => $old]);
        $this->artisan('iot:prune-logs')->assertSuccessful();
        $this->assertSame(2, DB::table('system_logs')->count());
    }

    // ---------- helpers ----------

    private function admin(): User
    {
        $roleId = DB::table('roles')->insertGetId(['name' => 'admin', 'created_at' => now(), 'updated_at' => now()]);

        return User::create(['name' => 'A', 'email' => uniqid().'@example.test', 'password' => bcrypt('x'), 'role_id' => $roleId]);
    }

    private function logsAt($time, array $temps): void
    {
        foreach ($temps as $i => $t) {
            $at = $time->copy()->addMinutes($i);
            MqttLog::insert([
                'topic' => 't', 'payload' => 'x', 'device_id' => 'DEV-001',
                'temperature' => $t, 'humidity' => 60, 'noise' => 40,
                'created_at' => $at, 'updated_at' => $at, 'last_saved_at' => $at,
            ]);
        }
    }
}
