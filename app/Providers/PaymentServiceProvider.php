<?php

namespace App\Providers;

use App\Console\Commands\DiagnoseCinetPay;
use App\Console\Commands\ReconcilePayments;
use App\Services\Payment\CinetPayClient;
use App\Services\Payment\OrderPaymentService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Paiement en ligne CinetPay : tout est branché ici
 * (services, routes, exemption CSRF du retour CinetPay, limites de débit, tâche planifiée).
 */
class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CinetPayClient::class);
        $this->app->singleton(OrderPaymentService::class);
    }

    public function boot(): void
    {
        // CinetPay peut renvoyer le client en POST : pas de jeton CSRF possible.
        // Le retour ne crédite rien, il déclenche seulement une vérification auprès de l'API.
        PreventRequestForgery::except(['c7pz-r2n/*', 'c7pz-w5h']);

        RateLimiter::for('payment-start', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('payment-callback', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        $this->loadRoutesFrom(base_path('routes/payment.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([ReconcilePayments::class, DiagnoseCinetPay::class]);

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
            });
        }
    }
}
