<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ajout de variantes en une fois.
 *  - `values` : tailles / pointures, séparées par virgule, point-virgule ou retour à la ligne (« S, M, L »).
 *  - `colors` : couleurs, même format (« Noir, Blanc, Bleu marine »).
 * Si le produit demande les deux, toutes les combinaisons sont créées : 3 tailles × 2 couleurs = 6 lignes.
 */
class StoreProductVariantRequest extends FormRequest
{
    /** Garde-fou : nombre de lignes créées par envoi */
    public const MAX_COMBINATIONS = 200;

    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->is_active && $user->isAdmin();
    }

    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'values'     => [$product?->variant_type ? 'required' : 'nullable', 'string', 'max:500'],
            'colors'     => [$product?->has_colors ? 'required' : 'nullable', 'string', 'max:500'],
            'stock'      => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    public function messages(): array
    {
        $type = $this->route('product')?->variant_type ?? 'taille';

        return [
            'values.required' => "Saisissez au moins une {$type} (ex. M, L, XL ou 40, 41, 42).",
            'colors.required' => 'Saisissez au moins une couleur (ex. Noir, Blanc, Bleu marine).',
        ];
    }

    /** @return array<int,string> valeurs nettoyées, sans doublon */
    private static function split(?string $raw): array
    {
        return collect(preg_split('/[,;\n\r]+/', (string) $raw))
            ->map(fn ($v) => preg_replace('/\s+/u', ' ', trim($v)))
            ->filter(fn ($v) => $v !== '')
            ->unique(fn ($v) => mb_strtolower($v))
            ->values()
            ->all();
    }

    /** @return array<int,string|null> tailles saisies, ou [null] si le produit n'a pas de taille */
    public function parsedValues(): array
    {
        return $this->route('product')?->variant_type ? self::split($this->input('values')) : [null];
    }

    /** @return array<int,string|null> couleurs saisies (1re lettre en majuscule), ou [null] si le produit n'a pas de couleur */
    public function parsedColors(): array
    {
        if (!$this->route('product')?->has_colors) {
            return [null];
        }

        return array_map(fn ($c) => mb_strtoupper(mb_substr($c, 0, 1)) . mb_substr($c, 1), self::split($this->input('colors')));
    }

    /** @return array<int,array{value:?string,color:?string}> toutes les combinaisons, tailles d'abord */
    public function combinations(): array
    {
        $combos = [];
        foreach ($this->parsedValues() as $value) {
            foreach ($this->parsedColors() as $color) {
                $combos[] = ['value' => $value, 'color' => $color];
            }
        }

        return $combos;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            /** @var Product $product */
            $product = $this->route('product');

            if (!$product->hasVariants()) {
                $v->errors()->add('values', "Choisissez d'abord la taille / pointure ou la couleur dans la fiche produit.");
                return;
            }

            foreach ($this->parsedValues() as $value) {
                if ($value !== null && mb_strlen($value) > 30) {
                    $v->errors()->add('values', "« {$value} » dépasse 30 caractères.");
                }
            }
            foreach ($this->parsedColors() as $color) {
                if ($color !== null && mb_strlen($color) > 40) {
                    $v->errors()->add('colors', "« {$color} » dépasse 40 caractères.");
                }
            }

            if (count($this->combinations()) > self::MAX_COMBINATIONS) {
                $v->errors()->add('values', 'Trop de combinaisons en une fois (' . self::MAX_COMBINATIONS . ' au maximum).');
            }
        });
    }
}
