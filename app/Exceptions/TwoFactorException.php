<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Échec métier de la double authentification (envoi impossible, trop de codes demandés…).
 * Le message est destiné à l'utilisateur.
 */
class TwoFactorException extends RuntimeException
{
}
