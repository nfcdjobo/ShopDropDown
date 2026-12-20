<?php

namespace App\Services\Payment;

/**
 * Moyens de paiement : ceux de CinetPay proposés au client (config payment.cinetpay.methods)
 * et ceux qu'un administrateur enregistre pour un paiement reçu hors plateforme.
 */
class PaymentMethods
{
    public const LABELS = [
        'OM_CI'   => 'Orange Money',
        'MTN_CI'  => 'MTN MoMo',
        'MOOV_CI' => 'Moov Money',
        'WAVE_CI' => 'Wave',
    ];

    /** Moyens qu'un administrateur peut enregistrer pour un paiement reçu hors plateforme. */
    public const MANUAL_LABELS = [
        'CASH'          => 'Espèces',
        'OM_CI'         => 'Orange Money',
        'MTN_CI'        => 'MTN MoMo',
        'MOOV_CI'       => 'Moov Money',
        'WAVE_CI'       => 'Wave',
        'BANK_TRANSFER' => 'Virement bancaire',
        'CHEQUE'        => 'Chèque',
        'OTHER'         => 'Autre',
    ];

    /** Mobile money : la référence de la transaction (SMS) est obligatoire, elle empêche de l'enregistrer deux fois. */
    public const REQUIRES_REFERENCE = ['OM_CI', 'MTN_CI', 'MOOV_CI', 'WAVE_CI'];

    /** @return array<string, string> */
    public static function manual(): array
    {
        return self::MANUAL_LABELS;
    }

    /** @return array<string, string> code => libellé */
    public static function available(): array
    {
        $result = [];
        foreach ((array) config('payment.cinetpay.methods', []) as $code) {
            $code = strtoupper(trim((string) $code));
            if ($code !== '') {
                $result[$code] = self::label($code);
            }
        }

        return $result;
    }

    /** Le client doit-il choisir son moyen de paiement chez nous ? */
    public static function choiceRequired(): bool
    {
        return self::available() !== [];
    }

    public static function isValid(?string $code): bool
    {
        return $code !== null && array_key_exists($code, self::available());
    }

    public static function label(?string $code): string
    {
        return self::LABELS[$code] ?? self::MANUAL_LABELS[$code] ?? (string) $code;
    }
}
