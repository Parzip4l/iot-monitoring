<?php

namespace Tests\Feature;

use App\Models\Auth\Role;
use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\User;
use App\Models\Weight\WeightMeasurement;
use App\Services\Iot\WeightAnalysis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeightTest extends TestCase
{
    use RefreshDatabase;

    // Contoh asli dari alat.
    private const RAW = '{"deviceId":"lrv#1F","time":"2026-12-19,15:40:30","L1":10086,"R1":10070,"L2":10019,"R2":9926,"L3":9026,"R3":10086,"L4":10189,"R4":10191,"L5":10207,"R5":10061,"L6":10023,"R6":10024}';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ingest.key' => 'k']);
    }

    private function send(string $payload)
    {
        return $this->postJson('/api/weight/store', ['payload' => $payload], ['X-API-Key' => 'k']);
    }

    private function admin(): User
    {
        return User::create(['name' => 'A', 'email' => 'a@lrt.test', 'password' => 'x',
            'role_id' => Role::firstOrCreate(['name' => 'admin'])->id]);
    }

    public function test_real_payload_is_stored_apart_from_operational_data(): void
    {
        $this->send(self::RAW)->assertCreated();

        $m = WeightMeasurement::sole();
        $this->assertSame('lrv#1F', $m->device_id);
        $this->assertSame('2026-12-19 15:40:30', $m->measured_at->format('Y-m-d H:i:s'));
        $this->assertCount(12, $m->loads);
        $this->assertEquals(9026, $m->loads['L3']);
        $this->assertSame(0, MqttLog::count());
        $this->assertSame(0, Device::count());
    }

    public function test_resent_message_is_not_stored_twice(): void
    {
        $this->send(self::RAW)->assertCreated();
        $this->send(self::RAW)->assertOk()->assertJson(['duplicate' => true]);
        $this->send(str_replace('15:40:30', '16:00:00', self::RAW))->assertCreated();
        $this->assertSame(2, WeightMeasurement::count());
    }

    public function test_bad_payloads_are_rejected_and_bad_clock_uses_server_time(): void
    {
        foreach (['bukan json', '{"L1":1,"R1":2}', '{"deviceId":"a"}', '{"deviceId":"a","L1":1}',
            '{"deviceId":"a","L1":"x","R1":2}', '{"deviceId":"=cmd()","L1":1,"R1":2}'] as $bad) {
            $this->send($bad)->assertStatus(422);
        }
        $this->assertSame(0, WeightMeasurement::count());

        $this->freezeSecond();
        $this->send(str_replace('2026-12-19', '1970-01-01', self::RAW))->assertCreated();
        $this->assertTrue(WeightMeasurement::sole()->measured_at->equalTo(now()));
    }

    public function test_analysis_numbers(): void
    {
        $loads = array_filter(json_decode(self::RAW, true), 'is_int');
        $a = WeightAnalysis::build($loads, ['L1' => 10000] + $loads);

        $this->assertEquals(119908, $a['total']);
        $this->assertEquals(59550, $a['left']);
        $this->assertEquals(60358, $a['right']);
        $this->assertSame('L3', $a['farthest']['key']);
        $this->assertEqualsWithDelta(-9.67, $a['farthest']['deviation'], 0.01);
        $this->assertSame(3, $a['widest']['n']);
        $this->assertEquals(-1060, $a['widest']['diff']);
        $this->assertEquals(86, $a['axles'][0]['left']['change']);
        $this->assertEquals(86, $a['total_change']);
        $this->assertSame(0.0, WeightAnalysis::build(['L1' => 0, 'R1' => 0])['left_pct']);
    }

    public function test_page_download_and_delete(): void
    {
        $this->get('/weight')->assertRedirect(route('login'));
        $this->actingAs($this->admin())->get('/weight')->assertOk()->assertSee('Belum ada data penimbangan');

        $this->send(self::RAW);
        $this->send(str_replace(['lrv#1F', '15:40:30'], ['lrv#2F', '17:00:00'], self::RAW));
        $first = WeightMeasurement::firstWhere('device_id', 'lrv#1F');

        $this->get('/weight')->assertOk()->assertSee('119.908')->assertSee('lrv#2F')->assertSee('9,7%');
        $this->get(route('weight.index', ['device' => 'lrv#1F', 'id' => $first->id]))->assertOk()->assertSee('15:40:30');
        $this->get(route('weight.index', ['device' => 'lrv#2F', 'id' => $first->id]))->assertNotFound();

        $csv = $this->get(route('weight.download', ['device' => 'lrv#1F']))->assertOk()->streamedContent();
        $this->assertStringContainsString('L1,L2,L3', $csv);
        $this->assertStringContainsString('lrv#1F', $csv);
        $this->assertStringNotContainsString('lrv#2F', $csv);

        $this->delete(route('weight.destroy', $first))->assertRedirect(route('weight.index'));
        $this->assertSame(['lrv#2F'], WeightMeasurement::pluck('device_id')->all());
    }
}
