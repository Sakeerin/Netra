<?php

use App\Http\Controllers\Internal\PollerTargetController;
use App\Http\Controllers\Webhooks\LineWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('internal/poller')
    ->middleware('poller.token')
    ->group(function () {
        Route::get('/targets', [PollerTargetController::class, 'index'])
            ->name('api.internal.poller.targets');
    });

Route::post('/webhooks/line', [LineWebhookController::class, 'handle'])
    ->middleware('line.signature')
    ->name('api.webhooks.line');
