<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductFaqRequest;
use App\Http\Requests\Admin\UpdateProductFaqRequest;
use App\Models\Product;
use App\Models\ProductFaq;
use Illuminate\Http\RedirectResponse;

/**
 * FAQ d'un produit : ajout, modification, suppression individuelle et globale.
 */
class ProductFaqController extends Controller
{
    public function store(StoreProductFaqRequest $request, Product $product): RedirectResponse
    {
        if ($product->faqs()->count() >= Product::MAX_FAQS) {
            return back()->with('error', 'Limite de questions atteinte.');
        }

        $data = $request->validated();
        $data['product_id'] = $product->id;

        if (empty($data['sort_order'])) {
            $data['sort_order'] = (int) $product->faqs()->max('sort_order') + 1;
        }

        ProductFaq::create($data);

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', 'Question publiée avec succès.');
    }

    public function update(UpdateProductFaqRequest $request, Product $product, ProductFaq $faq): RedirectResponse
    {
        abort_unless($faq->product_id === $product->id, 404);

        $data = $request->validated();

        if (!array_key_exists('sort_order', $data) || $data['sort_order'] === null) {
            unset($data['sort_order']);
        }

        $faq->update($data);

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', 'Question modifiée.');
    }

    public function destroy(Product $product, ProductFaq $faq): RedirectResponse
    {
        abort_unless($faq->product_id === $product->id, 404);

        $faq->delete();

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', 'Question supprimée.');
    }

    public function destroyAll(Product $product): RedirectResponse
    {
        $count = 0;
        $product->faqs()->get()->each(function (ProductFaq $faq) use (&$count) {
            $faq->delete();
            $count++;
        });

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', $count > 0 ? "{$count} question(s) supprimée(s)." : 'Aucune question à supprimer.');
    }
}
