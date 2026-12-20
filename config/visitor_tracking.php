<?php

/**
 * Suivi des appareils et des actions des visiteurs (analytique interne, première partie).
 *
 * Tout est enregistré dans la base de l'application : aucun service tiers.
 * Les administrateurs connectés ne sont jamais suivis.
 */
return [
    // Interrupteur général (VISITOR_TRACKING_ENABLED=false pour tout couper)
    'enabled' => env('VISITOR_TRACKING_ENABLED', true),

    // Cookie qui identifie l'appareil (valeur aléatoire, chiffrée par Laravel)
    'cookie' => [
        'name'    => 'ads_vid',
        'minutes' => 60 * 24 * 365 * 2, // 2 ans
    ],

    // Une visite se termine après ce délai d'inactivité
    'session_timeout_minutes' => 30,

    // Données plus anciennes supprimées chaque nuit (0 = jamais)
    'retention_days' => (int) env('VISITOR_TRACKING_RETENTION_DAYS', 365),

    // Envoi des événements par le navigateur
    'client' => [
        'flush_interval_ms' => 5000,   // envoi groupé toutes les 5 s
    ],

    // Garde-fous côté serveur sur /vt/collect
    'max_events_per_request' => 100,
    'rate_limit_per_minute'  => 240,

    // Routes jamais suivies (noms de routes)
    'ignored_routes' => [
        'visitor-tracking.collect',
        'pwa.offline',
        'pwa.manifest',
    ],

    // Chemins jamais suivis (motifs Request::is)
    'ignored_paths' => [
        'up',
        'sw.js',
        'build/*',
        'storage/*',
        'images/*',
        'js/visitor-tracker.js',
    ],

    // Paramètres d'URL dont la valeur n'est jamais enregistrée (ex. lien de réinitialisation)
    'masked_keys' => [
        'password', 'password_confirmation', 'current_password', 'new_password',
        'token', '_token', 'code', 'otp', 'signature', 'card', 'card_number', 'cvv', 'cvc',
    ],
];
