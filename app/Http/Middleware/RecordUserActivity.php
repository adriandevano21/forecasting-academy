<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RecordUserActivity
{
    /**
     * Path yang diabaikan dari log aktivitas reguler agar database tidak penuh spam
     */
    private array $ignoredPrefixes = [
        'assets-dashboard',
        'dashboard/css',
        'dashboard/js',
        'dashboard/admin',
        'api/client-error-log',
        'favicon.ico',
        '_debugbar',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true);
        $response = $next($request);
        $durationMs = (int) round((microtime(true) - $startTime) * 1000);

        $path = ltrim($request->path(), '/');
        foreach ($this->ignoredPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return $response;
            }
        }

        $status = $response->getStatusCode();
        $module = ActivityLogger::detectModule($request);
        $routeName = (string) optional($request->route())->getName();

        // 1. Tangkap otomatis semua HTTP Error (4xx & 5xx)
        if ($status >= 400) {
            $errorType = match (true) {
                $status === 401 => 'auth_error',
                $status === 403 => 'access_denied',
                $status === 404 => 'not_found',
                $status === 419 => 'csrf_expired',
                $status === 422 => 'validation_error',
                $status === 429 => 'rate_limit',
                default         => 'server_exception',
            };

            $errorMessage = match ($status) {
                401 => 'Akses ditolak: pengguna belum login atau sesi telah berakhir.',
                403 => 'Akses ditolak (Forbidden): peran atau hak paket tidak mencukupi.',
                404 => 'Halaman atau resource tidak ditemukan: /' . $path,
                419 => 'Token keamanan CSRF kedaluwarsa (Page Expired).',
                422 => 'Validasi input gagal pada form fitur ' . $module,
                429 => 'Batas permintaan (Rate Limit) terlampaui.',
                default => 'Terjadi kesalahan server (HTTP ' . $status . ') pada fitur ' . $module,
            };

            ActivityLogger::logError(
                errorType: $errorType,
                message: $errorMessage,
                httpStatus: $status,
                featureModule: $module,
                errorCode: 'HTTP_' . $status
            );

            return $response;
        }

        // 2. Tangkap redirect yang membawa pesan session('error') (misal gagal akses/validasi manual)
        if ($request->hasSession() && $request->session()->has('error')) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: (string) $request->session()->get('error'),
                httpStatus: 400,
                featureModule: $module,
                errorCode: 'SESSION_FLASH_ERROR'
            );
        }

        // 3. Rekam kunjungan halaman GET oleh user yang sedang login (kecuali refresh halaman admin log sendiri)
        if (
            Auth::check()
            && $request->isMethod('GET')
            && !$request->expectsJson()
            && $routeName !== 'admin.logs.export'
        ) {
            // Hindari spam jika admin hanya membuka tab log berulang kali dalam 30 detik
            if ($routeName === 'admin.dashboard' && $request->query('log_tab')) {
                return $response;
            }

            ActivityLogger::log(
                module: $module,
                action: 'view_page',
                description: 'Mengakses halaman ' . ($routeName ?: '/' . $path),
                statusCode: $status,
                durationMs: $durationMs
            );
        }

        return $response;
    }
}