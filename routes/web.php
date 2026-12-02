<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::post('/dashboard/send-message', [DashboardController::class, 'sendTestMessage'])->name('dashboard.send-message');
Route::post('/dashboard/send-template', [DashboardController::class, 'sendTestTemplate'])->name('dashboard.send-template');
Route::post('/dashboard/verify-connection', [DashboardController::class, 'verifyConnection'])->name('dashboard.verify-connection');
