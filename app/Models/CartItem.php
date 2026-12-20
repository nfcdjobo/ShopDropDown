<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'cart_items';
    protected $fillable = [
        'cart_id',
        'product_id',
        'selection_key',
        'quantity',
        'unit_price',
        'options',
    ];

    protected function casts(): array
    {
        return [
            'quantity'   => 'integer',
            'unit_price' => 'decimal:2',
            'options'    => 'array',
        ];
    }

    /** Empreinte des choix : distingue deux lignes d'un même produit. */
    public static function selectionKey(array $choices): string
    {
        if (!$choices) {
            return '';
        }

        ksort($choices);

        return md5(json_encode($choices));
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Ex : ['Sneakers : pointure 42, couleur Noir', 'T-shirt : taille L', 'Sac : couleur Rouge'] */
    public function getVariantLabelsAttribute(): array
    {
        return ProductVariant::withTrashed()
            ->with('product')
            ->whereIn('id', array_values($this->options['variants'] ?? []))
            ->get()
            ->map(fn (ProductVariant $v) => "{$v->product?->name} : {$v->label()}")
            ->all();
    }

    public function getSubtotalAttribute(): float
    {
        return (float) ($this->quantity * (float) $this->unit_price);
    }

    public function getFormattedSubtotalAttribute(): string
    {
        return number_format($this->subtotal, 0, ',', ' ') . ' FCFA';
    }
}
