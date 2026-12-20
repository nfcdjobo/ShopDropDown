<?php

namespace App\Enums;

enum ShippingZone: string
{
    case Abidjan = 'abidjan';
    case Outside = 'outside';

    public function label(): string
    {
        return match ($this) {
            self::Abidjan => 'Livraison dans Abidjan',
            self::Outside => "Expédition hors d'Abidjan (intérieur)",
        };
    }
}
