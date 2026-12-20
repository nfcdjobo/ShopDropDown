<?php

namespace App\Enums;

/**
 * Frais de livraison d'un produit.
 */
enum ShippingMode: string
{
    case Default = 'default'; // frais définis dans la bannière
    case Custom  = 'custom';  // frais propres au produit
    case Free    = 'free';    // aucun frais

    public function label(): string
    {
        return match ($this) {
            self::Default => 'Frais par défaut (bannière)',
            self::Custom  => 'Frais propres à ce produit',
            self::Free    => 'Aucun frais de livraison',
        };
    }
}
