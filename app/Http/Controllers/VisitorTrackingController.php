<?php

namespace App\Http\Controllers;

use App\Services\VisitorTracking\VisitorTracker;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * POST /vt/collect — reçoit les actions envoyées par public/js/visitor-tracker.js.
 *
 * Répond toujours 204 (même en cas de refus) : le navigateur n'a rien à faire de la réponse.
 */
class VisitorTrackingController extends Controller
{
    public function collect(Request $request, VisitorTracker $tracker): Response
    {
        try {
            // navigator.sendBeacon envoie du JSON en text/plain : on lit le corps brut
            $raw = $request->getContent();
            if ($raw === '' || strlen($raw) > 512 * 1024) {
                return response()->noContent();
            }

            $payload = json_decode($raw, true);
            if (is_array($payload)) {
                $tracker->recordClientBatch($request, $payload);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return response()->noContent();
    }
}
