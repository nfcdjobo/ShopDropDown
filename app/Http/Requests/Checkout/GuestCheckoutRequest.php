<?php

namespace App\Http\Requests\Checkout;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuestCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return !$this->user(); // réservé aux invités
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'min:2', 'max:60'],
            'last_name'  => ['required', 'string', 'min:2', 'max:60'],

            // Format téléphone Côte d'Ivoire : 8 à 15 chiffres, + et espaces tolérés
            'phone'      => ['required', 'string', 'regex:/^[\d\s\-\+\(\)]{8,20}$/'],

            // L'email DOIT être nouveau — sinon le visiteur est invité à se connecter
            'email'      => [
                'required',
                'string',
                'email:rfc,dns',
                'max:150',
                Rule::unique('users', 'email'),
            ],

            // Infos de livraison
            'city'       => ['required', 'string', 'max:80'],
            'address'    => ['required', 'string', 'max:255'],
            'notes'      => ['nullable', 'string', 'max:500'],

            // Zone de livraison et façon de payer (montants recalculés côté serveur)
            'shipping_zone' => ['required', Rule::enum(\App\Enums\ShippingZone::class)],
            'payment_plan'  => ['required', Rule::enum(\App\Enums\PaymentPlan::class)],
            'operator'      => \App\Services\Payment\PaymentMethods::choiceRequired()
                ? ['nullable', 'required_unless:payment_plan,on_delivery', Rule::in(array_keys(\App\Services\Payment\PaymentMethods::available()))]
                : ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'Cet email est déjà associé à un compte. Veuillez vous connecter ou utiliser un autre email.',
            'phone.regex'  => 'Numéro de téléphone invalide.',
            'operator.required_unless' => 'Choisissez votre moyen de paiement (Orange Money, MTN, Moov ou Wave).',
        ];
    }

    public function attributes(): array
    {
        return [
            'first_name' => 'prénom',
            'last_name'  => 'nom',
            'phone'      => 'téléphone',
            'email'      => 'adresse email',
            'city'       => 'ville',
            'address'    => 'adresse de livraison',
            'notes'      => 'instructions de livraison',
            'shipping_zone' => 'zone de livraison',
            'payment_plan'  => 'mode de paiement',
            'operator'      => 'moyen de paiement',
        ];
    }

    public function shippingData(): array
    {
        $validated = $this->validated();

        return [
            ...$validated,
            'full_name' => trim("{$validated['first_name']} {$validated['last_name']}"),
            'country'   => 'CI',
        ];
    }
}
