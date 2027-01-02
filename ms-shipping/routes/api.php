<?php

use App\Http\Controllers\Api\OrderStatusController;
use App\Http\Controllers\Api\ShipmentController;
use App\Http\Controllers\Api\ShipmentDispatchController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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

Route::get('/orders/{order}/status', [OrderStatusController::class, 'show']);
Route::post('/orders/{order}/dispatch', [ShipmentDispatchController::class, 'dispatch']);
Route::get('/shipments', [ShipmentController::class, 'index']);
