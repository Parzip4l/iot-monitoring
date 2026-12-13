<?php

namespace Tests\Feature;

use App\Models\General\Anomaly;
use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\General\MqttSetting;
use App\Models\General\SensorThreshold;
use App\Models\TrainManagement\TrainCars;
use App\Models\TrainManagement\TrainConfig;
use App\Models\User;
use App\Support\Iot\SensorPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IngestPipelineTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-key';

    private TrainConfig $train;
    private TrainCars $car1;
    private TrainCars $car2;
    private Device $dev1;
    private Device $dev2;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ingest.key' => self::KEY]);

        $this->train = TrainConfig::create(['name' => 'Trainset 1', 'total_gerbong' => 2]);
        $this->car1  = TrainCars::create(['train_id' => $this->train->id, 'car_number' => 1]);
        $this->car2  = TrainCars::create(['train_id' => $this->train->id, 'car_number' => 2]);
        $this->dev1  = $this->device('DEV-001', $this->car1);
        $this->dev2  = $this->device('DEV-002', $this->car2);
    }

    // ---------- Parser & rumus ----------

    public function test_noise_formula_follows_m100_spec(): void
    {
        $this->assertSame(30.0, SensorPayload::noiseDb(0));
        $this->assertSame(67.5, SensorPayload::noiseDb(2047.5));
        $this->assertSame(105.0, SensorPayload::noiseDb(4095));
    }

    public function test_voltage_formula_and_optional_field(): void
    {
        $this->assertSame(0.0, SensorPayload::voltage(0));
        $this->assertSame(1000.0, SensorPayload::voltage(4095));
        $this->assertSame(499.39, SensorPayload::voltage(2045));

        $this->assertNull(SensorPayload::parse('DEV-001,25,60,100,')->voltage);
        $this->assertSame(1000.0, SensorPayload::parse('DEV-001,25,60,100,,4095')->voltage);
        $this->assertArrayHasKey('voltage_raw', SensorPayload::parse('DEV-001,25,60,100,,5000')->errors);
    }

    public function test_voltage_is_stored_and_checked_against_threshold(): void
    {
        SensorThreshold::create(['device_id' => (string) $this->dev1->id, 'sensor_type' => 'voltage', 'max_value' => 800]);

        $this->ingest('DEV-001,25,60,100,2025-11-27 10:00:00,4095')->assertOk();

        $this->assertEquals(1000.0, MqttLog::sole()->voltage);
        $this->assertStringContainsString('Tegangan 1000 V melebihi batas maks', Anomaly::sole()->displayMessage());
    }

    public function test_parser_validates_ranges_and_timestamp(): void
    {
        $this->assertNull(SensorPayload::parse('DEV-001,25'));

        $ok = SensorPayload::parse('DEV-001, 25.5, 60%, 4095, 2025-11-27 10:00:00');
        $this->assertTrue($ok->isValid());
        $this->assertSame(60.0, $ok->humidity);
        $this->assertSame('2025-11-27 10:00:00', $ok->deviceTimestamp->format('Y-m-d H:i:s'));

        $bad = SensorPayload::parse('DEV-001,-127,abc,5000,1970-01-01');
        $this->assertFalse($bad->isValid());
        $this->assertSame(['temperature', 'humidity', 'noise_raw'], array_keys($bad->errors));
        $this->assertNull($bad->deviceTimestamp);
    }

    // ---------- Endpoint ingest ----------

    public function test_valid_reading_is_stored_and_marks_device_online(): void
    {
        $this->ingest('DEV-001,25.5,60%,4095,2025-11-27 10:00:00')->assertOk();

        $log = MqttLog::sole();
        $this->assertSame('DEV-001', $log->device_id);
        $this->assertEquals(105.0, $log->noise);
        $this->assertNotNull($log->timestamp);

        $this->dev1->refresh();
        $this->assertSame('online', $this->dev1->status);
        $this->assertTrue($this->dev1->isOnline());
    }

    public function test_garbage_device_timestamp_is_stored_as_null_instead_of_500(): void
    {
        $this->ingest('DEV-001,25,60,100,bukan-tanggal')->assertOk();

        $this->assertNull(MqttLog::sole()->timestamp);
    }

    public function test_out_of_range_values_are_rejected_but_device_is_seen(): void
    {
        $this->ingest('DEV-001,-127,60,100,')->assertStatus(422)->assertJsonPath('details.temperature', fn($m) => str_contains($m, 'di luar rentang'));

        $this->assertSame(0, MqttLog::count());
        $this->assertTrue($this->dev1->refresh()->isOnline());
    }

    public function test_online_device_without_recent_measurements_is_not_marked_normal(): void
    {
        $this->ingest('DEV-001,25,60,NaN,')->assertStatus(422);
        $this->insertLogs('DEV-002', 1, now()->subHour(), 60);
        $this->dev2->update(['last_seen_at' => now()]);

        $this->actingAs($this->user())->getJson('/api/monitoring/board')->assertOk()
            ->assertJsonPath('summary.online', 2)
            ->assertJsonPath('trains.0.status', 'no_data')
            ->assertJsonPath('trains.0.cars.0.status', 'no_data')
            ->assertJsonPath('trains.0.devices.0.status', 'no_data')
            ->assertJsonPath('trains.0.devices.1.status', 'no_data')
            ->assertJsonPath('trains.0.devices.1.reading.values.temperature.value', null);
    }

    public function test_lrv3_noise_placeholder_keeps_real_measurements_on_the_board(): void
    {
        $this->dev2->update(['serial_number' => 'train1-4', 'topic' => 'sensor/lrv']);
        MqttSetting::create(['device_id' => (string) $this->dev2->id, 'topic' => 'sensor/lrt3']);
        $payload = 'train1-4,24.5,43.3,noise1,2026-12-12 22:09:22';

        $this->postJson('/api/mqtt/store', ['topic' => 'sensor/lrt3', 'payload' => $payload],
            ['X-API-Key' => self::KEY])->assertOk();
        $log = MqttLog::sole();
        $this->assertSame($payload, $log->payload);
        $this->assertNull($log->noise);
        $this->assertNull($log->voltage);
        $device = $this->actingAs($this->user())->getJson('/api/monitoring/board')->assertOk()
            ->json('trains.0.cars.1.devices.0');
        $this->assertSame('train1-4', $device['serial']);
        $this->assertSame('normal', $device['status']);
        $this->assertSame(24.5, $device['reading']['values']['temperature']['value']);
        $this->assertSame(43.3, $device['reading']['values']['humidity']['value']);
        $this->assertNull($device['reading']['values']['noise']['value']);
    }

    public function test_unknown_device_returns_404(): void
    {
        $this->ingest('DEV-999,25,60,100,')->assertNotFound();
    }

    public function test_only_an_explicit_subscription_for_this_device_can_override_its_old_topic(): void
    {
        $this->dev1->update(['serial_number' => 'train1-4', 'topic' => 'sensor/lrv']);
        $post = fn() => $this->postJson('/api/mqtt/store', [
            'topic' => 'sensor/lrt3', 'payload' => 'train1-4,24.3,48,0,2026-12-12 21:54:53',
        ], ['X-API-Key' => self::KEY]);

        MqttSetting::create(['device_id' => (string) $this->dev2->id, 'topic' => 'sensor/lrt3']);
        $post()->assertNotFound();
        $this->assertNull($this->dev1->refresh()->last_seen_at);

        $setting = MqttSetting::create(['device_id' => (string) $this->dev1->id, 'topic' => 'sensor/lrt3']);
        $post()->assertOk()->assertJsonPath('data.device_id', 'train1-4');
        $this->assertEquals(30, MqttLog::sole()->noise);
        $setting->delete();
        $post()->assertNotFound();
        $this->assertSame(1, MqttLog::count());
    }

    public function test_empty_noise_preserves_temperature_and_humidity_without_a_false_noise_alarm(): void
    {
        $this->dev1->update(['serial_number' => 'train10-3', 'topic' => 'sensor/lrt1']);
        SensorThreshold::create([
            'device_id' => (string) $this->dev1->id, 'sensor_type' => 'noise', 'min_value' => 40,
        ]);
        $headers = ['X-API-Key' => self::KEY];
        $this->postJson('/api/mqtt/store', [
            'topic' => 'sensor/lrt1', 'payload' => 'train10-3,22.5,57.3,,2026-12-12 21:54:54',
        ], $headers)->assertOk();
        $log = MqttLog::sole();
        $this->assertEquals(22.5, $log->temperature);
        $this->assertEquals(57.3, $log->humidity);
        $this->assertNull($log->noise);
        $this->assertTrue($this->dev1->refresh()->isOnline());
        $this->assertSame(0, Anomaly::count());
        $this->getJson('/api/monitoring/realtime', $headers)->assertOk()
            ->assertJsonPath('summary.noise', null)->assertJsonPath('sensors.0.noise', null);

        $this->postJson('/api/mqtt/store', [
            'topic' => 'sensor/lrt1', 'payload' => 'train10-3,22.5,57.3,NaN,2026-12-12 21:55:00',
        ], $headers)->assertStatus(422);
        $this->assertSame(1, MqttLog::count());
    }

    public function test_threshold_violation_creates_anomaly_and_cache_is_invalidated(): void
    {
        $threshold = SensorThreshold::create([
            'device_id' => (string) $this->dev1->id, 'sensor_type' => 'temperature', 'max_value' => 50,
        ]);

        $this->ingest('DEV-001,45,60,100,')->assertOk();
        $this->assertSame(0, Anomaly::count());

        // Threshold diperketat: cache harus ikut ter-reset.
        $threshold->update(['max_value' => 40]);

        $this->ingest('DEV-001,45,60,100,')->assertOk();
        $anomaly = Anomaly::sole();
        $this->assertSame(Anomaly::TYPE_THRESHOLD, $anomaly->type);
        $this->assertSame('temperature', $anomaly->sensor_type);
        $this->assertStringContainsString('melebihi batas maks', $anomaly->displayMessage());
    }

    // ---------- Pengaturan subscriber ----------

    public function test_sync_mqtt_previews_then_repairs_only_selected_subscriber_settings(): void
    {
        $serials = ['train2-3', 'train2-4', 'train3-1', 'train3-4', 'train5-1', 'train5-2',
            'train6-1', 'train6-2', 'train6-3', 'train6-4'];
        foreach ($serials as $serial) {
            $device = $this->device($serial, $this->car1);
            $device->update(['topic' => 'sensor/lrv']);
            MqttSetting::create([
                'device_id' => (string) $device->id,
                'topic' => $serial === 'train2-4' ? 'sensor/lrv1' : 'sensor/lrv',
                'interval' => match (substr($serial, 0, 6)) {
                    'train2' => 20, 'train3' => 2000, default => 20000,
                },
            ]);
        }
        $other = MqttSetting::create(['device_id' => (string) $this->dev1->id, 'topic' => 'sensor/lrv', 'interval' => 20000]);
        $args = ['topic' => 'sensor/lrv', 'serials' => $serials, '--interval' => '20'];
        $this->artisan('iot:sync-mqtt', $args)->assertSuccessful();
        $this->assertSame(1, MqttSetting::where('topic', 'sensor/lrv')->where('interval', 20)->count());

        $args['--apply'] = true;
        $this->artisan('iot:sync-mqtt', $args)->expectsOutput('9 pengaturan MQTT diperbarui.')->assertSuccessful();
        $this->artisan('iot:sync-mqtt', $args)->expectsOutput('0 pengaturan MQTT diperbarui.')->assertSuccessful();
        $this->assertEquals(20000, $other->refresh()->interval);
        $settings = $this->getJson('/api/mqtt/settings', ['X-API-Key' => self::KEY])->assertOk()->json('settings');
        $live = collect($settings)->where('topic', 'sensor/lrv')->where('interval', 20);
        $this->assertEqualsCanonicalizing($serials, $live->pluck('device.serial_number')->all());
        $this->assertSame(0, MqttLog::count());

        $samples = [
            'train2-3,25.3,57.8,0', 'train2-4,22.9,55.8,0', 'train3-1,25.9,67.5,0',
            'train3-4,25.9,67.5,noise1', 'train5-1,23.2,64.4,678', 'train5-2,22.1,60.7,0',
            'train6-1,24.1,50,448', 'train6-2,24.1,50,571', 'train6-3,24.5,51.2,1010', 'train6-4,23.6,54.2,1010',
        ];
        foreach ($samples as $sample) {
            $this->postJson('/api/mqtt/store', [
                'topic' => 'sensor/lrv', 'payload' => $sample.',2026-12-13 07:43:18',
            ], ['X-API-Key' => self::KEY])->assertOk();
        }
        $this->assertEqualsCanonicalizing($serials, MqttLog::pluck('device_id')->all());
        $this->artisan('iot:sync-mqtt', $args)->expectsOutput('0 pengaturan MQTT diperbarui.')->assertSuccessful();
    }

    public function test_sync_mqtt_aborts_entire_batch_for_duplicate_subscriptions_or_long_interval(): void
    {
        foreach ([$this->dev1, $this->dev2] as $device) {
            $device->update(['topic' => 'sensor/lrv']);
            MqttSetting::create(['device_id' => (string) $device->id, 'topic' => 'sensor/lrv', 'interval' => 2000]);
        }
        MqttSetting::create(['device_id' => (string) $this->dev2->id, 'topic' => 'sensor/lrt5', 'interval' => 10]);
        $args = ['topic' => 'sensor/lrv', 'serials' => ['DEV-001', 'DEV-002'], '--apply' => true, '--interval' => '20'];
        $this->artisan('iot:sync-mqtt', $args)->assertFailed();
        $this->artisan('iot:sync-mqtt', [...$args, 'serials' => ['DEV-001'], '--interval' => '20000'])->assertFailed();
        $this->assertSame(2, MqttSetting::where('interval', 2000)->count());
        $this->assertSame(1, MqttSetting::where('topic', 'sensor/lrt5')->count());
        $this->actingAs($this->user('admin'))->get(route('mqtt.index'))->assertOk()
            ->assertSee('Topik perangkat berbeda')->assertSee('batas offline')->assertSee('DEV-001');
    }

    // ---------- Status online/offline ----------

    public function test_check_offline_marks_device_and_creates_single_alert(): void
    {
        $this->dev1->update(['status' => 'online', 'last_seen_at' => now()->subMinutes(10)]);
        $this->dev2->update(['status' => 'online', 'last_seen_at' => now()]);

        $this->artisan('iot:check-offline')->assertSuccessful();
        $this->artisan('iot:check-offline')->assertSuccessful();

        $this->assertSame('offline', $this->dev1->refresh()->status);
        $this->assertSame('online', $this->dev2->refresh()->status);

        $alert = Anomaly::sole();
        $this->assertSame(Anomaly::TYPE_OFFLINE, $alert->type);
        $this->assertSame($this->dev1->id, $alert->device_id);

        $this->getJson('/api/alerts/latest', ['X-API-Key' => self::KEY])
            ->assertOk()
            ->assertJsonPath('0.status', 'Offline')
            ->assertJsonPath('0.badge', 'bg-secondary');
    }

    public function test_realtime_diagram_and_summary_use_last_seen(): void
    {
        $this->dev1->update(['last_seen_at' => now()]);
        $this->dev2->update(['last_seen_at' => now()->subHour()]);

        $res = $this->getJson('/api/monitoring/realtime', ['X-API-Key' => self::KEY])->assertOk();

        $this->assertSame(50, $res->json('summary.connectivity'));
        $this->assertSame(2, $res->json('summary.devices'));

        $cars = collect($res->json('diagram.0.cars'))->keyBy('car_number');
        $this->assertSame([1, 0], [$cars[1]['online_devices'], $cars[1]['offline_devices']]);
        $this->assertSame([0, 1], [$cars[2]['online_devices'], $cars[2]['offline_devices']]);
    }

    public function test_dashboard_page_counts_online_devices(): void
    {
        $this->dev1->update(['last_seen_at' => now()]);

        $this->actingAs($this->user())
            ->get('/dashboard')
            ->assertOk()
            ->assertViewHas('deviceOnline', 1)
            ->assertViewHas('deviceOffline', 1)
            ->assertViewHas('keretaAktif', 1);
    }

    public function test_realtime_board_flags_out_of_range_and_offline_sensors(): void
    {
        \App\Models\General\SensorThreshold::create(['device_id' => (string) $this->dev1->id, 'sensor_type' => 'temperature', 'min_value' => 18, 'max_value' => 35]);
        $this->ingest('DEV-001,38.2,55,2048,2026-12-05 10:00:00')->assertSuccessful();

        $res = $this->actingAs($this->user())->getJson('/api/monitoring/board')->assertOk();

        $devices = collect($res->json('trains'))->flatMap(fn($t) => $t['devices'])->keyBy('serial');
        $this->assertSame('alert', $devices['DEV-001']['status']);
        $this->assertSame(['temperature'], $devices['DEV-001']['breaches']);
        $this->assertEquals(38.2, $devices['DEV-001']['reading']['values']['temperature']['value']);
        $this->assertSame('offline', $devices['DEV-002']['status']);
        $this->assertSame(['total' => 2, 'online' => 1, 'offline' => 1, 'alert' => 1], collect($res->json('summary'))->only(['total', 'online', 'offline', 'alert'])->all());
        $this->assertSame(1, $res->json('summary.anomalies_today'));

        // Filter per kereta tetap bekerja.
        $this->getJson('/api/monitoring/board?train_id=999999')->assertOk()->assertJsonPath('summary.total', 0);
    }

    // ---------- Analytics, report, retensi ----------

    public function test_analytics_returns_raw_points_for_small_ranges_and_all_trains(): void
    {
        $this->insertLogs('DEV-001', 10, today()->addMinute(), 60);

        $res = $this->actingAs($this->user('admin'))
            ->getJson(route('analytics.iot.data', ['start' => today()->toDateString(), 'end' => today()->toDateString()]))
            ->assertOk();

        $this->assertSame('raw', $res->json('source'));
        $this->assertSame(10, $res->json('total_points'));
        $this->assertNull($res->json('bucket_seconds'));
        $this->assertCount(10, $res->json('logs'));

        // Ringkasan per sensor: satu baris per device, yang punya data berisi rata-rata.
        $summary = collect($res->json('sensor_summary'))->keyBy('serial');
        $this->assertSame(['DEV-001', 'DEV-002'], $summary->keys()->sort()->values()->all());
        $this->assertSame(10, $summary['DEV-001']['samples']);
        $this->assertNotNull($summary['DEV-001']['temperature']['avg']);
        $this->assertNull($summary['DEV-002']['temperature']['avg']);
    }

    public function test_analytics_aggregates_large_ranges(): void
    {
        config(['iot.analytics_max_points' => 100]);
        $this->insertLogs('DEV-001', 600, now()->subHours(10), 60);

        $res = $this->actingAs($this->user('admin'))
            ->getJson(route('analytics.iot.data', ['train_id' => $this->train->id]))
            ->assertOk();

        $this->assertSame(600, $res->json('total_points'));
        $this->assertNotNull($res->json('bucket_seconds'));
        $this->assertLessThanOrEqual(100, count($res->json('logs')));
        $this->assertEqualsWithDelta(25, $res->json('avg_temperature'), 0.01);
    }

    public function test_daily_report_streams_rows_by_server_time(): void
    {
        $this->insertLogs('DEV-001', 3, today()->addHour(), 60);
        $this->insertLogs('DEV-001', 2, today()->subDay()->addHour(), 60);

        $csv = $this->actingAs($this->user('admin'))
            ->get(route('reports.daily.download', ['date' => today()->toDateString()]))
            ->assertOk()
            ->streamedContent();

        $this->assertCount(1 + 3, array_filter(explode("\n", trim($csv))));
    }

    public function test_executive_reports_summarize_rollups(): void
    {
        $this->insertLogs('DEV-001', 6, today()->addHours(2), 60);
        $this->insertLogs('DEV-001', 2, today()->subDay()->addHours(2), 60);
        // Tegangan opsional: hanya sebagian data yang punya, rata-rata tidak boleh tertarik ke 0.
        MqttLog::where('created_at', '>=', today())->orderBy('id')->limit(3)->get()->each->update(['voltage' => 220]);
        $this->insertLogs('DEV-001', 1, today()->addHours(5), 60);
        MqttLog::latest('id')->first()->update(['voltage' => 220]);
        $this->artisan('iot:rollup', ['--from' => today()->subDays(2)->toDateTimeString()])->assertSuccessful();
        Anomaly::create(['device_id' => $this->dev1->id, 'sensor_type' => 'temperature', 'value' => 99]);

        $admin = $this->user('admin');
        $daily = $this->actingAs($admin)->get(route('reports.daily'))->assertOk()->viewData('data');

        $this->assertSame(['total' => 2, 'active' => 1, 'active_prev' => 1], $daily['devices']);
        $this->assertSame(7, $daily['readings']['current']);
        $this->assertEqualsWithDelta(220, $daily['metrics']['voltage']['avg'], 0.01);
        $this->assertEqualsWithDelta(220, $daily['trains'][0]['voltage'], 0.01);
        $this->assertSame(2, $daily['readings']['previous']);
        $this->assertEqualsWithDelta(25, $daily['metrics']['temperature']['avg'], 0.01);
        $this->assertSame(1, $daily['anomalies']['threshold']);
        $this->assertCount(24, $daily['series']);
        $this->assertSame('Trainset 1 · Gerbong 1', $daily['anomalies']['top_devices'][0]['place']);

        $monthly = $this->actingAs($admin)->get(route('reports.monthly'))->assertOk()->viewData('data');
        $this->assertCount(today()->daysInMonth, $monthly['series']);

        $this->actingAs($admin)->get(route('reports.daily', ['date' => 'kemarin']))->assertSessionHasErrors('date');
    }

    public function test_log_page_filters_by_train_and_device(): void
    {
        $other = TrainConfig::create(['name' => 'Trainset 2', 'total_gerbong' => 1]);
        $otherCar = TrainCars::create(['train_id' => $other->id, 'car_number' => 1]);
        $this->device('DEV-009', $otherCar);
        $this->insertLogs('DEV-001', 3, now()->subHour(), 60);
        $this->insertLogs('DEV-009', 2, now()->subHour(), 60);

        $admin = $this->user('admin');
        $this->assertSame(5, $this->actingAs($admin)->get(route('log.index'))->assertOk()->viewData('log')->total());
        $this->assertSame(2, $this->actingAs($admin)->get(route('log.index', ['train_id' => $other->id]))->viewData('log')->total());
        $res = $this->actingAs($admin)->get(route('log.index', ['device_id' => 'DEV-001']))->assertOk();
        $this->assertSame(3, $res->viewData('log')->total());
        $res->assertSee('Trainset 1 · Gerbong 1');
    }

    public function test_prune_keeps_anomaly_history(): void
    {
        $this->insertLogs('DEV-001', 1, now()->subDays(40), 60);
        $this->insertLogs('DEV-001', 1, now()->subDay(), 60);
        $old = MqttLog::orderBy('id')->first();
        Anomaly::create(['mqtt_log_id' => $old->id, 'device_id' => $this->dev1->id, 'sensor_type' => 'temperature', 'value' => 99]);

        $this->artisan('iot:prune-logs', ['--days' => 30])->assertSuccessful();

        $this->assertSame(1, MqttLog::count());
        $this->assertNull(Anomaly::sole()->mqtt_log_id);
    }

    public function test_prune_is_disabled_by_default(): void
    {
        $this->insertLogs('DEV-001', 1, now()->subYears(2), 60);

        $this->artisan('iot:prune-logs')->assertSuccessful();

        $this->assertSame(1, MqttLog::count());
    }

    // ---------- helpers ----------

    private function ingest(string $payload)
    {
        return $this->postJson('/api/mqtt/store', ['topic' => 'lrt/sensor', 'payload' => $payload], ['X-API-Key' => self::KEY]);
    }

    private function device(string $serial, TrainCars $car): Device
    {
        return Device::create([
            'name' => $serial, 'serial_number' => $serial,
            'car_id' => $car->id, 'train_id' => $car->train_id,
        ]);
    }

    private function user(?string $role = null): User
    {
        $roleId = $role ? DB::table('roles')->insertGetId(['name' => $role, 'created_at' => now(), 'updated_at' => now()]) : null;

        return User::create([
            'name' => 'Tester', 'email' => uniqid().'@example.test', 'password' => bcrypt('x'), 'role_id' => $roleId,
        ]);
    }

    private function insertLogs(string $serial, int $count, $from, int $everySeconds): void
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $t = $from->copy()->addSeconds($i * $everySeconds);
            $rows[] = [
                'topic' => 't', 'payload' => "{$serial},25,60,100,", 'device_id' => $serial,
                'temperature' => 25, 'humidity' => 60, 'noise' => 31.8,
                'created_at' => $t, 'updated_at' => $t, 'last_saved_at' => $t,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            MqttLog::insert($chunk);
        }
    }
}
