<?php

use App\Http\Middleware\ResolveSensorTenant;
use App\Http\Middleware\ResolveTenant;
use App\Jobs\DetectOfflineSensorsJob;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'sensor.auth' => ResolveSensorTenant::class,
        ]);

        // Tenant context MUST be established before route-model binding runs,
        // otherwise implicit bindings would resolve without the tenant scope and
        // could leak another tenant's record. Forcing these ahead of
        // SubstituteBindings guarantees isolation regardless of group order.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: ResolveTenant::class,
        );
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: ResolveSensorTenant::class,
        );
    })
    ->withSchedule(function (Illuminate\Console\Scheduling\Schedule $schedule) {
        // Offline detection runs every minute and fans out one sensor.offline
        // event per outage. It is idempotent and self-contained.
        $schedule->job(new DetectOfflineSensorsJob())->everyMinute()->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Consistent JSON error envelope for the whole API. Internal details are
        // never leaked; clients always get a safe, predictable shape.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*'));

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => $e->errors(),
                ], 422);
            }

            if ($e instanceof AuthenticationException) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            // Authorization failures and "not found" both collapse to 404 for
            // tenant-owned resources so cross-tenant access cannot be inferred.
            if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                return response()->json(['message' => 'Resource not found.'], 404);
            }

            if ($e instanceof AuthorizationException) {
                return response()->json(['message' => 'This action is unauthorized.'], 403);
            }

            if ($e instanceof HttpExceptionInterface) {
                return response()->json([
                    'message' => $e->getMessage() ?: 'Request failed.',
                ], $e->getStatusCode());
            }

            // Unexpected errors: generic message in production, detail in debug.
            return response()->json([
                'message' => config('app.debug') ? $e->getMessage() : 'Server error.',
            ], 500);
        });
    })->create();
