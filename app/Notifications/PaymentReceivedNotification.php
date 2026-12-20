<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reçu envoyé au client quand un paiement est inscrit au registre : paiement en ligne confirmé
 * par CinetPay, ou somme reçue hors plateforme et saisie par l'administration.
 */
class PaymentReceivedNotification extends Notification implements ShouldQueue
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
        $fmt  = fn ($v) => number_format((float) $v, 0, ',', ' ') . ' ' . $this->order->currency;
        $mail = (new MailMessage)
            ->subject("Paiement reçu — commande {$this->order->order_number}")
            ->greeting("Bonjour {$notifiable->first_name},")
            ->line("Nous avons bien reçu votre paiement de **{$this->payment->formatted_amount}** pour la commande **{$this->order->order_number}**.")
            ->line("**Référence :** {$this->payment->reference}");

        if ($this->order->amount_due_on_delivery > 0) {
            $mail->line("**Reste à payer à la livraison :** {$fmt($this->order->amount_due_on_delivery)}");
        } else {
            $mail->line('Votre commande est entièrement réglée.');
        }

        return $mail
            ->action('Suivre ma commande', route('customer.orders.show', $this->order->order_number))
            ->line('Merci de votre confiance.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'order_id'     => $this->order->id,
            'order_number' => $this->order->order_number,
            'amount'       => $this->payment->amount,
            'reference'    => $this->payment->reference,
            'message'      => "Paiement de {$this->payment->formatted_amount} reçu pour la commande {$this->order->order_number}",
            'url'          => route('customer.orders.show', $this->order->order_number),
        ];
    }
}
