<?php

use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderTrackingController;
use Illuminate\Support\Facades\Route;

Route::apiResource('clients', ClientController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
Route::patch('/clients/{client}/restore', [ClientController::class, 'restore']);
Route::apiResource('orders', OrderController::class)->only(['index', 'store', 'show']);
Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
Route::get('/orders/{order}/tracking', [OrderTrackingController::class, 'show']);
