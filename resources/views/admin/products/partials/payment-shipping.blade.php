{{--
    Paiement en deux fois (acompte) + frais de livraison du produit.
    Inclus dans create.blade.php et edit.blade.php, juste après « Tarification ».
--}}
@php
    $mode        = old('shipping_mode', $product->shipping_mode?->value ?? 'default');
    $allowSplit  = (bool) old('allow_partial_payment', $product->allow_partial_payment);
    $percent     = old('partial_payment_percent', $product->partial_payment_percent);
    $feeAbidjan  = (int) ($banniere->frais_livraison_defaut ?? 0);
    $feeOutside  = (int) ($banniere->frais_expedition_defaut ?? 0);
    $applyDefault = (bool) ($banniere->appliquer_frais_livraison_defaut ?? false);
    $input = 'w-full pl-4 pr-16 h-11 rounded-xl bg-ivory-100 border border-transparent focus:border-terracotta-500 focus:bg-white focus:ring-2 focus:ring-terracotta-500/20 outline-none transition text-sm';
@endphp

<div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5 lg:p-6"
     x-data="{ split: {{ $allowSplit ? 'true' : 'false' }}, percent: {{ (int) ($percent ?: 30) }}, mode: '{{ $mode }}' }">
    <h2 class="font-display text-lg font-semibold mb-1">Paiement &amp; livraison</h2>
    <p class="text-xs text-ink-muted mb-5">Paiement en deux fois et frais de livraison propres à ce produit.</p>

    {{-- Paiement en deux fois --}}
    <label class="flex items-start gap-3 p-4 rounded-xl bg-ivory-100 ring-1 ring-ink/5 cursor-pointer">
        <input type="hidden" name="allow_partial_payment" value="0">
        <input type="checkbox" name="allow_partial_payment" value="1" x-model="split"
               class="mt-1 w-4 h-4 rounded text-terracotta-500 focus:ring-terracotta-500">
        <span>
            <span class="block text-sm font-semibold">Autoriser le paiement en deux fois</span>
            <span class="block text-xs text-ink-muted mt-0.5">Le client paie un acompte en ligne avant la livraison, puis le reste à la réception.</span>
        </span>
    </label>

    <div x-show="split" x-cloak class="mt-4 grid sm:grid-cols-2 gap-4 items-end">
        <div>
            <label for="partial_payment_percent" class="block text-xs uppercase tracking-wider font-semibold text-ink-muted mb-1.5">Acompte à payer avant livraison</label>
            <div class="relative">
                <input type="number" name="partial_payment_percent" id="partial_payment_percent" min="1" max="99" step="1"
                       x-model.number="percent" :disabled="!split" :required="split"
                       class="{{ $input }} font-semibold">
                <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs text-ink-muted font-semibold">%</span>
            </div>
            @error('partial_payment_percent')<p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <p class="text-xs text-ink-muted pb-3">
            Reste à payer à la livraison : <strong x-text="(100 - (percent || 0)) + ' %'"></strong> du prix.
        </p>
    </div>
    @error('allow_partial_payment')<p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>@enderror

    {{-- Frais de livraison --}}
    <div class="mt-6">
        <p class="block text-xs uppercase tracking-wider font-semibold text-ink-muted mb-2">Frais de livraison</p>
        <div class="grid sm:grid-cols-3 gap-2">
            @foreach (\App\Enums\ShippingMode::cases() as $case)
                <label class="flex items-center gap-2 px-3 py-2.5 rounded-xl ring-1 cursor-pointer text-sm transition"
                       :class="mode === '{{ $case->value }}' ? 'ring-terracotta-500 bg-terracotta-50/40 font-semibold' : 'ring-ink/10 hover:ring-ink/20'">
                    <input type="radio" name="shipping_mode" value="{{ $case->value }}" x-model="mode"
                           class="text-terracotta-500 focus:ring-terracotta-500">
                    {{ $case->label() }}
                </label>
            @endforeach
        </div>
        @error('shipping_mode')<p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>@enderror

        <p x-show="mode === 'default'" class="mt-3 text-xs text-ink-muted">
            @if ($applyDefault)
                Frais de la bannière : <strong>{{ number_format($feeAbidjan, 0, ',', ' ') }} FCFA</strong> dans Abidjan,
                <strong>{{ number_format($feeOutside, 0, ',', ' ') }} FCFA</strong> hors d'Abidjan.
            @else
                Les frais par défaut sont désactivés dans la bannière : livraison gratuite tant qu'ils ne sont pas activés.
            @endif
        </p>
        <p x-show="mode === 'free'" x-cloak class="mt-3 text-xs text-emerald-700">Aucun frais de livraison ni d'expédition pour ce produit.</p>

        <div x-show="mode === 'custom'" x-cloak class="mt-4 grid sm:grid-cols-2 gap-4">
            <div>
                <label for="shipping_fee_abidjan" class="block text-xs uppercase tracking-wider font-semibold text-ink-muted mb-1.5">Dans Abidjan</label>
                <div class="relative">
                    <input type="number" name="shipping_fee_abidjan" id="shipping_fee_abidjan" min="0" step="50"
                           value="{{ old('shipping_fee_abidjan', $product->shipping_fee_abidjan) }}"
                           placeholder="{{ $feeAbidjan }}" :disabled="mode !== 'custom'" :required="mode === 'custom'"
                           class="{{ $input }}">
                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs text-ink-muted font-semibold">FCFA</span>
                </div>
                @error('shipping_fee_abidjan')<p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="shipping_fee_outside_abidjan" class="block text-xs uppercase tracking-wider font-semibold text-ink-muted mb-1.5">Hors d'Abidjan (expédition)</label>
                <div class="relative">
                    <input type="number" name="shipping_fee_outside_abidjan" id="shipping_fee_outside_abidjan" min="0" step="50"
                           value="{{ old('shipping_fee_outside_abidjan', $product->shipping_fee_outside_abidjan) }}"
                           placeholder="{{ $feeOutside }}" :disabled="mode !== 'custom'" :required="mode === 'custom'"
                           class="{{ $input }}">
                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs text-ink-muted font-semibold">FCFA</span>
                </div>
                @error('shipping_fee_outside_abidjan')<p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>
</div>
