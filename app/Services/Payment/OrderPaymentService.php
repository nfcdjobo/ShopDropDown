<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Exceptions\CinetPayException;
use App\Exceptions\PaymentException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Notifications\PaymentReceivedNotification;
use App\Notifications\PaymentReviewNeededNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Paiement en ligne d'une commande via CinetPay.
 *
 * Règles de sûreté :
 *  - Le montant est toujours celui calculé par le serveur et figé sur la commande.
 *  - Un paiement n'est crédité que sur la réponse de l'API CinetPay (GET /v1/payment/{ref}),
 *    jamais sur la seule foi d'une notification ou d'un retour navigateur.
 *  - Une seule tentative ouverte par commande : tant que CinetPay ne dit pas « échoué »
 *    ou « expiré », on renvoie le client sur le MÊME lien (pas de second paiement possible).
 *  - Un seul paiement réussi comptabilisé par commande. Si, malgré tout, un second
 *    paiement réussissait, il est marqué « doublon » et les administrateurs sont alertés
 *    pour le rembourser.
 *  - En cas d'échec, rien n'est crédité, la commande reste payable : le client peut relancer.
 *  - En cas de doute (délai dépassé, CinetPay indisponible), la tentative reste ouverte et
 *    sera vérifiée plus tard (retour client, notification, tâche planifiée payments:reconcile).
 */
class OrderPaymentService
{
    /** Statuts CinetPay définitifs considérés comme un échec */
    private const FAILED_STATUSES = ['FAILED', 'INSUFFICIENT_BALANCE', 'USER_NOT_FOUND', 'USER_IS_BLOCKED'];

    public function __construct(
        private readonly CinetPayClient $client,
        private readonly PaymentLedger $ledger,
    ) {}

    public function isAvailable(): bool
    {
        return $this->client->isConfigured();
    }

    /**
     * Lance (ou reprend) le paiement en ligne de la commande.
     * Retourne l'URL de la page de paiement CinetPay vers laquelle rediriger le client.
     *
     * @throws PaymentException message affichable au client
     */
    public function start(Order $order, ?string $ip = null, ?string $method = null): string
    {
        if (!$this->client->isConfigured()) {
            throw new PaymentException('Le paiement en ligne est momentanément indisponible. Contactez-nous.');
        }

        if (PaymentMethods::choiceRequired() && !PaymentMethods::isValid($method)) {
            throw new PaymentException('Choisissez votre moyen de paiement (Orange Money, MTN, Moov ou Wave).');
        }

        // Verrou applicatif : deux clics simultanés n'ouvrent pas deux paiements
        $lock = Cache::lock('order-payment:' . $order->id, 45);
        if (!$lock->get()) {
            throw new PaymentException('Votre paiement est en cours de préparation, patientez quelques secondes.');
        }

        try {
            // 1. Une tentative est déjà ouverte : on demande son état réel à CinetPay
            $open = $order->payments()->open()->first();
            if ($open) {
                try {
                    $open = $this->refresh($open);
                } catch (CinetPayException) {
                    throw new PaymentException('Nous vérifions votre paiement précédent auprès de CinetPay. Réessayez dans une minute : vous ne serez pas débité deux fois.');
                }

                if ($open->isOpen()) {
                    if ($open->payment_url && $open->method && $method && $open->method !== $method) {
                        throw new PaymentException('Un paiement ' . PaymentMethods::label($open->method)
                            . ' est déjà en cours pour cette commande. Terminez-le ou attendez son expiration (quelques minutes) avant de changer de moyen de paiement : vous ne serez pas débité deux fois.');
                    }
                    if ($open->payment_url) {
                        return $open->payment_url; // même lien, même transaction
                    }
                    throw new PaymentException('Votre paiement précédent est en cours de vérification. Réessayez dans une minute.');
                }
            }

            // 2. Nouvelle tentative (le verrou de ligne et l'index unique empêchent tout doublon)
            $payment = $this->createAttempt($order, $ip, $method);

            // 3. Demande du lien de paiement à CinetPay
            return $this->initialize($payment, $order->fresh());
        } finally {
            $lock->release();
        }
    }

    /**
     * Met à jour une tentative à partir du statut renvoyé par l'API CinetPay.
     * $force : revérifie aussi une tentative déjà marquée échouée / expirée (vérification admin).
     *
     * @throws CinetPayException si CinetPay ne répond pas (la tentative reste inchangée)
     */
    public function refresh(Payment $payment, bool $force = false): Payment
    {
        // Seules les tentatives CinetPay se vérifient auprès de CinetPay (un paiement manuel n'y existe pas)
        if ($payment->provider !== 'cinetpay' || $payment->isSuccessful() || $payment->status === PaymentAttemptStatus::Voided
            || (!$payment->isOpen() && !$force)) {
            return $payment;
        }

        $result = $this->client->status($payment->reference);

        return $this->apply($payment, $result['status'], $result['data']);
    }

    /**
     * Notification serveur à serveur envoyée par CinetPay (notify_url).
     * Vérifie le notify_token propre à la transaction, puis interroge l'API :
     * le contenu de la notification n'est jamais utilisé pour créditer.
     *
     * @throws PaymentException notification invalide
     * @throws CinetPayException CinetPay injoignable (CinetPay renverra la notification)
     */
    public function handleNotification(array $payload): Payment
    {
        $reference     = (string) ($payload['merchant_transaction_id'] ?? '');
        $transactionId = (string) ($payload['transaction_id'] ?? '');
        $token         = (string) ($payload['notify_token'] ?? '');

        $payment = null;
        if ($reference !== '') {
            $payment = Payment::query()->where('provider', 'cinetpay')->where('reference', $reference)->first();
        }
        if (!$payment && $transactionId !== '') {
            $payment = Payment::query()->where('provider', 'cinetpay')->where('provider_transaction_id', $transactionId)->first();
        }

        if (!$payment || !$payment->matchesNotifyToken($token)) {
            Log::warning('CinetPay : notification rejetée', ['reference' => $reference, 'transaction_id' => $transactionId, 'found' => (bool) $payment]);
            throw new PaymentException('Notification invalide.');
        }

        return $this->refresh($payment, force: true);
    }

    /* --------------------------------------------------------------------
     | Étapes internes
     | --------------------------------------------------------------------*/

    /**
     * @throws PaymentException
     */
    private function createAttempt(Order $order, ?string $ip, ?string $method = null): Payment
    {
        try {
            return DB::transaction(function () use ($order, $ip, $method) {
                /** @var Order $locked */
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === OrderStatus::Cancelled) {
                    throw new PaymentException('Cette commande a été annulée : elle ne peut plus être payée.');
                }
                if (!$locked->awaitsOnlinePayment()) {
                    throw new PaymentException('Cette commande est déjà payée.');
                }
                if (!$locked->canBePaidOnline()) {
                    throw new PaymentException('Cette commande ne peut plus être payée en ligne.');
                }
                if ($locked->payments()->open()->exists()) {
                    throw new PaymentException('Un paiement est déjà en cours pour cette commande.');
                }

                return $locked->payments()->create([
                    'user_id'    => $locked->user_id,
                    'provider'   => 'cinetpay',
                    'reference'  => Payment::newReference(),
                    'purpose'    => PaymentPurpose::from($locked->payment_plan->value),
                    'amount'     => $locked->online_amount_remaining,
                    'currency'   => $locked->currency ?: 'XOF',
                    'method'     => $method,
                    'status'     => PaymentAttemptStatus::Initiated,
                    'ip_address' => $ip,
                ]);
            });
        } catch (QueryException $e) {
            // Index unique « une tentative ouverte par commande » : un autre clic a gagné
            Log::info('Paiement : tentative concurrente refusée', ['order' => $order->order_number, 'error' => $e->getMessage()]);
            throw new PaymentException('Un paiement est déjà en cours pour cette commande. Réessayez dans un instant.');
        }
    }

    /**
     * @throws PaymentException
     */
    private function initialize(Payment $payment, Order $order): string
    {
        $returnUrl = self::publicUrl('payments.return', $payment->reference);
        $notifyUrl = self::publicUrl('payments.notify');

        if (strlen($returnUrl) > 120 || strlen($notifyUrl) > 120) {
            $this->markFailed($payment, 'URL de retour trop longue pour CinetPay (120 caractères max).');
            Log::critical('CinetPay : APP_URL trop long, les URL de retour dépassent 120 caractères', ['url' => $returnUrl]);
            throw new PaymentException('Le paiement en ligne est momentanément indisponible. Contactez-nous.');
        }

        [$firstName, $lastName] = $this->customerNames($order);

        $payload = array_filter([
            'currency'                => $payment->currency,
            'merchant_transaction_id' => $payment->reference,
            'amount'                  => $payment->amount,
            'lang'                    => config('payment.cinetpay.lang', 'fr'),
            'designation'             => mb_substr(($payment->purpose->value === 'deposit' ? 'Acompte commande ' : 'Commande ') . $order->order_number, 0, 255),
            'client_email'            => $order->shipping_email,
            'client_first_name'       => $firstName,
            'client_last_name'        => $lastName,
            'client_phone_number'     => $this->internationalPhone($order->shipping_phone),
            'success_url'             => $returnUrl,
            'failed_url'              => $returnUrl,
            'notify_url'              => $notifyUrl,
            'channel'                 => config('payment.cinetpay.channel', 'PUSH'),
            'payment_method'          => $payment->method, // la page CinetPay s'ouvre sur l'opérateur choisi
        ], fn ($v) => $v !== null && $v !== '');

        try {
            $data = $this->client->initialize($payload);
        } catch (CinetPayException $e) {
            if ($e->uncertain) {
                // On ne sait pas si CinetPay a créé la transaction : elle reste ouverte et sera vérifiée
                $payment->update(['failure_reason' => mb_substr($e->getMessage(), 0, 250)]);
                throw new PaymentException('CinetPay ne répond pas pour le moment. Réessayez dans une minute : vous ne serez pas débité deux fois.');
            }

            $this->markFailed($payment, $e->getMessage(), $e->apiStatus);
            throw new PaymentException('Le paiement n\'a pas pu être lancé. Aucun montant n\'a été prélevé, vous pouvez réessayer.');
        }

        $url = $data['payment_url'] ?? null;
        if (!is_string($url) || !preg_match('#^https?://#i', $url)) {
            // Réponse incomplète : la tentative reste ouverte, la vérification dira ce qu'il en est
            $payment->update(['failure_reason' => 'Réponse CinetPay sans lien de paiement', 'provider_status' => CinetPayClient::statusOf($data)]);
            Log::warning('CinetPay : réponse sans payment_url', ['reference' => $payment->reference, 'code' => $data['code'] ?? null]);
            throw new PaymentException('Le paiement n\'a pas pu être lancé. Réessayez dans une minute.');
        }

        DB::transaction(function () use ($payment, $order, $data, $url) {
            $payment->update([
                'status'                  => PaymentAttemptStatus::Pending,
                'payment_url'             => $url,
                'payment_token'           => $data['payment_token'] ?? null,
                'notify_token_hash'       => isset($data['notify_token']) ? hash('sha256', (string) $data['notify_token']) : null,
                'provider_transaction_id' => $data['transaction_id'] ?? null,
                'provider_status'         => CinetPayClient::statusOf($data),
                'provider_payload'        => $this->safePayload($data),
                'failure_reason'          => null,
            ]);

            Order::query()->whereKey($order->id)
                ->whereIn('payment_status', [PaymentStatus::Unpaid->value, PaymentStatus::Failed->value])
                ->update(['payment_status' => PaymentStatus::Pending->value, 'updated_at' => now()]);
        });

        return $url;
    }

    /**
     * Applique un statut CinetPay à une tentative (idempotent, sous verrou).
     */
    private function apply(Payment $payment, string $status, array $data): Payment
    {
        $events = DB::transaction(function () use ($payment, $status, $data) {
            // Ordre des verrous identique partout : commande puis paiement
            /** @var Order $order */
            $order   = Order::withTrashed()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            /** @var Payment $locked */
            $locked  = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $events  = [];

            $locked->fill([
                'check_count'     => $locked->check_count + 1,
                'last_checked_at' => now(),
                'provider_status' => mb_substr($status, 0, 40),
            ]);

            if ($locked->isSuccessful()) {
                $locked->save();       // déjà crédité : rien d'autre (idempotence)
                return $events;
            }

            if ($status === 'SUCCESS') {
                $events = $this->applySuccess($locked, $order, $data);
            } elseif (in_array($status, self::FAILED_STATUSES, true)) {
                $this->closeAttempt($locked, $order, PaymentAttemptStatus::Failed, "Paiement refusé ({$status})");
            } elseif ($status === 'EXPIRED') {
                $this->closeAttempt($locked, $order, PaymentAttemptStatus::Expired, 'Lien de paiement expiré');
            } elseif ($status === 'NOT_FOUND') {
                // Inconnue de CinetPay : la création n'a jamais abouti (aucun débit possible)
                $neverCreated = $locked->payment_token === null && $locked->created_at->lt(now()->subMinutes(2));
                if ($locked->isOpen() && ($neverCreated || $locked->created_at->lt(now()->subDay()))) {
                    $this->closeAttempt($locked, $order, PaymentAttemptStatus::Failed, 'Transaction inconnue de CinetPay');
                }
            } elseif ($locked->isOpen() && $locked->payment_url) {
                $locked->status = PaymentAttemptStatus::Pending; // INITIATED, PENDING… : on attend
            }

            $locked->save();

            return $events;
        });

        $payment = $payment->fresh();
        $this->dispatch($events, $payment);

        return $payment;
    }

    /**
     * @return array<string> événements à notifier après validation de la transaction
     */
    private function applySuccess(Payment $payment, Order $order, array $data): array
    {
        $payment->status          = PaymentAttemptStatus::Success;
        $payment->paid_at         = now();
        $payment->failed_at       = null;
        $payment->failure_reason  = null;
        $payment->provider_transaction_id ??= $data['transaction_id'] ?? null;
        $payment->provider_payload = $this->safePayload($data);

        // Contrôle du montant / de la devise quand CinetPay les renvoie
        $reportedAmount   = isset($data['amount']) && is_numeric($data['amount']) ? (int) round((float) $data['amount']) : null;
        $reportedCurrency = isset($data['currency']) && is_string($data['currency']) ? strtoupper($data['currency']) : null;
        if (($reportedAmount !== null && $reportedAmount !== $payment->amount)
            || ($reportedCurrency !== null && $reportedCurrency !== $payment->currency)) {
            $payment->needs_review   = true;
            $payment->is_duplicate   = true; // non comptabilisé : la commande reste à payer
            $payment->failure_reason = "Montant reçu ({$reportedAmount} {$reportedCurrency}) différent du montant attendu ({$payment->amount} {$payment->currency})";
            Log::critical('CinetPay : montant payé différent du montant attendu', ['reference' => $payment->reference, 'order' => $order->order_number]);

            return ['review'];
        }

        // Déjà payé par une autre tentative, ou commande annulée : on ne crédite pas, on alerte
        if ($this->orderHasCountedSuccess($order, $payment) || $order->online_amount_remaining <= 0) {
            $payment->is_duplicate   = true;
            $payment->needs_review   = true;
            $payment->failure_reason = 'Paiement en double : à rembourser au client';
            Log::critical('CinetPay : paiement en double', ['reference' => $payment->reference, 'order' => $order->order_number]);

            return ['review'];
        }

        // Le reste a été réglé autrement entre-temps (espèces, mobile money direct…) : pas d'encaissement en trop
        if ((float) $order->amount_paid + $payment->amount > (float) $order->total + 0.5) {
            $payment->is_duplicate   = true;
            $payment->needs_review   = true;
            $payment->failure_reason = 'Paiement en ligne supérieur au reste à payer (déjà réglé autrement) : à rembourser au client';
            Log::critical('CinetPay : paiement en trop', ['reference' => $payment->reference, 'order' => $order->order_number]);

            return ['review'];
        }

        if ($order->status === OrderStatus::Cancelled || $order->trashed()) {
            $payment->needs_review   = true;
            $payment->failure_reason = 'Paiement reçu sur une commande annulée : à rembourser ou à réactiver';
            $payment->save();
            $this->ledger->sync($order);
            Log::critical('CinetPay : paiement reçu sur une commande annulée', ['reference' => $payment->reference, 'order' => $order->order_number]);

            return ['review'];
        }

        $firstPayment = (float) $order->amount_paid <= 0;

        // Le montant encaissé est toujours recalculé à partir du registre (en ligne + paiements manuels)
        $payment->save();
        $order->fill([
            'payment_method'     => PaymentMethod::CinetPay,
            'payment_reference'  => $payment->reference,
            'payment_expires_at' => null,
        ]);
        $this->ledger->sync($order);

        return $firstPayment ? ['paid', 'first_payment'] : ['paid'];
    }

    private function closeAttempt(Payment $payment, Order $order, PaymentAttemptStatus $status, string $reason): void
    {
        if (!$payment->isOpen()) {
            return;
        }

        $payment->status         = $status;
        $payment->failed_at      = now();
        $payment->failure_reason = $reason;

        if (in_array($order->payment_status, [PaymentStatus::Pending, PaymentStatus::Unpaid], true)) {
            $order->payment_status = PaymentStatus::Failed;
            $order->save();
        }
    }

    private function markFailed(Payment $payment, string $reason, ?string $providerStatus = null): void
    {
        $payment->update([
            'status'          => PaymentAttemptStatus::Failed,
            'failed_at'       => now(),
            'failure_reason'  => mb_substr($reason, 0, 250),
            'provider_status' => $providerStatus ? mb_substr($providerStatus, 0, 40) : $payment->provider_status,
        ]);
    }

    private function orderHasCountedSuccess(Order $order, Payment $except): bool
    {
        return Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', 'cinetpay')
            ->whereKeyNot($except->id)
            ->where('status', PaymentAttemptStatus::Success->value)
            ->where('is_duplicate', false)
            ->exists();
    }

    /**
     * Notifications envoyées après validation (jamais dans la transaction).
     */
    private function dispatch(array $events, Payment $payment): void
    {
        if ($events === []) {
            return;
        }

        try {
            $order  = $payment->order()->withTrashed()->with(['user', 'items'])->first();
            $admins = User::admins()->active()->get();

            if (in_array('paid', $events, true)) {
                $order->user?->notify(new PaymentReceivedNotification($order, $payment));

                // Commande payée en ligne : les admins sont prévenus à la réception du paiement
                if (in_array('first_payment', $events, true) && $admins->isNotEmpty()) {
                    Notification::send($admins, new NewOrderNotification($order));
                }
            }

            if (in_array('review', $events, true) && $admins->isNotEmpty()) {
                Notification::send($admins, new PaymentReviewNeededNotification($order, $payment));
            }
        } catch (Throwable $e) {
            // Le paiement est enregistré : un échec d'email ne doit rien annuler
            Log::error('Paiement : notification non envoyée', ['reference' => $payment->reference, 'error' => $e->getMessage()]);
        }
    }

    /** URL envoyée à CinetPay : PAYMENT_PUBLIC_URL si défini, sinon APP_URL. */
    public static function publicUrl(string $name, mixed $parameters = []): string
    {
        $base = rtrim((string) config('payment.public_url'), '/');

        return $base !== '' ? $base . route($name, $parameters, false) : route($name, $parameters);
    }

    /** @return array{0: string, 1: string} prénom, nom (2 caractères minimum chez CinetPay) */
    private function customerNames(Order $order): array
    {
        $first = trim((string) $order->user?->first_name);
        $last  = trim((string) $order->user?->last_name);

        if ($first === '' || $last === '') {
            $parts = preg_split('/\s+/', trim((string) $order->shipping_full_name)) ?: [];
            $first = $first ?: (string) array_shift($parts);
            $last  = $last ?: trim(implode(' ', $parts));
        }

        $pad = fn (string $v) => mb_strlen($v) >= 2 ? mb_substr($v, 0, 120) : 'Client';

        return [$pad($first), $pad($last)];
    }

    /** Numéro au format international +225XXXXXXXXXX, ou null si non reconnu (champ facultatif). */
    private function internationalPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 10 && !str_starts_with((string) $phone, '+')) {
            $digits = '225' . $digits; // numéro ivoirien local à 10 chiffres
        }

        return preg_match('/^\d{8,15}$/', $digits) ? '+' . $digits : null;
    }

    /** Réponse CinetPay sans jetons ni données sensibles (pour l'historique). */
    private function safePayload(array $data): array
    {
        unset($data['notify_token'], $data['payment_token'], $data['access_token']);

        return array_slice($data, 0, 30, true);
    }
}
