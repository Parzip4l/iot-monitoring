<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Memakai database test terpisah (lihat phpunit.xml).
 * Test yang butuh database di-skip jika database tidak tersedia.
 */
class ApiSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-ingest-key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ingest.key' => self::KEY]);
    }

    public function test_ingest_rejects_request_without_api_key(): void
    {
        $this->postJson('/api/mqtt/store', ['topic' => 't', 'payload' => 'x'])->assertStatus(401);
        $this->postJson('/api/broker/log', [])->assertStatus(401);
        $this->getJson('/api/mqtt/settings')->assertStatus(401);
    }

    public function test_ingest_rejects_wrong_api_key(): void
    {
        $this->postJson('/api/mqtt/store', ['topic' => 't', 'payload' => 'x'], ['X-API-Key' => 'salah'])
            ->assertStatus(401);
    }

    public function test_ingest_accepts_valid_key_via_header_or_bearer(): void
    {
        // Payload tidak valid -> 400 dari controller (lolos middleware, tanpa query DB).
        $this->postJson('/api/mqtt/store', ['topic' => 't', 'payload' => 'a,b'], ['X-API-Key' => self::KEY])
            ->assertStatus(400);
        $this->postJson('/api/mqtt/store', ['topic' => 't', 'payload' => 'a,b'], ['Authorization' => 'Bearer '.self::KEY])
            ->assertStatus(400);
    }

    public function test_without_key_only_the_server_itself_is_accepted(): void
    {
        config(['services.ingest.key' => null]);
        $post = fn(array $server, array $headers = []) => $this->withServerVariables($server)
            ->postJson('/api/mqtt/store', ['topic' => 't', 'payload' => 'a,b'], $headers);

        $post(['REMOTE_ADDR' => '127.0.0.1'])->assertStatus(400); // lolos middleware
        $post(['REMOTE_ADDR' => '203.0.113.9'])->assertStatus(401);
        $post(['REMOTE_ADDR' => '203.0.113.9'], ['X-Forwarded-For' => '127.0.0.1'])->assertStatus(401);
        // Diteruskan reverse proxy lokal: klien aslinya dari luar.
        $post(['REMOTE_ADDR' => '127.0.0.1'], ['X-Forwarded-For' => '203.0.113.9'])->assertStatus(401);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        foreach (['/api/mqtt/settings', '/api/monitoring/realtime', '/api/monitoring/summary', '/api/monitoring/board', '/api/alerts/latest'] as $url) {
            $this->getJson($url)->assertStatus(401);
        }
    }

    public function test_dashboard_endpoints_require_session_or_key(): void
    {
        $this->getJson('/api/monitoring/realtime')->assertStatus(401);
        $this->getJson('/api/monitoring/summary')->assertStatus(401);
        $this->getJson('/api/alerts/latest')->assertStatus(401);
    }

    public function test_dashboard_endpoints_return_real_summary_with_key(): void
    {
        $this->skipIfNoDatabase();

        $res = $this->getJson('/api/monitoring/realtime', ['X-API-Key' => self::KEY])
            ->assertOk()
            ->assertJsonStructure([
                'summary' => ['temperature', 'humidity', 'noise', 'devices', 'alerts', 'connectivity'],
                'sensors',
                'diagram',
            ]);

        $connectivity = $res->json('summary.connectivity');
        $this->assertIsInt($connectivity);
        $this->assertGreaterThanOrEqual(0, $connectivity);
        $this->assertLessThanOrEqual(100, $connectivity);

        $this->getJson('/api/alerts/latest', ['X-API-Key' => self::KEY])->assertOk();
        $this->getJson('/api/monitoring/summary', ['X-API-Key' => self::KEY])->assertOk();
    }

    public function test_dashboard_endpoints_accept_logged_in_web_user(): void
    {
        $this->skipIfNoDatabase();

        $user = new \App\Models\User();
        $user->id = 1;

        $this->actingAs($user, 'web')->getJson('/api/alerts/latest')->assertOk();
    }

    public function test_catch_all_view_route_is_removed(): void
    {
        $this->get('/maps-google')->assertNotFound();
    }

    private function skipIfNoDatabase(): void
    {
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('Database tidak tersedia: '.$e->getMessage());
        }
    }
}
