<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** Ganti password dari server. Password diketik tersembunyi, tidak masuk riwayat shell. */
class SetUserPassword extends Command
{
    protected $signature = 'user:password {email}';

    protected $description = 'Ganti password satu user';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('User tidak ditemukan.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password baru');
        $validator = Validator::make(
            ['password' => $password, 'password_confirmation' => (string) $this->secret('Ulangi password')],
            ['password' => ['required', 'confirmed', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
        $this->info("Password {$user->email} sudah diganti. Sesi lama akun ini otomatis keluar.");

        return self::SUCCESS;
    }
}
