<?php

namespace App\Support\Security;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

/** Mencari akun bawaan template dan akun dengan password yang umum ditebak. */
class WeakAccounts
{
    public const TEMPLATE_EMAILS = ['admin@themesbrand.com', 'admin@example.com', 'user@example.com'];

    private const COMMON_PASSWORDS = [
        '12345678', '123456', '123456789', 'password', 'password123', 'Password123', 'admin', 'admin123',
        'administrator', 'qwerty', 'secret', 'pentest', 'pentest123', 'lrtj', 'lrtjakarta', 'lrtjakarta123',
    ];

    /**
     * @param  array<int, string>  $emails  akun tambahan yang ingin ikut dikunci
     * @return Collection<int, array{user: User, reason: string}>
     */
    public function find(array $emails = []): Collection
    {
        return User::with('role')->orderBy('id')->get()
            ->map(fn(User $u) => ['user' => $u, 'reason' => in_array($u->email, $emails, true) ? 'dipilih lewat --email' : $this->reason($u)])
            ->filter(fn($r) => $r['reason'] !== null)
            ->values();
    }

    private function reason(User $user): ?string
    {
        $candidates = [...self::COMMON_PASSWORDS, $user->email, strstr($user->email, '@', true)];
        foreach ($candidates as $password) {
            if (Hash::check($password, $user->password)) {
                return 'password mudah ditebak';
            }
        }

        // Password-nya bisa saja sudah diganti pihak lain, jadi akun template selalu ditandai.
        return in_array($user->email, self::TEMPLATE_EMAILS, true) ? 'akun bawaan template' : null;
    }
}
