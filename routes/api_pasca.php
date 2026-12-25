<?php

use App\Http\Controllers\Api\PascaController;
use Illuminate\Support\Facades\Route;

// Tagihan (pascabayar): pembeli bayar QRIS, agen bayar dari saldo.
Route::middleware(['tenant', 'auth:sanctum', 'tenant.access', 'role:agen,user'])->prefix('pasca')->group(function () {
    Route::get('/groups', [PascaController::class, 'groups'])->middleware('throttle:120,1');
    Route::get('/products', [PascaController::class, 'products'])->middleware('throttle:120,1');
    Route::post('/inquiry', [PascaController::class, 'inquiry'])->middleware('throttle:20,1');
    Route::post('/checkout', [PascaController::class, 'checkout'])->middleware(['throttle:10,1', \App\Http\Middleware\RequireAgentPin::class . ':app']);
});