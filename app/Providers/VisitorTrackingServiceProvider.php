<?php

namespace App\Providers;

use App\Models\VisitorDevice;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Suivi des appareils et actions des visiteurs : tout est branché ici
 * (routes, exemption CSRF, limite de débit, purge nocturne).
 * Le middleware TrackVisitor est ajouté au groupe « web » dans bootstrap/app.php.
 */
class VisitorTrackingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // navigator.sendBeacon ne peut pas envoyer l'en-tête CSRF ; l'appareil est
        // reconnu par son cookie et la page vue doit lui appartenir.
        PreventRequestForgery::except(['vt/collect']);

        RateLimiter::for('visitor-tracking', function (Request $request) {
            return Limit::perMinute((int) config('visitor_tracking.rate_limit_per_minute', 240))->by($request->ip());
        });

        $this->loadRoutesFrom(base_path('routes/visitor-tracking.php'));

        // Purge des données anciennes, chaque nuit
        Artisan::command('visitors:purge', function () {
            $days = (int) config('visitor_tracking.retention_days', 365);
            if ($days <= 0) {
                $this->info('Conservation illimitée : rien à supprimer.');

                return;
            }

            $limit = now()->subDays($days);
            $deleted = 0;
            // La suppression d'un appareil supprime ses visites, pages vues et actions (cascade)
            VisitorDevice::where('last_seen_at', '<', $limit)->chunkById(200, function ($devices) use (&$deleted) {
                $deleted += VisitorDevice::whereIn('id', $devices->pluck('id'))->delete();
            });
            \App\Models\VisitorSession::where('last_activity_at', '<', $limit)->delete();

            $this->info("{$deleted} appareil(s) inactif(s) depuis plus de {$days} jours supprimé(s).");
        })->purpose('Supprime les données de suivi des visiteurs plus anciennes que la durée de conservation');

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('visitors:purge')->dailyAt('03:30')->withoutOverlapping();
        });
    }
}
