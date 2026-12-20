<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->is_active && $user->isAdmin();
    }

    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');
        $variant = $this->route('variant');

        return [
            'value'      => [$product?->variant_type ? 'required' : 'nullable', 'string', 'max:30'],
            'color'      => [$product?->has_colors ? 'required' : 'nullable', 'string', 'max:40'],
            // « Rose, Blanc, Noir » sur une ligne : la 1re couleur reste sur la ligne, les autres créent des lignes
            'extra_colors'   => ['array', 'max:50'],
            'extra_colors.*' => ['string', 'max:40'],
            'color_hex'  => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sku'        => ['nullable', 'string', 'max:60', Rule::unique('product_variants', 'sku')->ignore($variant?->id)],
            'stock'      => ['required', 'integer', 'min:0', 'max:1000000'],
            'is_active'  => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    public function messages(): array
    {
        return [
            'value.required'  => 'La ' . ($this->route('product')?->variant_type ?? 'taille') . ' est obligatoire.',
            'color.required'  => 'La couleur est obligatoire.',
            'color.max'       => 'Une couleur ne doit pas dépasser 40 caractères.',
            'extra_colors.*.max' => 'Une couleur ne doit pas dépasser 40 caractères.',
            'color_hex.regex' => 'Teinte invalide.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            /** @var Product $product */
            $product = $this->route('product');
            /** @var ProductVariant|null $variant */
            $variant = $this->route('variant');

            if ($v->errors()->isNotEmpty()) {
                return;
            }

            // Une seule ligne par combinaison taille + couleur (sans tenir compte des majuscules)
            $value = $this->input('value');
            $color = $this->input('color');

            $duplicate = $product->variants()
                ->when($variant, fn ($q) => $q->whereKeyNot($variant->id))
                ->get(['id', 'value', 'color'])
                ->contains(fn (ProductVariant $o) => mb_strtolower((string) $o->value) === mb_strtolower((string) $value)
                    && mb_strtolower((string) $o->color) === mb_strtolower((string) $color));

            if ($duplicate) {
                $v->errors()->add('value', 'Cette combinaison existe déjà : « ' . implode(' · ', array_filter([$value, $color])) . ' ».');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        /** @var Product|null $product */
        $product = $this->route('product');
        $clean   = fn ($v) => is_string($v) && trim($v) !== '' ? preg_replace('/\s+/u', ' ', trim($v)) : null;

        // Plusieurs couleurs séparées par des virgules : la première pour cette ligne, les autres à créer
        $colors = $product?->has_colors
            ? collect(preg_split('/[,;\n\r]+/', (string) $this->color))
                ->map($clean)->filter()
                ->map(fn ($c) => mb_strtoupper(mb_substr($c, 0, 1)) . mb_substr($c, 1))
                ->unique(fn ($c) => mb_strtolower($c))->values()
            : collect();

        $this->merge([
            // Une dimension que le produit ne demande pas est vidée
            'value'        => $product?->variant_type ? $clean($this->value) : null,
            'color'        => $colors->first(),
            'extra_colors' => $colors->slice(1)->values()->all(),
            'color_hex' => $clean($this->color_hex),
            'sku'       => $clean($this->sku),
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
