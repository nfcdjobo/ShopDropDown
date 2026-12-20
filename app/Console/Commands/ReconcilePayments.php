<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentPlan;
use App\Enums\PaymentStatus;
use App\Exceptions\CinetPayException;
use App\Models\Order;
use App\Models\Payment;
use App\Notifications\OrderStatusChangedNotification;
use App\Services\Payment\OrderPaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Filet de sécurité, toutes les 5 minutes (planificateur) :
 *  1. Vérifie auprès de CinetPay les paiements restés « en attente » (notification perdue,
 *     client qui a fermé la page…). Un paiement réussi est ainsi toujours crédité.
 *  2. Annule les commandes à payer en ligne restées impayées au-delà du délai
 *     (PAYMENT_UNPAID_ORDER_TTL_HOURS) et remet le stock en vente.
 *     Jamais tant qu'une tentative de paiement est encore ouverte.
 */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--limit=100 : Nombre maximum de paiements vérifiés}';

    protected $description = 'Vérifie les paiements CinetPay en attente et annule les commandes impayées expirées';

    public function handle(OrderPaymentService $payments): int
    {
        $checked = 0;
        $errors  = 0;

        $open = Payment::query()
            ->open()
            ->where('created_at', '<=', now()->subMinute())
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subMinutes(2)))
            ->orderByRaw('last_checked_at NULLS FIRST')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($open as $payment) {
            try {
                $payments->refresh($payment);
                $checked++;
            } catch (CinetPayException $e) {
                $errors++;
                Log::warning('payments:reconcile : vérification impossible', ['reference' => $payment->reference, 'error' => $e->getMessage()]);
            }
        }

        $cancelled = $this->cancelExpiredUnpaidOrders();

        $this->info("Paiements vérifiés : {$checked} (erreurs : {$errors}). Commandes impayées annulées : {$cancelled}.");

        return self::SUCCESS;
    }

    private function cancelExpiredUnpaidOrders(): int
    {
        $count = 0;

        $candidates = Order::query()
            ->whereIn('payment_plan', [PaymentPlan::Full->value, PaymentPlan::Deposit->value])
            ->where('status', OrderStatus::Pending->value)
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '<=', now())
            ->where('amount_paid', '<=', 0)
            ->whereDoesntHave('payments', fn ($q) => $q->open())
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', 'success'))
            ->limit(100)
            ->get();

        foreach ($candidates as $order) {
            try {
                $done = DB::transaction(function () use ($order) {
                    /** @var Order $locked */
                    $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

                    // Revérification sous verrou : un paiement a pu arriver entre-temps
                    if (!$locked
                        || $locked->status !== OrderStatus::Pending
                        || (float) $locked->amount_paid > 0
                        || $locked->payments()->open()->exists()
                        || $locked->payments()->where('status', 'success')->exists()) {
                        return false;
                    }

                    $ok = $locked->cancel(null, 'Paiement en ligne non reçu dans le délai');
                    if ($ok && $locked->payment_status !== PaymentStatus::Failed) {
                        $locked->update(['payment_status' => PaymentStatus::Unpaid]);
                    }

                    return $ok;
                });

                if ($done) {
                    $count++;
                    $order->loadMissing('user');
                    $order->user?->notify(new OrderStatusChangedNotification($order->fresh(), OrderStatus::Pending));
                }
            } catch (Throwable $e) {
                Log::error('payments:reconcile : annulation impossible', ['order' => $order->order_number, 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }
}
