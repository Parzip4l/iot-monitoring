<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\MqttController;
use App\Http\Controllers\General\BrokerLogController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Health check untuk uptime monitor (detail hanya dengan API key / user login).
Route::get('/health', \App\Http\Controllers\HealthController::class)->middleware('web');

// Dipakai subscriber MQTT: wajib API key (X-API-Key / Bearer).
Route::middleware('ingest.key')->group(function () {
    Route::get('/mqtt/settings', [MqttController::class, 'settings']);
    Route::post('/mqtt/store', [MqttController::class, 'store']);
    Route::post('/weight/store', [\App\Http\Controllers\Weight\WeightController::class, 'store']);
    Route::post('/broker/log', [BrokerLogController::class, 'store']);
});

// Dipakai dashboard (user login via session) atau konsumen eksternal dengan API key.
Route::middleware(['web', 'ingest.key:allow_session'])->group(function () {
    Route::get('/monitoring/realtime', [MqttController::class, 'realtime']);
    Route::get('/monitoring/summary', [MqttController::class, 'summaryByTrain']);
    Route::get('/monitoring/board', [MqttController::class, 'board']);
    Route::get('/alerts/latest', [MqttController::class, 'latestAlerts']);
});
