<?php

namespace App\Http\Controllers;

use App\Actions\Cart\GetOrCreateCartAction;
use App\Actions\Checkout\PlaceOrderAction;
use App\Enums\PaymentPlan;
use App\Enums\ShippingZone;
use App\Exceptions\CheckoutException;
use App\Exceptions\PaymentException;
use App\Exceptions\TwoFactorException;
use App\Http\Requests\Checkout\GuestCheckoutRequest;
use App\Http\Requests\Checkout\LoginCheckoutRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\Payment\CheckoutPricing;
use App\Services\Payment\OrderPaymentService;
use App\Services\Payment\PaymentMethods;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Orchestration du checkout :
 *
 *   GET  /checkout           -> page unique qui montre le panier + le form
 *                               (3 modes visibles en onglets : invité, login, inscription)
 *   POST /checkout/guest     -> validation + création user auto + commande
 *   POST /checkout/login     -> mot de passe vérifié, puis code envoyé par email
 *                               (double authentification, voir TwoFactorController)
 *   POST /checkout           -> pour user déjà connecté : validation commande directe
 *   GET  /checkout/merci/... -> page de succès
 */
class CheckoutController extends Controller
{
    public function __construct(
        private readonly GetOrCreateCartAction $getCart,
        private readonly PlaceOrderAction $placeOrder,
        private readonly TwoFactorService $twoFactor,
        private readonly CheckoutPricing $pricing,
        private readonly OrderPaymentService $payments,
    ) {}

    /**
     * GET /checkout — page unique avec panier toujours visible.
     * Si le panier est vide, on renvoie sur la home.
     */
    public function index(Request $request): View|RedirectResponse
    {

        $cart = $this->getCart->handle($request)->load('items.product.images');

        // if ($cart->is_empty) {
        //     return redirect()->route('home')
        //         ->with('warning', 'Votre panier est vide.');
        // }

        $quotes = $this->pricing->quotes($cart);

        return view('checkout.index', [
            'cart'            => $cart,
            'user'            => $request->user(),
            'quotes'          => $quotes,
            'paymentRequired' => CheckoutPricing::paymentRequired(),
            'operators'       => PaymentMethods::available(),
        ]);
    }

    /**
     * POST /checkout/guest — checkout pour visiteur non connecté.
     * Crée le compte + la commande + envoie les notifications.
     */
    public function storeAsGuest(GuestCheckoutRequest $request): RedirectResponse
    {

        if ($request->user()) {
            // L'utilisateur s'est connecté entre-temps : on bascule sur le flow connecté.
            return redirect()->route('checkout.index');
        }

        $cart = $this->getCart->handle($request);

        if ($cart->is_empty) {
            return redirect()->route('home')->with('error', 'Votre panier est vide.');
        }


        try {
            $result = $this->placeOrder->handleGuestCheckout(
                $cart,
                $request->shippingData(),
                $request,
            );
        } catch (CheckoutException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        // Connexion automatique du nouvel utilisateur pour le rediriger sur son espace.
        Auth::login($result['user']);
        $request->session()->regenerate();

        if ($redirect = $this->redirectToPayment($result['order'], $request, isNewUser: true)) {
            return $redirect;
        }

        return redirect()
            ->route('customer.orders.show', $result['order']->order_number)
            ->with('order_success', [
                'order_number'      => $result['order']->order_number,
                'is_new_user'       => true,
                'password_emailed'  => true, // flag pour afficher "votre mot de passe a été envoyé par email"
            ]);
    }

    /**
     * POST /checkout/login — login depuis la page checkout.
     *
     * Double authentification obligatoire : le mot de passe est vérifié sans
     * ouvrir de session, puis un code est envoyé par email. La vraie connexion
     * (et donc l'event Login → MergeGuestCartOnLogin qui fusionne le panier
     * invité) n'a lieu qu'après validation du code dans TwoFactorController.
     */
    public function loginAsExistingCustomer(LoginCheckoutRequest $request): RedirectResponse
    {
        // Rate limiting anti-brute-force
        $throttleKey = 'checkout-login:' . strtolower($request->input('email')) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'email' => "Trop de tentatives. Réessayez dans {$seconds} secondes.",
            ]);
        }

        if (!Auth::validate($request->credentials())) {
            RateLimiter::hit($throttleKey);
            throw ValidationException::withMessages([
                'email' => 'Identifiants incorrects.',
            ]);
        }

        /**
         * @var User $user
         */
        $user = Auth::getLastAttempted();

        if (!$user->is_active) {
            throw ValidationException::withMessages([
                'email' => 'Ce compte est désactivé. Contactez-nous pour le réactiver.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        try {
            $this->twoFactor->start(
                $request,
                $user,
                TwoFactorService::CONTEXT_CHECKOUT,
                $request->remember(),
            );
        } catch (TwoFactorException $e) {
            return back()
                ->withInput($request->only('email'))
                ->with('error', $e->getMessage())
                ->with('login_error', true);
        }

        return redirect()->route('checkout.two-factor.show');
    }

    /**
     * POST /checkout — validation finale pour utilisateur connecté.
     * Le formulaire envoie les infos de livraison (qui peuvent être pré-remplies
     * avec le profil ou une adresse enregistrée).
     */
    public function storeAsAuthenticated(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:120'],
            'phone'     => ['required', 'string', 'regex:/^[\d\s\-\+\(\)]{8,20}$/'],
            'email'     => ['required', 'email:rfc', 'max:150'],
            'city'      => ['required', 'string', 'max:80'],
            'address'   => ['required', 'string', 'max:255'],
            'notes'     => ['nullable', 'string', 'max:500'],
            'shipping_zone' => ['required', \Illuminate\Validation\Rule::enum(ShippingZone::class)],
            'payment_plan'  => ['required', \Illuminate\Validation\Rule::enum(PaymentPlan::class)],
            'operator'      => PaymentMethods::choiceRequired()
                ? ['nullable', 'required_unless:payment_plan,on_delivery', \Illuminate\Validation\Rule::in(array_keys(PaymentMethods::available()))]
                : ['nullable', 'string'],
        ], [
            'operator.required_unless' => 'Choisissez votre moyen de paiement (Orange Money, MTN, Moov ou Wave).',
        ], [
            'operator'      => 'moyen de paiement',
            'shipping_zone' => 'zone de livraison',
            'payment_plan'  => 'mode de paiement',
        ]);

        $cart = $this->getCart->handle($request);

        if ($cart->is_empty) {
            return redirect()->route('home')->with('error', 'Votre panier est vide.');
        }

        try {
            $result = $this->placeOrder->handleAuthenticatedCheckout(
                $cart,
                $user,
                $validated,
                $request,
            );
        } catch (CheckoutException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($redirect = $this->redirectToPayment($result['order'], $request, isNewUser: false)) {
            return $redirect;
        }

        return redirect()
            ->route('customer.orders.show', $result['order']->order_number)
            ->with('order_success', [
                'order_number'     => $result['order']->order_number,
                'is_new_user'      => false,
                'password_emailed' => false,
            ]);
    }

    /**
     * Commande à payer en ligne : redirection immédiate vers la page de paiement CinetPay.
     * Si le lancement échoue, la commande existe déjà : le client est envoyé sur sa page
     * de commande où il peut relancer le paiement (rien n'a été prélevé).
     */
    private function redirectToPayment(Order $order, Request $request, bool $isNewUser): ?RedirectResponse
    {
        if (!$order->requiresOnlinePayment()) {
            return null;
        }

        try {
            return redirect()->away($this->payments->start($order, $request->ip(), $request->input('operator')));
        } catch (PaymentException $e) {
            return redirect()
                ->route('customer.orders.show', $order->order_number)
                ->with('order_success', [
                    'order_number'     => $order->order_number,
                    'is_new_user'      => $isNewUser,
                    'password_emailed' => $isNewUser,
                ])
                ->with('error', $e->getMessage());
        }
    }
}
