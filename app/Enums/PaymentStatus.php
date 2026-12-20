<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid   = 'unpaid';
    case Pending  = 'pending';
    case PartiallyPaid = 'partially_paid';
    case Paid     = 'paid';
    case Failed   = 'failed';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid   => 'Non payé',
            self::Pending  => 'En attente',
            self::PartiallyPaid => 'Partiellement payé',
            self::Paid     => 'Payé',
            self::Failed   => 'Échoué',
            self::Refunded => 'Remboursé',
        };
    }
}
