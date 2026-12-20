<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\TwoFactorException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Écran « Saisissez le code reçu par email » (double authentification obligatoire).
 *
 * Le même contrôleur sert les deux connexions ; le paramètre $context vient des
 * routes (->defaults('context', …)) :
 *   - 'admin'    → back-office, vue auth.two-factor-admin
 *   - 'checkout' → client depuis le checkout, vue auth.two-factor-customer
 */
class TwoFactorController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
    ) {}

    /**
     * GET — formulaire de saisie du code.
     */
    public function show(Request $request, string $context): View|RedirectResponse
    {
        [$pending, $user] = $this->resolve($request, $context);

        if (!$user) {
            return $this->backToLogin($context, 'Votre vérification a expiré. Reconnectez-vous pour recevoir un nouveau code.');
        }

        $view = $context === TwoFactorService::CONTEXT_ADMIN
            ? 'auth.two-factor-admin'
            : 'auth.two-factor-customer';

        return view($view, [
            'maskedEmail' => $this->twoFactor->maskEmail($user->email),
            'resendIn'    => $this->twoFactor->resendAvailableIn($user, $context),
            'ttl'         => (int) config('two_factor.ttl', 10),
            'verifyUrl'   => route($this->routeName($context, 'verify')),
            'resendUrl'   => route($this->routeName($context, 'resend')),
            'cancelUrl'   => route($this->routeName($context, 'cancel')),
        ]);
    }

    /**
     * POST — vérifie le code puis connecte réellement l'utilisateur.
     */
    public function verify(Request $request, string $context): RedirectResponse
    {
        [$pending, $user] = $this->resolve($request, $context);

        if (!$user) {
            return $this->backToLogin($context, 'Votre vérification a expiré. Reconnectez-vous pour recevoir un nouveau code.');
        }

        $data = $request->validate(
            ['code' => ['required', 'string', 'max:20']],
            ['code.required' => 'Saisissez le code reçu par email.']
        );

        // Tolère les espaces / tirets collés depuis l'email
        $code = preg_replace('/\D/', '', $data['code']);

        if (strlen($code) !== 6) {
            return back()->withErrors(['code' => 'Le code contient 6 chiffres.']);
        }

        $result = $this->twoFactor->verify($user, $context, $code);

        switch ($result['status']) {
            case TwoFactorService::VALID:
                $this->twoFactor->complete($request, $user, $pending);
                return $this->afterLogin($context, $user);

            case TwoFactorService::EXPIRED:
                return back()->withErrors([
                    'code' => 'Ce code a expiré ou a été remplacé. Demandez un nouveau code.',
                ]);

            case TwoFactorService::LOCKED:
                $this->twoFactor->clear($request);
                return $this->backToLogin($context, 'Trop de codes incorrects. Reconnectez-vous pour recevoir un nouveau code.');

            default: // INVALID
                $n = $result['remaining'];
                return back()->withErrors([
                    'code' => "Code incorrect. Il vous reste {$n} essai" . ($n > 1 ? 's' : '') . '.',
                ]);
        }
    }

    /**
     * POST — renvoie un nouveau code (l'ancien devient inutilisable).
     */
    public function resend(Request $request, string $context): RedirectResponse
    {
        [, $user] = $this->resolve($request, $context);

        if (!$user) {
            return $this->backToLogin($context, 'Votre vérification a expiré. Reconnectez-vous pour recevoir un nouveau code.');
        }

        try {
            $this->twoFactor->sendCode($request, $user, $context);
        } catch (TwoFactorException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        return back()->with('status', 'Un nouveau code vient de vous être envoyé.');
    }

    /**
     * POST — abandonne la vérification (« Utiliser un autre compte »).
     */
    public function cancel(Request $request, string $context): RedirectResponse
    {
        $this->twoFactor->clear($request);

        return $context === TwoFactorService::CONTEXT_ADMIN
            ? redirect()->route('admin.login')
            : redirect()->route('checkout.index')->with('login_error', true);
    }

    // ────────────────────────────────────────────────────────────────

    /**
     * @return array{0: array|null, 1: User|null}
     */
    private function resolve(Request $request, string $context): array
    {
        $pending = $this->twoFactor->pending($request, $context);

        if (!$pending) {
            return [null, null];
        }

        $user = $this->twoFactor->pendingUser($pending);

        if (!$user) {
            $this->twoFactor->clear($request);
        }

        return [$pending, $user];
    }

    private function afterLogin(string $context, User $user): RedirectResponse
    {
        if ($context === TwoFactorService::CONTEXT_ADMIN) {
            $user->forceFill(['last_login_at' => now()])->save();

            return redirect()
                ->intended(route('admin.dashboard'))
                ->with('success', "Bienvenue, {$user->first_name} !");
        }

        // Le panier invité a été fusionné par MergeGuestCartOnLogin (event Login)
        return redirect()->route('checkout.index')
            ->with('success', 'Vous êtes connecté. Vérifiez votre commande avant de valider.');
    }

    private function backToLogin(string $context, string $message): RedirectResponse
    {
        if ($context === TwoFactorService::CONTEXT_ADMIN) {
            return redirect()->route('admin.login')->with('error', $message);
        }

        return redirect()->route('checkout.index')
            ->with('error', $message)
            ->with('login_error', true); // ouvre l'onglet « J'ai déjà commandé »
    }

    private function routeName(string $context, string $action): string
    {
        $prefix = $context === TwoFactorService::CONTEXT_ADMIN ? 'admin' : 'checkout';

        return "{$prefix}.two-factor.{$action}";
    }
}
