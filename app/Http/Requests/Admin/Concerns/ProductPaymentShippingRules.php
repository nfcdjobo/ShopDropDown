<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Enums\ShippingMode;
use Illuminate\Validation\Rule;

/**
 * Règles communes (création / modification) : paiement en deux fois et frais de livraison.
 */
trait ProductPaymentShippingRules
{
    protected function paymentShippingRules(): array
    {
        return [
            'allow_partial_payment'        => ['boolean'],
            'partial_payment_percent'      => ['nullable', 'required_if_accepted:allow_partial_payment', 'integer', 'min:1', 'max:99'],
            'shipping_mode'                => ['required', Rule::enum(ShippingMode::class)],
            'shipping_fee_abidjan'         => ['nullable', 'required_if:shipping_mode,custom', 'integer', 'min:0', 'max:1000000'],
            'shipping_fee_outside_abidjan' => ['nullable', 'required_if:shipping_mode,custom', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    protected function paymentShippingMessages(): array
    {
        return [
            'partial_payment_percent.required_if_accepted' => 'Indiquez le pourcentage à payer avant la livraison.',
            'partial_payment_percent.min'                  => 'Le pourcentage doit être compris entre 1 et 99.',
            'partial_payment_percent.max'                  => 'Le pourcentage doit être compris entre 1 et 99.',
            'shipping_fee_abidjan.required_if'             => 'Indiquez les frais de livraison dans Abidjan.',
            'shipping_fee_outside_abidjan.required_if'     => "Indiquez les frais d'expédition hors d'Abidjan.",
        ];
    }

    protected function paymentShippingDefaults(): array
    {
        return [
            'allow_partial_payment' => $this->boolean('allow_partial_payment'),
            'shipping_mode'         => $this->filled('shipping_mode') ? $this->input('shipping_mode') : ShippingMode::Default->value,
        ];
    }
}
