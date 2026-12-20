<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une visite : suite de pages vues sans pause de plus de 30 minutes.
 */
class VisitorSession extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'started_at'       => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(VisitorDevice::class, 'visitor_device_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(VisitorPageView::class)->orderBy('created_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(VisitorEvent::class);
    }

    public function getDurationSecondsAttribute(): int
    {
        return (int) $this->started_at->diffInSeconds($this->last_activity_at, true);
    }
}
