<?php

namespace Database\Seeders;

use App\Models\Auth\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Membuat satu admin awal bila belum ada admin. Password acak ditampilkan sekali di terminal.
 * Tidak pernah mengubah user yang sudah ada.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('name', 'admin')->first();
        if (! $role || User::where('role_id', $role->id)->exists()) {
            return;
        }

        $email = env('SEED_ADMIN_EMAIL', 'admin@localhost.test');
        if (User::where('email', $email)->exists()) {
            return;
        }

        $password = Str::password(20);
        User::create([
            'name'     => 'Admin Utama',
            'email'    => $email,
            'password' => Hash::make($password),
            'role_id'  => $role->id,
        ]);

        $this->command?->warn("Admin awal: {$email} / {$password} (tampil sekali ini saja)");
    }
}
