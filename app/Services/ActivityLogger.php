<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ActivityLogger
{
    /**
     * Daftar field sensitif yang tidak boleh ikut tersimpan ke log
     */
    private static array $sensitiveKeys = [
        'password',
        'password_confirmation',
        'new_password',
        'new_password_confirmation',
        'current_password',
        '_token',
        'token',
        'remember_token',
    ];

    /**
     * Deteksi otomatis modul fitur berdasarkan route name / path URL
     */
    public static function detectModule(?Request $request = null): string
    {
        $request = $request ?? request();
        $path = ltrim($request->path(), '/');
        $routeName = (string) optional($request->route())->getName();

        return match (true) {
            str_starts_with($path, 'control-admin') || str_starts_with($routeName, 'admin.') => 'admin',
            str_starts_with($path, 'auth/') || str_starts_with($path, 'login') || str_starts_with($path, 'logout') => 'auth',
            str_contains($path, 'cat') || str_contains($path, 'tryout-analysis') || str_contains($path, 'tryout') => 'tryout_cat',
            str_contains($path, 'materi') || str_contains($path, 'material') => 'material',
            str_contains($path, 'psikotes') => 'psikotes',
            str_contains($path, 'diagnostik') || str_contains($path, 'diagnostic') => 'diagnostic',
            str_contains($path, 'paket') || str_contains($path, 'payment') || str_contains($path, 'checkout') || str_contains($path, 'transaksi') => 'package_payment',
            str_contains($path, 'pengaturan') || str_contains($path, 'password') => 'settings',
            str_contains($path, 'dashboard') => 'dashboard',
            $path === '' => 'beranda',
            default => 'system',
        };
    }

    /**
     * Sanitasi payload request sebelum disimpan sebagai JSON
     */
    public static function sanitizePayload(array $data): array
    {
        $cleaned = [];
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), self::$sensitiveKeys, true)) {
                $cleaned[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $cleaned[$key] = self::sanitizePayload($value);
            } elseif (is_string($value)) {
                $cleaned[$key] = Str::limit($value, 300);
            } elseif (is_scalar($value) || is_null($value)) {
                $cleaned[$key] = $value;
            }
        }
        return $cleaned;
    }

    /**
     * Catat aktivitas normal / bisnis pengguna ke tabel `user_activity_logs`
     */
    public static function log(
        string $module,
        string $action,
        string $description,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $metadata = [],
        ?int $userId = null,
        ?string $userRole = null,
        int $statusCode = 200,
        ?int $durationMs = null
    ): void {
        try {
            $request = request();
            $authUser = Auth::user();

            $resolvedUserId = $userId ?? ($authUser?->id);
            $resolvedRole = $userRole ?? ($authUser?->role ?? 'guest');

            DB::table('user_activity_logs')->insert([
                'user_id'      => $resolvedUserId,
                'user_role'    => $resolvedRole,
                'module'       => $module,
                'action'       => $action,
                'description'  => $description,
                'subject_type' => $subjectType,
                'subject_id'   => $subjectId,
                'http_method'  => $request ? $request->method() : 'CLI',
                'route_name'   => $request ? optional($request->route())->getName() : null,
                'url'          => $request ? Str::limit($request->fullUrl(), 500) : 'cli',
                'status_code'  => $statusCode,
                'duration_ms'  => $durationMs,
                'ip_address'   => $request ? $request->ip() : null,
                'user_agent'   => $request ? Str::limit((string) $request->userAgent(), 500) : null,
                'metadata'     => !empty($metadata) ? json_encode(self::sanitizePayload($metadata), JSON_UNESCAPED_UNICODE) : null,
                'created_at'   => now(),
            ]);
        } catch (Throwable $e) {
            // Jangan hentikan alur aplikasi jika logging gagal
            logger()->warning('ActivityLogger::log gagal: ' . $e->getMessage());
        }
    }

    /**
     * Catat error akses fitur / exception ke tabel `access_error_logs`
     */
    public static function logError(
        string $errorType,
        string $message,
        int $httpStatus = 500,
        ?string $featureModule = null,
        ?string $errorCode = null,
        ?Throwable $exception = null,
        array $extraPayload = [],
        ?int $userId = null,
        ?string $userRole = null
    ): void {
        try {
            $request = request();
            $authUser = Auth::user();

            $resolvedUserId = $userId ?? ($authUser?->id);
            $resolvedRole = $userRole ?? ($authUser?->role ?? 'guest');
            $module = $featureModule ?? self::detectModule($request);

            $rawPayload = $request ? array_merge($request->except(self::$sensitiveKeys), $extraPayload) : $extraPayload;
            $sanitizedPayload = self::sanitizePayload($rawPayload);

            // Hindari duplikasi error identik dalam 2 detik terakhir dari IP/URL yang sama
            $recentDuplicate = DB::table('access_error_logs')
                ->where('http_status', $httpStatus)
                ->where('error_type', $errorType)
                ->where('ip_address', $request?->ip())
                ->where('url', $request ? Str::limit($request->fullUrl(), 500) : 'cli')
                ->where('created_at', '>=', now()->subSeconds(2))
                ->exists();

            if ($recentDuplicate) {
                return;
            }

            DB::table('access_error_logs')->insert([
                'user_id'         => $resolvedUserId,
                'user_role'       => $resolvedRole,
                'feature_module'  => $module,
                'error_type'      => $errorType,
                'http_status'     => $httpStatus,
                'error_code'      => $errorCode,
                'error_message'   => Str::limit($message, 1500),
                'exception_class' => $exception ? get_class($exception) : null,
                'file_path'       => $exception ? str_replace(base_path() . DIRECTORY_SEPARATOR, '', $exception->getFile()) : null,
                'line_number'     => $exception ? $exception->getLine() : null,
                'route_name'      => $request ? optional($request->route())->getName() : null,
                'http_method'     => $request ? $request->method() : 'CLI',
                'url'             => $request ? Str::limit($request->fullUrl(), 500) : 'cli',
                'request_payload' => !empty($sanitizedPayload) ? json_encode($sanitizedPayload, JSON_UNESCAPED_UNICODE) : null,
                'ip_address'      => $request ? $request->ip() : null,
                'user_agent'      => $request ? Str::limit((string) $request->userAgent(), 500) : null,
                'is_resolved'     => 0,
                'created_at'      => now(),
            ]);
        } catch (Throwable $e) {
            logger()->warning('ActivityLogger::logError gagal: ' . $e->getMessage());
        }
    }
}