<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            ActivityLogger::logError(
                errorType: 'authorization_error',
                message: 'Percobaan akses halaman tanpa izin role.',
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'FORBIDDEN_ROLE',
                extraPayload: [
                    'required_roles' => $roles,
                    'actual_role'    => $user->role ?? 'guest',
                    'target_url'     => $request->fullUrl(),
                ]
            );

            // Jika instruktur membuka halaman khusus admin, kembalikan ke halaman Tryout
            if ($user && $user->role === 'instructor') {
                return redirect()->route('admin.tryouts.index')
                    ->with('error', 'Anda tidak memiliki izin mengakses menu tersebut.');
            }

            // Jika siswa mencoba mengakses /control-admin, kembalikan ke dashboard peserta
            if ($user && $user->role === 'student') {
                return redirect()->route('dashboard')
                    ->with('error', 'Halaman tersebut hanya untuk Admin / Instruktur.');
            }

            abort(403, 'Akses ditolak.');
        }

        return $next($request);
    }
}