<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentPlan;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Registre des paiements d'une commande.
 *
 * Toute somme reçue y est inscrite : paiement en ligne CinetPay, mais aussi espèces,
 * mobile money direct, virement… saisis par un administrateur. Le montant encaissé de
 * la commande (orders.amount_paid) est toujours recalculé à partir de ce registre :
 * il ne peut donc pas dériver, et une erreur se corrige en annulant la ligne (jamais en
 * la supprimant), ce qui laisse une trace de qui a fait quoi.
 *
 * Garde-fous contre le double encaissement :
 *  - verrou sur la commande pendant l'enregistrement ;
 *  - impossible d'enregistrer plus que le reste à payer ;
 *  - une même transaction mobile money (moyen + référence) ne s'enregistre qu'une fois (index unique) ;
 *  - un double clic sur le formulaire n'enregistre qu'une fois (clé d'idempotence, index unique) ;
 *  - un paiement en ligne en cours bloque la saisie, sauf confirmation explicite.
 */
class PaymentLedger
{
    /**
     * Enregistre un paiement reçu hors plateforme.
     *
     * @param array{
     *   amount: int|string, method: string, reference?: ?string, received_at?: mixed,
     *   note?: ?string, idempotency_key?: ?string, ignore_open_online?: bool
     * } $data
     *
     * @throws PaymentException message à afficher tel quel à l'administrateur
     */
    public function recordManual(Order $order, array $data, User $admin): Payment
    {
        $amount    = (int) $data['amount'];
        $method    = strtoupper(trim((string) $data['method']));
        $reference = trim((string) ($data['reference'] ?? '')) ?: null;
        $key       = $data['idempotency_key'] ?? null;

        if ($amount <= 0) {
            throw new PaymentException('Le montant doit être supérieur à 0.');
        }
        if (!array_key_exists($method, PaymentMethods::manual())) {
            throw new PaymentException('Moyen de paiement inconnu.');
        }
        if ($reference === null && in_array($method, PaymentMethods::REQUIRES_REFERENCE, true)) {
            throw new PaymentException('Indiquez la référence de la transaction ' . PaymentMethods::label($method) . ' (reçue par SMS) : elle évite d\'enregistrer deux fois le même paiement.');
        }

        $receivedAt = $this->receivedAt($data['received_at'] ?? null);

        try {
            return DB::transaction(function () use ($order, $amount, $method, $reference, $key, $receivedAt, $data, $admin) {
                /** @var Order $locked */
                $locked = Order::withTrashed()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                // Double soumission du même formulaire : on renvoie le paiement déjà créé
                if ($key && ($existing = Payment::query()->where('idempotency_key', $key)->first())) {
                    if ($existing->order_id !== $locked->id) {
                        throw new PaymentException('Formulaire invalide : rechargez la page.');
                    }

                    return $existing;
                }

                if ($locked->trashed() || $locked->status === OrderStatus::Cancelled) {
                    throw new PaymentException('Cette commande est annulée : aucun paiement ne peut y être enregistré.');
                }

                $remaining = (int) ceil($locked->balance_due);
                if ($remaining <= 0) {
                    throw new PaymentException('Cette commande est déjà entièrement payée.');
                }
                if ($amount > $remaining) {
                    throw new PaymentException('Le montant dépasse le reste à payer (' . self::money($remaining, $locked->currency) . ').');
                }

                if ($reference !== null && ($dup = $this->findSameTransaction($method, $reference))) {
                    throw new PaymentException("Cette transaction ({$reference}) est déjà enregistrée sur la commande {$dup->order?->order_number}.");
                }

                if (empty($data['ignore_open_online'])
                    && $locked->payments()->where('provider', 'cinetpay')->open()->exists()) {
                    throw new PaymentException('Un paiement en ligne est en cours pour cette commande. Vérifiez-le auprès de CinetPay, ou cochez « Le client a abandonné le paiement en ligne » pour enregistrer quand même.');
                }

                $paidBefore = (int) round((float) $locked->amount_paid);

                $payment = $locked->payments()->create([
                    'user_id'                 => $locked->user_id,
                    'provider'                => 'manual',
                    'reference'               => Payment::newReference(),
                    'purpose'                 => $this->purpose($locked, $amount, $paidBefore, $remaining),
                    'amount'                  => $amount,
                    'currency'                => $locked->currency ?: 'XOF',
                    'method'                  => $method,
                    'status'                  => PaymentAttemptStatus::Success,
                    'provider_transaction_id' => $reference,
                    'paid_at'                 => $receivedAt,
                    'note'                    => trim((string) ($data['note'] ?? '')) ?: null,
                    'recorded_by'             => $admin->id,
                    'idempotency_key'         => $key,
                ]);

                $this->sync($locked);

                return $payment;
            });
        } catch (QueryException $e) {
            // Course perdue sur un index unique (même transaction saisie deux fois en même temps)
            Log::warning('Paiement manuel refusé par la base', ['order' => $order->order_number, 'error' => $e->getMessage()]);

            if ($key && ($existing = Payment::query()->where('idempotency_key', $key)->first())) {
                return $existing;
            }

            throw new PaymentException('Ce paiement est déjà enregistré (même référence de transaction).');
        }
    }

    /**
     * Annule un paiement manuel saisi par erreur. La ligne reste visible (barrée) avec le motif.
     *
     * @throws PaymentException
     */
    public function void(Payment $payment, string $reason, User $admin): Payment
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new PaymentException('Indiquez le motif de l\'annulation.');
        }

        return DB::transaction(function () use ($payment, $reason, $admin) {
            /** @var Order $order */
            $order  = Order::withTrashed()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->provider !== 'manual') {
                throw new PaymentException('Un paiement en ligne ne s\'annule pas ici : remboursez-le depuis le tableau de bord CinetPay.');
            }
            if ($locked->status !== PaymentAttemptStatus::Success) {
                throw new PaymentException('Ce paiement est déjà annulé.');
            }

            $locked->fill([
                'status'      => PaymentAttemptStatus::Voided,
                'voided_at'   => now(),
                'voided_by'   => $admin->id,
                'void_reason' => mb_substr($reason, 0, 255),
            ])->save();

            $this->sync($order);

            return $locked;
        });
    }

    /**
     * Recalcule le montant encaissé et l'état de paiement de la commande à partir du registre.
     * À appeler avec la commande verrouillée (dans une transaction).
     */
    public function sync(Order $order): Order
    {
        $paid = (int) Payment::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentAttemptStatus::Success->value)
            ->where('is_duplicate', false)
            ->sum('amount');

        $total = (float) $order->total;
        $order->amount_paid = $paid;

        if ($order->payment_status !== PaymentStatus::Refunded) {
            if ($paid > 0 && $paid >= $total) {
                $order->payment_status = PaymentStatus::Paid;
                $order->paid_at      ??= now();
            } elseif ($paid > 0) {
                $order->payment_status = PaymentStatus::PartiallyPaid;
                $order->paid_at        = null;
            } else {
                $order->paid_at = null;
                if ($order->payments()->where('provider', 'cinetpay')->open()->exists()) {
                    $order->payment_status = PaymentStatus::Pending;
                } elseif (in_array($order->payment_status, [PaymentStatus::Paid, PaymentStatus::PartiallyPaid], true)) {
                    $order->payment_status = PaymentStatus::Unpaid;
                }
            }
        }

        // La partie à payer en ligne est réglée (en ligne ou autrement) : plus d'annulation automatique
        if ($order->online_amount_remaining <= 0) {
            $order->payment_expires_at = null;
        }

        $order->save();

        return $order;
    }

    /** Paiement manuel déjà enregistré pour la même transaction (même moyen, même référence). */
    public function findSameTransaction(string $method, string $reference): ?Payment
    {
        return Payment::query()
            ->with('order:id,order_number')
            ->where('provider', 'manual')
            ->where('status', PaymentAttemptStatus::Success->value)
            ->where('method', $method)
            ->whereRaw('lower(provider_transaction_id) = ?', [mb_strtolower($reference)])
            ->first();
    }

    private function purpose(Order $order, int $amount, int $paidBefore, int $remaining): PaymentPurpose
    {
        if ($amount < $remaining) {
            return $paidBefore === 0 && $order->payment_plan === PaymentPlan::Deposit && $amount === (int) ceil((float) $order->amount_due_online)
                ? PaymentPurpose::Deposit
                : PaymentPurpose::Partial;
        }

        return $paidBefore === 0 ? PaymentPurpose::Full : PaymentPurpose::Balance;
    }

    private function receivedAt(mixed $value): Carbon
    {
        if ($value === null || $value === '') {
            return now();
        }

        $date = Carbon::parse($value);

        if ($date->isFuture()) {
            throw new PaymentException('La date de réception ne peut pas être dans le futur.');
        }
        if ($date->lt(now()->subYear())) {
            throw new PaymentException('La date de réception est trop ancienne.');
        }

        return $date;
    }

    public static function money(float|int $amount, ?string $currency = 'XOF'): string
    {
        return number_format((float) $amount, 0, ',', ' ') . ' ' . ($currency === 'XOF' || !$currency ? 'FCFA' : $currency);
    }
}
