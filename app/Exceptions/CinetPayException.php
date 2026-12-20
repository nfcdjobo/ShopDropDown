<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erreur technique lors d'un appel à l'API CinetPay.
 *
 * $uncertain = true : on ne sait pas si CinetPay a traité la demande
 * (délai dépassé, coupure réseau, erreur 5xx). La tentative doit alors
 * rester ouverte et être vérifiée plus tard, jamais considérée comme échouée.
 */
class CinetPayException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $uncertain = false,
        public readonly ?int $apiCode = null,
        public readonly ?string $apiStatus = null,
    ) {
        parent::__construct($message);
    }
}
