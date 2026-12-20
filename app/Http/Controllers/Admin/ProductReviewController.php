<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductReviewRequest;
use App\Http\Requests\Admin\UpdateProductReviewRequest;
use App\Models\Product;
use App\Models\ProductReview;
use Illuminate\Http\RedirectResponse;

/**
 * Gestion des avis curatés par l'administrateur :
 * ajout, modification, suppression individuelle et suppression globale.
 */
class ProductReviewController extends Controller
{
    public function store(StoreProductReviewRequest $request, Product $product): RedirectResponse
    {
        // Filet de sécurité contre les doubles soumissions
        if ($product->reviews()->count() >= Product::MAX_REVIEWS) {
            return back()->with('error', 'Limite d\'avis atteinte.');
        }

        $data = $request->validated();
        $data['product_id'] = $product->id;

        if (empty($data['sort_order'])) {
            $data['sort_order'] = (int) $product->reviews()->max('sort_order') + 1;
        }

        ProductReview::create($data);

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', 'Avis publié avec succès.');
    }

    public function update(UpdateProductReviewRequest $request, Product $product, ProductReview $review): RedirectResponse
    {
        abort_unless($review->product_id === $product->id, 404);

        $data = $request->validated();

        // Un ordre vide conserve l'ordre actuel
        if (!array_key_exists('sort_order', $data) || $data['sort_order'] === null) {
            unset($data['sort_order']);
        }

        // Les champs facultatifs vidés sont réellement effacés
        foreach (['author_location', 'title', 'reviewed_on'] as $nullable) {
            if (array_key_exists($nullable, $data) && blank($data[$nullable])) {
                $data[$nullable] = null;
            }
        }

        $review->update($data);

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', 'Avis modifié.');
    }

    public function destroy(Product $product, ProductReview $review): RedirectResponse
    {
        abort_unless($review->product_id === $product->id, 404);

        $review->delete(); // Le hook deleting du modèle nettoie l'avatar physique

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', 'Avis supprimé.');
    }

    public function destroyAll(Product $product): RedirectResponse
    {
        // Un par un : les événements du modèle (nettoyage d'avatar) doivent se déclencher
        $count = 0;
        $product->reviews()->get()->each(function (ProductReview $review) use (&$count) {
            $review->delete();
            $count++;
        });

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', $count > 0 ? "{$count} avis supprimé(s)." : 'Aucun avis à supprimer.');
    }
}
