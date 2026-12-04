<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BulkAlertController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderExportController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get(
        '/medications/search',
        [OrderController::class, 'index']
    );

    Route::get(
        '/orders',
        [OrderController::class, 'index']
    );

    Route::get(
        '/orders/export',
        [OrderExportController::class, 'export']
    )->middleware('throttle:10,1');

    Route::get(
        '/orders/{order}',
        [OrderController::class, 'show']
    )->whereNumber('order');

    Route::post(
        '/alerts/send',
        [AlertController::class, 'send']
    )->middleware('throttle:20,1');

    Route::post(
        '/alerts/bulk',
        [BulkAlertController::class, 'send']
    )->middleware('throttle:5,1');

    Route::get(
        '/customers/{customer}',
        [CustomerController::class, 'show']
    )->whereNumber('customer');
});
