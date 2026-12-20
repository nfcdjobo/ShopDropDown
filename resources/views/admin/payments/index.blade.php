@extends('admin.layouts.app')

@section('title', 'Paiements')
@section('page_title', 'Paiements')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-terracotta-500">Administration</a>
    <i class="fa-solid fa-chevron-right text-[9px] text-ink-muted/50"></i>
    <span>Paiements</span>
@endsection

@php
    $money = fn ($v) => number_format((float) $v, 0, ',', ' ') . ' FCFA';
    $input = 'h-10 px-3 text-sm rounded-xl bg-ivory-100 border border-transparent focus:border-terracotta-500 outline-none';
    $statusTabs = [
        ''        => 'Tout',
        'counted' => 'Encaissés',
        'open'    => 'En cours',
        'failed'  => 'Échoués / expirés',
        'voided'  => 'Annulés',
        'review'  => 'À vérifier' . ($totals['review'] ? " ({$totals['review']})" : ''),
    ];
    $current = $filters['status'] ?? '';
@endphp

@section('content')

{{-- ── Totaux de la sélection ── --}}
<div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
        <p class="text-xs uppercase tracking-widest font-semibold text-ink-muted">Encaissé</p>
        <p class="font-display text-2xl font-semibold mt-1 text-emerald-700">{{ $money($totals['amount']) }}</p>
        <p class="text-xs text-ink-muted mt-1">{{ $totals['count'] }} paiement(s) sur la sélection</p>
    </div>
    <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
        <p class="text-xs uppercase tracking-widest font-semibold text-ink-muted">En ligne (CinetPay)</p>
        <p class="font-display text-2xl font-semibold mt-1">{{ $money($totals['online']) }}</p>
    </div>
    <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
        <p class="text-xs uppercase tracking-widest font-semibold text-ink-muted">Saisis par l'administration</p>
        <p class="font-display text-2xl font-semibold mt-1">{{ $money($totals['manual']) }}</p>
    </div>
    <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
        <p class="text-xs uppercase tracking-widest font-semibold text-ink-muted mb-2">Par moyen</p>
        <ul class="text-xs space-y-1">
            @forelse ($totals['by_method'] as $row)
                <li class="flex justify-between gap-2">
                    <span>{{ $row->method ? \App\Services\Payment\PaymentMethods::label($row->method) : 'CinetPay' }} ({{ $row->n }})</span>
                    <span class="font-semibold">{{ $money($row->total) }}</span>
                </li>
            @empty
                <li class="text-ink-muted">—</li>
            @endforelse
        </ul>
    </div>
</div>

{{-- ── Onglets + filtres ── --}}
<div class="mb-4 flex items-center gap-1 overflow-x-auto pb-1">
    @foreach ($statusTabs as $key => $label)
        <a href="{{ route('admin.payments.index', array_merge(request()->except('page'), ['status' => $key])) }}"
           class="shrink-0 inline-flex items-center px-4 h-9 rounded-full text-sm font-semibold {{ $current === $key ? 'bg-ink text-ivory-50' : 'bg-white text-ink-muted ring-1 ring-ink/5 hover:bg-ivory-200' }}">
            {{ $label }}
        </a>
    @endforeach
</div>

<form method="GET" class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-4 mb-6 flex flex-wrap items-end gap-3">
    <input type="hidden" name="status" value="{{ $current }}">
    <label class="flex flex-col gap-1 flex-1 min-w-[200px]">
        <span class="text-xs font-semibold">Recherche</span>
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="N° commande, client, téléphone, réf. transaction" class="{{ $input }}">
    </label>
    <label class="flex flex-col gap-1">
        <span class="text-xs font-semibold">Origine</span>
        <select name="origin" class="{{ $input }}">
            <option value="">Toutes</option>
            <option value="cinetpay" @selected(($filters['origin'] ?? '') === 'cinetpay')>En ligne (CinetPay)</option>
            <option value="manual" @selected(($filters['origin'] ?? '') === 'manual')>Saisis par l'administration</option>
        </select>
    </label>
    <label class="flex flex-col gap-1">
        <span class="text-xs font-semibold">Moyen</span>
        <select name="method" class="{{ $input }}">
            <option value="">Tous</option>
            @foreach ($methods as $code => $label)
                <option value="{{ $code }}" @selected(($filters['method'] ?? '') === $code)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="flex flex-col gap-1">
        <span class="text-xs font-semibold">Du</span>
        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="{{ $input }}">
    </label>
    <label class="flex flex-col gap-1">
        <span class="text-xs font-semibold">Au</span>
        <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="{{ $input }}">
    </label>
    <button class="h-10 px-4 rounded-xl bg-ink text-ivory-50 text-sm font-semibold">Filtrer</button>
    <a href="{{ route('admin.payments.export', request()->query()) }}" class="h-10 px-4 rounded-xl bg-ivory-100 hover:bg-ivory-200 text-sm font-semibold inline-flex items-center gap-2">
        <i class="fa-solid fa-file-csv"></i> Exporter (Excel)
    </a>
</form>

{{-- ── Liste ── --}}
<div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft overflow-hidden">
    @if ($payments->isEmpty())
        <p class="p-10 text-center text-sm text-ink-muted">Aucun paiement pour ces critères.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-ivory-100 text-xs uppercase tracking-widest text-ink-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">Date</th>
                        <th class="px-4 py-3 text-left">Commande</th>
                        <th class="px-4 py-3 text-left">Client</th>
                        <th class="px-4 py-3 text-right">Montant</th>
                        <th class="px-4 py-3 text-left">Moyen</th>
                        <th class="px-4 py-3 text-left">Statut</th>
                        <th class="px-4 py-3 text-left">Détails</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink/5">
                    @foreach ($payments as $p)
                        @php $voided = $p->status === \App\Enums\PaymentAttemptStatus::Voided; @endphp
                        <tr class="{{ $voided ? 'opacity-60' : '' }} align-top">
                            <td class="px-4 py-3 whitespace-nowrap">{{ ($p->paid_at ?? $p->created_at)->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if ($p->order)
                                    <a href="{{ route('admin.orders.show', $p->order) }}#paiement" class="font-semibold text-terracotta-500 hover:underline">{{ $p->order->order_number }}</a>
                                    @if ($p->order->source && $p->order->source !== \App\Enums\OrderSource::Web)
                                        <i class="{{ $p->order->source->icon() }} text-emerald-700 text-xs" title="{{ $p->order->source->label() }}"></i>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold">{{ $p->order?->shipping_full_name }}</p>
                                <p class="text-xs text-ink-muted">{{ $p->order?->shipping_phone }}</p>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold whitespace-nowrap {{ $voided ? 'line-through' : '' }}">{{ $money($p->amount) }}</td>
                            <td class="px-4 py-3">
                                {{ $p->method_label ?? 'CinetPay' }}
                                <p class="text-xs text-ink-muted">{{ $p->isManual() ? 'Saisi' : 'En ligne' }}{{ $p->purpose ? ' · ' . $p->purpose->label() : '' }}</p>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span @class([
                                    'text-xs font-semibold px-2 py-0.5 rounded-full',
                                    'bg-emerald-50 text-emerald-700' => $p->isCounted(),
                                    'bg-amber-50 text-amber-700'     => $p->isOpen(),
                                    'bg-red-50 text-red-700'         => !$p->isCounted() && !$p->isOpen(),
                                ])>{{ $p->isManual() && $p->isSuccessful() ? 'Encaissé' : $p->status->label() }}{{ $p->is_duplicate ? ' (doublon)' : '' }}</span>
                                @if ($p->needs_review)
                                    <p class="text-xs text-red-600 mt-1"><i class="fa-solid fa-triangle-exclamation"></i> À vérifier</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-ink-muted max-w-xs">
                                @if ($p->provider_transaction_id)<p>Réf. : <span class="font-mono">{{ $p->provider_transaction_id }}</span></p>@endif
                                @if ($p->isManual())<p>Saisi par {{ $p->recordedBy?->full_name ?? '—' }}</p>@endif
                                @if ($p->note)<p class="italic">{{ $p->note }}</p>@endif
                                @if ($p->failure_reason)<p class="italic">{{ $p->failure_reason }}</p>@endif
                                @if ($voided)<p class="text-red-600">Annulé par {{ $p->voidedBy?->full_name ?? '—' }} : {{ $p->void_reason }}</p>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $payments->links() }}</div>
    @endif
</div>
@endsection
