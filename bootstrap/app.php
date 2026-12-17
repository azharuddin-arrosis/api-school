<?php

use App\Http\Middleware\EnsurePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['permission' => EnsurePermission::class]);
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : '/login',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $makeError = function (Request $request, string $message, string $code, array $details, int $status) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'error' => [
                    'code' => $code,
                    'details' => $details,
                ],
                'meta' => [
                    'timestamp' => now()->toIso8601String(),
                    'request_id' => $request->header('X-Request-Id', 'req_'.Str::random(8)),
                ],
            ], $status);
        };

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($makeError) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $makeError($request, $e->getMessage() ?: 'Unauthenticated.', 'UNAUTHORIZED', [], 401);
            }
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($makeError) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $makeError($request, $e->getMessage() ?: 'Forbidden.', 'FORBIDDEN', [], 403);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($makeError) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $makeError($request, $e->getMessage() ?: 'Validasi gagal.', 'VALIDATION_ERROR', $e->errors(), 400);
            }
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($makeError) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $makeError($request, 'Data tidak ditemukan.', 'NOT_FOUND', [], 404);
            }
        });

        $exceptions->render(function (QueryException $e, Request $request) use ($makeError) {
            if ($request->is('api/*') || $request->expectsJson()) {
                Log::error('Database query error', [
                    'path' => $request->path(),
                    'sql_state' => $e->getCode(),
                    'error' => $e->getMessage(),
                ]);

                return $makeError($request, 'Terjadi gangguan pada layanan database. Silakan coba beberapa saat lagi.', 'DATABASE_ERROR', [], 500);
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($makeError) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
                $rawMessage = $e->getMessage();
                $containsSensitive = Str::contains($rawMessage, ['SQLSTATE', 'Unknown column', 'Base table or view', 'Connection:']);

                if ($status >= 500 || $containsSensitive) {
                    Log::error('Unhandled API exception', [
                        'path' => $request->path(),
                        'exception' => $e::class,
                        'error' => $rawMessage,
                    ]);

                    return $makeError($request, 'Terjadi kesalahan pada server. Silakan coba beberapa saat lagi.', 'INTERNAL_SERVER_ERROR', [], $status >= 400 ? $status : 500);
                }

                return $makeError($request, $rawMessage ?: 'Permintaan gagal diproses.', 'HTTP_ERROR', [], $status);
            }
        });
    })->create();
