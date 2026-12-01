<?php

use App\Http\Controllers\WebhookTahiryController;
use Illuminate\Support\Facades\Route;

// Webhooks du portail Tahiry : sans session ni CSRF, protégés par la signature HMAC
Route::post('/webhooks/tahiry', [WebhookTahiryController::class, 'recevoir'])
    ->middleware('throttle:120,1')
    ->name('webhooks.tahiry');
