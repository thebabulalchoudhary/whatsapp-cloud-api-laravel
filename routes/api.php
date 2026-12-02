<?php

use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\WhatsAppController;
use Illuminate\Support\Facades\Route;

Route::prefix('whatsapp')->group(function (): void {
    Route::get('/config-status', [WhatsAppController::class, 'configStatus']);
    Route::post('/send-message', [WhatsAppController::class, 'sendMessage']);
    Route::post('/send-template', [WhatsAppController::class, 'sendTemplate']);
    Route::get('/messages', [WhatsAppController::class, 'index']);
    Route::get('/messages/{id}', [WhatsAppController::class, 'show'])->whereNumber('id');
});

Route::prefix('webhook')->group(function (): void {
    Route::get('/whatsapp', [WebhookController::class, 'verify']);
    Route::post('/whatsapp', [WebhookController::class, 'handle']);
});
