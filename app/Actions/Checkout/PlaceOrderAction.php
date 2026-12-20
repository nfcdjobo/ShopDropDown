<?php

namespace App\Actions\Checkout;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPlan;
use App\Enums\ShippingZone;
use App\Exceptions\CheckoutException;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Notifications\OrderConfirmationNotification;
use App\Notifications\WelcomeWithDefaultPasswordNotification;
use App\Services\Payment\CheckoutPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class PlaceOrderAction
{
    public function __construct(
        private readonly CreateGuestUserAction $createGuestUser,
        private readonly CheckoutPricing $pricing,
    ) {}

    /**
     * Checkout invité :
     *   1. Création du compte client (mot de passe par défaut généré)
     *   2. Rattachement du panier à ce nouveau user
     *   3. Création de la commande + lignes (snapshots produit)
     *   4. Décrément du stock
     *   5. Vidage du panier
     *   6. Notifications : email + push aux admins, email de bienvenue au client
     *
     * @return array{order: Order, user: User, plain_password: string, is_new_user: bool}
     */
    public function handleGuestCheckout(Cart $cart, array $guestData, Request $request): array
    {
        /** @var array{user: User, order: Order, plainPassword: string} $result */
        $result = DB::transaction(function () use ($cart, $guestData, $request) {
            [$user, $plainPassword] = $this->createGuestUser->handle($guestData);

            $cart->update([
                'user_id'    => $user->id,
                'session_id' => null,
            ]);

            $order = $this->createOrderFromCart($cart, $user, $guestData, $request);

            return compact('user', 'order', 'plainPassword');
        });

        // Les trois variables sont typées : User, Order, string — plus de null.
        $this->dispatchNotifications($result['order'], $result['user'], $result['plainPassword'], isNewUser: true);

        return [
            'order'          => $result['order'],
            'user'           => $result['user'],
            'plain_password' => $result['plainPassword'],
            'is_new_user'    => true,
        ];
    }


    /**
     * Checkout pour utilisateur déjà connecté.
     *
     * @return array{order: Order, user: User, plain_password: null, is_new_user: false}
     */
    public function handleAuthenticatedCheckout(Cart $cart, User $user, array $shippingData, Request $request): array
    {
        /** @var Order $order */
        $order = DB::transaction(
            fn() => $this->createOrderFromCart($cart, $user, $shippingData, $request)
        );

        $this->dispatchNotifications($order, $user, plainPassword: null, isNewUser: false);

        return [
            'order'          => $order,
            'user'           => $user,
            'plain_password' => null,
            'is_new_user'    => false,
        ];
    }

    /**
     * Routine commune de création de la commande à partir du panier.
     * Toujours appelée DANS une transaction DB.
     */
    private function createOrderFromCart(Cart $cart, User $user, array $shipping, Request $request): Order
    {
        $cart->loadMissing('items.product');

        if ($cart->items->isEmpty()) {
            throw new CheckoutException('Votre panier est vide.');
        }

        // Vérification de disponibilité avec verrou pour éviter la survente
        // si deux checkouts partent en parallèle sur le dernier article.
        foreach ($cart->items as $item) {
            $product = $item->product()->lockForUpdate()->first();

            $choices = $item->options['variants'] ?? [];

            if (!$product || !$product->canBeOrdered($item->quantity, $choices)) {
                $detail = $item->variant_labels ? ' (' . implode(', ', $item->variant_labels) . ')' : '';

                throw new CheckoutException(
                    "Le produit « {$item->product?->name} »{$detail} n'est plus disponible dans la quantité demandée."
                );
            }
        }

        // Montants recalculés côté serveur (frais de livraison par produit et par zone, acompte)
        $zone  = ShippingZone::tryFrom((string) ($shipping['shipping_zone'] ?? '')) ?? ShippingZone::Abidjan;
        $plan  = PaymentPlan::tryFrom((string) ($shipping['payment_plan'] ?? '')) ?? PaymentPlan::OnDelivery;
        $quote = $this->pricing->quote($cart, $zone);

        if (!in_array($plan, $quote['plans'], true)) {
            throw new CheckoutException($quote['plans'] === []
                ? 'Le paiement en ligne est momentanément indisponible. Veuillez réessayer plus tard ou nous contacter.'
                : "Ce mode de paiement n'est pas disponible pour cette commande.");
        }

        $subtotal    = (float) $quote['subtotal'];
        $shippingFee = (float) $quote['shipping_fee'];
        $discount    = 0.0;
        $tax         = 0.0;
        $total       = $subtotal + $shippingFee + $tax - $discount;

        // Création de la commande (statut 'pending' par défaut via le modèle)
        $order = Order::create([
            'user_id'            => $user->id,

            // Snapshots livraison
            'shipping_full_name' => $shipping['full_name'] ?? $user->full_name,
            'shipping_phone'     => $shipping['phone']     ?? $user->phone,
            'shipping_email'     => $shipping['email']     ?? $user->email,
            'shipping_country'   => $shipping['country']   ?? 'CI',
            'shipping_city'      => $shipping['city']      ?? '',
            'shipping_address'   => $shipping['address']   ?? '',
            'shipping_notes'     => $shipping['notes']     ?? null,
            'shipping_zone'      => $zone,

            // Montants
            'subtotal'           => $subtotal,
            'shipping_fee'       => $shippingFee,
            'discount'           => $discount,
            'tax'                => $tax,
            'total'              => $total,
            'currency'           => 'XOF',

            // Paiement : en ligne (total ou acompte) ou à la livraison
            'payment_plan'       => $plan,
            'payment_method'     => $plan->isOnline() ? PaymentMethod::CinetPay : PaymentMethod::CashOnDelivery,
            'amount_due_online'  => $this->pricing->onlineAmount($quote, $plan),
            'amount_paid'        => 0,
            'payment_expires_at' => $plan->isOnline() ? now()->addHours(max(1, (int) config('payment.unpaid_order_ttl_hours', 24))) : null,

            // Contexte technique
            'ip_address'         => $request->ip(),
            'user_agent'         => $request->userAgent(),
        ]);

        // Lignes de commande + décrément stock
        foreach ($cart->items as $cartItem) {
            $order->items()->create([
                ...OrderItem::fromCartItem($cartItem),
                'deposit_percent' => $plan === PaymentPlan::Deposit ? ($quote['lines'][$cartItem->id]['deposit_percent'] ?? null) : null,
                'shipping_fee'    => $quote['lines'][$cartItem->id]['shipping_fee'] ?? 0,
            ]);

            if ($cartItem->product) {

                // Décrément atomique, par taille / pointure si le produit en a.
                // Si un autre client a pris le dernier article entre-temps, la transaction est annulée.
                try {
                    $cartItem->product->decrementStock($cartItem->quantity, $cartItem->options['variants'] ?? []);
                } catch (ValidationException) {
                    throw new CheckoutException(
                        "Le produit « {$cartItem->product->name} » n'est plus disponible dans la quantité demandée."
                    );
                }

                $cartItem->product->increment('orders_count', $cartItem->quantity);
            }
        }

        // Panier vidé uniquement après succès de toute la chaîne
        $cart->clear();

        return $order->fresh(['items', 'user']);
    }

    /**
     * Envoi des notifications post-commande.
     * Appelée hors transaction : ne peut pas être annulée par un rollback.
     *
     * Les notifications implémentent ShouldQueue → file d'attente, non-bloquant.
     */
    private function dispatchNotifications(Order $order, User $user, ?string $plainPassword, bool $isNewUser): void
    {
        // --- Client ---
        if ($isNewUser && $plainPassword !== null) {
            // Nouveau client : bienvenue + confirmation + identifiants provisoires
            $user->notify(new WelcomeWithDefaultPasswordNotification($order, $plainPassword));
        } elseif (!$order->requiresOnlinePayment()) {
            // Client existant : confirmation commande uniquement
            // (commande à payer en ligne : le reçu de paiement fait office de confirmation)
            $user->notify(new OrderConfirmationNotification($order));
        }

        // Commande à payer en ligne : les admins sont prévenus à la réception du paiement
        // (OrderPaymentService), pas pour une commande qui ne sera peut-être jamais payée.
        if ($order->requiresOnlinePayment()) {
            return;
        }

        // --- Admins (mail + in-app database + web push si abonnés) ---
        $admins = User::admins()->active()->get();
        if ($admins->isNotEmpty()) {
            Notification::send($admins, new NewOrderNotification($order));
        }
    }
}
