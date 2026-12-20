<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderItem extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'product_sku',
        'product_image',
        'product_options',
        'quantity',
        'unit_price',
        'total',
        'deposit_percent',
        'shipping_fee',
    ];

    protected function casts(): array
    {
        return [
            'quantity'        => 'integer',
            'unit_price'      => 'decimal:2',
            'total'           => 'decimal:2',
            'product_options' => 'array',
            'deposit_percent' => 'integer',
            'shipping_fee'    => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        // Recalcule systématiquement le total à partir de quantity × unit_price
        // pour éviter toute incohérence si un appelant oublie de le faire.
        static::saving(function (OrderItem $item) {
            $item->total = $item->quantity * (float) $item->unit_price;
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Libellés des choix du client, prêts à afficher : ['Sneakers : pointure 42'].
     * Lit le snapshot figé à la commande ; reste compatible avec les anciennes
     * commandes dont les options étaient un simple tableau clé => valeur.
     *
     * @return array<int,string>
     */
    public function getOptionLabelsAttribute(): array
    {
        $options = (array) $this->product_options;

        if (isset($options['labels'])) {
            return array_values((array) $options['labels']);
        }

        return collect($options)
            ->filter(fn ($value) => is_scalar($value))
            ->map(fn ($value, $key) => "{$key} : {$value}")
            ->values()
            ->all();
    }

    /**
     * Construit le payload d'un OrderItem à partir d'un CartItem (snapshot du
     * produit au moment de la commande). À utiliser dans le service de checkout.
     */
    public static function fromCartItem(CartItem $cartItem): array
    {
        $product = $cartItem->product;
        $options = $cartItem->options;

        // Les libellés sont figés : l'historique reste lisible si la variante change
        if (!empty($options['variants'])) {
            $options['labels'] = $cartItem->variant_labels;
        }

        return [
            'product_id'      => $product?->id,
            'product_name'    => $product?->name ?? 'Produit supprimé',
            'product_sku'     => $product?->sku,
            'product_image'   => $product?->featured_image,
            'product_options' => $options,
            'quantity'        => $cartItem->quantity,
            'unit_price'      => $cartItem->unit_price,
            'total'           => $cartItem->quantity * (float) $cartItem->unit_price,
        ];
    }
}
