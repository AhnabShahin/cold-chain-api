<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AlertRuleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ReadingController;
use App\Http\Controllers\Api\SensorController;
use App\Http\Controllers\Api\SensorStatusController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WebhookDeliveryController;
use App\Http\Controllers\Api\WebhookEndpointController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication (no tenant context required yet)
|--------------------------------------------------------------------------
*/
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:api');

/*
|--------------------------------------------------------------------------
| Reading ingestion — authenticated by SENSOR API KEY, not a user.
| Tenant is resolved from the key; heavily rate limited.
|--------------------------------------------------------------------------
*/
Route::post('/readings', [ReadingController::class, 'store'])
    ->middleware(['sensor.auth', 'throttle:readings']);

/*
|--------------------------------------------------------------------------
| Dashboard API — Sanctum token + X-Tenant-ID tenant resolution.
| Every route below is tenant-isolated and rate limited.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'tenant', 'throttle:api'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Managed resources (write actions are Owner-only via policies).
    Route::apiResource('sensors', SensorController::class);
    Route::apiResource('alert-rules', AlertRuleController::class);
    Route::apiResource('webhook-endpoints', WebhookEndpointController::class);
    Route::apiResource('users', UserController::class);

    // Reporting (read-only; both roles).
    Route::get('/reports/alerts', [AlertController::class, 'index']);
    Route::get('/reports/sensor-status', [SensorStatusController::class, 'index']);
    Route::get('/reports/webhook-deliveries', [WebhookDeliveryController::class, 'index']);

    // Webhook delivery detail + manual re-send (Owner-only).
    Route::get('/webhook-deliveries/{webhook_delivery}', [WebhookDeliveryController::class, 'show']);
    Route::post('/webhook-deliveries/{webhook_delivery}/resend', [WebhookDeliveryController::class, 'resend']);
});
