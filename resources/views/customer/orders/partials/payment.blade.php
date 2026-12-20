{{--
    Bloc « Paiement » de la page commande client : montants, bouton payer / relancer,
    historique des tentatives. Les montants viennent de la base (jamais de l'URL).
--}}
@php
    $fmt      = fn ($v) => number_format((float) $v, 0, ',', ' ') . ' ' . $order->currency;
    // Les paiements saisis puis annulés par l'administration (erreur de saisie) ne sont pas montrés au client
    $attempts = $order->payments->reject(fn ($p) => $p->status === \App\Enums\PaymentAttemptStatus::Voided)->values();
    $online   = $attempts->where('provider', 'cinetpay');
    $open     = $online->first(fn ($p) => $p->isOpen());
    $lastFail = $online->first(fn ($p) => in_array($p->status, [\App\Enums\PaymentAttemptStatus::Failed, \App\Enums\PaymentAttemptStatus::Expired], true));
@endphp

<div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft px-5 py-5">
    <div class="flex items-center justify-between gap-3 mb-4">
        <h2 class="font-display text-lg font-semibold">Paiement</h2>
        <span class="text-xs font-semibold px-2.5 py-1 rounded-full ring-1
            {{ match ($order->payment_status) {
                \App\Enums\PaymentStatus::Paid          => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                \App\Enums\PaymentStatus::PartiallyPaid => 'bg-sky-50 text-sky-700 ring-sky-200',
                \App\Enums\PaymentStatus::Failed        => 'bg-red-50 text-red-600 ring-red-200',
                default                                 => 'bg-amber-50 text-amber-700 ring-amber-200',
            } }}">
            {{ $order->payment_status->label() }}
        </span>
    </div>

    <dl class="space-y-2 text-sm">
        <div class="flex justify-between">
            <dt class="text-ink-muted">Mode</dt>
            <dd class="font-semibold text-right">{{ $order->payment_plan?->label() ?? $order->payment_method->label() }}</dd>
        </div>
        @if ($order->shipping_zone)
            <div class="flex justify-between">
                <dt class="text-ink-muted">Zone</dt>
                <dd>{{ $order->shipping_zone->label() }}</dd>
            </div>
        @endif
        @if ((float) $order->amount_paid > 0)
            <div class="flex justify-between text-emerald-700">
                <dt>Déjà payé</dt>
                <dd class="font-semibold">{{ $fmt($order->amount_paid) }}</dd>
            </div>
        @endif
        @if ($order->awaitsOnlinePayment())
            <div class="flex justify-between">
                <dt class="text-ink-muted">À payer en ligne</dt>
                <dd class="font-semibold text-terracotta-500">{{ $fmt($order->online_amount_remaining) }}</dd>
            </div>
        @endif
        @if ($order->amount_due_on_delivery > 0 && $order->payment_status !== \App\Enums\PaymentStatus::Paid)
            <div class="flex justify-between">
                <dt class="text-ink-muted">À payer à la livraison</dt>
                <dd class="font-semibold">{{ $fmt($order->amount_due_on_delivery) }}</dd>
            </div>
        @endif
    </dl>

    @if ($order->canBePaidOnline())
        <div class="mt-5">
            @if ($open)
                <p class="mb-3 text-xs text-ink-muted flex items-start gap-2">
                    <i class="fa-solid fa-hourglass-half mt-0.5"></i>
                    Un paiement est en cours. Si vous l'avez déjà validé sur votre téléphone, sa confirmation peut prendre quelques minutes :
                    cliquer à nouveau vous renvoie sur la même transaction, vous ne serez pas débité deux fois.
                </p>
            @elseif ($lastFail)
                <p class="mb-3 text-xs text-red-600 flex items-start gap-2">
                    <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                    Le dernier paiement n'a pas abouti ({{ mb_strtolower($lastFail->status->label()) }}). Aucun montant n'a été prélevé.
                </p>
            @endif

            <form method="POST" action="{{ route('customer.orders.pay', $order->order_number) }}"
                  x-data="{ sending: false }" @submit="sending = true">
                @csrf
                <div class="mb-4">
                    @include('checkout.partials.operators', [
                        'operators'        => \App\Services\Payment\PaymentMethods::available(),
                        'selectedOperator' => old('operator', $open?->method ?? $online->first()?->method),
                    ])
                </div>
                <button type="submit" :disabled="sending"
                        class="w-full h-12 rounded-2xl btn-primary text-sm flex items-center justify-center gap-2.5 disabled:opacity-60">
                    <i class="fa-solid" :class="sending ? 'fa-spinner fa-spin' : 'fa-lock'"></i>
                    @if ($open)
                        Reprendre le paiement ({{ $fmt($order->online_amount_remaining) }})
                    @elseif ($lastFail)
                        Relancer le paiement ({{ $fmt($order->online_amount_remaining) }})
                    @else
                        Payer {{ $fmt($order->online_amount_remaining) }}
                    @endif
                </button>
            </form>
            @if ($order->payment_expires_at)
                <p class="mt-2 text-[11px] text-ink-muted text-center">
                    Sans paiement avant le {{ $order->payment_expires_at->format('d/m/Y à H:i') }}, la commande sera annulée.
                </p>
            @endif
        </div>
    @endif

    @if ($attempts->isNotEmpty())
        <div class="mt-5 pt-4 border-t border-ink/5">
            <p class="text-xs uppercase tracking-wider font-semibold text-ink-muted mb-2">Historique</p>
            <ul class="space-y-1.5 text-xs">
                @foreach ($attempts as $attempt)
                    <li class="flex justify-between gap-3">
                        <span class="text-ink-muted">{{ ($attempt->paid_at ?? $attempt->created_at)->format('d/m/Y H:i') }} · {{ $attempt->formatted_amount }}{{ $attempt->method_label ? ' · ' . $attempt->method_label : '' }}</span>
                        <span class="font-semibold {{ $attempt->isSuccessful() ? 'text-emerald-700' : ($attempt->isOpen() ? 'text-amber-700' : 'text-red-600') }}">
                            {{ $attempt->isManual() && $attempt->isSuccessful() ? 'Reçu' : $attempt->status->label() }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
