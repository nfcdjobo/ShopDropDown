<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductItemRequest;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateProductItemRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductProof;
use App\Services\ProductMediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * CRUD admin des produits.
 *
 * Gère deux types vendables seuls : 'simple' et 'package'.
 * Les sous-produits de package (type = 'item') sont managés via les méthodes
 * storeItem / destroyItem qui s'attachent à un package parent — ils n'apparaissent
 * jamais dans le listing principal.
 */
class ProductController extends Controller
{
    /** Disque des fichiers enregistrés avant l'introduction de la colonne `disk`. */
    private const LEGACY_DISK = 'public';

    public function __construct(private readonly ProductMediaStorage $media) {}

    /**
     * Champs présents dans le formulaire mais qui ne doivent jamais être passés
     * directement à Product::create() / ::update() — ils sont traités à part.
     */
    private const EXCLUDED_FROM_MASS_ASSIGNMENT = [
        'gallery',
        'delete_images',
        'proofs',
        'proof_captions',
        'proof_alt_texts',
        'delete_proofs',
        'existing_proofs',
        'existing_images',
    ];

    /*
    |--------------------------------------------------------------------------
    | CRUD principal — produits vendables (simple + package)
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): View|RedirectResponse
    {
        try {
            $validated = $request->validate([
                'q'           => ['nullable', 'string', 'max:100'],
                'category_id' => ['nullable', 'string'],
                'type'        => ['nullable', 'in:simple,package'],
                'status'      => ['nullable', 'in:active,inactive,featured,low_stock'],
            ]);

            $query = Product::query()
                ->sellable()
                ->with('category', 'images')
                ->withCount('variants')
                ->latest();

            if ($q = $validated['q'] ?? null) {
                $query->search($q);
            }

            if ($cat = $validated['category_id'] ?? null) {
                $query->where('category_id', $cat);
            }

            if ($type = $validated['type'] ?? null) {
                $query->where('type', $type);
            }

            match ($validated['status'] ?? null) {
                'active'    => $query->where('is_active', true),
                'inactive'  => $query->where('is_active', false),
                'featured'  => $query->featured(),
                'low_stock' => $query->where('track_stock', true)
                    ->whereColumn('stock', '<=', 'low_stock_threshold'),
                default     => null,
            };

            return view('admin.products.index', [
                'products'   => $query->paginate(20)->withQueryString(),
                'categories' => Category::active()->ordered()->get(),
                'filters'    => $validated,
            ]);
        } catch (Throwable $e) {
            Log::error('Erreur listing produits', [
                'exception' => $e->getMessage(),
                'user_id'   => $request->user()?->id,
            ]);

            return back()->with('error', "Impossible de charger la liste des produits.");
        }
    }

    public function create(): View|RedirectResponse
    {
        try {
            return view('admin.products.create', [
                'product' => new Product([
                    'type'        => Product::TYPE_SIMPLE,
                    'is_active'   => true,
                    'track_stock' => true,
                ]),
                'categories' => Category::active()->ordered()->get(),
            ]);
        } catch (Throwable $e) {
            Log::error('Erreur affichage formulaire création produit', [
                'exception' => $e->getMessage(),
            ]);

            return redirect()->route('admin.products.index')
                ->with('error', "Impossible d'ouvrir le formulaire de création.");
        }
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(self::EXCLUDED_FROM_MASS_ASSIGNMENT);

        $data = Product::normalizePaymentShipping($data);

        // Garde-fou : ce contrôleur ne crée jamais de sous-produit.
        unset($data['parent_id'], $data['package_role'], $data['package_sort_order']);
        if (($data['type'] ?? null) === Product::TYPE_ITEM) {
            $data['type'] = Product::TYPE_SIMPLE;
        }

        unset($data['featured_image']); // traité séparément (fichier)
        $data['variant_type'] = ($data['type'] ?? null) === Product::TYPE_PACKAGE ? null : ($data['variant_type'] ?? null);
        // Couleur : produit simple seulement (pour un package, elle se règle sur chaque sous-produit)
        $data['has_colors'] = ($data['type'] ?? null) !== Product::TYPE_PACKAGE && !empty($data['has_colors']);

        $uploadedPaths = []; // Fichiers à supprimer si rollback : [['disk' => , 'path' => ], …]

        DB::beginTransaction();

        try {
            // Le produit est créé d'abord : son ID sert de nom de dossier de stockage.
            $product = Product::create($data);

            if ($featured = $request->file('featured_image')) {
                $stored = $this->media->store($featured, $product->id, ProductMediaStorage::FEATURED);
                $uploadedPaths[] = $stored;
                $product->update([
                    'featured_image'      => $stored['path'],
                    'featured_image_disk' => $stored['disk'],
                ]);
            }

            $galleryPaths  = $this->syncGalleryImages($product, $request->file('gallery', []));
            $uploadedPaths = array_merge($uploadedPaths, $galleryPaths);

            $proofPaths = $this->syncProofs(
                $product,
                $request->file('proofs', []),
                (array) $request->input('proof_captions', []),
                (array) $request->input('proof_alt_texts', []),
            );
            $uploadedPaths = array_merge($uploadedPaths, $proofPaths);

            DB::commit();

            return redirect()
                ->route('admin.products.edit', $product)
                ->with('success', "Produit « {$product->name} » créé.");
        } catch (Throwable $e) {
            DB::rollBack();

            $this->cleanupUploadedFiles($uploadedPaths);

            Log::error('Erreur création produit', [
                'exception' => $e->getMessage(),
                'trace'     => $e->getTraceAsString(),
                'user_id'   => $request->user()?->id,
            ]);

            return back()
                ->withInput()
                ->with('error', "Une erreur est survenue lors de la création du produit. Veuillez réessayer.");
        }
    }

    public function show(Product $product): RedirectResponse
    {
        return redirect()->route('admin.products.edit', $product);
    }

    public function edit(Product $product): View|RedirectResponse
    {
        try {
            $product->load([
                'images',
                'proofs',
                'category',
                'items.images',
                'items.variants',
                'variants',
                'reviews',
                'faqs',
            ]);

            return view('admin.products.edit', [
                'product'    => $product,
                'categories' => Category::active()->ordered()->get(),
            ]);
        } catch (Throwable $e) {
            Log::error('Erreur affichage édition produit', [
                'exception'  => $e->getMessage(),
                'product_id' => $product->id ?? null,
            ]);

            return redirect()->route('admin.products.index')
                ->with('error', "Impossible d'ouvrir la fiche produit.");
        }
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->safe()->except(self::EXCLUDED_FROM_MASS_ASSIGNMENT);

        $data = Product::normalizePaymentShipping($data);

        // Empêche un changement involontaire de la hiérarchie via ce endpoint.
        unset($data['parent_id'], $data['package_role'], $data['package_sort_order']);
        if (($data['type'] ?? null) === Product::TYPE_ITEM) {
            unset($data['type']);
        }

        unset($data['featured_image']); // remplacé plus bas si un nouveau fichier est envoyé

        // Avec variantes (taille et/ou couleur), products.stock est la somme des variantes : on ne l'écrase jamais
        $variantType = array_key_exists('variant_type', $data) ? $data['variant_type'] : $product->variant_type;
        $hasColors   = array_key_exists('has_colors', $data) ? (bool) $data['has_colors'] : $product->has_colors;
        if ($variantType !== null || $hasColors) {
            unset($data['stock']);
        }
        if (($data['type'] ?? $product->type) === Product::TYPE_PACKAGE) {
            $data['variant_type'] = null;
            $data['has_colors']   = false;
        }

        $uploadedPaths  = []; // Nouveaux fichiers — à supprimer si rollback
        $pendingDeletes = []; // Anciens fichiers — à supprimer seulement si commit réussi

        DB::beginTransaction();

        try {
            if ($featured = $request->file('featured_image')) {
                if ($product->featured_image) {
                    $pendingDeletes[] = $this->fileRef($product->featured_image_disk, $product->featured_image);
                }
                $stored = $this->media->store($featured, $product->id, ProductMediaStorage::FEATURED);
                $uploadedPaths[] = $stored;
                $data['featured_image']      = $stored['path'];
                $data['featured_image_disk'] = $stored['disk'];
            }

            $product->update($data);

            // ─── Galerie ─────────────────────────────────────────────────
            // Lignes supprimées dans la transaction ; fichiers supprimés seulement après commit.
            if ($idsToDelete = $request->input('delete_images', [])) {
                $pendingDeletes = array_merge(
                    $pendingDeletes,
                    $this->deleteRowsKeepingFiles($product->images(), (array) $idsToDelete)
                );
            }

            $this->updateExistingImages($product, (array) $request->input('existing_images', []));

            $galleryPaths  = $this->syncGalleryImages($product, $request->file('gallery', []));
            $uploadedPaths = array_merge($uploadedPaths, $galleryPaths);

            // ─── Preuves visuelles ───────────────────────────────────────
            if ($proofIdsToDelete = $request->input('delete_proofs', [])) {
                $pendingDeletes = array_merge(
                    $pendingDeletes,
                    $this->deleteRowsKeepingFiles($product->proofs(), (array) $proofIdsToDelete)
                );
            }

            $this->updateExistingProofs(
                $product,
                (array) $request->input('existing_proofs', []),
            );

            $proofPaths = $this->syncProofs(
                $product,
                $request->file('proofs', []),
                (array) $request->input('proof_captions', []),
                (array) $request->input('proof_alt_texts', []),
            );
            $uploadedPaths = array_merge($uploadedPaths, $proofPaths);

            DB::commit();

            // Commit OK : on peut supprimer les anciens fichiers physiquement.
            $this->cleanupUploadedFiles($pendingDeletes);

            return redirect()
                ->route('admin.products.edit', $product)
                ->with('success', 'Produit mis à jour.');
        } catch (Throwable $e) {
            DB::rollBack();

            $this->cleanupUploadedFiles($uploadedPaths);

            Log::error('Erreur mise à jour produit', [
                'exception'  => $e->getMessage(),
                'trace'      => $e->getTraceAsString(),
                'product_id' => $product->id,
                'user_id'    => $request->user()?->id,
            ]);

            return back()
                ->withInput()
                ->with('error', "Une erreur est survenue lors de la mise à jour du produit.");
        }
    }

    public function destroy(Product $product): RedirectResponse
    {
        DB::beginTransaction();

        try {
            // Soft delete — la cascade des items se fait via la FK cascadeOnDelete()
            // au moment du forceDelete uniquement.
            $product->delete();

            DB::commit();

            return redirect()
                ->route('admin.products.index')
                ->with('success', "Produit « {$product->name} » archivé.");
        } catch (Throwable $e) {
            DB::rollBack();

            Log::error('Erreur suppression produit', [
                'exception'  => $e->getMessage(),
                'product_id' => $product->id,
                'user_id'    => $this->getUserId(),
            ]);

            return back()->with('error', "Impossible d'archiver ce produit.");
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Sous-produits d'un package
    |--------------------------------------------------------------------------
    */

    public function storeItem(StoreProductItemRequest $request, Product $product): RedirectResponse
    {
        abort_unless($product->isPackage(), 404, 'Seul un package peut recevoir des sous-produits.');

        if (
            $request->input('package_role') === Product::ROLE_PRINCIPAL
            && $product->principalItem()->exists()
        ) {
            return back()->with('error', 'Ce package a déjà un produit principal.');
        }

        $data = $request->safe()->except(['gallery', 'featured_image']);
        $data['type']               = Product::TYPE_ITEM;
        $data['parent_id']          = $product->id;
        $data['category_id']        = $product->category_id;
        $data['is_active']          = true;
        $data['track_stock']        = false;
        $data['price']              = null;
        $data['package_sort_order'] = $data['package_sort_order']
            ?? ((int) $product->items()->max('package_sort_order') + 1);

        $uploadedPaths = [];

        DB::beginTransaction();

        try {
            // Le sous-produit est créé d'abord : son ID sert de nom de dossier de stockage.
            $item = Product::create($data);

            if ($featured = $request->file('featured_image')) {
                $stored = $this->media->store($featured, $item->id, ProductMediaStorage::FEATURED);
                $uploadedPaths[] = $stored;
                $item->update([
                    'featured_image'      => $stored['path'],
                    'featured_image_disk' => $stored['disk'],
                ]);
            }

            $galleryPaths  = $this->syncGalleryImages($item, $request->file('gallery', []));
            $uploadedPaths = array_merge($uploadedPaths, $galleryPaths);

            DB::commit();

            return redirect()
                ->route('admin.products.edit', $product)
                ->with('success', 'Sous-produit ajouté au package.');
        } catch (Throwable $e) {
            DB::rollBack();

            $this->cleanupUploadedFiles($uploadedPaths);

            Log::error('Erreur ajout sous-produit', [
                'exception' => $e->getMessage(),
                'trace'     => $e->getTraceAsString(),
                'parent_id' => $product->id,
                'user_id'   => $request->user()?->id,
            ]);

            return back()
                ->withInput()
                ->with('error', "Impossible d'ajouter le sous-produit.");
        }
    }

    public function destroyItem(Product $product, Product $item): RedirectResponse
    {
        abort_unless(
            $product->isPackage() && $item->isItem() && $item->parent_id === $product->id,
            404,
            'Sous-produit introuvable dans ce package.'
        );

        DB::beginTransaction();

        try {
            $filesToDelete = $this->purgeItem($item);

            DB::commit();

            // Suppression physique des fichiers après commit
            $this->cleanupUploadedFiles($filesToDelete);

            return back()->with('success', 'Sous-produit retiré.');
        } catch (Throwable $e) {
            DB::rollBack();

            Log::error('Erreur suppression sous-produit', [
                'exception'  => $e->getMessage(),
                'parent_id'  => $product->id,
                'item_id'    => $item->id,
                'user_id'    => $this->getUserId(),
            ]);

            return back()->with('error', "Impossible de retirer ce sous-produit.");
        }
    }


    public function updateItem(UpdateProductItemRequest $request, Product $product, Product $item): RedirectResponse
    {
        abort_unless(
            $product->isPackage() && $item->isItem() && $item->parent_id === $product->id,
            404,
            'Sous-produit introuvable dans ce package.'
        );

        $data = $request->safe()->only([
            'name', 'short_description', 'description', 'video_url',
            'package_role', 'package_sort_order', 'variant_type', 'has_colors',
        ]);

        if (array_key_exists('package_sort_order', $data) && $data['package_sort_order'] === null) {
            unset($data['package_sort_order']);
        }
        // Un type de variante déjà utilisé ne peut pas changer (garde-fou aussi côté FormRequest).
        if ($item->variants()->whereNotNull('value')->exists()) {
            unset($data['variant_type']);
        }
        // Idem : la couleur reste active tant que des variantes en ont une
        if ($item->variants()->whereNotNull('color')->exists()) {
            unset($data['has_colors']);
        }

        $uploadedPaths  = [];
        $pendingDeletes = [];

        DB::beginTransaction();

        try {
            if ($featured = $request->file('featured_image')) {
                if ($item->featured_image) {
                    $pendingDeletes[] = $this->fileRef($item->featured_image_disk, $item->featured_image);
                }
                $stored = $this->media->store($featured, $item->id, ProductMediaStorage::FEATURED);
                $uploadedPaths[] = $stored;
                $data['featured_image']      = $stored['path'];
                $data['featured_image_disk'] = $stored['disk'];
            }

            $item->update($data);

            if ($ids = (array) $request->input('delete_images', [])) {
                $pendingDeletes = array_merge(
                    $pendingDeletes,
                    $this->deleteRowsKeepingFiles($item->images(), $ids)
                );
            }

            $this->updateExistingImages($item, (array) $request->input('existing_images', []));

            $uploadedPaths = array_merge(
                $uploadedPaths,
                $this->syncGalleryImages($item, $request->file('gallery', []))
            );

            DB::commit();

            $this->cleanupUploadedFiles($pendingDeletes);

            return redirect()
                ->route('admin.products.edit', $product)
                ->with('success', 'Sous-produit mis à jour.');
        } catch (Throwable $e) {
            DB::rollBack();

            $this->cleanupUploadedFiles($uploadedPaths);

            Log::error('Erreur mise à jour sous-produit', [
                'exception' => $e->getMessage(),
                'trace'     => $e->getTraceAsString(),
                'parent_id' => $product->id,
                'item_id'   => $item->id,
                'user_id'   => $this->getUserId(),
            ]);

            return back()->withInput()->with('error', "Impossible de modifier le sous-produit.");
        }
    }

    public function destroyAllItems(Product $product): RedirectResponse
    {
        abort_unless($product->isPackage(), 404);

        DB::beginTransaction();

        try {
            $files = [];
            $count = 0;

            foreach ($product->items()->get() as $item) {
                $files = array_merge($files, $this->purgeItem($item));
                $count++;
            }

            DB::commit();

            $this->cleanupUploadedFiles($files);

            return back()->with('success', $count > 0
                ? "{$count} sous-produit(s) retiré(s) du package."
                : 'Ce package ne contient aucun sous-produit.');
        } catch (Throwable $e) {
            DB::rollBack();

            Log::error('Erreur suppression globale sous-produits', [
                'exception' => $e->getMessage(),
                'parent_id' => $product->id,
                'user_id'   => $this->getUserId(),
            ]);

            return back()->with('error', "Impossible de retirer les sous-produits.");
        }
    }

    /**
     * Supprime définitivement un sous-produit (lignes) et retourne ses fichiers
     * à effacer après commit. Les variantes (soft delete) sont retirées d'abord
     * pour ne pas laisser d'orphelines.
     *
     * @return array<int, array{disk: string, path: string}>
     */
    private function purgeItem(Product $item): array
    {
        $files = [];
        if ($item->featured_image) {
            $files[] = $this->fileRef($item->featured_image_disk, $item->featured_image);
        }
        $files = array_merge($files, $this->fileRefsFrom($item->images()->getQuery()));

        $item->images()->forceDelete();
        $item->variants()->withTrashed()->forceDelete();
        $item->forceDelete();

        return $files;
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers privés — Galerie
    |--------------------------------------------------------------------------
    */

    /**
     * Crée les ProductImage pour chaque fichier de galerie et retourne les
     * paths créés (utile pour cleanup en cas de rollback).
     *
     * @param  array<int, UploadedFile|null>  $files
     * @return array<int, array{disk: string, path: string}>
     */
    private function syncGalleryImages(Product $product, array $files): array
    {
        if (empty($files)) {
            return [];
        }

        $uploadedPaths = [];
        $startOrder    = (int) $product->images()->max('sort_order') + 1;

        foreach ($files as $i => $file) {
            if (!$file) {
                continue;
            }

            $stored = $this->media->store($file, $product->id, ProductMediaStorage::GALLERY);
            $uploadedPaths[] = $stored;

            ProductImage::create([
                'product_id' => $product->id,
                'path'       => $stored['path'],
                'disk'       => $stored['disk'],
                'sort_order' => $startOrder + $i,
            ]);
        }

        return $uploadedPaths;
    }

    /**
     * Met à jour alt_text / sort_order des images de galerie existantes
     * (clé = UUID de l'image). Les images d'un autre produit sont ignorées.
     *
     * @param  array<string, array<string, mixed>>  $existing
     */
    private function updateExistingImages(Product $product, array $existing): void
    {
        $ids = array_values(array_filter(array_keys($existing), fn($id) => Str::isUuid((string) $id)));
        if (empty($ids)) {
            return;
        }

        $owned = $product->images()->whereIn('id', $ids)->get()->keyBy('id');

        foreach ($existing as $id => $attrs) {
            $image = $owned->get($id);
            if (!$image || !is_array($attrs)) {
                continue;
            }

            $update = [];
            if (array_key_exists('alt_text', $attrs)) {
                $update['alt_text'] = filled($attrs['alt_text']) ? $attrs['alt_text'] : null;
            }
            if (isset($attrs['sort_order']) && $attrs['sort_order'] !== '') {
                $update['sort_order'] = (int) $attrs['sort_order'];
            }

            if ($update) {
                $image->update($update);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers privés — Preuves visuelles
    |--------------------------------------------------------------------------
    */

    /**
     * Crée les ProductProof pour chaque fichier soumis. Les légendes et alt_text
     * sont alignés par index sur le tableau de fichiers.
     *
     * @param  array<int, UploadedFile|null>  $files
     * @param  array<int, string|null>        $captions
     * @param  array<int, string|null>        $altTexts
     * @return array<int, array{disk: string, path: string}>  Fichiers uploadés (pour rollback éventuel)
     */
    private function syncProofs(
        Product $product,
        array $files,
        array $captions = [],
        array $altTexts = [],
    ): array {
        if (empty($files)) {
            return [];
        }

        $uploadedPaths = [];
        $startOrder    = (int) $product->proofs()->max('sort_order') + 1;

        foreach ($files as $i => $file) {
            if (!$file) {
                continue;
            }

            $stored = $this->media->store($file, $product->id, ProductMediaStorage::PROOFS);
            $uploadedPaths[] = $stored;

            ProductProof::create([
                'product_id' => $product->id,
                'path'       => $stored['path'],
                'disk'       => $stored['disk'],
                'caption'    => $captions[$i] ?? null,
                'alt_text'   => $altTexts[$i] ?? null,
                'sort_order' => $startOrder + $i,
            ]);
        }

        return $uploadedPaths;
    }

    /**
     * Met à jour les métadonnées (caption, alt_text, sort_order) des preuves
     * existantes dont l'UUID est passé en clé du tableau.
     *
     * Format attendu :
     *   [
     *     '01HF...uuid' => ['caption' => '...', 'alt_text' => '...', 'sort_order' => 2],
     *     ...
     *   ]
     *
     * Ne fait rien si la preuve n'appartient pas au produit (sécurité).
     *
     * @param  array<string, array<string, mixed>>  $existing
     */
    private function updateExistingProofs(Product $product, array $existing): void
    {
        if (empty($existing)) {
            return;
        }

        // Récupère uniquement les preuves qui appartiennent vraiment à ce produit
        // — empêche un attaquant de modifier les preuves d'un autre produit
        // en injectant des UUIDs inconnus dans le formulaire.
        $owned = $product->proofs()
            ->whereIn('id', array_keys($existing))
            ->get()
            ->keyBy('id');

        foreach ($existing as $id => $attrs) {
            $proof = $owned->get($id);
            if (!$proof) {
                continue;
            }

            $update = [];

            if (array_key_exists('caption', $attrs)) {
                $update['caption'] = $attrs['caption'] !== '' ? $attrs['caption'] : null;
            }
            if (array_key_exists('alt_text', $attrs)) {
                $update['alt_text'] = $attrs['alt_text'] !== '' ? $attrs['alt_text'] : null;
            }
            if (isset($attrs['sort_order']) && $attrs['sort_order'] !== '') {
                $update['sort_order'] = (int) $attrs['sort_order'];
            }

            if (!empty($update)) {
                $proof->update($update);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers privés — Fichiers
    |--------------------------------------------------------------------------
    */

    /**
     * Supprime des lignes (galerie, preuves…) SANS toucher aux fichiers, et retourne
     * leurs chemins pour une suppression physique après le commit.
     *
     * Suppression de masse : les événements de modèle (qui effaceraient le fichier
     * immédiatement) ne sont volontairement pas déclenchés. Ainsi, en cas de rollback,
     * les lignes reviennent ET leurs fichiers existent toujours.
     *
     * Suppression définitive (forceDelete) : ProductImage / ProductProof utilisent SoftDeletes.
     *
     * @param  array<int, string>  $ids
     * @return array<int, string>
     */
    private function deleteRowsKeepingFiles(Relation $relation, array $ids): array
    {
        $query = $relation->getQuery()->whereIn('id', $ids);

        $files = $this->fileRefsFrom(clone $query);

        // Les modèles utilisent SoftDeletes : on supprime définitivement, car les fichiers
        // correspondants sont effacés après le commit (une ligne restaurée n'aurait plus d'image).
        $query->forceDelete();

        return $files;
    }

    /**
     * Références {disk, path} de toutes les lignes d'une requête (galerie, preuves).
     *
     * @return array<int, array{disk: string, path: string}>
     */
    private function fileRefsFrom($query): array
    {
        return $query->get(['disk', 'path'])
            ->filter(fn($row) => filled($row->path))
            ->map(fn($row) => $this->fileRef($row->disk, $row->path))
            ->values()
            ->all();
    }

    /** @return array{disk: string, path: string} */
    private function fileRef(?string $disk, string $path): array
    {
        return ['disk' => $disk ?: self::LEGACY_DISK, 'path' => $path];
    }

    /**
     * Supprime les fichiers du disque, en silenciant les erreurs individuelles
     * (un fichier déjà absent ne doit pas casser le flux).
     *
     * @param  array<int, array{disk: string, path: string}>  $files
     */
    private function cleanupUploadedFiles(array $files): void
    {
        foreach ($files as $file) {
            $this->media->delete($file['disk'] ?? null, $file['path'] ?? null);
        }
    }

    private function getUserId(): ?string
    {
        return request()->user()?->id;
    }
}
