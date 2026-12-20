@extends('admin.layouts.app')

@section('title', 'Saisir une commande')
@section('page_title', 'Saisir une commande')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-terracotta-500">Administration</a>
    <i class="fa-solid fa-chevron-right text-[9px] text-ink-muted/50"></i>
    <a href="{{ route('admin.orders.index') }}" class="hover:text-terracotta-500">Commandes</a>
    <i class="fa-solid fa-chevron-right text-[9px] text-ink-muted/50"></i>
    <span>Saisir</span>
@endsection

@php
    $input = 'w-full h-11 px-4 text-sm rounded-xl bg-ivory-100 border border-transparent focus:border-terracotta-500 focus:ring-2 focus:ring-terracotta-500/20 outline-none transition';
    $label = 'text-xs font-semibold text-ink';
    $card  = 'bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5 lg:p-6';
@endphp

@section('content')
<form method="POST" action="{{ route('admin.orders.store') }}" class="max-w-6xl"
      x-data="manualOrder(@js([
          'products' => $products,
          'combine'  => $combine,
          'needsRef' => $needsReference,
          'old'      => [
              'items'             => old('items'),
              'zone'              => old('shipping_zone', 'abidjan'),
              'source'            => old('source', 'whatsapp'),
              'shipping_fee_mode' => old('shipping_fee_mode', 'auto'),
              'shipping_fee'      => old('shipping_fee'),
              'discount'          => old('discount', 0),
              'pay_amount'        => old('pay_amount', 0),
              'pay_method'        => old('pay_method', 'WAVE_CI'),
          ],
      ]))"
      @submit="if (!canSubmit()) { $event.preventDefault(); return } sending = true">
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">

    <div class="grid lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 flex flex-col gap-6">

            {{-- ── Canal + client ── --}}
            <div class="{{ $card }}">
                <h2 class="font-display text-lg font-semibold mb-1">Client</h2>
                <p class="text-xs text-ink-muted mb-4">Commande reçue hors du site. Si le client a déjà un compte (même e-mail, ou même téléphone), la commande y sera rattachée automatiquement.</p>

                <div class="flex flex-wrap gap-2 mb-4">
                    @foreach ($sources as $source)
                        <label class="cursor-pointer">
                            <input type="radio" name="source" value="{{ $source->value }}" x-model="source" class="sr-only">
                            <span class="inline-flex items-center gap-2 px-4 h-10 rounded-full ring-1 ring-ink/10 text-sm font-semibold transition-colors"
                                  :class="source === '{{ $source->value }}' ? 'bg-ink text-ivory-50' : 'bg-white hover:bg-ivory-100'">
                                <i class="{{ $source->icon() }}"></i> {{ $source->label() }}
                            </span>
                        </label>
                    @endforeach
                </div>

                <div class="grid sm:grid-cols-2 gap-4">
                    <label class="flex flex-col gap-1.5">
                        <span class="{{ $label }}">Nom complet *</span>
                        <input type="text" name="full_name" value="{{ old('full_name') }}" required maxlength="150" class="{{ $input }}">
                    </label>
                    <label class="flex flex-col gap-1.5">
                        <span class="{{ $label }}">Téléphone (WhatsApp) *</span>
                        <input type="tel" name="phone" value="{{ old('phone') }}" required maxlength="30" placeholder="07 00 00 00 00" class="{{ $input }}">
                    </label>
                    <label class="flex flex-col gap-1.5">
                        <span class="{{ $label }}">E-mail (facultatif)</span>
                        <input type="email" name="email" value="{{ old('email') }}" maxlength="255" class="{{ $input }}">
                    </label>
                    <label class="flex flex-col gap-1.5">
                        <span class="{{ $label }}">Ville / commune</span>
                        <input type="text" name="city" value="{{ old('city') }}" maxlength="100" class="{{ $input }}">
                    </label>
                    <label class="flex flex-col gap-1.5 sm:col-span-2">
                        <span class="{{ $label }}">Adresse de livraison</span>
                        <input type="text" name="address" value="{{ old('address') }}" maxlength="500" class="{{ $input }}">
                    </label>
                    <div class="flex flex-col gap-1.5 sm:col-span-2">
                        <span class="{{ $label }}">Zone de livraison *</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($zones as $zone)
                                <label class="cursor-pointer">
                                    <input type="radio" name="shipping_zone" value="{{ $zone->value }}" x-model="zone" class="sr-only">
                                    <span class="inline-flex items-center px-4 h-10 rounded-full ring-1 ring-ink/10 text-sm font-semibold transition-colors"
                                          :class="zone === '{{ $zone->value }}' ? 'bg-ink text-ivory-50' : 'bg-white hover:bg-ivory-100'">{{ $zone->label() }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <label class="flex flex-col gap-1.5 sm:col-span-2">
                        <span class="{{ $label }}">Instructions de livraison (visibles du client)</span>
                        <textarea name="notes" rows="2" maxlength="1000" class="w-full px-4 py-2 text-sm rounded-xl bg-ivory-100 border border-transparent focus:border-terracotta-500 outline-none resize-none">{{ old('notes') }}</textarea>
                    </label>
                </div>
            </div>

            {{-- ── Articles ── --}}
            <div class="{{ $card }}">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-display text-lg font-semibold">Articles</h2>
                    <button type="button" @click="addLine()" class="inline-flex items-center gap-2 px-3 h-9 rounded-full bg-ivory-100 hover:bg-ivory-200 text-sm font-semibold">
                        <i class="fa-solid fa-plus"></i> Ajouter
                    </button>
                </div>

                <div class="flex flex-col gap-4">
                    <template x-for="(line, i) in lines" :key="line.key">
                        <div class="p-4 rounded-xl ring-1 ring-ink/10 flex flex-col gap-3">
                            <div class="flex gap-2">
                                <input type="search" x-model="line.search" placeholder="Rechercher un produit (nom, réf.)…" class="{{ $input }} flex-1" aria-label="Rechercher un produit">
                                <button type="button" @click="removeLine(i)" x-show="lines.length > 1" class="w-11 h-11 rounded-xl bg-red-50 text-red-600 hover:bg-red-100 shrink-0" aria-label="Retirer l'article">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                            <select :name="`items[${i}][product_id]`" x-model="line.product_id" @change="line.variants = {}" required class="{{ $input }}" aria-label="Produit">
                                <option value="">— Choisir un produit —</option>
                                <template x-for="p in filtered(line)" :key="p.id">
                                    <option :value="p.id" :selected="p.id === line.product_id"
                                            x-text="`${p.name}${p.sku ? ' (' + p.sku + ')' : ''} — ${money(p.price)}${p.stock !== null ? ' · stock ' + p.stock : ''}`"></option>
                                </template>
                            </select>

                            <template x-if="product(line)">
                                <div class="grid sm:grid-cols-3 gap-3 items-end">
                                    <template x-for="h in product(line).holders" :key="h.id">
                                        <label class="flex flex-col gap-1.5">
                                            <span class="{{ $label }}" x-text="`${h.type ? h.type.charAt(0).toUpperCase() + h.type.slice(1) : 'Choix'}${product(line).holders.length > 1 ? ' — ' + h.name : ''} *`"></span>
                                            <select :name="`items[${i}][variants][${h.id}]`" x-model="line.variants[h.id]" required class="{{ $input }}">
                                                <option value="">—</option>
                                                <template x-for="v in h.variants" :key="v.id">
                                                    <option :value="v.id" :selected="v.id === line.variants[h.id]" :disabled="v.stock !== null && v.stock < 1"
                                                            x-text="v.value + (v.stock !== null ? ' (' + v.stock + ')' : '')"></option>
                                                </template>
                                            </select>
                                        </label>
                                    </template>
                                    <label class="flex flex-col gap-1.5">
                                        <span class="{{ $label }}">Quantité *</span>
                                        <input type="number" :name="`items[${i}][quantity]`" x-model.number="line.quantity" min="1" max="1000" required class="{{ $input }}">
                                    </label>
                                    <p class="text-sm font-semibold text-right sm:col-start-3" x-text="money(product(line).price * (line.quantity || 0))"></p>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>

            <div class="{{ $card }}">
                <label class="flex flex-col gap-1.5">
                    <span class="{{ $label }}">Note interne (non visible du client)</span>
                    <textarea name="admin_notes" rows="2" maxlength="2000" placeholder="Ex. : conversation WhatsApp du 19/12, livraison samedi…" class="w-full px-4 py-2 text-sm rounded-xl bg-ivory-100 border border-transparent focus:border-terracotta-500 outline-none resize-none">{{ old('admin_notes') }}</textarea>
                </label>
            </div>
        </div>

        {{-- ── Récapitulatif + paiement reçu ── --}}
        <div class="flex flex-col gap-6">
            <div class="{{ $card }} lg:sticky lg:top-24">
                <h2 class="font-display text-lg font-semibold mb-4">Montant</h2>

                <dl class="text-sm space-y-3">
                    <div class="flex justify-between"><dt class="text-ink-muted">Sous-total</dt><dd class="font-semibold" x-text="money(subtotal())"></dd></div>

                    <div class="flex flex-col gap-2">
                        <div class="flex justify-between items-center">
                            <dt class="text-ink-muted">Livraison</dt>
                            <dd class="font-semibold" x-text="money(shipping())"></dd>
                        </div>
                        <div class="flex gap-2 text-xs">
                            <label class="inline-flex items-center gap-1"><input type="radio" name="shipping_fee_mode" value="auto" x-model="feeMode"> Selon les produits (<span x-text="money(autoFee())"></span>)</label>
                            <label class="inline-flex items-center gap-1"><input type="radio" name="shipping_fee_mode" value="custom" x-model="feeMode"> Autre</label>
                        </div>
                        <input x-show="feeMode === 'custom'" x-cloak type="number" name="shipping_fee" x-model.number="customFee" min="0" step="1" :required="feeMode === 'custom'" placeholder="Frais (FCFA)" class="{{ $input }}">
                    </div>

                    <label class="flex flex-col gap-1.5">
                        <span class="text-ink-muted">Remise (FCFA)</span>
                        <input type="number" name="discount" x-model.number="discount" min="0" step="1" class="{{ $input }}">
                    </label>

                    <div class="flex justify-between font-display font-semibold text-base border-t border-ink/10 pt-3">
                        <dt>Total</dt><dd class="text-terracotta-500" x-text="money(total())"></dd>
                    </div>
                </dl>

                <div class="mt-5 pt-5 border-t border-ink/10 flex flex-col gap-3">
                    <h3 class="font-semibold text-sm">Paiement déjà reçu</h3>
                    <p class="text-xs text-ink-muted">Acompte ou totalité déjà envoyé (Wave, Orange Money…) ou remis en espèces. Laissez 0 si rien n'a été payé : le reste pourra être enregistré plus tard ou à la livraison.</p>
                    <label class="flex flex-col gap-1.5">
                        <span class="{{ $label }} flex justify-between"><span>Montant reçu (FCFA)</span>
                            <button type="button" class="text-terracotta-600" @click="payAmount = total()">Tout</button></span>
                        <input type="number" name="pay_amount" x-model.number="payAmount" min="0" :max="total()" step="1" class="{{ $input }}">
                        <span class="text-[11px]" :class="payAmount > total() ? 'text-red-600' : 'text-ink-muted'"
                              x-text="payAmount > total() ? 'Plus que le total de la commande' : 'Reste à payer : ' + money(total() - (payAmount || 0))"></span>
                    </label>
                    <template x-if="payAmount > 0">
                        <div class="flex flex-col gap-3">
                            <label class="flex flex-col gap-1.5">
                                <span class="{{ $label }}">Moyen *</span>
                                <select name="pay_method" x-model="payMethod" class="{{ $input }}">
                                    @foreach ($methods as $code => $name)
                                        <option value="{{ $code }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="flex flex-col gap-1.5">
                                <span class="{{ $label }}">Référence de la transaction <span x-show="needsRef.includes(payMethod)" class="text-red-600">*</span></span>
                                <input type="text" name="pay_reference" value="{{ old('pay_reference') }}" maxlength="100" :required="needsRef.includes(payMethod)" placeholder="ID reçu par SMS" class="{{ $input }}">
                            </label>
                            <label class="flex flex-col gap-1.5">
                                <span class="{{ $label }}">Reçu le</span>
                                <input type="datetime-local" name="pay_received_at" value="{{ old('pay_received_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->format('Y-m-d\TH:i') }}" class="{{ $input }}">
                            </label>
                            <label class="flex flex-col gap-1.5">
                                <span class="{{ $label }}">Note</span>
                                <input type="text" name="pay_note" value="{{ old('pay_note') }}" maxlength="500" class="{{ $input }}">
                            </label>
                        </div>
                    </template>

                    <label class="flex items-start gap-2 text-xs">
                        <input type="checkbox" name="notify_customer" value="1" @checked(old('notify_customer', true)) class="mt-0.5 rounded">
                        <span>Envoyer la confirmation par e-mail si le client a un compte</span>
                    </label>
                </div>

                <p x-show="error" x-text="error" class="mt-4 text-xs text-red-600"></p>

                <button type="submit" :disabled="sending"
                    class="mt-5 w-full h-12 rounded-xl bg-terracotta-500 hover:bg-terracotta-600 disabled:opacity-50 text-white font-semibold inline-flex items-center justify-center gap-2">
                    <i class="fa-solid fa-check"></i> Enregistrer la commande
                </button>
                <p class="mt-2 text-[11px] text-ink-muted text-center">Le stock est réservé dès l'enregistrement.</p>
            </div>
        </div>
    </div>
</form>
@endsection

@once
@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('manualOrder', (cfg) => ({
        products: cfg.products,
        byId: Object.fromEntries(cfg.products.map(p => [p.id, p])),
        combine: cfg.combine,
        needsRef: cfg.needsRef,
        zone: cfg.old.zone || 'abidjan',
        source: cfg.old.source || 'whatsapp',
        feeMode: cfg.old.shipping_fee_mode || 'auto',
        customFee: cfg.old.shipping_fee !== null && cfg.old.shipping_fee !== undefined ? Number(cfg.old.shipping_fee) : null,
        discount: Number(cfg.old.discount || 0),
        payAmount: Number(cfg.old.pay_amount || 0),
        payMethod: cfg.old.pay_method || 'WAVE_CI',
        lines: [],
        seq: 0,
        sending: false,
        error: '',

        init() {
            const old = Array.isArray(cfg.old.items) ? cfg.old.items : Object.values(cfg.old.items || {});
            old.forEach(l => this.lines.push(this.newLine(l)));
            if (!this.lines.length) this.addLine();
        },
        newLine(l = {}) {
            return { key: ++this.seq, search: '', product_id: l.product_id || '', quantity: Number(l.quantity || 1), variants: { ...(l.variants || {}) } };
        },
        addLine() { this.lines.push(this.newLine()) },
        removeLine(i) { this.lines.splice(i, 1) },
        product(line) { return this.byId[line.product_id] || null },
        filtered(line) {
            const q = (line.search || '').trim().toLowerCase();
            const list = q ? this.products.filter(p => (p.name + ' ' + (p.sku || '')).toLowerCase().includes(q)) : this.products;
            const current = this.product(line);
            return current && !list.includes(current) ? [current, ...list] : list;
        },
        money(v) { return new Intl.NumberFormat('fr-FR').format(Math.round(Math.max(0, v || 0))) + ' FCFA' },
        subtotal() { return this.lines.reduce((s, l) => s + (this.product(l)?.price || 0) * (l.quantity || 0), 0) },
        autoFee() {
            const fees = this.lines.map(l => this.product(l)).filter(Boolean).map(p => Number(p.fees[this.zone] || 0));
            if (!fees.length) return 0;
            return this.combine === 'sum' ? fees.reduce((a, b) => a + b, 0) : Math.max(...fees);
        },
        shipping() { return this.feeMode === 'custom' ? Number(this.customFee || 0) : this.autoFee() },
        total() { return Math.max(0, this.subtotal() + this.shipping() - Math.min(Number(this.discount || 0), this.subtotal())) },
        canSubmit() {
            this.error = '';
            if (this.sending) return false;
            if (!this.lines.some(l => l.product_id)) { this.error = 'Ajoutez au moins un article.'; return false }
            if (this.payAmount > this.total()) { this.error = 'Le montant reçu dépasse le total.'; return false }
            return true;
        },
    }));
});
</script>
@endpush
@endonce
