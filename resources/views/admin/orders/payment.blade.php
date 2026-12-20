{{-- Back-office : paiement de la commande (montants, tentatives CinetPay, alertes) --}}
@php
    $fmt      = fn ($v) => number_format((float) $v, 0, ',', ' ') . ' ' . $order->currency;
    $attempts = $order->payments;
    $review   = $attempts->filter(fn ($p) => $p->needs_review);
@endphp

<div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
    <div class="flex items-center justify-between mb-4">
        <h2 class="font-display text-lg font-semibold">Paiement</h2>
        <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-ivory-100">{{ $order->payment_status->label() }}</span>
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
            Commande annulée alors que {{ $fmt($order->amount_paid) }} ont été payés en ligne : pensez au remboursement.
        </div>
    @endif

    @if ($order->awaitsOnlinePayment() && $order->status === \App\Enums\OrderStatus::Pending)
        <div class="mb-4 p-3 rounded-xl bg-amber-50 ring-1 ring-amber-200 text-xs text-amber-800">
            En attente du paiement en ligne : la commande ne peut pas être confirmée avant.
            @if ($order->payment_expires_at)
                Annulation automatique le {{ $order->payment_expires_at->format('d/m/Y à H:i') }} si rien n'est payé.
            @endif
        </div>
    @endif

    <dl class="text-sm space-y-2">
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Mode</dt><dd class="font-semibold text-right">{{ $order->payment_plan?->label() ?? '—' }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Zone</dt><dd class="text-right">{{ $order->shipping_zone?->label() ?? '—' }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Dû en ligne</dt><dd>{{ $fmt($order->amount_due_online) }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Encaissé</dt><dd class="font-semibold text-emerald-700">{{ $fmt($order->amount_paid) }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Reste à encaisser</dt><dd class="font-semibold">{{ $fmt($order->balance_due) }}</dd></div>
    </dl>

    @if ($attempts->isNotEmpty())
        <div class="mt-4 pt-4 border-t border-ink/5">
            <p class="text-xs uppercase tracking-widest font-semibold text-ink-muted mb-2">Tentatives CinetPay</p>
            <ul class="space-y-2 text-xs">
                @foreach ($attempts as $p)
                    <li class="flex flex-col gap-0.5">
                        <div class="flex justify-between gap-2">
                            <span class="font-mono truncate min-w-0">{{ $p->reference }}</span>
                            <span class="shrink-0 font-semibold {{ $p->isSuccessful() ? 'text-emerald-700' : ($p->isOpen() ? 'text-amber-700' : 'text-red-600') }}">
                                {{ $p->status->label() }}{{ $p->is_duplicate ? ' (doublon)' : '' }}
                            </span>
                        </div>
                        <div class="flex justify-between gap-2 text-ink-muted">
                            <span>{{ $p->created_at->format('d/m/Y H:i') }} · {{ $p->formatted_amount }}</span>
                            <span>{{ $p->provider_status }}</span>
                        </div>
                        @if ($p->failure_reason && !$p->needs_review)
                            <span class="text-ink-muted italic">{{ $p->failure_reason }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>

            <form method="POST" action="{{ route('admin.orders.payments.sync', $order) }}" class="mt-3">
                @csrf
                <button type="submit" class="w-full h-9 rounded-xl bg-ivory-100 hover:bg-ivory-200 text-xs font-semibold inline-flex items-center justify-center gap-2">
                    <i class="fa-solid fa-rotate"></i> Vérifier auprès de CinetPay
                </button>
            </form>
        </div>
    @endif
</div>
