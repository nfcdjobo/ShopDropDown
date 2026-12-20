<?php

namespace App\Enums;

/**
 * Façon dont le client règle sa commande.
 */
enum PaymentPlan: string
{
    case Full       = 'full';        // tout en ligne avant la livraison
    case Deposit    = 'deposit';     // acompte en ligne, reste à la livraison
    case OnDelivery = 'on_delivery'; // tout à la livraison

    public function label(): string
    {
        return match ($this) {
            self::Full       => 'Paiement en ligne de la totalité',
            self::Deposit    => 'Acompte en ligne, reste à la livraison',
            self::OnDelivery => 'Paiement à la livraison',
        };
    }

    public function isOnline(): bool
    {
        return $this !== self::OnDelivery;
    }
}
