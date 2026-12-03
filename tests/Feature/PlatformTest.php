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
        config(['services.ingest.key' => self::KEY]);
        $train = \App\Models\TrainManagement\TrainConfig::create(['name' => 'T1']);
        Device::create(['name' => 'D1', 'serial_number' => 'DEV-001', 'train_id' => $train->id]);
    }

    // ---------- Subscriber MQTT ----------

    public function test_subscriber_handles_messages_through_shared_ingest_service(): void
    {
        $cmd = app(MqttSubscribe::class);
        $ingest = app(SensorIngestService::class);

        $this->assertSame(IngestResult::STORED, $cmd->handleMessage($ingest, 'lrt/s', 'DEV-001,25,60,4095,')->status);
        $this->assertSame(IngestResult::UNKNOWN_DEVICE, $cmd->handleMessage($ingest, 'lrt/s', 'DEV-404,25,60,1,')->status);
        $this->assertSame(IngestResult::INVALID_FORMAT, $cmd->handleMessage($ingest, 'lrt/s', 'rusak')->status);

        // Pesan retained (pembacaan lama yang dikirim ulang broker) diabaikan.
        $this->assertNull($cmd->handleMessage($ingest, 'lrt/s', 'DEV-001,25,60,1,', retained: true));

        $this->assertSame(1, MqttLog::count());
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
