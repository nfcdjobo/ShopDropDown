<?php

namespace App\Models;

use App\Services\ProductMediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    /*
    |--------------------------------------------------------------------------
    | Constantes
    |--------------------------------------------------------------------------
    */

    /** Limites métier (contenu marketing curaté par l'admin) */
    public const MAX_REVIEWS = 3;
    public const MAX_FAQS    = 3;

    /** Types de produit */
    public const TYPE_SIMPLE  = 'simple';
    public const TYPE_PACKAGE = 'package';
    public const TYPE_ITEM    = 'item';

    /** Rôles dans un package */
    public const ROLE_PRINCIPAL = 'principal';
    public const ROLE_BONUS     = 'bonus';

    /*
    |--------------------------------------------------------------------------
    | Schéma
    |--------------------------------------------------------------------------
    */

    protected $fillable = [
        'category_id',
        'type',
        'parent_id',
        'package_role',
        'package_sort_order',
        'name',
        'slug',
        'sku',
        'short_description',
        'description',
        'featured_image',
        'featured_image_disk',
        'video_url',
        'price',
        'compare_price',
        'cost_price',
        'stock',
        'track_stock',
        'low_stock_threshold',
        'availability_min_days',
        'availability_max_days',
        'availability_label',
        'is_active',
        'is_featured',
        'attributes',
        'meta_title',
        'meta_description',
        'views_count',
        'orders_count',
        'rating_value',
        'rating_count',
        'offer_duration_hours',
        'variant_type',
        'has_colors',
        'allow_partial_payment',
        'partial_payment_percent',
        'shipping_mode',
        'shipping_fee_abidjan',
        'shipping_fee_outside_abidjan',
    ];

    protected function casts(): array
    {
        return [
            'price'                 => 'decimal:2',
            'compare_price'         => 'decimal:2',
            'cost_price'            => 'decimal:2',
            'stock'                 => 'integer',
            'low_stock_threshold'   => 'integer',
            'track_stock'           => 'boolean',
            'has_colors'            => 'boolean',
            'is_active'             => 'boolean',
            'is_featured'           => 'boolean',
            'attributes'            => 'array',
            'views_count'           => 'integer',
            'orders_count'          => 'integer',
            'package_sort_order'    => 'integer',
            'rating_value'          => 'decimal:1',
            'rating_count'          => 'integer',
            'availability_min_days' => 'integer',
            'availability_max_days' => 'integer',
             'offer_duration_hours' => 'integer',
            'allow_partial_payment'        => 'boolean',
            'partial_payment_percent'      => 'integer',
            'shipping_mode'                => \App\Enums\ShippingMode::class,
            'shipping_fee_abidjan'         => 'integer',
            'shipping_fee_outside_abidjan' => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Hooks & génération
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->type)) {
                $product->type = self::TYPE_SIMPLE;
            }
            if (empty($product->slug)) {
                $product->slug = static::generateUniqueSlug($product->name);
            }
            if (empty($product->sku)) {
                $product->sku = static::generateSku();
            }
        });

        // Taille ou couleur activée / retirée : certaines variantes deviennent (in)complètes,
        // le stock total est recalculé
        static::updated(function (Product $product) {
            if ($product->wasChanged(['variant_type', 'has_colors'])) {
                $product->variants()->first()?->syncProductStock();
            }
        });
    }

    public static function generateUniqueSlug(string $name, ?string $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'produit';
        $slug = $base;
        $i    = 1;
        while (static::where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->withTrashed()
            ->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }
        return $slug;
    }

    public static function generateSku(): string
    {
        do {
            $sku = 'SD-' . strtoupper(Str::random(8));
        } while (static::where('sku', $sku)->withTrashed()->exists());
        return $sku;
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    /** Tailles ou pointures proposées */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    /** Preuves visuelles (captures d'écran de résultats / témoignages) */
    public function proofs(): HasMany
    {
        return $this->hasMany(ProductProof::class)->orderBy('sort_order');
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** Package parent (uniquement renseigné si type = item) */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'parent_id');
    }

    /** Tous les sous-produits d'un package, ordonnés */
    public function items(): HasMany
    {
        return $this->hasMany(Product::class, 'parent_id')
            ->orderBy('package_sort_order');
    }

    /** Le sous-produit principal du package */
    public function principalItem(): HasOne
    {
        return $this->hasOne(Product::class, 'parent_id')
            ->where('package_role', self::ROLE_PRINCIPAL)
            ->orderBy('package_sort_order');
    }

    /** Les bonus du package */
    public function bonusItems(): HasMany
    {
        return $this->hasMany(Product::class, 'parent_id')
            ->where('package_role', self::ROLE_BONUS)
            ->orderBy('package_sort_order');
    }

    /** Avis curatés actifs (limite MAX_REVIEWS appliquée à la création) */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class)
            ->where('is_active', true)
            ->orderBy('sort_order');
    }

    /** FAQs actives (limite MAX_FAQS appliquée à la création) */
    public function faqs(): HasMany
    {
        return $this->hasMany(ProductFaq::class)
            ->where('is_active', true)
            ->orderBy('sort_order');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('track_stock', false)->orWhere('stock', '>', 0);
        });
    }

    public function scopeOnSale(Builder $query): Builder
    {
        return $query->whereColumn('compare_price', '>', 'price')
                     ->whereNotNull('compare_price');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%';
        return $query->where(function (Builder $q) use ($like) {
            $q->where('name', 'ilike', $like)
              ->orWhere('sku', 'ilike', $like)
              ->orWhere('short_description', 'ilike', $like);
        });
    }

    /** Produits vendables seuls : exclut les sous-produits de package */
    public function scopeSellable(Builder $query): Builder
    {
        return $query->whereIn('type', [self::TYPE_SIMPLE, self::TYPE_PACKAGE]);
    }

    public function scopeSimples(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_SIMPLE);
    }

    public function scopePackages(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_PACKAGE);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers de type
    |--------------------------------------------------------------------------
    */

    public function isSimple(): bool  { return $this->type === self::TYPE_SIMPLE; }
    public function isPackage(): bool { return $this->type === self::TYPE_PACKAGE; }
    public function isItem(): bool    { return $this->type === self::TYPE_ITEM; }
    public function isSellable(): bool { return !$this->isItem(); }

    /*
    |--------------------------------------------------------------------------
    | Accessors — Prix & promotion
    |--------------------------------------------------------------------------
    */

    public function getOnSaleAttribute(): bool
    {
        return $this->compare_price !== null
            && $this->price !== null
            && $this->compare_price > $this->price;
    }

    public function getDiscountPercentAttribute(): ?int
    {
        if (!$this->on_sale) {
            return null;
        }
        return (int) round((($this->compare_price - $this->price) / $this->compare_price) * 100);
    }

    public function getFormattedPriceAttribute(): string
    {
        if ($this->price === null) {
            return '—';
        }
        return number_format((float) $this->price, 0, ',', ' ') . ' FCFA';
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors — Stock
    |--------------------------------------------------------------------------
    */

    public function getIsInStockAttribute(): bool
    {
        if ($this->isItem()) {
            return false; // un sous-produit n'est jamais commandé seul
        }
        return !$this->track_stock || $this->stock > 0;
    }

    public function getIsLowStockAttribute(): bool
    {
        return !$this->isItem()
            && $this->track_stock
            && $this->stock > 0
            && $this->stock <= $this->low_stock_threshold;
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors — Image
    |--------------------------------------------------------------------------
    */

    // public function getFeaturedImageUrlAttribute(): ?string
    // {
    //     return $this->featured_image
    //         ? Storage::url($this->featured_image)
    //         : null;
    // }

    public function getFeaturedImageUrlAttribute(): ?string
{
    return app(ProductMediaStorage::class)->url($this->featured_image_disk, $this->featured_image);
}

    /*
    |--------------------------------------------------------------------------
    | Accessors — Offre limitée (compteur d'urgence)
    |--------------------------------------------------------------------------
    */

    public function getHasOfferAttribute(): bool
    {
        // Une offre n'est affichée que s'il y a aussi une promotion réelle —
        // sinon le compteur n'a rien à urger.
        return $this->offer_duration_hours !== null
            && $this->offer_duration_hours > 0
            && $this->on_sale;
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors — Évaluation (étoiles)
    |--------------------------------------------------------------------------
    */

    public function getHasRatingAttribute(): bool
    {
        return $this->rating_value !== null && $this->rating_count > 0;
    }

    public function getFormattedRatingAttribute(): string
    {
        return $this->rating_value !== null
            ? number_format((float) $this->rating_value, 1, ',', '')
            : '—';
    }

    /**
     * Renvoie [pleines, demie, vides] pour l'affichage des étoiles.
     * Ex : 4.7 → [4, 1, 0] ; 3.0 → [3, 0, 2]
     */
    public function getStarsBreakdownAttribute(): array
    {
        if ($this->rating_value === null) {
            return [0, 0, 5];
        }

        $value = max(0, min(5, (float) $this->rating_value));
        $full  = (int) floor($value);
        $half  = ($value - $full) >= 0.5 ? 1 : 0;
        $empty = 5 - $full - $half;

        return [$full, $half, $empty];
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors — Preuves visuelles
    |--------------------------------------------------------------------------
    */

    public function getHasProofsAttribute(): bool
    {
        return $this->proofs()->exists();
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors — Délai de disponibilité
    |--------------------------------------------------------------------------
    */

    /**
     * Texte affichable du délai annoncé au client.
     *
     * Ordre de priorité :
     *   1. availability_label (override marketing libre)
     *   2. intervalle min/max  → « Livraison sous X à Y jours »
     *   3. valeur unique       → « Livraison sous X jour(s) »
     *   4. null                → rien à afficher
     *
     * Pour un 'item', on délègue au package parent si disponible.
     */
    public function getAvailabilityTextAttribute(): ?string
    {
        if ($this->isItem() && $this->parent) {
            return $this->parent->availability_text;
        }

        if (!empty($this->availability_label)) {
            return $this->availability_label;
        }

        $min = $this->availability_min_days;
        $max = $this->availability_max_days;

        // Aucun délai renseigné
        if ($min === null && $max === null) {
            return null;
        }

        // Plage : min < max
        if ($min !== null && $max !== null && $min !== $max) {
            return "Livraison sous {$min} à {$max} jours";
        }

        // Valeur unique (min = max, ou un seul des deux renseigné)
        $days = $min ?? $max;

        if ($days === 0) {
            return 'Disponible immédiatement';
        }

        if ($days === 1) {
            return 'Livraison sous 1 jour';
        }

        return "Livraison sous {$days} jours";
    }

    /** Description complète prête à afficher (HTML filtré, ou ancien texte brut mis en paragraphes). */
    public function getDescriptionHtmlAttribute(): \Illuminate\Support\HtmlString
    {
        return \App\Support\RichText::render($this->description);
    }

    public function getHasAvailabilityAttribute(): bool
    {
        return $this->availability_text !== null;
    }

    /*
    |--------------------------------------------------------------------------
    | Logique métier
    |--------------------------------------------------------------------------
    */

    /** Le client doit choisir une taille / pointure, une couleur, ou les deux. */
    public function hasVariants(): bool
    {
        return $this->variant_type !== null || (bool) $this->has_colors;
    }

    /** Ce que le client doit choisir : « une taille », « une couleur », « une pointure et une couleur ». */
    public function choiceLabel(): string
    {
        return implode(' et ', array_filter([
            $this->variant_type ? "une {$this->variant_type}" : null,
            $this->has_colors ? 'une couleur' : null,
        ])) ?: 'une option';
    }

    /** Titre des listes : « tailles », « pointures », « couleurs », « tailles et couleurs ». */
    public function variantsLabel(): string
    {
        return implode(' et ', array_filter([
            $this->variant_type ? "{$this->variant_type}s" : null,
            $this->has_colors ? 'couleurs' : null,
        ])) ?: 'variantes';
    }

    /**
     * Limite une requête sur les variantes aux combinaisons complètes : taille renseignée
     * si le produit en demande une, couleur renseignée si le produit en demande une.
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\HasMany
     * @param  T  $query
     * @return T
     */
    public function constrainToComplete($query)
    {
        return $query
            ->when($this->variant_type !== null, fn ($q) => $q->whereNotNull('value')->where('value', '!=', ''))
            ->when((bool) $this->has_colors, fn ($q) => $q->whereNotNull('color')->where('color', '!=', ''));
    }

    /** Variantes proposées au client (relation déjà chargée) : actives et complètes. */
    public function selectableVariants(): Collection
    {
        return $this->variants
            ->filter(fn (ProductVariant $v) => $v->is_active && $v->isCompleteFor($this))
            ->values();
    }

    /** Produits pour lesquels le client doit choisir une taille ou une pointure. */
    public function variantHolders(): Collection
    {
        if ($this->isPackage()) {
            return $this->items->filter(fn (Product $item) => $item->hasVariants())->values();
        }

        return collect($this->hasVariants() ? [$this] : []);
    }

    /**
     * Valide les choix du client.
     *
     * @param  array<string,string>  $choices  [product_id => variant_id]
     * @return Collection<string,ProductVariant> indexée par product_id
     *
     * @throws ValidationException si un choix manque ou ne correspond pas au produit
     */
    public function resolveSelection(array $choices): Collection
    {
        return $this->variantHolders()->mapWithKeys(function (Product $holder) use ($choices) {
            $id = $choices[$holder->id] ?? null;
            $variant = $id && is_string($id)
                ? $holder->constrainToComplete($holder->variants()->where('is_active', true))->find($id)
                : null;

            if (!$variant) {
                throw ValidationException::withMessages([
                    'variants' => "Choisissez {$holder->choiceLabel()} pour « {$holder->name} ».",
                ]);
            }

            return [$holder->id => $variant];
        });
    }

    public function canBeOrdered(int $quantity = 1, array $choices = []): bool
    {
        if ($this->isItem() || !$this->is_active) {
            return false;
        }

        try {
            $variants = $this->resolveSelection($choices);
        } catch (ValidationException) {
            return false;
        }

        if (!$this->track_stock) {
            return true;
        }

        if ($variants->contains(fn (ProductVariant $v) => $v->stock < $quantity)) {
            return false;
        }

        // Produit simple à variantes : le stock de la variante fait foi
        return ($this->isSimple() && $this->hasVariants()) || $this->stock >= $quantity;
    }

    /**
     * Retire le stock de façon atomique. Tout est annulé si une ligne manque de stock.
     *
     * @throws ValidationException
     */
    public function decrementStock(int $quantity, array $choices = []): void
    {
        if ($this->isItem()) {
            return;
        }

        DB::transaction(function () use ($quantity, $choices) {
            $variants = $this->resolveSelection($choices);

            if (!$this->track_stock) {
                return;
            }

            $fail = fn () => throw ValidationException::withMessages([
                'stock' => "Stock insuffisant pour « {$this->name} ».",
            ]);

            foreach ($variants as $variant) {
                ProductVariant::whereKey($variant->id)
                    ->where('stock', '>=', $quantity)
                    ->decrement('stock', $quantity) || $fail();

                $variant->syncProductStock();
            }

            // Produit simple à variantes : products.stock vient d'être recalculé
            if (!($this->isSimple() && $this->hasVariants())) {
                static::whereKey($this->id)
                    ->where('stock', '>=', $quantity)
                    ->decrement('stock', $quantity) || $fail();
            }
        });
    }

    /** Remise en stock (annulation). Ne valide rien : la variante a pu être désactivée. */
    public function incrementStock(int $quantity, array $choices = []): void
    {
        if ($this->isItem() || !$this->track_stock) {
            return;
        }

        DB::transaction(function () use ($quantity, $choices) {
            $variants = ProductVariant::withTrashed()->whereIn('id', array_values($choices))->get();

            foreach ($variants as $variant) {
                ProductVariant::withTrashed()->whereKey($variant->id)->increment('stock', $quantity);
                $variant->syncProductStock();
            }

            if (!($this->isSimple() && $this->hasVariants())) {
                $this->increment('stock', $quantity);
            }
        });
    }

    public function incrementViews(): void
    {
        $this->incrementQuietly('views_count');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }




    /**
     * Classe les produits disponibles avant les ruptures.
     * Miroir exact de scopeInStock() : disponible = stock non suivi OU stock > 0.
     */
    public function scopeOrderInStockFirst(Builder $query): Builder
    {
        return $query->orderByRaw('CASE WHEN track_stock = ? OR stock > 0 THEN 0 ELSE 1 END', [false]);
    }

    /** Vrai si le produit est en rupture (miroir de scopeInStock). */
    public function getIsSoldOutAttribute(): bool
    {
        return $this->track_stock && ! ($this->stock > 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Paiement en deux fois (acompte)
    |--------------------------------------------------------------------------
    */

    /**
     * Nettoie les champs « acompte » et « frais de livraison » d'un formulaire admin :
     * pas de pourcentage sans paiement en deux fois, pas de montants hors mode « custom ».
     */
    public static function normalizePaymentShipping(array $data): array
    {
        if (array_key_exists('allow_partial_payment', $data) && !$data['allow_partial_payment']) {
            $data['partial_payment_percent'] = null;
        }

        if (array_key_exists('shipping_mode', $data) && $data['shipping_mode'] !== \App\Enums\ShippingMode::Custom->value) {
            $data['shipping_fee_abidjan']         = null;
            $data['shipping_fee_outside_abidjan'] = null;
        }

        return $data;
    }

    /**
     * Pourcentage à payer en ligne pour ce produit : null si le paiement
     * en deux fois n'est pas proposé (le produit est alors payé à 100 %).
     */
    public function depositPercent(): ?int
    {
        $percent = (int) $this->partial_payment_percent;

        return $this->allow_partial_payment && $percent >= 1 && $percent <= 99 ? $percent : null;
    }
}
