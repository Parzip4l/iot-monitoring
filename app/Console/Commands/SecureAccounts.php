<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Security\SessionStore;
use App\Support\Security\WeakAccounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Tampilkan akun template dan akun dengan password lemah. Dengan --lock, password-nya diganti acak (tidak
 * ditampilkan) dan semua sesi login dihapus, sehingga pemilik sah memakai user:password.
 */
class SecureAccounts extends Command
{
    protected $signature = 'user:audit
        {--lock : Kunci akun yang ditandai dan keluarkan semua sesi login}
        {--email=* : Ikut tandai akun ini (mis. akun pentest)}';

    protected $description = 'Cari akun template atau password lemah, opsional langsung dikunci';

    public function handle(WeakAccounts $weak, SessionStore $sessions): int
    {
        $this->table(['Email', 'Role'], User::with('role')->orderBy('id')->get()->map(fn(User $u) => [
            $u->email, $u->role?->name ?? '-',
        ]));

        $found = $weak->find($this->option('email'));
        if ($found->isEmpty()) {
            $this->info('Tidak ada akun template atau password lemah.');

            return self::SUCCESS;
        }

        foreach ($found as $row) {
            $this->warn("{$row['user']->email}: {$row['reason']}");
        }

        if (! $this->option('lock')) {
            $this->line('Jalankan lagi dengan --lock untuk mengunci akun di atas.');

            return self::FAILURE;
        }

        foreach ($found as $row) {
            $row['user']->forceFill([
                'password'       => Hash::make(Str::random(40)),
                'remember_token' => Str::random(60),
            ])->save();
        }
        $sessions->flush();

        $this->info("{$found->count()} akun dikunci dan semua sesi login dihapus.");
        $this->line('Buat password baru untuk akun yang masih dipakai: php artisan user:password <email>');

        return self::SUCCESS;
    }
}
