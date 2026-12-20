<?php

namespace App\Enums;

/**
 * Ce que règle un paiement enregistré dans le registre (table payments).
 */
enum PaymentPurpose: string
{
    case Full    = 'full';    // la totalité de la commande
    case Deposit = 'deposit'; // l'acompte prévu
    case Balance = 'balance'; // le solde restant
    case Partial = 'partial'; // une partie, il restera encore à payer

    public function label(): string
    {
        return match ($this) {
            self::Full    => 'Totalité',
            self::Deposit => 'Acompte',
            self::Balance => 'Solde',
            self::Partial => 'Paiement partiel',
        };
    }
}
