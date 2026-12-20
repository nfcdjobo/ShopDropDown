<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une page affichée par un visiteur.
 */
class VisitorPageView extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(VisitorSession::class, 'visitor_session_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(VisitorDevice::class, 'visitor_device_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function events(): HasMany
    {
        return $this->hasMany(VisitorEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    /** Durée lisible : « 45 s », « 2 min 05 s », « 1 h 03 min », ou « — ». */
    public static function formatDuration(int|float|null $ms): string
    {
        if ($ms === null) {
            return '—';
        }
        $s = intdiv((int) $ms, 1000);

        return match (true) {
            $s < 60   => $s . ' s',
            $s < 3600 => intdiv($s, 60) . ' min ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . ' s',
            default   => intdiv($s, 3600) . ' h ' . str_pad((string) intdiv($s % 3600, 60), 2, '0', STR_PAD_LEFT) . ' min',
        };
    }

    /** Nom lisible de la page : « Accueil / catalogue », « Fiche produit : Robe wax »… */
    public function getPageLabelAttribute(): string
    {
        if ($this->route_name === 'products.show') {
            return 'Fiche produit : ' . ($this->product?->name ?? $this->title ?? '?');
        }

        $label = \App\Http\Controllers\Admin\VisitorController::PAGE_LABELS[$this->route_name] ?? ($this->title ?: 'Autre page');

        return $this->search_term ? $label . ' — recherche « ' . $this->search_term . ' »' : $label;
    }

    public function getFullPathAttribute(): string
    {
        return $this->path . ($this->query ? '?' . $this->query : '');
    }
}
