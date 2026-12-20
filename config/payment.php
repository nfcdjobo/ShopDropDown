<?php

/*
|--------------------------------------------------------------------------
| Paiement en ligne (CinetPay) et frais de livraison
|--------------------------------------------------------------------------
| Variables .env :
|   ACCEPT_PAY=true|false           true  = paiement en ligne OBLIGATOIRE à la commande
|                                   false = le client choisit : en ligne ou à la livraison
|   CINETPAY_BASE_URL=              https://api.cinetpay.net (test, clés sk_test_…)
|                                   https://api.cinetpay.co  (production, clés sk_live_…)
|   CINETPAY_API_KEY=          clé API du compte marchand CinetPay
|   CINETPAY_API_PASSWORD=     mot de passe API du compte marchand CinetPay
*/

return [

    'accept_pay' => filter_var(env('ACCEPT_PAY', false), FILTER_VALIDATE_BOOLEAN),

    // Une commande à payer en ligne non réglée est annulée (et le stock remis) après ce délai.
    'unpaid_order_ttl_hours' => (int) env('PAYMENT_UNPAID_ORDER_TTL_HOURS', 24),

    // L'acompte inclut-il les frais de livraison ? (true : livraison payée d'avance avec l'acompte)
    'deposit_includes_shipping' => filter_var(env('PAYMENT_DEPOSIT_INCLUDES_SHIPPING', true), FILTER_VALIDATE_BOOLEAN),

    // Plusieurs articles dans une commande : 'max' = on facture les frais les plus élevés
    // (une seule course), 'sum' = on additionne les frais de chaque article.
    'shipping_combine' => env('SHIPPING_FEES_COMBINE', 'max'),

    'cinetpay' => [
        'base_url'     => rtrim((string) env('CINETPAY_BASE_URL', 'https://api.cinetpay.net'), '/'),
        'api_key'      => env('CINETPAY_API_KEY'),
        'api_password' => env('CINETPAY_API_PASSWORD'),

        'country'  => env('CINETPAY_COUNTRY', 'CI'),
        'currency' => 'XOF',
        'lang'     => 'fr',
        'channel'  => env('CINETPAY_CHANNEL', 'PUSH'),

        // Moyens de paiement proposés au client (codes CinetPay, séparés par des virgules).
        // Côte d'Ivoire : OM_CI (Orange Money), MTN_CI (MTN MoMo), MOOV_CI (Moov Money), WAVE_CI (Wave).
        // Vide = le client choisit directement sur la page CinetPay.
        'methods' => array_values(array_filter(array_map('trim', explode(',', (string) env('CINETPAY_PAYMENT_METHODS', 'OM_CI,MTN_CI,MOOV_CI,WAVE_CI'))))),

        'timeout'           => (int) env('CINETPAY_TIMEOUT', 20),
        'token_ttl_seconds' => 23 * 3600 - 300, // le jeton est valable 23 h : on le renouvelle 5 min avant

        // Limites imposées par CinetPay
        'min_amount' => 100,
        'max_amount' => 2500000,
    ],
];
