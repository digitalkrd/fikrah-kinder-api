<?php

use App\Services\ApiResponseService;
use Illuminate\Foundation\Application;
use App\Http\Middleware\StudentAndStaffMiddleware;
use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Auth\AuthenticationException;
use App\Http\Middleware\CheckPermissionMiddleware;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'locale' => SetLocaleMiddleware::class,
            'academic-year-write' => \App\Http\Middleware\AcademicYearWriteTransaction::class,
            'hasPermission' => CheckPermissionMiddleware::class,
            'student-staff' => StudentAndStaffMiddleware::class,
            'super-admin' => \App\Http\Middleware\SuperAdminMiddleware::class,
            'tenant-input' => \App\Http\Middleware\TenantInputGuard::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // $exceptions->renderable(function (Throwable $e, $request) {

        //     if ($request->expectsJson()) {

        //         return ApiResponseService::error(
        //             config('app.debug') ? $e->getMessage() : 'Internal Server Error',
        //             'Internal Server Error'
        //         );
        //     }
        // });
        // Model not found
        $exceptions->renderable(function (NotFoundHttpException $e, $request) {
            if ($request->expectsJson() && $e->getPrevious() instanceof ModelNotFoundException) {
                return ApiResponseService::error(
                    $e->getMessage(),
                    'Model Not Found',
                    404
                );
            }
        });

        $exceptions->renderable(function (\Illuminate\Database\QueryException $exception, $request) {
            if ($request->expectsJson() && str_contains($exception->getMessage(), \App\Database\AcademicYearLocks::MESSAGE)) {
                return ApiResponseService::error(
                    ['code' => \App\Database\AcademicYearLocks::MESSAGE],
                    'This academic year is locked. Ask a school administrator to unlock it before making corrections.',
                    409
                );
            }
        });

        // Too many requests
        $exceptions->renderable(function (ThrottleRequestsException $e, $request) {
            if ($request->expectsJson()) {
                return ApiResponseService::error(
                    $e->getMessage(),
                    'Too Many Requests',
                    429
                );
            }
        });

        // Catch unauthenticated (401) errors
        $exceptions->renderable(function (AuthenticationException $e, $request) {
            if ($request->expectsJson()) {
                return ApiResponseService::error(
                    $e->getMessage(),
                    'Unauthenticated',
                    401
                );
            }
        });
    })
    ->create();
