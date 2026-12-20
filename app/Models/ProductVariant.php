<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Une variante = une combinaison que le client peut commander, avec son stock :
 * taille ou pointure (value), couleur (color), ou les deux. Ex. « 42 · Noir ».
 */
class ProductVariant extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = ['product_id', 'value', 'color', 'color_hex', 'sku', 'stock', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'stock'      => 'integer',
            'is_active'  => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Pastilles proposées automatiquement à partir du nom de la couleur
     * (sans accents, en minuscules). L'admin peut toujours choisir une autre teinte.
     */
    public const COLOR_PRESETS = [
        'noir' => '#111827', 'blanc' => '#FFFFFF', 'gris' => '#9CA3AF', 'gris clair' => '#D1D5DB',
        'gris fonce' => '#4B5563', 'anthracite' => '#374151', 'argent' => '#C0C0C0', 'argente' => '#C0C0C0',
        'or' => '#D4AF37', 'dore' => '#D4AF37', 'rouge' => '#DC2626', 'bordeaux' => '#7F1D1D',
        'rose' => '#EC4899', 'rose pale' => '#FBCFE8', 'fuchsia' => '#C026D3', 'violet' => '#7C3AED',
        'mauve' => '#C084FC', 'bleu' => '#2563EB', 'bleu ciel' => '#7DD3FC', 'bleu clair' => '#93C5FD',
        'bleu marine' => '#1E3A8A', 'marine' => '#1E3A8A', 'bleu roi' => '#1D4ED8', 'turquoise' => '#14B8A6',
        'vert' => '#16A34A', 'vert clair' => '#86EFAC', 'vert fonce' => '#14532D', 'kaki' => '#6B705C',
        'olive' => '#708238', 'jaune' => '#FACC15', 'moutarde' => '#CA8A04', 'orange' => '#F97316',
        'corail' => '#FB7185', 'marron' => '#78350F', 'chocolat' => '#5C3317', 'camel' => '#C19A6B',
        'beige' => '#E7D8B9', 'creme' => '#FFF8E7', 'ecru' => '#F5F0E1', 'ivoire' => '#FFFFF0',
        'nude' => '#E3BC9A', 'taupe' => '#8B8589', 'jean' => '#4A6FA5', 'denim' => '#4A6FA5',
    ];

    protected static function booted(): void
    {
        // Pastille déduite du nom si l'admin n'en a pas choisi
        static::saving(function (ProductVariant $v) {
            if ($v->color === null || $v->color === '') {
                $v->color     = null;
                $v->color_hex = null;
            } elseif (!$v->color_hex) {
                $v->color_hex = static::guessHex($v->color);
            }
        });

        static::saved(fn (ProductVariant $v) => $v->syncProductStock());
        static::deleted(fn (ProductVariant $v) => $v->syncProductStock());
        static::restored(fn (ProductVariant $v) => $v->syncProductStock());
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** « Noir », « bleu-marine » ou « Bleu Marine » → code couleur ; null si inconnu. */
    public static function guessHex(?string $color): ?string
    {
        if ($color === null || trim($color) === '') {
            return null;
        }

        $key = Str::of(Str::ascii($color))->lower()->replace(['-', '_'], ' ')->squish()->toString();

        return self::COLOR_PRESETS[$key] ?? null;
    }

    /** Ex. « taille M, couleur Noir », « pointure 42 » ou « couleur Rouge ». */
    public function label(?Product $product = null): string
    {
        $product ??= $this->product;
        $parts = [];

        if ($this->value !== null && $this->value !== '') {
            $parts[] = trim(($product?->variant_type ?? '') . ' ' . $this->value);
        }
        if ($this->color !== null && $this->color !== '') {
            $parts[] = "couleur {$this->color}";
        }

        return implode(', ', $parts);
    }

    /** Valeur courte pour une liste : « M · Noir », « 42 » ou « Rouge ». */
    public function shortLabel(): string
    {
        return implode(' · ', array_filter([$this->value, $this->color], fn ($p) => $p !== null && $p !== ''));
    }

    /**
     * Toutes les dimensions demandées par le produit sont renseignées.
     * Une ligne créée avant l'activation de la couleur reste invisible pour le client
     * tant que sa couleur n'est pas saisie.
     */
    public function isCompleteFor(Product $product): bool
    {
        return ($product->variant_type === null || ($this->value !== null && $this->value !== ''))
            && (!$product->has_colors || ($this->color !== null && $this->color !== ''));
    }

    /**
     * products.stock = somme des variantes actives et complètes, pour que les scopes
     * inStock / orderInStockFirst existants restent justes.
     */
    public function syncProductStock(): void
    {
        $product = Product::withTrashed()->find($this->product_id);

        if (!$product) {
            return;
        }

        $query = $product->constrainToComplete(
            static::where('product_id', $this->product_id)->where('is_active', true)
        );

        Product::withTrashed()->whereKey($this->product_id)->update([
            'stock' => (int) $query->sum('stock'),
        ]);
    }
}
