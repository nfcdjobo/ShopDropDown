<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un appareil (navigateur) qui a visité la boutique, reconnu par son cookie.
 */
class VisitorDevice extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_bot'        => 'boolean',
            'touch'         => 'boolean',
            'is_pwa'        => 'boolean',
            'pixel_ratio'   => 'float',
            'memory_gb'     => 'float',
            'client_info'   => 'array',
            'first_seen_at' => 'datetime',
            'last_seen_at'  => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(VisitorSession::class);
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(VisitorPageView::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(VisitorEvent::class);
    }

    /** Libellé court : « Samsung SM-A515F · Android 13 · Chrome 120 ». */
    public function getSummaryAttribute(): string
    {
        $device = trim(($this->device_brand ?? '') . ' ' . ($this->device_model ?? ''));
        $os = trim(($this->os_name ?? '') . ' ' . ($this->os_version ?? ''));
        $browser = trim(($this->browser_name ?? '') . ' ' . ($this->browser_version ? strtok($this->browser_version, '.') : ''));

        return collect([$device, $os, $browser])->filter()->implode(' · ') ?: 'Appareil inconnu';
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->device_type) {
            'mobile' => 'Mobile',
            'tablet' => 'Tablette',
            'tv'     => 'TV',
            'bot'    => 'Robot',
            default  => 'Ordinateur',
        };
    }

    public function getTypeIconAttribute(): string
    {
        return match ($this->device_type) {
            'mobile' => 'fa-mobile-screen',
            'tablet' => 'fa-tablet-screen-button',
            'tv'     => 'fa-tv',
            'bot'    => 'fa-robot',
            default  => 'fa-desktop',
        };
    }
}
