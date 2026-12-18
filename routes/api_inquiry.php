<?php

use App\Http\Controllers\Api\InquiryController;
use Illuminate\Support\Facades\Route;

// Cek data pelanggan sebelum membayar (user + agen).
Route::middleware(['tenant', 'auth:sanctum', 'tenant.access', 'role:agen,user'])->group(function () {
    Route::post('/inquiry/pln', [InquiryController::class, 'pln'])->middleware('throttle:20,1');
});