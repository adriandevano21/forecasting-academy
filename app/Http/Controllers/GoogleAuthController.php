<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use GuzzleHttp\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    /**
     * Menentukan URL tujuan default berdasarkan role pengguna.
     * - admin      -> /control-admin (Ringkasan & Alur)
     * - instructor -> /control-admin/tryouts (Akademik & Smart CBT)
     * - student    -> /dashboard (Dashboard Peserta)
     */
    protected function getDefaultRouteByRole(?string $role): string
    {
        return match ($role) {
            'admin'      => route('admin.dashboard'),
            'instructor' => route('admin.tryouts.index'),
            default      => route('dashboard'),
        };
    }

    /**
     * Menentukan pesan sambutan berdasarkan role pengguna.
     */
    protected function getWelcomeMessage(User $user): string
    {
        return match ($user->role) {
            'admin'      => 'Selamat datang di Control Center, ' . $user->name . '!',
            'instructor' => 'Selamat datang di Panel Instruktur, ' . $user->name . '!',
            default      => 'Selamat datang kembali, ' . $user->name . '!',
        };
    }

    /**
     * Memastikan redirect intended tidak mengarahkan user ke URL di luar hak aksesnya
     * (misalnya saat berganti akun Admin -> Instruktur/Siswa di browser yang sama).
     */
    protected function redirectAfterLogin(Request $request, User $user)
    {
        $defaultRoute = $this->getDefaultRouteByRole($user->role);
        $intendedUrl  = $request->session()->get('url.intended');

        if ($intendedUrl) {
            $path = '/' . ltrim((string) parse_url($intendedUrl, PHP_URL_PATH), '/');

            if ($user->role === 'instructor') {
                $allowedInstructorPrefixes = [
                    '/control-admin/tryouts',
                    '/control-admin/questions',
                    '/control-admin/materials',
                    '/control-admin/curriculum',
                    '/dashboard',
                ];

                $isAllowed = false;
                foreach ($allowedInstructorPrefixes as $prefix) {
                    if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                        $isAllowed = true;
                        break;
                    }
                }

                if (!$isAllowed) {
                    $request->session()->forget('url.intended');
                }
            } elseif ($user->role !== 'admin') {
                // Siswa tidak boleh di-redirect ke rute /control-admin
                if ($path === '/control-admin' || str_starts_with($path, '/control-admin/')) {
                    $request->session()->forget('url.intended');
                }
            }
        }

        return redirect()->intended($defaultRoute)
            ->with('success', $this->getWelcomeMessage($user));
    }

    public function showLoginForm()
    {
        if (Auth::check()) {
            return redirect()->to($this->getDefaultRouteByRole(Auth::user()->role));
        }

        return redirect()->route('beranda')->with('open_login_modal', true);
    }

    public function loginWithPassword(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user) {
            ActivityLogger::logError(
                errorType: 'auth_error',
                message: 'Percobaan login manual gagal: email tidak terdaftar (' . $request->input('email') . ').',
                httpStatus: 401,
                featureModule: 'auth',
                errorCode: 'EMAIL_NOT_FOUND',
                extraPayload: ['attempted_email' => $request->input('email')]
            );

            return back()->withErrors(['email' => 'Email tidak terdaftar di sistem kami.'])->withInput();
        }

        if (empty($user->password)) {
            ActivityLogger::logError(
                errorType: 'auth_error',
                message: 'Percobaan login manual pada akun Google-only tanpa password: ' . $request->input('email'),
                httpStatus: 401,
                featureModule: 'auth',
                errorCode: 'GOOGLE_ACCOUNT_NO_PASSWORD',
                extraPayload: ['attempted_email' => $request->input('email')],
                userId: $user->id,
                userRole: $user->role
            );

            return back()->withErrors([
                'email' => 'Akun ini terdaftar via Google. Silakan masuk dengan Google lalu atur password di Dashboard.'
            ])->withInput();
        }

        if (Auth::attempt(['email' => $request->email, 'password' => $request->password], $request->boolean('remember'))) {
            $request->session()->regenerate();

            $loggedUser = Auth::user();

            ActivityLogger::log(
                module: 'auth',
                action: 'login_manual',
                description: "User {$loggedUser->name} ({$loggedUser->email}) berhasil login menggunakan Email & Password.",
                subjectType: 'users',
                subjectId: $loggedUser->id,
                metadata: ['email' => $loggedUser->email],
                userId: $loggedUser->id,
                userRole: $loggedUser->role
            );

            return $this->redirectAfterLogin($request, $loggedUser);
        }

        ActivityLogger::logError(
            errorType: 'auth_error',
            message: 'Percobaan login manual gagal (password salah) untuk email: ' . $request->input('email'),
            httpStatus: 401,
            featureModule: 'auth',
            errorCode: 'INVALID_CREDENTIALS',
            extraPayload: ['attempted_email' => $request->input('email')],
            userId: $user->id,
            userRole: $user->role
        );

        return back()->withErrors(['email' => 'Email atau password salah.'])->withInput();
    }

    public function redirect()
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request)
    {
        try {
            /** @var \Laravel\Socialite\Two\AbstractProvider $driver */
            $driver = Socialite::driver('google');

            $googleUser = $driver
                ->stateless()
                ->setHttpClient(new Client(['verify' => false]))
                ->user();

            $user = User::updateOrCreate(
                ['email' => $googleUser->getEmail()],
                [
                    'name'      => $googleUser->getName(),
                    'google_id' => $googleUser->getId(),
                    'avatar'    => $googleUser->getAvatar(),
                ]
            );

            if (!$user->role) {
                $user->role = 'student';
                $user->save();
            }

            Auth::login($user, true);
            $request->session()->regenerate();

            ActivityLogger::log(
                module: 'auth',
                action: 'login_google',
                description: "User {$user->name} ({$user->email}) berhasil login menggunakan Google OAuth.",
                subjectType: 'users',
                subjectId: $user->id,
                metadata: ['provider' => 'google', 'email' => $user->email],
                userId: $user->id,
                userRole: $user->role
            );

            return $this->redirectAfterLogin($request, $user);
        } catch (\Throwable $e) {
            ActivityLogger::logError(
                errorType: 'auth_error',
                message: 'Gagal autentikasi Google OAuth: ' . $e->getMessage(),
                httpStatus: 401,
                featureModule: 'auth',
                errorCode: 'GOOGLE_OAUTH_FAILED',
                exception: $e
            );

            return redirect()->route('beranda')
                ->with('open_login_modal', true)
                ->with('error', 'Gagal masuk dengan Google: ' . $e->getMessage());
        }
    }

    public function logout(Request $request)
    {
        if (Auth::check()) {
            $u = Auth::user();
            ActivityLogger::log(
                module: 'auth',
                action: 'logout',
                description: "User {$u->name} keluar (logout) dari sistem.",
                subjectType: 'users',
                subjectId: $u->id,
                userId: $u->id,
                userRole: $u->role
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('beranda');
    }
}