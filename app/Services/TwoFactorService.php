<?php

namespace App\Services;

use App\Exceptions\TwoFactorException;
use App\Models\LoginOtp;
use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Double authentification obligatoire par code envoyé par email (OTP).
 *
 * Déroulé :
 *   1. Le contrôleur de connexion vérifie le mot de passe SANS connecter
 *      (Auth::validate), puis appelle start() : un code est envoyé et l'étape
 *      « en attente » est mémorisée en session (id du compte, contexte, remember).
 *   2. L'utilisateur saisit le code : verify() puis complete(), qui fait le vrai
 *      Auth::login(). L'event Login (fusion du panier invité, last_login_at)
 *      n'est donc déclenché qu'une fois le code validé.
 *
 * Le code n'est jamais stocké en clair (HMAC-SHA256 avec APP_KEY).
 */
class TwoFactorService
{
    public const CONTEXT_ADMIN    = 'admin';
    public const CONTEXT_CHECKOUT = 'checkout';

    private const SESSION_KEY = 'two_factor.pending';

    // Résultats de verify()
    public const VALID   = 'valid';
    public const INVALID = 'invalid';
    public const EXPIRED = 'expired';
    public const LOCKED  = 'locked';

    // ────────────────────────────────────────────────────────────────
    //  Étape 1 : mot de passe correct → envoi du code
    // ────────────────────────────────────────────────────────────────

    /**
     * @throws TwoFactorException si le code ne peut pas être envoyé
     */
    public function start(Request $request, User $user, string $context, bool $remember): void
    {
        // Nouvel identifiant de session : protège contre la fixation de session
        $request->session()->regenerate();

        $request->session()->put(self::SESSION_KEY, [
            'user_id'    => $user->getKey(),
            'context'    => $context,
            'remember'   => $remember,
            'started_at' => now()->getTimestamp(),
        ]);

        try {
            $this->sendCode($request, $user, $context);
        } catch (TwoFactorException $e) {
            $this->clear($request);
            throw $e;
        }
    }

    /**
     * Étape en attente pour ce contexte, ou null si absente / expirée.
     *
     * @return array{user_id:string,context:string,remember:bool,started_at:int}|null
     */
    public function pending(Request $request, string $context): ?array
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (!is_array($pending) || ($pending['context'] ?? null) !== $context) {
            return null;
        }

        $expiresAt = ($pending['started_at'] ?? 0) + config('two_factor.pending_lifetime', 15) * 60;

        if (now()->getTimestamp() > $expiresAt) {
            $this->clear($request);
            return null;
        }

        return $pending;
    }

    /**
     * Compte de l'étape en attente, s'il peut toujours se connecter dans ce contexte.
     */
    public function pendingUser(array $pending): ?User
    {
        /** @var User|null $user */
        $user = User::query()->find($pending['user_id'] ?? null);

        if (!$user || !$user->is_active) {
            return null;
        }

        if ($pending['context'] === self::CONTEXT_ADMIN && !$user->isAdmin()) {
            return null;
        }

        return $user;
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    // ────────────────────────────────────────────────────────────────
    //  Envoi / renvoi du code
    // ────────────────────────────────────────────────────────────────

    /**
     * Génère un nouveau code (l'ancien devient inutilisable) et l'envoie par email.
     *
     * @throws TwoFactorException
     */
    public function sendCode(Request $request, User $user, string $context): void
    {
        $wait = $this->resendAvailableIn($user, $context);
        if ($wait > 0) {
            throw new TwoFactorException("Patientez {$wait} secondes avant de demander un nouveau code.");
        }

        $sendKey = 'two-factor-send:' . $user->getKey();
        if (RateLimiter::tooManyAttempts($sendKey, (int) config('two_factor.max_sends', 5))) {
            $minutes = (int) ceil(RateLimiter::availableIn($sendKey) / 60);
            throw new TwoFactorException("Trop de codes demandés. Réessayez dans {$minutes} minute(s).");
        }

        // Un seul code valable à la fois par compte et par contexte
        LoginOtp::query()
            ->where('user_id', $user->getKey())
            ->where('context', $context)
            ->whereNull('consumed_at')
            ->delete();

        $code    = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $minutes = (int) config('two_factor.ttl', 10);

        $otp = LoginOtp::query()->create([
            'user_id'    => $user->getKey(),
            'context'    => $context,
            'code_hash'  => $this->hash($code, $user),
            'attempts'   => 0,
            'expires_at' => now()->addMinutes($minutes),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
        ]);

        try {
            $user->notify(new LoginOtpNotification($code, $minutes, $context));
        } catch (Throwable $e) {
            $otp->delete();

            Log::error('Double authentification : envoi du code impossible', [
                'user_id' => $user->getKey(),
                'error'   => $e->getMessage(),
            ]);

            throw new TwoFactorException("Impossible d'envoyer le code de vérification pour le moment. Réessayez dans quelques instants.");
        }

        RateLimiter::hit($sendKey, (int) config('two_factor.send_window', 15) * 60);
    }

    /**
     * Secondes à attendre avant de pouvoir renvoyer un code (0 = possible tout de suite).
     */
    public function resendAvailableIn(User $user, string $context): int
    {
        $last = LoginOtp::query()
            ->where('user_id', $user->getKey())
            ->where('context', $context)
            ->latest('created_at')
            ->value('created_at');

        if (!$last) {
            return 0;
        }

        $availableAt = Carbon::parse($last)
            ->addSeconds((int) config('two_factor.resend_cooldown', 60));

        return max(0, (int) ceil(now()->diffInSeconds($availableAt, false)));
    }

    // ────────────────────────────────────────────────────────────────
    //  Étape 2 : vérification du code
    // ────────────────────────────────────────────────────────────────

    /**
     * @return array{status:string, remaining:int}
     */
    public function verify(User $user, string $context, string $code): array
    {
        $failKey = 'two-factor-fail:' . $user->getKey();
        $maxFail = (int) config('two_factor.max_failures_per_hour', 10);

        if (RateLimiter::tooManyAttempts($failKey, $maxFail)) {
            return ['status' => self::LOCKED, 'remaining' => 0];
        }

        /** @var LoginOtp|null $otp */
        $otp = LoginOtp::query()
            ->where('user_id', $user->getKey())
            ->where('context', $context)
            ->whereNull('consumed_at')
            ->latest('created_at')
            ->first();

        if (!$otp || $otp->isExpired()) {
            return ['status' => self::EXPIRED, 'remaining' => 0];
        }

        $maxAttempts = (int) config('two_factor.max_attempts', 5);

        if (!hash_equals($otp->code_hash, $this->hash($code, $user))) {
            $otp->increment('attempts');
            RateLimiter::hit($failKey, 3600);

            $remaining = $maxAttempts - $otp->attempts;

            if ($remaining <= 0 || RateLimiter::tooManyAttempts($failKey, $maxFail)) {
                $otp->delete();
                return ['status' => self::LOCKED, 'remaining' => 0];
            }

            return ['status' => self::INVALID, 'remaining' => $remaining];
        }

        $otp->forceFill(['consumed_at' => now()])->save();

        return ['status' => self::VALID, 'remaining' => $maxAttempts - $otp->attempts];
    }

    /**
     * Code validé : vraie connexion. Déclenche l'event Login (fusion du panier invité).
     */
    public function complete(Request $request, User $user, array $pending): void
    {
        $this->clear($request);

        Auth::login($user, (bool) ($pending['remember'] ?? false));
        $request->session()->regenerate();

        RateLimiter::clear('two-factor-fail:' . $user->getKey());
    }

    // ────────────────────────────────────────────────────────────────
    //  Utilitaires
    // ────────────────────────────────────────────────────────────────

    /**
     * jean.dupont@gmail.com → je•••••••@gmail.com
     */
    public function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = mb_substr($local, 0, min(2, max(1, mb_strlen($local) - 1)));

        return $visible . str_repeat('•', max(3, mb_strlen($local) - mb_strlen($visible))) . '@' . $domain;
    }

    private function hash(string $code, User $user): string
    {
        return hash_hmac('sha256', $user->getKey() . '|' . $code, (string) config('app.key'));
    }
}
