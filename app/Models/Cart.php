<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * @property string $id
 * @property string|null $user_id
 * @property string|null $session_id
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read string $formatted_subtotal
 * @property-read bool $is_empty
 * @property-read int|null $items_count
 * @property-read float $subtotal
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\CartItem> $items
 * @property-read \App\Models\User|null $user
 * @method static Builder<static>|Cart forGuest(string $sessionId)
 * @method static Builder<static>|Cart forUser(string $userId)
 * @method static Builder<static>|Cart newModelQuery()
 * @method static Builder<static>|Cart newQuery()
 * @method static Builder<static>|Cart query()
 * @method static Builder<static>|Cart whereCreatedAt($value)
 * @method static Builder<static>|Cart whereExpiresAt($value)
 * @method static Builder<static>|Cart whereId($value)
 * @method static Builder<static>|Cart whereSessionId($value)
 * @method static Builder<static>|Cart whereUpdatedAt($value)
 * @method static Builder<static>|Cart whereUserId($value)
 * @mixin \Eloquent
 */
class Cart extends Model
{
    use HasFactory, HasUuids;
    protected $table = 'carts';

    protected $fillable = [
        'user_id',
        'session_id',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeForGuest(Builder $query, string $sessionId): Builder
    {
        return $query->whereNull('user_id')->where('session_id', $sessionId);
    }

    public function scopeForUser(Builder $query, string $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /*
    |--------------------------------------------------------------------------
    | Totaux (calculs à la volée depuis les items)
    |--------------------------------------------------------------------------
    */

    public function getSubtotalAttribute(): float
    {
        return (float) $this->items->sum(fn (CartItem $item) => $item->quantity * (float) $item->unit_price);
    }

    public function getItemsCountAttribute(): int
    {
        return (int) $this->items->sum('quantity');
    }

    public function getIsEmptyAttribute(): bool
    {
        return $this->items->isEmpty();
    }

    public function getFormattedSubtotalAttribute(): string
    {
        return number_format($this->subtotal, 0, ',', ' ') . ' FCFA';
    }

    /*
    |--------------------------------------------------------------------------
    | Opérations panier
    |--------------------------------------------------------------------------
    */

    /**
     * Ajoute un produit au panier, ou incrémente la ligne ayant les mêmes choix.
     *
     * @param  array<string,string>  $choices  [product_id => variant_id]
     */
    public function addProduct(Product $product, int $quantity = 1, array $choices = []): CartItem
    {
        // Lève une ValidationException si une taille ou pointure manque
        $choices = $product->resolveSelection($choices)->map->id->all();
        $key     = CartItem::selectionKey($choices);

        return DB::transaction(function () use ($product, $quantity, $choices, $key) {
            /** @var CartItem|null $item */
            $item = $this->items()
                ->where('product_id', $product->id)
                ->where('selection_key', $key)
                ->lockForUpdate()
                ->first();

            if ($item) {
                $item->quantity  += $quantity;
                $item->unit_price = $product->price;
                $item->save();
                return $item;
            }

            return $this->items()->create([
                'product_id'    => $product->id,
                'selection_key' => $key,
                'options'       => $choices ? ['variants' => $choices] : null,
                'quantity'      => $quantity,
                'unit_price'    => $product->price,
            ]);
        });
    }

    public function updateQuantity(Product $product, int $quantity, string $selectionKey = ''): ?CartItem
    {
        $item = $this->items()
            ->where('product_id', $product->id)
            ->where('selection_key', $selectionKey)
            ->first();

        if (!$item) {
            return null;
        }

        if ($quantity <= 0) {
            $item->delete();
            return null;
        }

        $item->update(['quantity' => $quantity]);
        return $item;
    }

    public function removeProduct(Product $product, string $selectionKey = ''): void
    {
        $this->items()
            ->where('product_id', $product->id)
            ->where('selection_key', $selectionKey)
            ->delete();
    }

    public function clear(): void
    {
        $this->items()->delete();
    }

    /**
     * Fusionne un panier invité dans ce panier (appelé après login/inscription).
     * Les quantités s'additionnent pour les produits déjà présents.
     */
    public function mergeFrom(Cart $guestCart): void
    {
        if ($guestCart->is($this)) {
            return;
        }

        DB::transaction(function () use ($guestCart) {
            foreach ($guestCart->items as $guestItem) {
                $existing = $this->items()
                    ->where('product_id', $guestItem->product_id)
                    ->where('selection_key', $guestItem->selection_key)
                    ->first();

                if ($existing) {
                    $existing->increment('quantity', $guestItem->quantity);
                } else {
                    $this->items()->create([
                        'product_id' => $guestItem->product_id,
                        'selection_key' => $guestItem->selection_key,
                        'quantity'   => $guestItem->quantity,
                        'unit_price' => $guestItem->unit_price,
                        'options'    => $guestItem->options,
                    ]);
                }
            }
            $guestCart->delete();
        });
    }
}
