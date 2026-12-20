<?php

namespace App\Models;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentPurpose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Une ligne du registre des paiements d'une commande :
 *  - provider = cinetpay : tentative de paiement en ligne. Une commande peut en avoir plusieurs
 *    (échec puis relance), mais une seule ouverte à la fois et un seul paiement en ligne réussi
 *    comptabilisé (index uniques partiels en base) ;
 *  - provider = manual : somme reçue hors plateforme (espèces, mobile money direct, virement…)
 *    saisie par un administrateur. Elle ne se supprime pas : elle s'annule (status voided) avec un motif.
 */
class Payment extends Model
{
    use HasUuids;

    protected $fillable = [
        'order_id',
        'user_id',
        'provider',
        'reference',
        'purpose',
        'amount',
        'currency',
        'method',
        'status',
        'provider_transaction_id',
        'payment_token',
        'notify_token_hash',
        'payment_url',
        'provider_status',
        'failure_reason',
        'is_duplicate',
        'needs_review',
        'check_count',
        'last_checked_at',
        'paid_at',
        'failed_at',
        'provider_payload',
        'ip_address',
        'recorded_by',
        'note',
        'idempotency_key',
        'voided_at',
        'voided_by',
        'void_reason',
    ];

    protected $hidden = ['notify_token_hash', 'payment_token'];

    protected function casts(): array
    {
        return [
            'status'           => PaymentAttemptStatus::class,
            'purpose'          => PaymentPurpose::class,
            'amount'           => 'integer',
            'is_duplicate'     => 'boolean',
            'needs_review'     => 'boolean',
            'check_count'      => 'integer',
            'last_checked_at'  => 'datetime',
            'paid_at'          => 'datetime',
            'failed_at'        => 'datetime',
            'provider_payload' => 'array',
            'voided_at'        => 'datetime',
        ];
    }

    /**
     * Référence envoyée à CinetPay (merchant_transaction_id) : 29 caractères,
     * alphanumérique, impossible à deviner. Limite CinetPay : 30.
     */
    public static function newReference(): string
    {
        return 'ADS' . strtoupper((string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** Sommes réellement encaissées (comptées dans le montant payé de la commande). */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->where('status', PaymentAttemptStatus::Success->value)->where('is_duplicate', false);
    }

    public function isManual(): bool
    {
        return $this->provider === 'manual';
    }

    public function isCounted(): bool
    {
        return $this->isSuccessful() && !$this->is_duplicate;
    }

    public function canBeVoided(): bool
    {
        return $this->isManual() && $this->isSuccessful();
    }

    public function getProviderLabelAttribute(): string
    {
        return $this->isManual() ? 'Saisi par l\'administration' : 'En ligne (CinetPay)';
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', PaymentAttemptStatus::openValues());
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    public function isSuccessful(): bool
    {
        return $this->status === PaymentAttemptStatus::Success;
    }

    public function matchesNotifyToken(?string $token): bool
    {
        return $token !== null && $token !== ''
            && $this->notify_token_hash !== null
            && hash_equals($this->notify_token_hash, hash('sha256', $token));
    }

    public function getMethodLabelAttribute(): ?string
    {
        return $this->method ? \App\Services\Payment\PaymentMethods::label($this->method) : null;
    }

    public function getFormattedAmountAttribute(): string
    {
        return number_format($this->amount, 0, ',', ' ') . ' ' . ($this->currency === 'XOF' ? 'FCFA' : $this->currency);
    }
}
