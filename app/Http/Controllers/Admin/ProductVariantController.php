<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductVariantRequest;
use App\Http\Requests\Admin\UpdateProductVariantRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tailles / pointures et couleurs d'un produit simple ou d'un sous-produit de package.
 * Jamais sur un package lui-même : le client choisit pour chaque sous-produit.
 *
 * Appelé en AJAX depuis la fiche produit (en-tête Accept: application/json) :
 * renvoie alors le partial « variants-manager » rendu à nouveau, sans recharger la page.
 * Sans JavaScript, comportement classique : redirection + message flash.
 */
class ProductVariantController extends Controller
{
    /** Retour sur la fiche du package pour un sous-produit, sinon sur le produit. */
    private function backTo(Product $product): RedirectResponse
    {
        return redirect()->route('admin.products.edit', $product->isItem() ? $product->parent : $product);
    }

    /** Réponse JSON (AJAX) ou redirection (envoi classique). */
    private function respond(Request $request, Product $product, string $message, bool $ok = true): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return $this->backTo($product)->with($ok ? 'success' : 'error', $message);
        }

        // Stock recalculé par ProductVariant::syncProductStock() : on relit le produit
        $product->refresh()->load('variants');

        return response()->json([
            'ok'      => $ok,
            'message' => $message,
            'stock'   => (int) $product->stock,
            'count'   => $product->variants->count(),
            'html'    => view('admin.products.partials.variants-manager', [
                'holder'  => $product,
                'compact' => $request->boolean('_compact'),
            ])->render(),
        ]);
    }

    public function store(StoreProductVariantRequest $request, Product $product): JsonResponse|RedirectResponse
    {
        $combos = $request->combinations();
        $stock  = (int) $request->input('stock', 0);

        $created   = 0;
        $completed = 0;
        $skipped   = [];

        DB::transaction(function () use ($product, $combos, $stock, $request, &$created, &$completed, &$skipped) {
            // Verrou sur le produit : deux envois simultanés ne créent pas de doublon
            Product::whereKey($product->id)->lockForUpdate()->first();

            $norm     = fn (?string $v) => mb_strtolower((string) $v);
            $key      = fn (?string $value, ?string $color) => $norm($value) . '|' . $norm($color);
            $rows     = $product->variants()->get();
            $existing = $rows->map(fn (ProductVariant $v) => $key($v->value, $v->color))->all();
            // Lignes à compléter (ex. pointures saisies avant d'activer la couleur)
            $pending  = $rows->reject(fn (ProductVariant $v) => $v->isCompleteFor($product))->values();
            $order    = $request->filled('sort_order')
                ? (int) $request->input('sort_order')
                : (int) $product->variants()->max('sort_order') + 1;

            foreach ($combos as $combo) {
                if (in_array($key($combo['value'], $combo['color']), $existing, true)) {
                    $skipped[] = implode(' · ', array_filter([$combo['value'], $combo['color']]));
                    continue;
                }

                // Une ligne incomplète qui correspond reçoit la dimension manquante et garde son stock
                $match = $pending->search(fn (ProductVariant $v) =>
                    ($v->value === null || $v->value === '' || $norm($v->value) === $norm($combo['value']))
                    && ($v->color === null || $v->color === '' || $norm($v->color) === $norm($combo['color'])));

                if ($match !== false) {
                    $row = $pending->pull($match);
                    $row->update([
                        'value' => $row->value ?: $combo['value'],
                        'color' => $row->color ?: $combo['color'],
                    ]);
                    $existing[] = $key($row->value, $row->color);
                    $completed++;
                    continue;
                }

                $product->variants()->create([
                    'value'      => $combo['value'],
                    'color'      => $combo['color'],
                    'stock'      => $stock,
                    'is_active'  => true,
                    'sort_order' => $order++,
                ]);
                $existing[] = $key($combo['value'], $combo['color']);
                $created++;
            }
        });

        $parts = [];
        if ($created) {
            $parts[] = $created . ' ' . ($created > 1 ? 'variantes ajoutées' : 'variante ajoutée');
        }
        if ($completed) {
            $parts[] = $completed . ' ' . ($completed > 1 ? 'lignes complétées (stock conservé)' : 'ligne complétée (stock conservé)');
        }
        $message = $parts ? implode(', ', $parts) . '.' : 'Rien à ajouter.';
        if ($skipped) {
            $message .= ' Déjà présentes : ' . implode(', ', $skipped) . '.';
        }

        return $this->respond($request, $product, $message, $created + $completed > 0);
    }

    public function update(UpdateProductVariantRequest $request, Product $product, ProductVariant $variant): JsonResponse|RedirectResponse
    {
        abort_unless($variant->product_id === $product->id, 404);

        $data   = $request->safe()->except('extra_colors');
        $extras = $request->validated('extra_colors') ?? [];

        // Couleur renommée sans toucher à la pastille : on la recalcule d'après le nouveau nom
        if (($data['color'] ?? null) !== $variant->color && ($data['color_hex'] ?? null) === $variant->color_hex) {
            $data['color_hex'] = null;
        }

        $added = [];

        DB::transaction(function () use ($product, $variant, $data, $extras, &$added) {
            Product::whereKey($product->id)->lockForUpdate()->first();

            $variant->update($data);

            // Autres couleurs tapées sur la ligne : une ligne par couleur pour la même taille, stock à 0 à compléter
            $norm  = fn (?string $v) => mb_strtolower((string) $v);
            $taken = $product->variants()->get(['value', 'color'])
                ->map(fn (ProductVariant $v) => $norm($v->value) . '|' . $norm($v->color))->all();
            foreach ($extras as $color) {
                if (in_array($norm($variant->value) . '|' . $norm($color), $taken, true)) {
                    continue;
                }
                $product->variants()->create([
                    'value'      => $variant->value,
                    'color'      => $color,
                    'stock'      => 0,
                    'is_active'  => true,
                    'sort_order' => $variant->sort_order,   // affichée juste sous sa taille
                ]);
                $taken[] = $norm($variant->value) . '|' . $norm($color);
                $added[] = $color;
            }
        });

        $message = '« ' . ($variant->shortLabel() ?: 'Variante') . ' » mise à jour.';
        if ($added) {
            $message .= ' ' . count($added) . (count($added) > 1 ? ' couleurs ajoutées' : ' couleur ajoutée')
                . ($variant->value ? " en {$variant->value}" : '') . ' : ' . implode(', ', $added) . ' (stock à 0, à compléter).';
        }

        return $this->respond($request, $product, $message);
    }

    public function destroy(Request $request, Product $product, ProductVariant $variant): JsonResponse|RedirectResponse
    {
        abort_unless($variant->product_id === $product->id, 404);

        // Suppression douce : les anciennes commandes et paniers gardent leur référence
        $variant->delete();

        return $this->respond($request, $product, '« ' . ($variant->shortLabel() ?: 'Variante') . ' » supprimée.');
    }
}
