<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte administrateurs : un paiement réussi n'a pas pu être crédité automatiquement
 * (paiement en double, montant différent, commande annulée). Action humaine requise,
 * en général un remboursement depuis le tableau de bord CinetPay.
 */
class PaymentReviewNeededNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Order $order, public readonly Payment $payment)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("⚠️ Paiement à vérifier — commande {$this->order->order_number}")
            ->greeting('Paiement à vérifier')
            ->line("Commande **{$this->order->order_number}** ({$this->order->shipping_full_name}, {$this->order->shipping_phone}).")
            ->line("Paiement **{$this->payment->reference}** de **{$this->payment->formatted_amount}** reçu par CinetPay.")
            ->line("Motif : {$this->payment->failure_reason}")
            ->action('Voir la commande', route('admin.orders.show', $this->order))
            ->line('Si le client a payé deux fois, remboursez-le depuis votre tableau de bord CinetPay.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'order_id'     => $this->order->id,
            'order_number' => $this->order->order_number,
            'reference'    => $this->payment->reference,
            'amount'       => $this->payment->amount,
            'message'      => "Paiement {$this->payment->reference} à vérifier : {$this->payment->failure_reason}",
            'url'          => route('admin.orders.show', $this->order),
        ];
    }
}
