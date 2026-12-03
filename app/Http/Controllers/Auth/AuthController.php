<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function __construct(private AuditService $audit) {}

    public function showLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $username = trim($credentials['username']);
        $throttleKey = 'login:' . strtolower($username) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            Log::warning('AUTH_LOGIN_RATE_LIMITED', [
                'username' => $username,
                'ip' => $request->ip(),
                'retry_after_seconds' => $seconds,
            ]);
            throw ValidationException::withMessages([
                'username' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }

        $user = User::where('username', $username)->first();
        $hashCheck = $user ? Hash::check($credentials['password'], $user->password) : false;

        if (! $user || ! $hashCheck) {
            $dbConn = (string) config('database.default');
            Log::warning('AUTH_LOGIN_FAILED', [
                'username_input' => $username,
                'user_found' => (bool) $user,
                'user_id' => $user?->id,
                'total_users_in_db' => User::count(),
                'input_password_len' => strlen($credentials['password']),
                'stored_hash_prefix' => $user ? substr((string) $user->password, 0, 7) : null,
                'stored_hash_len' => $user ? strlen((string) $user->password) : 0,
                'hash_check' => $hashCheck,
                'hash_check_empty_string' => $user ? Hash::check('', $user->password) : false,
                'db_connection' => $dbConn,
                'db_database' => config("database.connections.{$dbConn}.database"),
                'ip' => $request->ip(),
            ]);

            RateLimiter::hit($throttleKey, 60);
            throw ValidationException::withMessages([
                'username' => 'Username atau password salah.',
            ]);
        }

        if (! $user->is_active) {
            Log::warning('AUTH_LOGIN_INACTIVE', [
                'username' => $username,
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);
            throw ValidationException::withMessages([
                'username' => 'Akun Anda dinonaktifkan. Hubungi Administrator TU.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        Auth::login($user, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate();

        Log::warning('AUTH_LOGIN_SUCCESS', [
            'username' => $user->username,
            'user_id' => $user->id,
            'must_change_password' => $user->must_change_password,
            'session_driver' => config('session.driver'),
            'session_secure_cookie' => config('session.secure'),
            'request_is_secure' => $request->isSecure(),
            'session_id_prefix' => substr($request->session()->getId(), 0, 8),
        ]);

        $user->update(['last_login_at' => now()]);
        $this->audit->log('LOGIN', 'users', $user->id, null, ['username' => $user->username], $user->id);

        if ($user->must_change_password) {
            return redirect()->route('password.force')->with('warning', 'Demi keamanan, silakan ubah password awal Anda.');
        }

        if ($user->isPortalUser()) {
            return redirect()->intended(route('portal.index'));
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $userId = Auth::id();
        if ($userId) {
            $this->audit->log('LOGOUT', 'users', $userId, null, null, $userId);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function showChangePassword(): Response
    {
        return Inertia::render('Auth/ChangePassword');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($request->string('current_password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Password saat ini tidak sesuai.',
            ]);
        }

        $user->update([
            'password' => Hash::make($request->string('password')->toString()),
            'must_change_password' => false,
        ]);

        $this->audit->log('GANTI_PASSWORD', 'users', $user->id, null, null, $user->id);

        return redirect($user->isPortalUser() ? route('portal.index') : route('dashboard'))
            ->with('success', 'Password berhasil diperbarui.');
    }
}
