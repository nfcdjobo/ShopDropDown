<?php

namespace App\Http\Requests\Admin;

use App\Services\Payment\PaymentMethods;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in([
                'confirm', 'process', 'ship', 'deliver', 'cancel',
                'assign', 'notes',
            ])],
            'note'                => ['nullable', 'string', 'max:500'],
            'cancellation_reason' => ['nullable', 'string', 'max:255', 'required_if:action,cancel'],
            'assigned_to'         => ['nullable', 'string', 'exists:users,id'],
            'admin_notes'         => ['nullable', 'string', 'max:2000'],

            // Livraison : comment le reste à payer a été encaissé (NONE = pas encore encaissé)
            'balance_method'      => ['nullable', 'string', Rule::in(['NONE', ...array_keys(PaymentMethods::manual())])],
            'balance_reference'   => ['nullable', 'string', 'max:100',
                Rule::requiredIf(fn () => $this->input('action') === 'deliver'
                    && in_array($this->input('balance_method'), PaymentMethods::REQUIRES_REFERENCE, true))],
        ];
    }

    public function messages(): array
    {
        return [
            'balance_reference.required' => 'Indiquez la référence de la transaction mobile money (reçue par SMS).',
        ];
    }
}
