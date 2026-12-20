<?php

/*
|--------------------------------------------------------------------------
| Double authentification (OTP par email)
|--------------------------------------------------------------------------
| Obligatoire pour toute connexion par mot de passe :
|  - back-office (AdminAuthController::login)
|  - client au checkout (CheckoutController::loginAsExistingCustomer)
*/

return [

    // Durée de validité d'un code, en minutes
    'ttl' => (int) env('OTP_TTL_MINUTES', 10),

    // Essais autorisés sur un même code avant qu'il soit détruit
    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    // Délai minimal entre deux envois de code, en secondes (bouton « Renvoyer »)
    'resend_cooldown' => (int) env('OTP_RESEND_COOLDOWN', 60),

    // Codes envoyés au plus par compte sur la fenêtre ci-dessous (anti-spam d'emails)
    'max_sends'      => (int) env('OTP_MAX_SENDS', 5),
    'send_window'    => (int) env('OTP_SEND_WINDOW_MINUTES', 15),

    // Codes faux tolérés par compte et par heure, tous codes confondus (anti force brute)
    'max_failures_per_hour' => (int) env('OTP_MAX_FAILURES_PER_HOUR', 10),

    // Durée de vie de l'étape « code » après un mot de passe correct, en minutes
    'pending_lifetime' => (int) env('OTP_PENDING_LIFETIME_MINUTES', 15),
];
