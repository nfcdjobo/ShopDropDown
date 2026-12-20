<?php

namespace App\Models;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentPlan;
use App\Enums\ShippingZone;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

protected $table = 'orders';
    protected $fillable = [
        'order_number',
        'user_id',
        'address_id',
        'shipping_full_name',
        'shipping_phone',
        'shipping_email',
        'shipping_country',
        'shipping_city',
        'shipping_address',
        'shipping_notes',
        'subtotal',
        'shipping_fee',
        'discount',
        'tax',
        'total',
        'currency',
        'status',
        'payment_status',
        'payment_method',
        'payment_reference',
        'paid_at',
        'admin_notes',
        'assigned_to',
        'confirmed_at',
        'processing_at',
        'shipped_at',
        'delivered_at',
        'cancelled_at',
        'cancellation_reason',
        'ip_address',
        'user_agent',
        'shipping_zone',
        'payment_plan',
        'amount_due_online',
        'amount_paid',
        'payment_expires_at',
        'source',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'subtotal'       => 'decimal:2',
            'shipping_fee'   => 'decimal:2',
            'discount'       => 'decimal:2',
            'tax'            => 'decimal:2',
            'total'          => 'decimal:2',
            'status'         => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'payment_method' => PaymentMethod::class,
            'paid_at'        => 'datetime',
            'confirmed_at'   => 'datetime',
            'processing_at'  => 'datetime',
            'shipped_at'     => 'datetime',
            'delivered_at'   => 'datetime',
            'cancelled_at'   => 'datetime',
            'shipping_zone'      => ShippingZone::class,
            'payment_plan'       => PaymentPlan::class,
            'amount_due_online'  => 'decimal:2',
            'amount_paid'        => 'decimal:2',
            'payment_expires_at' => 'datetime',
            'source'             => OrderSource::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            if (empty($order->order_number)) {
                $order->order_number = static::generateOrderNumber();
            }
        });
    }

    /**
     * Génère un numéro de commande séquentiel au format SD-YYYY-00001.
     * Le verrou consultatif PostgreSQL dure jusqu'à la fin de la transaction :
     * la commande doit donc être créée à l'intérieur d'un DB::transaction().
     */
    public static function generateOrderNumber(): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('orders.order_number'))");

        $year = date('Y');
        $last = static::withTrashed()
            ->where('order_number', 'like', "SD-{$year}-%")
            ->max('order_number');

        $next = $last ? ((int) substr($last, -5)) + 1 : 1;

        return sprintf('SD-%s-%05d', $year, $next);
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

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function items(): HasMany
    {

        return $this->hasMany(OrderItem::class);
    }

    /** Registre des paiements (en ligne CinetPay et saisis par un administrateur), le plus récent d'abord. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest();
    }

    /** Administrateur qui a saisi la commande (WhatsApp, téléphone…). Null pour le site. */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest();
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeStatus(Builder $query, OrderStatus $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', OrderStatus::Pending);
    }

    /** Commandes en cours (non finalisées) — vue principale du back-office. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [
            OrderStatus::Pending,
            OrderStatus::Confirmed,
            OrderStatus::Processing,
            OrderStatus::Shipped,
        ]);
    }

    public function scopeFinalized(Builder $query): Builder
    {
        return $query->whereIn('status', [
            OrderStatus::Delivered,
            OrderStatus::Cancelled,
            OrderStatus::Refunded,
        ]);
    }

    public function scopeUnassigned(Builder $query): Builder
    {
        return $query->whereNull('assigned_to');
    }

    public function scopeAssignedTo(Builder $query, string $userId): Builder
    {
        return $query->where('assigned_to', $userId);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%';
        return $query->where(function (Builder $q) use ($like) {
            $q->where('order_number', 'ilike', $like)
              ->orWhere('shipping_full_name', 'ilike', $like)
              ->orWhere('shipping_phone', 'ilike', $like)
              ->orWhere('shipping_email', 'ilike', $like);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    public function getFormattedTotalAttribute(): string
    {
        return number_format((float) $this->total, 0, ',', ' ') . ' ' . $this->currency;
    }

    // public function getItemsCountAttribute(): int
    // {

    //     return (int) $this->items->sum('quantity');
    // }


    public function getItemsCountAttribute(): int
{
    if (array_key_exists('items_quantity', $this->attributes)) {
        return (int) $this->attributes['items_quantity'];
    }

    return (int) $this->items->sum('quantity');
}

    /*
    |--------------------------------------------------------------------------
    | Machine à états — transitions de statut
    |--------------------------------------------------------------------------
    */

    /**
     * Transition générique. Vérifie que le changement est autorisé, horodate
     * l'étape, journalise l'historique, puis persiste. Retourne false si la
     * transition n'est pas valide — le contrôleur peut alors afficher un 422.
     */
    public function transitionTo(OrderStatus $newStatus, ?User $user = null, ?string $note = null): bool
    {
        if (!$this->status->canTransitionTo($newStatus)) {
            return false;
        }

        return DB::transaction(function () use ($newStatus, $user, $note) {
            $oldStatus = $this->status;
            $this->status = $newStatus;

            // Horodatage automatique de l'étape clé.
            match ($newStatus) {
                OrderStatus::Confirmed  => $this->confirmed_at  = now(),
                OrderStatus::Processing => $this->processing_at = now(),
                OrderStatus::Shipped    => $this->shipped_at    = now(),
                OrderStatus::Delivered  => $this->delivered_at  = now(),
                OrderStatus::Cancelled  => $this->cancelled_at  = now(),
                default                 => null,
            };

            $this->save();

            $this->statusHistories()->create([
                'from_status' => $oldStatus->value,
                'to_status'   => $newStatus->value,
                'note'        => $note,
                'changed_by'  => $user?->id,
            ]);

            return true;
        });
    }

    public function confirm(?User $user = null, ?string $note = null): bool
    {
        // Une commande à payer en ligne n'est confirmée qu'une fois le paiement (ou l'acompte) reçu.
        if ($this->awaitsOnlinePayment()) {
            return false;
        }

        return $this->transitionTo(OrderStatus::Confirmed, $user, $note);
    }

    public function markAsProcessing(?User $user = null, ?string $note = null): bool
    {
        return $this->transitionTo(OrderStatus::Processing, $user, $note);
    }

    public function markAsShipped(?User $user = null, ?string $note = null): bool
    {
        return $this->transitionTo(OrderStatus::Shipped, $user, $note);
    }

    /**
     * Livraison : transition + inscription au registre du reste encaissé par le livreur.
     *
     * $collect = ['method' => 'CASH'|'OM_CI'|…, 'reference' => ?string] : le solde est enregistré
     *            comme paiement manuel (traçable, annulable) ;
     * $collect = ['method' => 'none'] : rien n'a été encaissé, le reste reste dû ;
     * $collect = null : espèces par défaut si un administrateur fait l'action.
     *
     * @throws \App\Exceptions\PaymentException si l'encaissement est refusé (la livraison est alors annulée)
     */
    public function markAsDelivered(?User $user = null, ?string $note = null, ?array $collect = null): bool
    {
        return DB::transaction(function () use ($user, $note, $collect) {
            if (!$this->transitionTo(OrderStatus::Delivered, $user, $note)) {
                return false;
            }

            $method = strtoupper((string) ($collect['method'] ?? 'CASH'));
            $due    = (int) ceil($this->balance_due);

            if ($due > 0 && $user && $method !== 'NONE') {
                app(\App\Services\Payment\PaymentLedger::class)->recordManual($this, [
                    'amount'             => $due,
                    'method'             => $method,
                    'reference'          => $collect['reference'] ?? null,
                    'note'               => 'Encaissé à la livraison',
                    'ignore_open_online' => true,
                ], $user);
                $this->refresh();
            }

            return true;
        });
    }

    /**
     * Annule la commande et réinjecte le stock.
     */
    public function cancel(?User $user = null, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($user, $reason) {
            if (!$this->transitionTo(OrderStatus::Cancelled, $user, $reason)) {
                return false;
            }

            $this->update(['cancellation_reason' => $reason]);

            // Remise en stock pour chaque ligne liée à un produit encore existant.
            $this->loadMissing('items.product');
            foreach ($this->items as $item) {
                $item->product?->incrementStock($item->quantity, $item->product_options['variants'] ?? []);
            }

            return true;
        });
    }

    public function assignTo(User $user): void
    {
        $this->update(['assigned_to' => $user->id]);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    public function isPaid(): bool
    {
        return $this->payment_status === PaymentStatus::Paid;
    }

    /** Reste à payer au total (en ligne + livraison). */
    public function getBalanceDueAttribute(): float
    {
        return max(0.0, round((float) $this->total - (float) $this->amount_paid, 2));
    }

    /** Montant encore attendu en ligne (0 si la partie en ligne est réglée). */
    public function getOnlineAmountRemainingAttribute(): int
    {
        return (int) max(0, ceil((float) $this->amount_due_online - (float) $this->amount_paid));
    }

    /** Reste à payer à la livraison une fois la partie en ligne réglée. */
    public function getAmountDueOnDeliveryAttribute(): float
    {
        return max(0.0, round((float) $this->total - max((float) $this->amount_due_online, (float) $this->amount_paid), 2));
    }

    public function requiresOnlinePayment(): bool
    {
        return $this->payment_plan?->isOnline() ?? false;
    }

    /** Commande à payer en ligne dont la partie en ligne n'est pas encore réglée. */
    public function awaitsOnlinePayment(): bool
    {
        return $this->requiresOnlinePayment() && $this->online_amount_remaining > 0;
    }

    /** Le client peut-il (re)lancer le paiement en ligne ? */
    public function canBePaidOnline(): bool
    {
        return $this->awaitsOnlinePayment()
            && in_array($this->status, [OrderStatus::Pending, OrderStatus::Confirmed], true)
            && !$this->trashed();
    }

    public function hasOpenPaymentAttempt(): bool
    {
        return $this->payments()->whereIn('status', PaymentAttemptStatus::openValues())->exists();
    }

    public function canBeCancelled(): bool
    {
        return $this->status->canTransitionTo(OrderStatus::Cancelled);
    }

    /** Route-model binding par numéro de commande. */
    public function getRouteKeyName(): string
    {
        return 'order_number';
    }
}
