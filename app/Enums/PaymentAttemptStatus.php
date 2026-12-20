<?php

namespace App\Enums;

/**
 * Statut d'un paiement du registre (table payments) : tentative en ligne ou paiement manuel.
 */
enum PaymentAttemptStatus: string
{
    case Initiated = 'initiated'; // créée chez nous, lien pas encore (ou pas sûrement) obtenu
    case Pending   = 'pending';   // lien CinetPay obtenu, le client paie
    case Success   = 'success';
    case Failed    = 'failed';
    case Expired   = 'expired';
    case Voided    = 'voided';    // paiement manuel annulé par un administrateur (erreur de saisie)

    public function label(): string
    {
        return match ($this) {
            self::Initiated => 'Initialisé',
            self::Pending   => 'En attente',
            self::Success   => 'Réussi',
            self::Failed    => 'Échoué',
            self::Expired   => 'Expiré',
            self::Voided    => 'Annulé',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Initiated, self::Pending], true);
    }

    /** @return array<string> */
    public static function openValues(): array
    {
        return [self::Initiated->value, self::Pending->value];
    }
}
