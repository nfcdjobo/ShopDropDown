<?php

namespace App\Enums;

/**
 * Canal par lequel la commande a été passée.
 */
enum OrderSource: string
{
    case Web      = 'web';       // checkout du site
    case WhatsApp = 'whatsapp';  // saisie par un administrateur
    case Phone    = 'phone';
    case Store    = 'store';
    case Other    = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Web      => 'Site web',
            self::WhatsApp => 'WhatsApp',
            self::Phone    => 'Téléphone',
            self::Store    => 'En boutique',
            self::Other    => 'Autre',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Web      => 'fa-solid fa-globe',
            self::WhatsApp => 'fa-brands fa-whatsapp',
            self::Phone    => 'fa-solid fa-phone',
            self::Store    => 'fa-solid fa-store',
            self::Other    => 'fa-solid fa-circle-question',
        };
    }

    /** @return array<self> canaux qu'un administrateur peut saisir */
    public static function manual(): array
    {
        return [self::WhatsApp, self::Phone, self::Store, self::Other];
    }
}
