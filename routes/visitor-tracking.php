<?php

use App\Http\Controllers\Admin\VisitorController;
use App\Http\Controllers\VisitorTrackingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Suivi des visiteurs — chargé par VisitorTrackingServiceProvider
|--------------------------------------------------------------------------
*/

// Réception des actions envoyées par le navigateur (sans jeton CSRF, voir le provider)
Route::middleware(['web', 'throttle:visitor-tracking'])
    ->post('/vt/collect', [VisitorTrackingController::class, 'collect'])
    ->name('visitor-tracking.collect');

// Back-office : consultation des appareils et de leurs actions
Route::middleware(['web', 'auth', 'is.admin', 'must.change.password'])
    ->prefix('z9qz-e3m/r6vz-k2w')
    ->name('admin.visitors.')
    ->controller(VisitorController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{device}', 'show')->name('show')->whereUuid('device');
        Route::get('/p/{pageView}', 'pageView')->name('page-view')->whereUuid('pageView');
    });
