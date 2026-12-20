<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $phone
 * @property string $email
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property string $password
 * @property UserRole $role
 * @property bool $must_change_password
 * @property bool $profile_completed
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $last_login_at
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Address> $addresses
 * @property-read int|null $addresses_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Order> $assignedOrders
 * @property-read int|null $assigned_orders_count
 * @property-read \App\Models\Cart|null $cart
 * @property-read \App\Models\Address|null $defaultAddress
 * @property-read string $full_name
 * @property-read string $initials
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Order> $orders
 * @property-read int|null $orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PushSubscription> $pushSubscriptions
 * @property-read int|null $push_subscriptions_count
 * @method static Builder<static>|User active()
 * @method static Builder<static>|User admins()
 * @method static Builder<static>|User customers()
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static Builder<static>|User newModelQuery()
 * @method static Builder<static>|User newQuery()
 * @method static Builder<static>|User onlyTrashed()
 * @method static Builder<static>|User query()
 * @method static Builder<static>|User whereCreatedAt($value)
 * @method static Builder<static>|User whereDeletedAt($value)
 * @method static Builder<static>|User whereEmail($value)
 * @method static Builder<static>|User whereEmailVerifiedAt($value)
 * @method static Builder<static>|User whereFirstName($value)
 * @method static Builder<static>|User whereId($value)
 * @method static Builder<static>|User whereIsActive($value)
 * @method static Builder<static>|User whereLastLoginAt($value)
 * @method static Builder<static>|User whereLastName($value)
 * @method static Builder<static>|User whereMustChangePassword($value)
 * @method static Builder<static>|User wherePassword($value)
 * @method static Builder<static>|User wherePhone($value)
 * @method static Builder<static>|User whereProfileCompleted($value)
 * @method static Builder<static>|User whereRememberToken($value)
 * @method static Builder<static>|User whereRole($value)
 * @method static Builder<static>|User whereUpdatedAt($value)
 * @method static Builder<static>|User withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|User withoutTrashed()
 * @mixin \Eloquent
 */
class User extends Authenticatable
{
    use HasFactory, HasUuids, SoftDeletes, Notifiable;

    protected $fillable = [
        'first_name',
        'last_name',
        'phone',
        'email',
        'password',
        'role',
        'must_change_password',
        'profile_completed',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at'    => 'datetime',
            'last_login_at'        => 'datetime',
            'password'             => 'hashed',
            'role'                 => UserRole::class,
            'must_change_password' => 'boolean',
            'profile_completed'    => 'boolean',
            'is_active'            => 'boolean',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function defaultAddress(): HasOne
    {
        return $this->hasOne(Address::class)->where('is_default', true);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Commandes assignées à cet admin (pour dispatcher le travail). */
    public function assignedOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'assigned_to');
    }

    public function pushSubscriptions(): MorphMany
    {
        return $this->morphMany(PushSubscription::class, 'subscribable');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeCustomers(Builder $query): Builder
    {
        return $query->where('role', UserRole::Customer);
    }

    public function scopeAdmins(Builder $query): Builder
    {
        return $query->whereIn('role', UserRole::adminRoles());
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    public function getFullNameAttribute(): string
    {
        $full = trim("{$this->first_name} {$this->last_name}");
        return $full !== '' ? $full : $this->email;
    }

    public function getInitialsAttribute(): string
    {
        $first = Str::of((string) $this->first_name)->substr(0, 1)->upper()->toString();
        $last  = Str::of((string) $this->last_name)->substr(0, 1)->upper()->toString();
        $init  = $first . $last;
        return $init !== '' ? $init : Str::upper(Str::substr((string) $this->email, 0, 2));
    }

    /*
    |--------------------------------------------------------------------------
    | Vérifications de rôle
    |--------------------------------------------------------------------------
    */

    public function isCustomer(): bool
    {
        return $this->role === UserRole::Customer;
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, UserRole::adminRoles(), true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    /*
    |--------------------------------------------------------------------------
    | Logique métier
    |--------------------------------------------------------------------------
    */

    public function needsPasswordChange(): bool
    {
        return $this->must_change_password === true;
    }

    public function needsProfileCompletion(): bool
    {
        return $this->profile_completed === false;
    }

    /**
     * Génère un mot de passe temporaire pour les comptes créés automatiquement
     * lors du checkout invité. La valeur retournée est en clair (à envoyer par
     * email au client) ; le hash se fait via le cast 'hashed' quand on l'assigne.
     */
    public static function generateDefaultPassword(int $length = 10): string
    {
        // Pas de symboles : l'utilisateur doit pouvoir le retaper facilement.
        return Str::password($length, letters: true, numbers: true, symbols: false);
    }

    /**
     * Route Web Push (package laravel-notification-channels/webpush).
     * Laravel appellera cette méthode pour récupérer les abonnements actifs.
     */
    public function routeNotificationForWebpush(): iterable
    {
        return $this->pushSubscriptions;
    }
}
