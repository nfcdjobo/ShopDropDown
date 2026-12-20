<?php

namespace App\Http\Requests\Admin;

use App\Enums\OrderSource;
use App\Enums\ShippingZone;
use App\Services\Payment\PaymentMethods;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Commande saisie par un administrateur (WhatsApp, téléphone, boutique…).
 */
class StoreManualOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email'      => $this->filled('email') ? mb_strtolower(trim((string) $this->input('email'))) : null,
            'pay_amount' => $this->filled('pay_amount') ? (int) preg_replace('/\D+/', '', (string) $this->input('pay_amount')) : 0,
        ]);
    }

    public function rules(): array
    {
        $sources = array_map(fn (OrderSource $s) => $s->value, OrderSource::manual());
        $paying  = (int) $this->input('pay_amount') > 0;

        return [
            'idempotency_key'   => ['required', 'uuid'],
            'source'            => ['required', Rule::in($sources)],

            'full_name'         => ['required', 'string', 'max:150'],
            'phone'             => ['required', 'string', 'max:30', 'regex:/^[0-9+\s().-]{8,30}$/'],
            'email'             => ['nullable', 'email', 'max:255'],
            'city'              => ['nullable', 'string', 'max:100'],
            'address'           => ['nullable', 'string', 'max:500'],
            'notes'             => ['nullable', 'string', 'max:1000'],
            'admin_notes'       => ['nullable', 'string', 'max:2000'],
            'shipping_zone'     => ['required', Rule::enum(ShippingZone::class)],

            'items'               => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id'  => ['required', 'uuid'],
            'items.*.quantity'    => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.variants'    => ['nullable', 'array'],
            'items.*.variants.*'  => ['nullable', 'uuid'],

            'shipping_fee_mode' => ['required', Rule::in(['auto', 'custom'])],
            'shipping_fee'      => ['nullable', 'required_if:shipping_fee_mode,custom', 'integer', 'min:0', 'max:1000000'],
            'discount'          => ['nullable', 'integer', 'min:0', 'max:100000000'],

            'pay_amount'        => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'pay_method'        => [Rule::requiredIf($paying), 'nullable', Rule::in(array_keys(PaymentMethods::manual()))],
            'pay_reference'     => ['nullable', 'string', 'max:100',
                Rule::requiredIf($paying && in_array($this->input('pay_method'), PaymentMethods::REQUIRES_REFERENCE, true))],
            'pay_received_at'   => ['nullable', 'date', 'before_or_equal:now'],
            'pay_note'          => ['nullable', 'string', 'max:500'],

            'notify_customer'   => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required'             => 'Ajoutez au moins un article.',
            'phone.regex'                => 'Numéro de téléphone invalide.',
            'pay_method.required'        => 'Choisissez le moyen utilisé pour le paiement reçu.',
            'pay_reference.required'     => 'Indiquez la référence de la transaction mobile money (reçue par SMS).',
            'pay_received_at.before_or_equal' => 'La date de réception ne peut pas être dans le futur.',
            'shipping_fee.required_if'   => 'Indiquez les frais de livraison.',
            'idempotency_key.required'   => 'Formulaire expiré : rechargez la page.',
        ];
    }

    public function attributes(): array
    {
        return [
            'full_name' => 'nom du client', 'phone' => 'téléphone', 'shipping_zone' => 'zone de livraison',
            'items.*.quantity' => 'quantité', 'items.*.product_id' => 'produit', 'pay_amount' => 'montant reçu',
            'discount' => 'remise', 'shipping_fee' => 'frais de livraison',
        ];
    }
}
