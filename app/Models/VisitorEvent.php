<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une action d'un visiteur : ouverture d'un produit, clic ou choix sur la fiche produit, action panier,
 * ou ouverture / sortie d'une page.
 */
class VisitorEvent extends Model
{
    /** Types d'événements liés à un produit */
    public const PRODUCT_TYPES = ['product_open', 'product_action', 'product_option', 'add_to_cart', 'cart_update', 'cart_remove'];

    public const UPDATED_AT = null;

    /** occurred_at est stocké à la milliseconde */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data'        => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function pageView(): BelongsTo
    {
        return $this->belongsTo(VisitorPageView::class, 'visitor_page_view_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(VisitorSession::class, 'visitor_session_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(VisitorDevice::class, 'visitor_device_id');
    }

    /** Libellé français du type d'événement. */
    public function getTypeLabelAttribute(): string
    {
        return self::typeLabel($this->type);
    }

    public static function typeLabel(string $type): string
    {
        return [
            'page_load'      => 'Page ouverte',
            'page_leave'     => 'Page quittée',
            'product_open'   => 'A ouvert le produit',
            'product_action' => 'Clic sur la fiche produit',
            'product_option' => 'A choisi',
            'add_to_cart'    => 'A ajouté au panier',
            'cart_update'    => 'A changé la quantité',
            'cart_remove'    => 'A retiré du panier',
        ][$type] ?? $type;
    }
}
