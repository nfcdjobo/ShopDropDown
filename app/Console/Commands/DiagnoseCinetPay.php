<?php

namespace App\Console\Commands;

use App\Exceptions\CinetPayException;
use App\Services\Payment\CinetPayClient;
use App\Services\Payment\OrderPaymentService;
use Illuminate\Console\Command;

/**
 * php artisan cinetpay:diagnose
 *
 * Teste la connexion puis envoie quelques demandes de paiement de 100 FCFA (jamais payées,
 * elles expirent seules) en faisant varier un champ à la fois, pour trouver celui que CinetPay refuse.
 */
class DiagnoseCinetPay extends Command
{
    protected $signature = 'cinetpay:diagnose {--phone=+2250700000000 : Numéro du client de test} {--method=OM_CI : Moyen de paiement testé}';

    protected $description = 'Diagnostique l\'intégration CinetPay (connexion, puis demande de paiement par variantes)';

    public function handle(CinetPayClient $client): int
    {
        $this->line('API : ' . config('payment.cinetpay.base_url'));

        if (!$client->isConfigured()) {
            $this->error('CinetPay n\'est pas configuré (CINETPAY_BASE_URL, BARRISERVICES_API_KEY, BARRISERVICES_API_PASSWORD).');

            return self::FAILURE;
        }

        $client->forgetToken();

        $returnUrl = OrderPaymentService::publicUrl('payments.return', 'ADSDIAGNOSTIC');
        $notifyUrl = OrderPaymentService::publicUrl('payments.notify');
        $this->line("URL de retour : {$returnUrl}");
        $this->line("URL de notification : {$notifyUrl}");

        $app = [
            'currency'            => 'XOF',
            'amount'              => 100,
            'lang'                => 'fr',
            'designation'         => 'Diagnostic',
            'client_email'        => 'test@example.com',
            'client_first_name'   => 'Test',
            'client_last_name'    => 'Client',
            'client_phone_number' => (string) $this->option('phone'),
            'success_url'         => $returnUrl,
            'failed_url'          => $returnUrl,
            'notify_url'          => $notifyUrl,
            'channel'             => config('payment.cinetpay.channel', 'PUSH'),
            'payment_method'      => (string) $this->option('method'),
        ];
        $example = ['success_url' => 'https://example.com', 'failed_url' => 'https://example.com', 'notify_url' => 'https://example.com'];

        $variants = [
            'Comme le site'                  => $app,
            'Sans payment_method'            => array_diff_key($app, ['payment_method' => 1]),
            'Sans client_phone_number'       => array_diff_key($app, ['client_phone_number' => 1]),
            'URL https://example.com'        => array_merge($app, $example),
            'Minimal (comme ton test manuel)' => array_merge(array_diff_key($app, ['payment_method' => 1, 'client_phone_number' => 1]), $example),
        ];

        $rows = [];
        foreach ($variants as $label => $payload) {
            $payload['merchant_transaction_id'] = 'DIAG' . now()->format('ymdHis') . random_int(100, 999);

            try {
                $r = $client->probe($payload);
                $ok = $r['http'] < 300 && str_contains($r['body'], 'payment_url');
                $rows[] = [$label, $r['http'], $ok ? 'OK' : 'REFUSÉ', mb_substr(preg_replace('/\s+/', ' ', $r['body']), 0, 140)];
            } catch (CinetPayException $e) {
                $rows[] = [$label, '-', 'ERREUR', $e->getMessage()];
            }
        }

        $this->table(['Variante', 'HTTP', 'Résultat', 'Réponse (début)'], $rows);
        $this->line('Les demandes de test (100 FCFA) ne sont jamais payées et expirent seules.');

        return self::SUCCESS;
    }
}
