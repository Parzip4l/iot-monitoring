<?php

namespace App\Http\Controllers\Auth;

use App\Helpers\LogActivity;
use App\Http\Controllers\Controller;
use App\Support\Security\AlertNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use App\Models\User;
use App\Models\Auth\Role;

class UserManagementController extends Controller
{
    private const LOCKOUT_SECONDS = 900;

    /**
     * Login view
     */
    public function showLogin()
    {
        return view('auth.login');
    }

    /**
     * Proses login
     */
    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|string|email|max:255',
            'password' => 'required|string|max:255',
        ]);

        $limits = $this->loginLimits($request);
        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

                return back()->withErrors([
                    'email' => "Terlalu banyak percobaan login. Coba lagi dalam {$minutes} menit.",
                ])->onlyInput('email');
            }
        }

        if (Auth::attempt($request->only('email', 'password'), $request->filled('remember'))) {
            RateLimiter::clear($limits[0][0]);
            $request->session()->regenerate();

            return redirect()->route('dashboard.index');
        }

        $this->recordFailedLogin($request, $limits);

        return back()->withErrors([
            'email' => 'Email atau password salah.',
        ])->onlyInput('email');
    }

    /**
     * Batas percobaan gagal: 5x per akun dari satu IP, dan 30x per IP untuk semua akun.
     *
     * @return array<int, array{0: string, 1: int}>
     */
    private function loginLimits(Request $request): array
    {
        return [
            ['login:'.sha1(Str::lower($request->input('email')).'|'.$request->ip()), 5],
            ['login-ip:'.$request->ip(), 30],
        ];
    }

    private function recordFailedLogin(Request $request, array $limits): void
    {
        $context = ['email' => $request->input('email'), 'ip' => $request->ip()];
        Log::warning('Login gagal', $context);

        foreach ($limits as [$key, $max]) {
            // Notifikasi hanya saat batas baru tercapai, bukan di setiap percobaan.
            if (RateLimiter::hit($key, self::LOCKOUT_SECONDS) === $max) {
                Log::critical('Login dikunci sementara karena terlalu banyak percobaan gagal', $context);
                LogActivity::addToLog("Login dikunci sementara: {$context['email']}");

                if (Cache::add('login_lockout_alerted', true, now()->addMinutes(5))) {
                    $ip = $context['ip'];
                    dispatch(fn() => app(AlertNotifier::class)->send("🔴 IoT Monitoring: percobaan login gagal berulang dari {$ip}"))->afterResponse();
                }
            }
        }
    }

    /**
     * Logout
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Logout berhasil');
    }

    /**
     * List user (khusus admin)
     */
    public function index()
    {
        $users = User::with('role')->get();
        return view('pages.admin.user.index', compact('users'));
    }

    /**
     * Show form create user (khusus admin)
     */
    public function create()
    {
        $roles = Role::all();
        return view('pages.admin.user.create', compact('roles'));
    }

    /**
     * Store user baru (oleh admin)
     */
    public function store(Request $request)
    {
        $request->validate([
            'name'     => 'required|string|max:100',
            'email'    => 'required|email|unique:users',
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'role_id'  => 'required|exists:roles,id',
        ]);

        User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'role_id'  => $request->role_id,
        ]);

        return redirect()->route('admin.users.index')->with('success', 'User berhasil dibuat');
    }

    public function edit($id)
    {
        $user  = User::findOrFail($id);
        $roles = Role::all();
        return view('pages.admin.user.edit', compact('user', 'roles'));
    }

    /**
     * Update user
     */
    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $request->validate([
            'name'     => 'required|string|max:100',
            'email'    => 'required|email|unique:users,email,' . $id,
            'role_id'  => 'required|exists:roles,id',
            'password' => ['nullable', 'string', 'confirmed', Password::defaults()],
        ]);

        $data = $request->only(['name', 'email', 'role_id']);
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        return redirect()->route('admin.users.index')->with('success', 'User berhasil diperbarui');
    }

    /**
     * Hapus user
     */
    public function destroy($id)
    {
        $user = User::findOrFail($id);
        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User berhasil dihapus');
    }
}
