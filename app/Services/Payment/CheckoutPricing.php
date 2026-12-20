<?php

namespace App\Services\Payment;

use App\Enums\PaymentPlan;
use App\Enums\ShippingMode;
use App\Enums\ShippingZone;
use App\Models\Banniere;
use App\Models\Cart;
use App\Models\Product;

/**
 * Calcule, pour un panier et une zone de livraison :
 *  - les frais de livraison (par produit : bannière, propres au produit, ou aucun) ;
 *  - le total ;
 *  - l'acompte (paiement en deux fois) si au moins un produit le permet ;
 *  - les façons de payer proposées au client (selon ACCEPT_PAY et CinetPay).
 *
 * Utilisé à l'affichage du checkout ET à la création de la commande :
 * le montant facturé est toujours recalculé côté serveur.
 */
class CheckoutPricing
{
    private ?Banniere $banniere = null;

    public function __construct(private readonly CinetPayClient $gateway) {}

    /**
     * @return array{
     *   zone: ShippingZone, subtotal: float, shipping_fee: int, total: float,
     *   deposit_available: bool, deposit_amount: int, full_amount: int,
     *   lines: array<string, array{shipping_fee: int, deposit_percent: ?int}>,
     *   plans: array<PaymentPlan>
     * }
     */
    public function quote(Cart $cart, ShippingZone $zone): array
    {
        $cart->loadMissing('items.product');

        $lines       = [];
        $fees        = [];
        $depositBase = 0.0;
        $hasDeposit  = false;

        foreach ($cart->items as $item) {
            $product   = $item->product;
            $lineTotal = (float) $item->subtotal;
            $fee       = $product ? $this->productShippingFee($product, $zone) : 0;
            $percent   = $product?->depositPercent();

            $fees[]       = $fee;
            $hasDeposit   = $hasDeposit || $percent !== null;
            $depositBase += $lineTotal * ($percent ?? 100) / 100;

            $lines[$item->id] = ['shipping_fee' => $fee, 'deposit_percent' => $percent];
        }

        $shipping = $fees === [] ? 0 : (config('payment.shipping_combine') === 'sum' ? array_sum($fees) : max($fees));
        $subtotal = (float) $cart->subtotal;
        $total    = $subtotal + $shipping;

        if (config('payment.deposit_includes_shipping')) {
            $depositBase += $shipping;
        }

        $fullAmount    = (int) ceil($total);
        $depositAmount = (int) ceil($depositBase);

        $quote = [
            'zone'              => $zone,
            'subtotal'          => $subtotal,
            'shipping_fee'      => $shipping,
            'total'             => $total,
            'full_amount'       => $fullAmount,
            'deposit_available' => $hasDeposit && $depositAmount < $fullAmount,
            'deposit_amount'    => $depositAmount,
            'lines'             => $lines,
        ];

        $quote['plans'] = $this->availablePlans($quote);

        return $quote;
    }

    /**
     * Devis pour chaque zone (affichage du checkout : bascule instantanée côté navigateur).
     *
     * @return array<string, array>
     */
    public function quotes(Cart $cart): array
    {
        $result = [];
        foreach (ShippingZone::cases() as $zone) {
            $result[$zone->value] = $this->quote($cart, $zone);
        }

        return $result;
    }

    /**
     * Façons de payer possibles pour ce devis.
     *  - En ligne : si CinetPay est configuré et que le montant respecte ses limites (100 à 2 500 000 FCFA).
     *  - À la livraison : seulement si ACCEPT_PAY=false.
     *
     * @return array<PaymentPlan>
     */
    public function availablePlans(array $quote): array
    {
        $plans = [];

        if ($this->gateway->isConfigured()) {
            if ($this->withinGatewayLimits($quote['full_amount'])) {
                $plans[] = PaymentPlan::Full;
            }
            if ($quote['deposit_available'] && $this->withinGatewayLimits($quote['deposit_amount'])) {
                $plans[] = PaymentPlan::Deposit;
            }
        }

        if (!self::paymentRequired()) {
            $plans[] = PaymentPlan::OnDelivery;
        }

        return $plans;
    }

    /** Montant à payer en ligne pour un plan. */
    public function onlineAmount(array $quote, PaymentPlan $plan): int
    {
        return match ($plan) {
            PaymentPlan::Full       => $quote['full_amount'],
            PaymentPlan::Deposit    => $quote['deposit_amount'],
            PaymentPlan::OnDelivery => 0,
        };
    }

    public static function paymentRequired(): bool
    {
        return (bool) config('payment.accept_pay');
    }

    public function productShippingFee(Product $product, ShippingZone $zone): int
    {
        $mode = $product->shipping_mode ?? ShippingMode::Default;

        return match ($mode) {
            ShippingMode::Free   => 0,
            ShippingMode::Custom => (int) ($zone === ShippingZone::Abidjan
                ? $product->shipping_fee_abidjan
                : $product->shipping_fee_outside_abidjan),
            ShippingMode::Default => $this->defaultFee($zone),
        };
    }

    /** Frais de la bannière (0 si « Appliquer les frais par défaut » est décoché). */
    public function defaultFee(ShippingZone $zone): int
    {
        $this->banniere ??= Banniere::instance();

        if (!$this->banniere || !$this->banniere->appliquer_frais_livraison_defaut) {
            return 0;
        }

        return max(0, (int) ($zone === ShippingZone::Abidjan
            ? $this->banniere->frais_livraison_defaut
            : $this->banniere->frais_expedition_defaut));
    }

    private function withinGatewayLimits(int $amount): bool
    {
        return $amount >= (int) config('payment.cinetpay.min_amount')
            && $amount <= (int) config('payment.cinetpay.max_amount');
    }
}
