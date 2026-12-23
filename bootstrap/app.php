<?php

use App\Http\Middleware\RecordUserActivity;
use App\Http\Middleware\RoleMiddleware;
use App\Services\ActivityLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Daftarkan alias middleware pembatasan hak akses berbasis role (admin, instructor, student)
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);

        // Jalankan pencatat aktivitas & penangkap status error di seluruh route web
        $middleware->web(append: [
            RecordUserActivity::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->reportable(function (Throwable $e) {
            $httpStatus = 500;
            $errorType = 'server_exception';
            $errorCode = 'UNHANDLED_EXCEPTION';

            if ($e instanceof AuthenticationException) {
                $httpStatus = 401;
                $errorType = 'auth_error';
                $errorCode = 'UNAUTHENTICATED';
            } elseif ($e instanceof AuthorizationException) {
                $httpStatus = 403;
                $errorType = 'access_denied';
                $errorCode = 'UNAUTHORIZED_ACTION';
            } elseif ($e instanceof NotFoundHttpException) {
                $httpStatus = 404;
                $errorType = 'not_found';
                $errorCode = 'ROUTE_NOT_FOUND';
            } elseif ($e instanceof TokenMismatchException) {
                $httpStatus = 419;
                $errorType = 'csrf_expired';
                $errorCode = 'CSRF_MISMATCH';
            } elseif ($e instanceof ValidationException) {
                $httpStatus = 422;
                $errorType = 'validation_error';
                $errorCode = 'VALIDATION_FAILED';
            } elseif ($e instanceof HttpExceptionInterface) {
                $httpStatus = $e->getStatusCode();
                $errorType = $httpStatus === 403 ? 'access_denied' : ($httpStatus === 404 ? 'not_found' : 'server_exception');
                $errorCode = 'HTTP_' . $httpStatus;
            }

            $msg = $e instanceof ValidationException
                ? 'Validasi gagal: ' . implode(' | ', $e->validator->errors()->all())
                : ($e->getMessage() ?: get_class($e));

            ActivityLogger::logError(
                errorType: $errorType,
                message: $msg,
                httpStatus: $httpStatus,
                errorCode: $errorCode,
                exception: $e
            );
        });
    })->create();