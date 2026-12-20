<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;

/**
 * Modification d'un sous-produit existant d'un package.
 * Mêmes règles que l'ajout + suppression / édition des images existantes.
 */
class UpdateProductItemRequest extends StoreProductItemRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'delete_images'                => ['nullable', 'array'],
            'delete_images.*'              => ['string', 'exists:product_images,id'],
            'existing_images'              => ['nullable', 'array'],
            'existing_images.*'            => ['array'],
            'existing_images.*.alt_text'   => ['nullable', 'string', 'max:200'],
            'existing_images.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            /** @var Product|null $package */
            $package = $this->route('product');
            /** @var Product|null $item */
            $item = $this->route('item');

            if (!$package || !$package->isPackage() || !$item || $item->parent_id !== $package->id) {
                $v->errors()->add('parent_id', 'Sous-produit introuvable dans ce package.');
                return;
            }

            // Un seul « principal » par package (en excluant le sous-produit lui-même)
            if ($this->input('package_role') === Product::ROLE_PRINCIPAL
                && $package->items()->where('package_role', Product::ROLE_PRINCIPAL)->where('id', '!=', $item->id)->exists()) {
                $v->errors()->add('package_role', 'Ce package a déjà un produit principal.');
            }

            // Le type de variante ne change plus dès que des variantes existent
            if ($item->variants()->whereNotNull('value')->exists()
                && ($this->input('variant_type') ?? null) !== $item->variant_type) {
                $v->errors()->add('variant_type', 'Supprimez d\'abord les tailles/pointures de ce sous-produit pour changer leur type.');
            }

            // La couleur ne peut pas être retirée tant que des variantes en ont une
            if (!$this->boolean('has_colors') && $item->variants()->whereNotNull('color')->exists()) {
                $v->errors()->add('has_colors', 'Supprimez d\'abord les variantes de couleur de ce sous-produit.');
            }
        });
    }
}
