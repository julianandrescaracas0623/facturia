<?php

use App\Http\Controllers\Webhooks\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

// Fuera del grupo `web`: sin sesión, sin CSRF, sin Inertia. Autenticación por
// secreto en cabecera (RF-11.1) y throttle dedicado.
Route::post('/webhooks/telegram', TelegramWebhookController::class)
    ->middleware('throttle:webhook-telegram')
    ->name('webhooks.telegram');
