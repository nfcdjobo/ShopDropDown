{{--
    Zone de livraison + façon de payer.
    L'état (zone, plan) vit dans le x-data du checkout (checkout/index.blade.php) :
    le récapitulatif de droite se met à jour sans rechargement.
    Les montants affichés sont indicatifs : le serveur recalcule tout à la validation.
--}}
<div class="sm:col-span-2 mt-2">
    <p class="block text-xs uppercase tracking-wider font-semibold text-ink-muted mb-2">Zone de livraison *</p>
    <div class="grid sm:grid-cols-2 gap-3">
        @foreach (\App\Enums\ShippingZone::cases() as $zoneCase)
            <label class="flex items-start gap-3 p-4 rounded-xl ring-1 cursor-pointer transition"
                   :class="zone === '{{ $zoneCase->value }}' ? 'ring-terracotta-500 bg-terracotta-50/40' : 'ring-ink/10 hover:ring-ink/20'">
                <input type="radio" name="shipping_zone" value="{{ $zoneCase->value }}" x-model="zone" required
                       class="mt-1 text-terracotta-500 focus:ring-terracotta-500">
                <span class="min-w-0">
                    <span class="block text-sm font-semibold">{{ $zoneCase === \App\Enums\ShippingZone::Abidjan ? 'Dans Abidjan' : "Hors d'Abidjan" }}</span>
                    <span class="block text-xs text-ink-muted mt-0.5">
                        {{ $zoneCase === \App\Enums\ShippingZone::Abidjan ? 'Livraison à domicile' : 'Expédition (intérieur du pays)' }} ·
                        <span x-text="feeLabel(quotes['{{ $zoneCase->value }}'].shipping_fee)"></span>
                    </span>
                </span>
            </label>
        @endforeach
    </div>
    @error('shipping_zone')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
</div>

<div class="sm:col-span-2 mt-2">
    <p class="block text-xs uppercase tracking-wider font-semibold text-ink-muted mb-2">Paiement *</p>

    <template x-if="plans.length === 0">
        <div class="p-4 rounded-xl bg-amber-50 ring-1 ring-amber-200 text-sm text-amber-800">
            <i class="fa-solid fa-triangle-exclamation mr-1"></i>
            Le paiement en ligne est momentanément indisponible. Veuillez réessayer plus tard ou nous contacter.
        </div>
    </template>

    <div class="flex flex-col gap-3">
        <label x-show="plans.includes('full')" class="flex items-start gap-3 p-4 rounded-xl ring-1 cursor-pointer transition"
               :class="plan === 'full' ? 'ring-terracotta-500 bg-terracotta-50/40' : 'ring-ink/10 hover:ring-ink/20'">
            <input type="radio" name="payment_plan" value="full" x-model="plan" :disabled="!plans.includes('full')"
                   class="mt-1 text-terracotta-500 focus:ring-terracotta-500">
            <span>
                <span class="block text-sm font-semibold">Payer maintenant en ligne</span>
                <span class="block text-xs text-ink-muted mt-0.5">
                    <span x-text="money(q.full_amount)"></span> · {{ !empty($operators) ? implode(', ', $operators) : 'Mobile Money' }} via CinetPay
                </span>
            </span>
        </label>

        <label x-show="plans.includes('deposit')" x-cloak class="flex items-start gap-3 p-4 rounded-xl ring-1 cursor-pointer transition"
               :class="plan === 'deposit' ? 'ring-terracotta-500 bg-terracotta-50/40' : 'ring-ink/10 hover:ring-ink/20'">
            <input type="radio" name="payment_plan" value="deposit" x-model="plan" :disabled="!plans.includes('deposit')"
                   class="mt-1 text-terracotta-500 focus:ring-terracotta-500">
            <span>
                <span class="block text-sm font-semibold">Payer en deux fois</span>
                <span class="block text-xs text-ink-muted mt-0.5">
                    Acompte de <strong x-text="money(q.deposit_amount)"></strong> en ligne maintenant,
                    puis <strong x-text="money(q.full_amount - q.deposit_amount)"></strong> à la livraison
                </span>
            </span>
        </label>

        <label x-show="plans.includes('on_delivery')" x-cloak class="flex items-start gap-3 p-4 rounded-xl ring-1 cursor-pointer transition"
               :class="plan === 'on_delivery' ? 'ring-terracotta-500 bg-terracotta-50/40' : 'ring-ink/10 hover:ring-ink/20'">
            <input type="radio" name="payment_plan" value="on_delivery" x-model="plan" :disabled="!plans.includes('on_delivery')"
                   class="mt-1 text-terracotta-500 focus:ring-terracotta-500">
            <span>
                <span class="block text-sm font-semibold">Payer à la livraison</span>
                <span class="block text-xs text-ink-muted mt-0.5">En espèces à la réception du colis · <span x-text="money(q.full_amount)"></span></span>
            </span>
        </label>
    </div>
    @error('payment_plan')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
</div>

{{-- Moyen de paiement : seulement pour un paiement en ligne (champ désactivé sinon) --}}
<div class="sm:col-span-2 mt-2" x-show="payNow > 0" x-cloak>
    <fieldset :disabled="payNow === 0">
        @include('checkout.partials.operators', ['selectedOperator' => old('operator')])
    </fieldset>
</div>
