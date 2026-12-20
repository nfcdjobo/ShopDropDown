<?php

namespace App\Notifications;

use App\Services\TwoFactorService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * E-mail contenant le code de connexion à usage unique (double authentification).
 *
 * Non mis en file d'attente : le code ne doit jamais être sérialisé dans la table
 * des jobs, et l'utilisateur l'attend tout de suite sur l'écran de vérification.
 */
class LoginOtpNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        private readonly int $minutes,
        private readonly string $context,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app    = config('app.name');
        $espace = $this->context === TwoFactorService::CONTEXT_ADMIN
            ? "l'administration de {$app}"
            : "votre compte {$app}";

        $codeBlock = new HtmlString(
            '<p style="margin:24px 0;text-align:center;">'
            . '<span style="display:inline-block;padding:14px 22px;border-radius:12px;background:#f5f0e8;'
            . 'font-family:Menlo,Consolas,monospace;font-size:30px;font-weight:700;letter-spacing:10px;color:#1a1a1a;">'
            . e($this->code)
            . '</span></p>'
        );

        return (new MailMessage)
            ->subject("Votre code de connexion — {$app}")
            ->greeting('Bonjour' . ($notifiable->first_name ? ' ' . $notifiable->first_name : '') . ',')
            ->line("Voici votre code de vérification pour vous connecter à {$espace} :")
            ->line($codeBlock)
            ->line("Ce code expire dans {$this->minutes} minutes et ne peut servir qu'une seule fois. Ne le communiquez à personne, même à notre équipe.")
            ->line("Vous n'êtes pas à l'origine de cette connexion ? Ignorez ce message et changez votre mot de passe : quelqu'un d'autre le connaît peut-être.")
            ->salutation("L'équipe {$app}");
    }
}
