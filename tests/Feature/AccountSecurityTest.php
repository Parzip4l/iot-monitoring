<?php

namespace Tests\Feature;

use App\Models\Auth\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG = 'Kereta-Cepat-2026!';

    private function user(string $email, string $password, string $role = 'admin'): User
    {
        return User::create([
            'name' => 'T', 'email' => $email, 'password' => Hash::make($password),
            'role_id' => Role::firstOrCreate(['name' => $role])->id,
        ]);
    }

    private function attempt(string $email, string $password)
    {
        return $this->from('/login')->post('/login', compact('email', 'password'));
    }

    public function test_migration_and_seeder_create_no_known_credentials(): void
    {
        $this->assertSame(0, User::count());

        $this->seed(DatabaseSeeder::class);
        $admin = User::sole();
        $this->assertFalse(Hash::check('password123', $admin->password));

        // Seeder ulang tidak boleh menimpa password yang sudah ada.
        $hash = $admin->password;
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($hash, User::sole()->password);
    }

    public function test_login_is_locked_after_five_failures_and_alerts_once(): void
    {
        config(['iot.health.alert_webhook_url' => 'https://hook.test/x']);
        Http::fake();
        $this->user('a@lrt.test', self::STRONG);

        for ($i = 0; $i < 5; $i++) {
            $this->attempt('a@lrt.test', 'salah')->assertSessionHasErrors(['email' => 'Email atau password salah.']);
        }

        Http::assertSentCount(1);

        // Password benar pun ditolak selama terkunci; huruf besar pada email tidak mengakali batas.
        $this->attempt('A@lrt.test', self::STRONG)->assertSessionHasErrors('email');
        $this->attempt('a@lrt.test', self::STRONG)->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(16)->minutes();
        $this->attempt('a@lrt.test', self::STRONG)->assertRedirect(route('dashboard.index'));
        $this->assertAuthenticated();
    }

    public function test_one_ip_cannot_try_many_accounts(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->attempt("u{$i}@lrt.test", 'salah');
        }
        $this->user('a@lrt.test', self::STRONG);

        $this->attempt('a@lrt.test', self::STRONG)->assertSessionHasErrors('email');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
        $this->attempt('a@lrt.test', self::STRONG)->assertRedirect(route('dashboard.index'));
    }

    public function test_weak_passwords_are_rejected_when_creating_users(): void
    {
        $admin = $this->user('a@lrt.test', self::STRONG);
        $create = fn($p) => $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'B', 'email' => 'b@lrt.test', 'role_id' => $admin->role_id, 'password' => $p, 'password_confirmation' => $p,
        ]);

        $create('password123')->assertSessionHasErrors('password');
        $create(self::STRONG)->assertSessionHasNoErrors();
    }

    public function test_audit_locks_only_flagged_accounts(): void
    {
        $this->user('admin@example.com', self::STRONG);
        $this->user('lemah@lrt.test', 'password123');
        $this->user('pentest@lrt.test', self::STRONG);
        $good = $this->user('ok@lrt.test', self::STRONG);

        $this->artisan('user:audit')->assertFailed();
        $this->assertTrue(Hash::check('password123', User::firstWhere('email', 'lemah@lrt.test')->password));

        $this->artisan('user:audit', ['--lock' => true, '--email' => ['pentest@lrt.test']])->assertSuccessful();
        $this->assertFalse(Hash::check(self::STRONG, User::firstWhere('email', 'admin@example.com')->password));
        $this->assertFalse(Hash::check('password123', User::firstWhere('email', 'lemah@lrt.test')->password));
        $this->assertFalse(Hash::check(self::STRONG, User::firstWhere('email', 'pentest@lrt.test')->password));
        $this->assertTrue(Hash::check(self::STRONG, $good->fresh()->password));
    }

    public function test_password_command_and_old_session_is_logged_out(): void
    {
        $user = $this->user('a@lrt.test', self::STRONG);
        $this->attempt('a@lrt.test', self::STRONG);
        $this->get('/dashboard')->assertOk();

        $this->artisan('user:password', ['email' => $user->email])
            ->expectsQuestion('Password baru', 'lemah')->expectsQuestion('Ulangi password', 'lemah')->assertFailed();
        $this->artisan('user:password', ['email' => $user->email])
            ->expectsQuestion('Password baru', 'Ganti-Password-9!')->expectsQuestion('Ulangi password', 'Ganti-Password-9!')->assertSuccessful();

        $this->app['auth']->forgetGuards();
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_security_headers_are_present(): void
    {
        $this->get('/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
        $this->getJson('/api/health', ['Origin' => 'https://jahat.test'])->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
