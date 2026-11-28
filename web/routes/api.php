<?php

use App\Http\Controllers\Internal\PollerTargetController;
use Illuminate\Support\Facades\Route;

Route::prefix('internal/poller')
    ->middleware('poller.token')
    ->group(function () {
        Route::get('/targets', [PollerTargetController::class, 'index'])
            ->name('api.internal.poller.targets');
    });
