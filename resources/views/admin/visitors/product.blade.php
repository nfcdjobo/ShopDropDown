@extends('admin.layouts.app')

@section('title', $product->name.' — Visiteurs')
@section('page_title', $product->name)

@section('breadcrumb')
    <a href="{{ route('admin.visitors.index', ['period' => $filters['period']]) }}" class="hover:text-terracotta-500">Visiteurs</a>
    <i class="fa-solid fa-chevron-right text-[9px]"></i>
    <span>Produit</span>
@endsection

@php
    $dur = fn ($ms) => \App\Models\VisitorPageView::formatDuration($ms);
    $max = max(1, $days->max('count'));
@endphp

@section('content')

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
    <div class="flex items-center gap-4">
        @if($product->featured_image_url)
            <img src="{{ $product->featured_image_url }}" alt="" class="w-16 h-16 rounded-2xl object-cover ring-1 ring-ink/5">
        @endif
        <div>
            <h2 class="font-display text-2xl font-semibold tracking-tight">{{ $product->name }}</h2>
            <div class="flex gap-3 text-sm mt-1">
                @unless($product->trashed())
                    <a href="{{ route('products.show', $product->slug) }}" target="_blank" class="text-terracotta-600 hover:underline">Voir la fiche</a>
                    <a href="{{ route('admin.products.edit', $product) }}" class="text-ink-muted hover:text-ink">Modifier le produit</a>
                @else
                    <span class="text-red-600">Produit supprimé</span>
                @endunless
            </div>
        </div>
    </div>
    @include('admin.visitors.partials.period-tabs', ['current' => $filters['period']])
</div>

{{-- =============== CHIFFRES =============== --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    @foreach([
        ['label' => 'Vues de la fiche', 'value' => $stats['views'], 'hint' => $stats['visitors'].' visiteur(s) différent(s)', 'icon' => 'fa-eye', 'tone' => 'bg-terracotta-50 text-terracotta-700'],
        ['label' => 'Clics', 'value' => $stats['opens'] + $stats['clicks'], 'hint' => $stats['opens'].' vers la fiche · '.$stats['clicks'].' sur la fiche', 'icon' => 'fa-hand-pointer', 'tone' => 'bg-indigo-50 text-indigo-700'],
        ['label' => 'Ajouts au panier', 'value' => $stats['add_to_cart'], 'hint' => $stats['cart_rate'].' % des vues · '.$stats['cart_remove'].' retrait(s)', 'icon' => 'fa-cart-plus', 'tone' => 'bg-emerald-50 text-emerald-700'],
        ['label' => 'Temps moyen sur la fiche', 'value' => $dur($stats['avg_ms']), 'hint' => 'défilement moyen '.$stats['avg_scroll'].' %', 'icon' => 'fa-hourglass-half', 'tone' => 'bg-amber-50 text-amber-700'],
    ] as $kpi)
        <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
            <span class="w-10 h-10 rounded-xl flex items-center justify-center {{ $kpi['tone'] }}"><i class="fa-solid {{ $kpi['icon'] }}"></i></span>
            <p class="mt-4 text-xs uppercase tracking-widest text-ink-muted font-semibold">{{ $kpi['label'] }}</p>
            <p class="mt-1 font-display text-2xl lg:text-3xl font-semibold tracking-tight">{{ $kpi['value'] }}</p>
            <p class="mt-1 text-xs text-ink-muted">{{ $kpi['hint'] }}</p>
        </div>
    @endforeach
</div>

{{-- =============== VUES PAR JOUR =============== --}}
<div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5 mb-8">
    <h3 class="font-display text-lg font-semibold mb-4">Vues par jour</h3>
    <div class="flex items-end gap-1 h-36">
        @foreach($days as $day)
            <div class="flex-1 h-full flex flex-col justify-end items-center group" title="{{ $day['date']->format('d/m') }} : {{ $day['count'] }} vue(s)">
                <span class="text-[10px] text-ink-muted mb-1 opacity-0 group-hover:opacity-100">{{ $day['count'] }}</span>
                <div class="w-full max-w-[28px] rounded-t-md {{ $day['count'] ? 'bg-terracotta-500' : 'bg-ivory-200' }}" style="height: {{ max(3, round($day['count'] * 100 / $max)) }}%"></div>
            </div>
        @endforeach
    </div>
    <div class="flex justify-between text-[11px] text-ink-muted mt-2">
        <span>{{ $days->first()['date']->format('d/m') }}</span>
        <span>{{ $days->last()['date']->format('d/m') }}</span>
    </div>
</div>

<div class="grid lg:grid-cols-2 gap-4 mb-8">
    {{-- Ce qui est cliqué sur la fiche --}}
    <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
        <h3 class="font-display text-lg font-semibold mb-1">Ce qui est cliqué sur la fiche</h3>
        <p class="text-xs text-ink-muted mb-4">Boutons, photos, tailles et options choisies.</p>
        @php $maxClick = max(1, $clicked->max('total')); @endphp
        @forelse($clicked as $c)
            <div class="mb-3">
                <div class="flex justify-between gap-2 text-sm">
                    <span class="truncate">{{ $c->type === 'product_option' ? 'Choix : ' : '' }}{{ $c->label }}</span>
                    <span class="text-ink-muted tabular-nums">{{ $c->total }}</span>
                </div>
                <div class="mt-1 h-1.5 rounded-full bg-ivory-200 overflow-hidden">
                    <div class="h-full rounded-full bg-indigo-500" style="width: {{ round($c->total * 100 / $maxClick) }}%"></div>
                </div>
            </div>
        @empty
            <p class="text-sm text-ink-muted">Aucun clic enregistré sur la fiche pour cette période.</p>
        @endforelse
    </div>

    {{-- D'où le produit est ouvert --}}
    <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
        <h3 class="font-display text-lg font-semibold mb-1">D'où le produit est ouvert</h3>
        <p class="text-xs text-ink-muted mb-4">Page sur laquelle le visiteur a cliqué sur ce produit.</p>
        @forelse($openedFrom as $o)
            <div class="flex justify-between text-sm py-1.5 border-b border-ink/5 last:border-0">
                <span>{{ $o['label'] }}</span>
                <span class="text-ink-muted tabular-nums">{{ $o['total'] }}</span>
            </div>
        @empty
            <p class="text-sm text-ink-muted">Pas encore de clic vers ce produit (ouvert par un lien direct ou partagé).</p>
        @endforelse
    </div>
</div>

{{-- =============== DERNIERS VISITEURS =============== --}}
<div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft overflow-hidden">
    <h3 class="px-5 py-4 border-b border-ink/5 font-display text-lg font-semibold">Derniers visiteurs de la fiche</h3>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-ivory-100/70 text-[11px] uppercase tracking-wider text-ink-muted">
                <tr>
                    <th class="text-left font-semibold px-5 py-3">Quand</th>
                    <th class="text-left font-semibold px-5 py-3">Visiteur</th>
                    <th class="text-right font-semibold px-5 py-3">Temps passé</th>
                    <th class="text-right font-semibold px-5 py-3">Défilement</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink/5">
                @forelse($recentViews as $v)
                    <tr class="hover:bg-ivory-100/50">
                        <td class="px-5 py-3 whitespace-nowrap">{{ $v->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-3">
                            <a href="{{ route('admin.visitors.show', [$v->device, 'visite_id' => $v->visitor_session_id]) }}" class="hover:text-terracotta-600">
                                <i class="fa-solid {{ $v->device->type_icon }} text-ink-muted mr-1"></i>
                                {{ $v->device->user?->full_name ?? $v->device->summary }}
                            </a>
                        </td>
                        <td class="px-5 py-3 text-right tabular-nums">{{ $dur($v->duration_ms) }}</td>
                        <td class="px-5 py-3 text-right tabular-nums">{{ $v->max_scroll_percent !== null ? $v->max_scroll_percent.' %' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-8 text-center text-ink-muted">Aucune vue sur la période.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
