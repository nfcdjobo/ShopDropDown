<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erreur métier du paiement en ligne. Le message est affichable au client.
 */
class PaymentException extends RuntimeException
{
}
