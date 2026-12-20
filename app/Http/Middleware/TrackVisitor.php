<?php

namespace App\Http\Middleware;

use App\Services\VisitorTracking\VisitorTracker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Enregistre chaque requête des visiteurs (sauf administrateurs connectés)
 * et ajoute le script de suivi des actions aux pages HTML.
 *
 * Ajouté au groupe « web » dans bootstrap/app.php.
 * Une erreur de suivi ne doit jamais casser la boutique : elle est seulement journalisée.
 */
class TrackVisitor
{
    public function __construct(private readonly VisitorTracker $tracker)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        $response = $next($request);

        try {
            // Vérifié APRÈS la requête : un administrateur qui vient de se connecter n'est pas suivi
            if ($this->tracker->shouldTrackRequest($request)) {
                $this->tracker->trackRequest($request, $response, $startedAt);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }
}
