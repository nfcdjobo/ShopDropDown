@extends('admin.layouts.app')

@section('title', 'Visiteurs')
@section('page_title', 'Visiteurs')

@php
    $dur = fn ($ms) => \App\Models\VisitorPageView::formatDuration($ms);
@endphp

@section('content')

{{-- =============== EN-TÊTE + PÉRIODE =============== --}}
<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
    <div>
        <p class="text-xs uppercase tracking-widest text-terracotta-500 font-bold flex items-center gap-2">
            <i class="fa-solid fa-chart-simple"></i> Audience de la boutique
        </p>
        <h2 class="mt-2 font-display text-2xl lg:text-3xl font-semibold tracking-tight">Visiteurs et produits</h2>
        <p class="text-sm text-ink-muted mt-1">Hors administrateurs connectés et hors robots.</p>
    </div>
    @include('admin.visitors.partials.period-tabs', ['current' => $filters['period']])
</div>

{{-- =============== CHIFFRES CLÉS =============== --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    @foreach([
        ['label' => 'Visiteurs', 'value' => number_format($stats['visitors'], 0, ',', ' '), 'icon' => 'fa-users', 'tone' => 'bg-terracotta-50 text-terracotta-700', 'hint' => $stats['new_visitors'].' nouveaux · '.$stats['visits'].' visites'],
        ['label' => 'Temps moyen sur la boutique', 'value' => $dur($stats['avg_visit_ms']), 'icon' => 'fa-hourglass-half', 'tone' => 'bg-amber-50 text-amber-700', 'hint' => 'par visite · '.$stats['pages_per_visit'].' pages / visite'],
        ['label' => 'Pages vues', 'value' => number_format($stats['page_views'], 0, ',', ' '), 'icon' => 'fa-file-lines', 'tone' => 'bg-sky-50 text-sky-700', 'hint' => $dur($stats['avg_page_ms']).' par page · défilement '.$stats['avg_scroll'].' %'],
        ['label' => 'Fiches produit vues', 'value' => number_format($stats['product_views'], 0, ',', ' '), 'icon' => 'fa-box-open', 'tone' => 'bg-emerald-50 text-emerald-700', 'hint' => $stats['add_to_cart'].' ajout(s) au panier'],
    ] as $kpi)
        <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
            <span class="w-10 h-10 rounded-xl flex items-center justify-center {{ $kpi['tone'] }}"><i class="fa-solid {{ $kpi['icon'] }}"></i></span>
            <p class="mt-4 text-xs uppercase tracking-widest text-ink-muted font-semibold">{{ $kpi['label'] }}</p>
            <p class="mt-1 font-display text-2xl lg:text-3xl font-semibold tracking-tight">{{ $kpi['value'] }}</p>
            <p class="mt-1 text-xs text-ink-muted">{{ $kpi['hint'] }}</p>
        </div>
    @endforeach
</div>

{{-- =============== PRODUITS =============== --}}
<div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft mb-8 overflow-hidden">
    <div class="px-5 py-4 border-b border-ink/5 flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div>
            <h3 class="font-display text-xl font-semibold">Produits</h3>
            <p class="text-xs text-ink-muted">Cliquez sur un produit pour voir son détail.</p>
        </div>
        <div class="flex flex-wrap gap-1 bg-ivory-100 p-1 rounded-xl w-fit text-sm">
            @foreach(['views' => 'Les plus vus', 'clicks' => 'Les plus cliqués', 'cart' => 'Les plus ajoutés au panier', 'time' => 'Temps passé'] as $value => $label)
                <a href="{{ request()->fullUrlWithQuery(['sort' => $value, 'page' => null]) }}"
                   class="px-3 h-8 inline-flex items-center rounded-lg font-semibold {{ $filters['sort'] === $value ? 'bg-white shadow-soft text-ink' : 'text-ink-muted hover:text-ink' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-ivory-100/70 text-[11px] uppercase tracking-wider text-ink-muted">
                <tr>
                    <th class="text-left font-semibold px-5 py-3">#</th>
                    <th class="text-left font-semibold px-5 py-3">Produit</th>
                    <th class="text-right font-semibold px-4 py-3" title="Nombre d'ouvertures de la fiche produit">Vues</th>
                    <th class="text-right font-semibold px-4 py-3">Visiteurs</th>
                    <th class="text-right font-semibold px-4 py-3" title="Clics sur le produit dans le catalogue, les suggestions, le panier…">Clics vers la fiche</th>
                    <th class="text-right font-semibold px-4 py-3" title="Clics sur la fiche : photos, tailles, boutons…">Clics sur la fiche</th>
                    <th class="text-right font-semibold px-4 py-3">Ajouts panier</th>
                    <th class="text-right font-semibold px-4 py-3">Temps moyen</th>
                    <th class="text-right font-semibold px-5 py-3">Défilement</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink/5">
                @forelse($products as $i => $row)
                    @php $p = $row['product']; @endphp
                    <tr class="hover:bg-ivory-100/50">
                        <td class="px-5 py-3 text-ink-muted tabular-nums">{{ $i + 1 }}</td>
                        <td class="px-5 py-3">
                            <a href="{{ route('admin.visitors.product', ['product' => $p->id, 'period' => $filters['period']]) }}" class="flex items-center gap-3 group">
                                @if($p->featured_image_url)
                                    <img src="{{ $p->featured_image_url }}" alt="" class="w-10 h-10 rounded-lg object-cover ring-1 ring-ink/5 shrink-0">
                                @else
                                    <span class="w-10 h-10 rounded-lg bg-ivory-100 flex items-center justify-center shrink-0"><i class="fa-solid fa-box text-ink-muted"></i></span>
                                @endif
                                <span class="font-semibold group-hover:text-terracotta-600 max-w-[260px] truncate">{{ $p->name }}</span>
                                @if($p->trashed())<span class="text-[10px] text-red-600">(supprimé)</span>@endif
                            </a>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums font-semibold">{{ $row['views'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $row['visitors'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $row['opens'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $row['clicks'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ $row['carts'] }}
                            @if($row['cart_rate'] !== null)<span class="block text-[11px] text-ink-muted">{{ $row['cart_rate'] }} % des vues</span>@endif
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $dur($row['avg_ms']) }}</td>
                        <td class="px-5 py-3 text-right tabular-nums">{{ $row['avg_scroll'] !== null ? $row['avg_scroll'].' %' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-5 py-10 text-center text-ink-muted">Aucun produit vu sur la période.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- =============== PAGES + RECHERCHES =============== --}}
<div class="grid lg:grid-cols-3 gap-4 mb-8">
    <div class="lg:col-span-2 bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
        <h3 class="font-display text-lg font-semibold mb-4">Pages les plus visitées</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-[11px] uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th class="text-left font-semibold pb-2">Page</th>
                        <th class="text-right font-semibold pb-2 px-2">Vues</th>
                        <th class="text-right font-semibold pb-2 px-2">Visiteurs</th>
                        <th class="text-right font-semibold pb-2 px-2">Temps moyen</th>
                        <th class="text-left font-semibold pb-2 pl-4 w-40">Défilement moyen</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink/5">
                    @forelse($pageStats as $page)
                        <tr>
                            <td class="py-2.5 font-medium">{{ $page['label'] }}</td>
                            <td class="py-2.5 px-2 text-right tabular-nums">{{ $page['views'] }}</td>
                            <td class="py-2.5 px-2 text-right tabular-nums">{{ $page['visitors'] }}</td>
                            <td class="py-2.5 px-2 text-right tabular-nums whitespace-nowrap">{{ $dur($page['avg_ms']) }}</td>
                            <td class="py-2.5 pl-4">
                                @if($page['avg_scroll'] !== null)
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-1.5 rounded-full bg-ivory-200 overflow-hidden"><div class="h-full rounded-full bg-terracotta-500" style="width: {{ $page['avg_scroll'] }}%"></div></div>
                                        <span class="text-xs tabular-nums text-ink-muted w-9 text-right">{{ $page['avg_scroll'] }} %</span>
                                    </div>
                                @else
                                    <span class="text-ink-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-ink-muted">Aucune page vue sur la période.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex flex-col gap-4">
        <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
            <h3 class="font-display text-lg font-semibold mb-3">Recherches</h3>
            @forelse($searches as $s)
                <div class="flex justify-between gap-2 text-sm py-1.5 border-b border-ink/5 last:border-0">
                    <span class="truncate">« {{ $s->search_term }} »</span>
                    <span class="text-ink-muted tabular-nums">{{ $s->total }}</span>
                </div>
            @empty
                <p class="text-sm text-ink-muted">Aucune recherche sur la période.</p>
            @endforelse
        </div>
        <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
            <h3 class="font-display text-lg font-semibold mb-3">D'où viennent les visites</h3>
            @forelse($topReferrers as $ref)
                <div class="flex justify-between text-sm py-1.5 border-b border-ink/5 last:border-0">
                    <span class="truncate">{{ $ref->referrer_host }}</span>
                    <span class="text-ink-muted tabular-nums">{{ $ref->visits }}</span>
                </div>
            @empty
                <p class="text-sm text-ink-muted">Visites directes uniquement.</p>
            @endforelse
        </div>
    </div>
</div>

{{-- =============== APPAREILS =============== --}}
<div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-10">
    @foreach($breakdown as $title => $rows)
        <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
            <h3 class="font-display text-lg font-semibold mb-4">{{ $title }}</h3>
            @forelse($rows as $row)
                <div class="mb-3">
                    <div class="flex justify-between text-sm">
                        <span class="truncate">{{ $row['label'] }}</span>
                        <span class="text-ink-muted tabular-nums">{{ $row['count'] }} · {{ $row['percent'] }} %</span>
                    </div>
                    <div class="mt-1 h-1.5 rounded-full bg-ivory-200 overflow-hidden">
                        <div class="h-full rounded-full bg-terracotta-500" style="width: {{ $row['percent'] }}%"></div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-ink-muted">Aucune donnée.</p>
            @endforelse
        </div>
    @endforeach
</div>

{{-- =============== LISTE DES VISITEURS =============== --}}
<div class="flex flex-col md:flex-row md:items-center justify-between gap-3 mb-4">
    <div>
        <h3 class="font-display text-xl font-semibold">Visiteurs</h3>
        <p class="text-xs text-ink-muted">{{ $bots }} robot(s) sur la période, non comptés.</p>
    </div>
    <form method="GET" action="{{ route('admin.visitors.index') }}" class="flex flex-col sm:flex-row gap-2">
        <input type="hidden" name="period" value="{{ $filters['period'] }}">
        <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
        <div class="relative">
            <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-ink-muted text-sm"></i>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Client, téléphone, modèle, IP…"
                   class="w-full sm:w-72 pl-11 pr-4 h-10 rounded-xl bg-white border border-ink/15 text-sm outline-none focus:border-terracotta-400 focus:ring-2 focus:ring-terracotta-100">
        </div>
        <select name="type" class="h-10 rounded-xl bg-white border border-ink/15 text-sm px-3" onchange="this.form.submit()">
            <option value="">Tous les appareils</option>
            @foreach(['mobile' => 'Mobiles', 'tablet' => 'Tablettes', 'desktop' => 'Ordinateurs', 'tv' => 'TV', 'bot' => 'Robots'] as $v => $l)
                <option value="{{ $v }}" @selected(($filters['type'] ?? null) === $v)>{{ $l }}</option>
            @endforeach
        </select>
        <select name="who" class="h-10 rounded-xl bg-white border border-ink/15 text-sm px-3" onchange="this.form.submit()">
            <option value="">Clients et anonymes</option>
            <option value="customers" @selected(($filters['who'] ?? null) === 'customers')>Clients connus</option>
            <option value="anonymous" @selected(($filters['who'] ?? null) === 'anonymous')>Anonymes</option>
        </select>
    </form>
</div>

<div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-ivory-100/70 text-[11px] uppercase tracking-wider text-ink-muted">
                <tr>
                    <th class="text-left font-semibold px-5 py-3">Appareil</th>
                    <th class="text-left font-semibold px-5 py-3">Client</th>
                    <th class="text-right font-semibold px-5 py-3">Visites</th>
                    <th class="text-right font-semibold px-5 py-3">Pages vues</th>
                    <th class="text-left font-semibold px-5 py-3">Dernière visite</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink/5">
                @forelse($devices as $device)
                    <tr class="hover:bg-ivory-100/50 cursor-pointer" onclick="window.location='{{ route('admin.visitors.show', $device) }}'">
                        <td class="px-5 py-3">
                            <a href="{{ route('admin.visitors.show', $device) }}" class="flex items-center gap-3">
                                <span class="w-9 h-9 rounded-xl bg-ivory-100 flex items-center justify-center shrink-0"><i class="fa-solid {{ $device->type_icon }} text-ink-muted"></i></span>
                                <span class="min-w-0">
                                    <span class="block font-semibold truncate max-w-[280px]">{{ $device->summary }}</span>
                                    <span class="block text-xs text-ink-muted">{{ $device->type_label }}</span>
                                </span>
                            </a>
                        </td>
                        <td class="px-5 py-3">
                            @if($device->user)
                                <span class="font-medium">{{ $device->user->full_name }}</span>
                                <span class="block text-xs text-ink-muted">{{ $device->user->phone ?: $device->user->email }}</span>
                            @else
                                <span class="text-ink-muted">Anonyme</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right tabular-nums">{{ $device->visits_count }}</td>
                        <td class="px-5 py-3 text-right tabular-nums">{{ $device->page_views_count }}</td>
                        <td class="px-5 py-3 text-ink-muted whitespace-nowrap" title="{{ $device->last_seen_at?->format('d/m/Y H:i:s') }}">{{ $device->last_seen_at?->locale('fr')->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-10 text-center text-ink-muted">Aucun visiteur sur la période.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($devices->hasPages())
        <div class="px-5 py-4 border-t border-ink/5">{{ $devices->links() }}</div>
    @endif
</div>

@endsection
