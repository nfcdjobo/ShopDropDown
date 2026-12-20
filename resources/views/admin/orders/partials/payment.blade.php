{{-- Back-office : paiement de la commande (montants, registre des paiements, saisie d'un paiement reçu, alertes) --}}
@php
    $fmt       = fn ($v) => number_format((float) $v, 0, ',', ' ') . ' ' . ($order->currency === 'XOF' ? 'FCFA' : $order->currency);
    $ledger    = $order->payments;
    $review    = $ledger->filter(fn ($p) => $p->needs_review);
    $online    = $ledger->where('provider', 'cinetpay');
    $openOnline = $online->filter(fn ($p) => $p->isOpen());
    $remaining = (int) ceil($order->balance_due);
    $canRecord = $remaining > 0 && $order->status !== \App\Enums\OrderStatus::Cancelled && !$order->trashed();
    $methods   = \App\Services\Payment\PaymentMethods::manual();
    $needsRef  = \App\Services\Payment\PaymentMethods::REQUIRES_REFERENCE;
    $paidPct   = (float) $order->total > 0 ? min(100, round((float) $order->amount_paid / (float) $order->total * 100)) : 0;
    $input     = 'w-full h-10 px-3 text-sm rounded-xl bg-ivory-100 border border-transparent focus:border-terracotta-500 focus:ring-2 focus:ring-terracotta-500/20 outline-none transition';
@endphp

<div id="paiement" class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5 scroll-mt-24">
    <div class="flex items-center justify-between mb-4">
        <h2 class="font-display text-lg font-semibold">Paiement</h2>
        <span @class([
            'text-xs font-semibold px-2.5 py-1 rounded-full',
            'bg-emerald-50 text-emerald-700' => $order->payment_status === \App\Enums\PaymentStatus::Paid,
            'bg-amber-50 text-amber-700'     => $order->payment_status === \App\Enums\PaymentStatus::PartiallyPaid,
            'bg-ivory-100'                    => !in_array($order->payment_status, [\App\Enums\PaymentStatus::Paid, \App\Enums\PaymentStatus::PartiallyPaid], true),
        ])>{{ $order->payment_status->label() }}</span>
    </div>

    @if ($review->isNotEmpty())
        <div class="mb-4 p-3 rounded-xl bg-red-50 ring-1 ring-red-200 text-xs text-red-700 space-y-1">
            <p class="font-semibold"><i class="fa-solid fa-triangle-exclamation"></i> À vérifier</p>
            @foreach ($review as $p)
                <p>{{ $p->reference }} · {{ $p->formatted_amount }} : {{ $p->failure_reason }}</p>
            @endforeach
            <p>Remboursement éventuel depuis le tableau de bord CinetPay.</p>
        </div>
    @endif

    @if ($order->status === \App\Enums\OrderStatus::Cancelled && (float) $order->amount_paid > 0)
        <div class="mb-4 p-3 rounded-xl bg-amber-50 ring-1 ring-amber-200 text-xs text-amber-800">
            Commande annulée alors que {{ $fmt($order->amount_paid) }} ont été encaissés : pensez au remboursement.
        </div>
    @endif

    @if ($order->awaitsOnlinePayment() && $order->status === \App\Enums\OrderStatus::Pending)
        <div class="mb-4 p-3 rounded-xl bg-amber-50 ring-1 ring-amber-200 text-xs text-amber-800">
            En attente du paiement en ligne ({{ $fmt($order->online_amount_remaining) }}) : la commande ne peut pas être confirmée avant.
            Si le client vous paie autrement, enregistrez son paiement ci-dessous.
            @if ($order->payment_expires_at)
                Annulation automatique le {{ $order->payment_expires_at->format('d/m/Y à H:i') }} si rien n'est payé.
            @endif
        </div>
    @endif

    <dl class="text-sm space-y-2">
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Mode prévu</dt><dd class="font-semibold text-right">{{ $order->payment_plan?->label() ?? '—' }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Zone</dt><dd class="text-right">{{ $order->shipping_zone?->label() ?? '—' }}</dd></div>
        @if ((float) $order->amount_due_online > 0)
            <div class="flex justify-between gap-3"><dt class="text-ink-muted">Prévu en ligne</dt><dd>{{ $fmt($order->amount_due_online) }}</dd></div>
        @endif
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Total</dt><dd class="font-semibold">{{ $fmt($order->total) }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Encaissé</dt><dd class="font-semibold text-emerald-700">{{ $fmt($order->amount_paid) }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Reste à payer</dt><dd class="font-semibold {{ $remaining > 0 ? 'text-terracotta-600' : '' }}">{{ $fmt($order->balance_due) }}</dd></div>
    </dl>
    <div class="mt-3 h-1.5 rounded-full bg-ivory-100 overflow-hidden" aria-hidden="true">
        <div class="h-full bg-emerald-500" style="width: {{ $paidPct }}%"></div>
    </div>

    {{-- ── Enregistrer un paiement reçu hors plateforme ── --}}
    @if ($canRecord)
        <div class="mt-4 pt-4 border-t border-ink/5"
             x-data="{
                open: {{ old('idempotency_key') || session('error') ? 'true' : 'false' }},
                method: @js(old('method', 'CASH')),
                amount: @js((int) old('amount', $remaining)),
                remaining: {{ $remaining }},
                needsRef: @js($needsRef),
                money(v) { return new Intl.NumberFormat('fr-FR').format(Math.max(0, v || 0)) + ' FCFA' },
             }">
            <button type="button" @click="open = !open"
                class="w-full h-10 rounded-xl bg-terracotta-500 hover:bg-terracotta-600 text-white text-sm font-semibold inline-flex items-center justify-center gap-2 transition-colors">
                <i class="fa-solid fa-hand-holding-dollar"></i> Enregistrer un paiement reçu
            </button>

            <form x-show="open" x-cloak x-transition method="POST" action="{{ route('admin.orders.payments.store', $order) }}" class="mt-3 flex flex-col gap-3"
                  x-data="{ sending: false }" @submit="sending = true">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">

                <p class="text-xs text-ink-muted">Espèces, mobile money envoyé directement, virement… Le montant ne peut pas dépasser le reste à payer.</p>

                <label class="flex flex-col gap-1">
                    <span class="text-xs font-semibold">Moyen</span>
                    <select name="method" x-model="method" class="{{ $input }}">
                        @foreach ($methods as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-xs font-semibold flex justify-between">
                        <span>Montant reçu (FCFA)</span>
                        <button type="button" class="text-terracotta-600 font-semibold" @click="amount = remaining">Tout le reste</button>
                    </span>
                    <input type="number" name="amount" x-model.number="amount" min="1" :max="remaining" step="1" required class="{{ $input }}">
                    <span class="text-[11px]" :class="amount > remaining ? 'text-red-600' : 'text-ink-muted'"
                          x-text="amount > remaining ? 'Plus que le reste à payer (' + money(remaining) + ')' : 'Il restera ' + money(remaining - amount)"></span>
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-xs font-semibold">Référence de la transaction <span x-show="needsRef.includes(method)" class="text-red-600">*</span></span>
                    <input type="text" name="reference" value="{{ old('reference') }}" maxlength="100" :required="needsRef.includes(method)"
                           placeholder="Ex. : ID reçu par SMS" class="{{ $input }}">
                    <span x-show="needsRef.includes(method)" class="text-[11px] text-ink-muted">Obligatoire pour le mobile money : la même transaction ne pourra pas être enregistrée deux fois.</span>
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-xs font-semibold">Reçu le</span>
                    <input type="datetime-local" name="received_at" value="{{ old('received_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->format('Y-m-d\TH:i') }}" class="{{ $input }}">
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-xs font-semibold">Note (facultatif)</span>
                    <textarea name="note" rows="2" maxlength="500" placeholder="Ex. : remis au livreur, client WhatsApp…"
                        class="w-full px-3 py-2 text-sm rounded-xl bg-ivory-100 border border-transparent focus:border-terracotta-500 outline-none transition resize-none">{{ old('note') }}</textarea>
                </label>

                @if ($openOnline->isNotEmpty())
                    <label class="flex items-start gap-2 text-xs p-2 rounded-xl bg-amber-50 text-amber-800">
                        <input type="checkbox" name="ignore_open_online" value="1" class="mt-0.5 rounded">
                        <span>Un paiement en ligne est en cours. Cochez si le client l'a abandonné et vous a payé autrement (s'il aboutit quand même, il sera signalé « à rembourser »).</span>
                    </label>
                @endif

                @if ($order->user)
                    <label class="flex items-center gap-2 text-xs">
                        <input type="checkbox" name="notify_customer" value="1" checked class="rounded">
                        Envoyer un reçu au client par e-mail
                    </label>
                @endif

                <button type="submit" :disabled="sending || amount < 1 || amount > remaining"
                    class="h-10 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-sm font-semibold inline-flex items-center justify-center gap-2">
                    <i class="fa-solid fa-check"></i> <span x-text="'Enregistrer ' + money(amount)"></span>
                </button>
            </form>
        </div>
    @endif

    {{-- ── Registre ── --}}
    @if ($ledger->isNotEmpty())
        <div class="mt-4 pt-4 border-t border-ink/5">
            <p class="text-xs uppercase tracking-widest font-semibold text-ink-muted mb-2">Historique des paiements</p>
            <ul class="space-y-3 text-xs">
                @foreach ($ledger as $p)
                    @php $voided = $p->status === \App\Enums\PaymentAttemptStatus::Voided; @endphp
                    <li class="flex flex-col gap-0.5 {{ $voided ? 'opacity-60' : '' }}" x-data="{ voiding: false }">
                        <div class="flex justify-between gap-2">
                            <span class="font-semibold {{ $voided ? 'line-through' : '' }}">
                                {{ $p->formatted_amount }} · {{ $p->method_label ?? 'CinetPay' }}
                            </span>
                            <span class="shrink-0 font-semibold {{ $p->isCounted() ? 'text-emerald-700' : ($p->isOpen() ? 'text-amber-700' : 'text-red-600') }}">
                                {{ $p->isManual() && $p->isSuccessful() ? 'Encaissé' : $p->status->label() }}{{ $p->is_duplicate ? ' (doublon)' : '' }}
                            </span>
                        </div>
                        <div class="flex justify-between gap-2 text-ink-muted">
                            <span>
                                {{ ($p->paid_at ?? $p->created_at)->format('d/m/Y H:i') }}
                                · {{ $p->isManual() ? 'Saisi par ' . ($p->recordedBy?->full_name ?? '—') : 'En ligne' }}
                                @if ($p->purpose) · {{ $p->purpose->label() }} @endif
                            </span>
                            @unless ($p->isManual())<span>{{ $p->provider_status }}</span>@endunless
                        </div>
                        @if ($p->provider_transaction_id)
                            <span class="text-ink-muted">Réf. transaction : <span class="font-mono">{{ $p->provider_transaction_id }}</span></span>
                        @endif
                        @if ($p->note)
                            <span class="text-ink-muted italic">{{ $p->note }}</span>
                        @endif
                        @if ($p->failure_reason && !$p->needs_review)
                            <span class="text-ink-muted italic">{{ $p->failure_reason }}</span>
                        @endif
                        @if ($voided)
                            <span class="text-red-600">Annulé le {{ $p->voided_at?->format('d/m/Y H:i') }} par {{ $p->voidedBy?->full_name ?? '—' }} : {{ $p->void_reason }}</span>
                        @endif

                        @if ($p->canBeVoided())
                            <button type="button" @click="voiding = !voiding" class="self-start text-red-600 hover:underline mt-0.5">Annuler ce paiement (erreur de saisie)</button>
                            <form x-show="voiding" x-cloak method="POST" action="{{ route('admin.orders.payments.void', [$order, $p]) }}" class="flex gap-2 mt-1">
                                @csrf
                                <input type="text" name="void_reason" required maxlength="255" placeholder="Motif (obligatoire)"
                                    class="flex-1 h-9 px-3 text-xs rounded-xl bg-ivory-100 border border-transparent focus:border-red-400 outline-none">
                                <button type="submit" class="h-9 px-3 rounded-xl bg-red-600 hover:bg-red-700 text-white font-semibold">Annuler</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($online->isNotEmpty())
                <form method="POST" action="{{ route('admin.orders.payments.sync', $order) }}" class="mt-3">
                    @csrf
                    <button type="submit" class="w-full h-9 rounded-xl bg-ivory-100 hover:bg-ivory-200 text-xs font-semibold inline-flex items-center justify-center gap-2">
                        <i class="fa-solid fa-rotate"></i> Vérifier auprès de CinetPay
                    </button>
                </form>
            @endif
        </div>
    @endif
</div>
