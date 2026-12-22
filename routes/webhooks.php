<?php

use App\Http\Controllers\PaymongoWebhookController;
use App\Http\Middleware\VerifyPaymongoSignature;
use Illuminate\Support\Facades\Route;

/* Messages from other services, let in by their signature: no session and no CSRF token. */
Route::post('webhooks/paymongo', PaymongoWebhookController::class)
    ->middleware(['throttle:300,1', VerifyPaymongoSignature::class])
    ->name('webhooks.paymongo');
