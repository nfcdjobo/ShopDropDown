<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Avis client curaté par l'administrateur.
 *
 * Ce ne sont pas des UGC : c'est l'admin qui saisit l'identité fictive
 * et le contenu de l'avis pour rassurer les visiteurs sur la fiche produit.
 * Limite : Product::MAX_REVIEWS (3) par produit, appliquée côté Form Request.
 *
 * @property string $id
 * @property string $product_id
 * @property string $author_name
 * @property string|null $author_location
 * @property string|null $author_avatar
 * @property int $rating
 * @property string|null $title
 * @property string $comment
 * @property \Illuminate\Support\Carbon|null $reviewed_on
 * @property int $sort_order
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read string|null $author_avatar_url
 * @property-read string $author_initials
 * @property-read string $formatted_reviewed_on
 * @property-read int $stars
 * @property-read \App\Models\Product|null $product
 * @method static Builder<static>|ProductReview active()
 * @method static Builder<static>|ProductReview newModelQuery()
 * @method static Builder<static>|ProductReview newQuery()
 * @method static Builder<static>|ProductReview ordered()
 * @method static Builder<static>|ProductReview query()
 * @method static Builder<static>|ProductReview whereAuthorAvatar($value)
 * @method static Builder<static>|ProductReview whereAuthorLocation($value)
 * @method static Builder<static>|ProductReview whereAuthorName($value)
 * @method static Builder<static>|ProductReview whereComment($value)
 * @method static Builder<static>|ProductReview whereCreatedAt($value)
 * @method static Builder<static>|ProductReview whereId($value)
 * @method static Builder<static>|ProductReview whereIsActive($value)
 * @method static Builder<static>|ProductReview whereProductId($value)
 * @method static Builder<static>|ProductReview whereRating($value)
 * @method static Builder<static>|ProductReview whereReviewedOn($value)
 * @method static Builder<static>|ProductReview whereSortOrder($value)
 * @method static Builder<static>|ProductReview whereTitle($value)
 * @method static Builder<static>|ProductReview whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class ProductReview extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'product_id',
        'author_name',
        'author_location',
        'author_avatar',
        'rating',
        'title',
        'comment',
        'reviewed_on',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rating'      => 'integer',
            'sort_order'  => 'integer',
            'is_active'   => 'boolean',
            'reviewed_on' => 'date',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderByDesc('reviewed_on');
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    /**
     * URL publique de l'avatar (si fourni).
     */
    public function getAuthorAvatarUrlAttribute(): ?string
    {
        return $this->author_avatar
            ? Storage::disk('public')->url($this->author_avatar)
            : null;
    }

    /**
     * Initiales de l'auteur, pour fallback quand il n'y a pas d'avatar.
     * Ex : « Aïcha K. » → « AK »
     */
    public function getAuthorInitialsAttribute(): string
    {
        $name = trim((string) $this->author_name);
        if ($name === '') {
            return '?';
        }

        $parts = preg_split('/\s+/', $name) ?: [];
        $first = Str::of($parts[0] ?? '')->substr(0, 1)->upper()->toString();
        $last  = Str::of($parts[1] ?? '')->substr(0, 1)->upper()->toString();
        $init  = $first . $last;

        return $init !== '' ? $init : Str::upper(Str::substr($name, 0, 1));
    }

    /**
     * Date d'affichage formatée en français court.
     * Ex : « 14 mars 2025 ». Retombe sur created_at si reviewed_on est vide.
     */
    public function getFormattedReviewedOnAttribute(): string
    {
        $date = $this->reviewed_on ?? $this->created_at;

        return $date
            ? $date->locale('fr')->isoFormat('D MMMM YYYY')
            : '';
    }

    /**
     * Nombre d'étoiles pleines (1-5), borné pour l'affichage.
     */
    public function getStarsAttribute(): int
    {
        return max(0, min(5, (int) $this->rating));
    }

    /*
    |--------------------------------------------------------------------------
    | Hooks
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        // Si reviewed_on est vide à la création, on prend la date du jour.
        // Cela donne un comportement par défaut sain quand l'admin oublie le champ.
        static::creating(function (ProductReview $review) {
            if (empty($review->reviewed_on)) {
                $review->reviewed_on = now()->toDateString();
            }

            if ($review->is_active === null) {
                $review->is_active = true;
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Suppression — nettoyage de l'avatar
    |--------------------------------------------------------------------------
    */

    protected static function boot()
    {
        parent::boot();

        static::deleting(function (ProductReview $review) {
            if ($review->author_avatar) {
                Storage::disk('public')->delete($review->author_avatar);
            }
        });
    }
}
