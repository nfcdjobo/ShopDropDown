<?php

use App\Http\Controllers\Admin\PaymentAdminController;
use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Paiement en ligne CinetPay — chargé par PaymentServiceProvider
|--------------------------------------------------------------------------
*/

// Le client paie / relance le paiement de sa commande
Route::middleware(['web', 'auth', 'must.change.password', 'throttle:payment-start'])
    ->post('/f2tz-x5p/{order:order_number}/p8yz-c4n', [PaymentController::class, 'pay'])
    ->name('customer.orders.pay');

// Retour du navigateur depuis CinetPay (GET ou POST selon CinetPay ; sans jeton CSRF)
Route::middleware(['web', 'throttle:payment-callback'])
    ->match(['get', 'post'], '/c7pz-r2n/{payment:reference}', [PaymentController::class, 'return'])
    ->name('payments.return');

// Notification serveur à serveur de CinetPay (notify_url)
Route::middleware(['api', 'throttle:payment-callback'])
    ->post('/c7pz-w5h', [PaymentController::class, 'notify'])
    ->name('payments.notify');

// Back-office : vérifier l'état réel des paiements d'une commande auprès de CinetPay
Route::middleware(['web', 'auth', 'is.admin', 'must.change.password'])
    ->post('/z9qz-e3m/b5kz-y7r/{order}/k2vz-s8p', [PaymentAdminController::class, 'sync'])
    ->name('admin.orders.payments.sync');

// Back-office : registre des paiements (en ligne + saisis par l'administration)
Route::middleware(['web', 'auth', 'is.admin', 'must.change.password'])
    ->prefix('z9qz-e3m')
    ->name('admin.')
    ->group(function () {
        Route::get('/m4pz-q8c', [PaymentAdminController::class, 'index'])->name('payments.index');
        Route::get('/m4pz-q8c/x2ez-v6t', [PaymentAdminController::class, 'export'])->name('payments.export');

        // Paiement reçu hors plateforme (espèces, mobile money direct, virement…)
        Route::post('/b5kz-y7r/{order}/h3nz-w4e', [PaymentAdminController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('orders.payments.store');

        // Annulation tracée d'un paiement saisi par erreur
        Route::post('/b5kz-y7r/{order}/h3nz-w4e/{payment}/a6vz-k1d', [PaymentAdminController::class, 'void'])
            ->name('orders.payments.void');
    });
