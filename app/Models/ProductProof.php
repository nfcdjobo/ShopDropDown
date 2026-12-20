<?php

namespace App\Models;

use App\Services\ProductMediaStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property string $product_id
 * @property string $path
 * @property string $disk
 * @property string|null $caption
 * @property string|null $alt_text
 * @property int $sort_order
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read string|null $url
 * @property-read \App\Models\Product|null $product
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof whereAltText($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof whereCaption($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof whereDisk($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof wherePath($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof whereProductId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductProof withoutTrashed()
 * @mixin \Eloquent
 */
class ProductProof extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'product_id',
        'path',
        'disk',
        'caption',
        'alt_text',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Le fichier physique n'est supprimé qu'à la suppression DÉFINITIVE de la ligne :
        // une suppression douce reste restaurable avec son image.
        static::deleting(function (ProductProof $proof) {
            if ($proof->isForceDeleting()) {
                app(ProductMediaStorage::class)->delete($proof->disk, $proof->path);
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getUrlAttribute(): ?string
    {
        return app(ProductMediaStorage::class)->url($this->disk, $this->path);
    }
}
