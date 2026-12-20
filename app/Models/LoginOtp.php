<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Code de connexion à usage unique envoyé par email (double authentification).
 *
 * @property string                          $id
 * @property string                          $user_id
 * @property string                          $context
 * @property string                          $code_hash
 * @property int                             $attempts
 * @property \Illuminate\Support\Carbon      $expires_at
 * @property \Illuminate\Support\Carbon|null $consumed_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\User|null $user
 * @method static Builder<static>|LoginOtp newModelQuery()
 * @method static Builder<static>|LoginOtp newQuery()
 * @method static Builder<static>|LoginOtp query()
 * @method static Builder<static>|LoginOtp whereAttempts($value)
 * @method static Builder<static>|LoginOtp whereCodeHash($value)
 * @method static Builder<static>|LoginOtp whereConsumedAt($value)
 * @method static Builder<static>|LoginOtp whereContext($value)
 * @method static Builder<static>|LoginOtp whereCreatedAt($value)
 * @method static Builder<static>|LoginOtp whereExpiresAt($value)
 * @method static Builder<static>|LoginOtp whereId($value)
 * @method static Builder<static>|LoginOtp whereIpAddress($value)
 * @method static Builder<static>|LoginOtp whereUpdatedAt($value)
 * @method static Builder<static>|LoginOtp whereUserAgent($value)
 * @method static Builder<static>|LoginOtp whereUserId($value)
 * @mixin \Eloquent
 */
class LoginOtp extends Model
{
    use HasUuids, MassPrunable;

    protected $fillable = [
        'user_id',
        'context',
        'code_hash',
        'attempts',
        'expires_at',
        'consumed_at',
        'ip_address',
        'user_agent',
    ];

    protected $hidden = [
        'code_hash',
    ];

    protected function casts(): array
    {
        return [
            'attempts'    => 'integer',
            'expires_at'  => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Nettoyage : `php artisan model:prune` (planifié chaque jour dans routes/console.php).
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDay());
    }
}
