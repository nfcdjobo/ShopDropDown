@extends('admin.layouts.app')

@section('title', 'Visiteur — Visiteurs')
@section('page_title', $device->user?->full_name ?? $device->summary)

@section('breadcrumb')
    <a href="{{ route('admin.visitors.index') }}" class="hover:text-terracotta-500">Visiteurs</a>
    <i class="fa-solid fa-chevron-right text-[9px]"></i>
    <span>Visiteur</span>
@endsection

@php
    $dur = fn ($ms) => \App\Models\VisitorPageView::formatDuration($ms);
@endphp

@section('content')

<div class="grid xl:grid-cols-3 gap-6">

    {{-- =============== APPAREIL =============== --}}
    <div class="flex flex-col gap-6">
        <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
            <div class="flex items-center gap-3 mb-5">
                <span class="w-12 h-12 rounded-2xl bg-terracotta-50 text-terracotta-700 flex items-center justify-center text-xl"><i class="fa-solid {{ $device->type_icon }}"></i></span>
                <div class="min-w-0">
                    <p class="font-display text-lg font-semibold leading-tight">{{ $device->summary }}</p>
                    <p class="text-xs text-ink-muted">{{ $device->type_label }} · 1re visite le {{ $device->first_seen_at?->format('d/m/Y à H:i') }}</p>
                </div>
            </div>

            @if($device->user)
                <a href="{{ route('admin.users.show', $device->user) }}" class="mb-5 flex items-center gap-3 rounded-xl bg-emerald-50 ring-1 ring-emerald-200 px-4 py-3 hover:bg-emerald-100">
                    <i class="fa-solid fa-user-check text-emerald-600"></i>
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-emerald-800 truncate">{{ $device->user->full_name }}</span>
                        <span class="block text-xs text-emerald-700 truncate">{{ $device->user->phone ?: $device->user->email }}</span>
                    </span>
                </a>
            @else
                <p class="mb-5 rounded-xl bg-ivory-100 px-4 py-3 text-sm text-ink-muted">Visiteur anonyme (pas encore connecté ni client).</p>
            @endif

            <dl class="grid grid-cols-3 gap-x-3 gap-y-2.5 text-sm">
                @foreach([
                    'Marque'      => $device->device_brand,
                    'Modèle'      => $device->device_model,
                    'Système'     => trim($device->os_name.' '.$device->os_version),
                    'Navigateur'  => trim($device->browser_name.' '.($device->browser_version ? strtok($device->browser_version, '.') : '')),
                    'Écran'       => $device->screen_width ? $device->screen_width.' × '.$device->screen_height : null,
                    'Réseau'      => $device->connection_type,
                    'Langue'      => $device->language,
                    'Appli'       => $device->is_pwa === null ? null : ($device->is_pwa ? 'Installée' : 'Non installée'),
                    'Adresse IP'  => $device->last_ip.($device->country ? ' · '.$device->country : ''),
                    'Visites'     => $device->visits_count,
                    'Pages vues'  => $device->page_views_count,
                    'Dernière fois' => $device->last_seen_at?->format('d/m/Y H:i'),
                ] as $label => $value)
                    <dt class="text-ink-muted">{{ $label }}</dt>
                    <dd class="col-span-2 font-medium break-words">{{ $value !== null && $value !== '' ? $value : '—' }}</dd>
                @endforeach
            </dl>
        </div>

        {{-- Visites --}}
        <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft p-5">
            <h3 class="font-display text-lg font-semibold mb-3">Visites</h3>
            <ul class="flex flex-col gap-1">
                @foreach($sessions as $s)
                    @php $isSel = $selected && $selected->id === $s->id; @endphp
                    <li>
                        <a href="{{ request()->fullUrlWithQuery(['visite_id' => $s->id]) }}"
                           class="block rounded-xl px-3 py-2.5 text-sm {{ $isSel ? 'bg-ink text-ivory-50' : 'hover:bg-ivory-100' }}">
                            <span class="flex justify-between gap-2">
                                <span class="font-semibold">{{ $s->started_at->format('d/m/Y H:i') }}</span>
                                <span class="{{ $isSel ? 'text-ivory-50/70' : 'text-ink-muted' }}">{{ $dur($s->duration_seconds * 1000) }}</span>
                            </span>
                            <span class="block text-xs {{ $isSel ? 'text-ivory-50/70' : 'text-ink-muted' }}">
                                {{ $s->page_views_count }} page(s)
                                @if($s->referrer_host) · venu de {{ $s->referrer_host }} @endif
                                @if($s->utm_source) · campagne {{ $s->utm_source }}@if($s->utm_campaign)/{{ $s->utm_campaign }}@endif @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if($sessions->hasPages())
                <div class="mt-3">{{ $sessions->links() }}</div>
            @endif
        </div>
    </div>

    {{-- =============== PARCOURS =============== --}}
    <div class="xl:col-span-2">
        @if($selected)
            @php $total = $timeline->sum('duration_ms'); @endphp
            <div class="mb-4">
                <h3 class="font-display text-xl font-semibold">Parcours du {{ $selected->started_at->locale('fr')->translatedFormat('l j F Y') }}</h3>
                <p class="text-sm text-ink-muted">
                    De {{ $selected->started_at->format('H:i') }} à {{ $selected->last_activity_at->format('H:i') }}
                    · {{ $timeline->count() }} page(s) · {{ $dur($total) }} passées sur la boutique
                    @if($selected->referrer_host) · venu de {{ $selected->referrer_host }}@endif
                </p>
            </div>

            <ol class="relative border-l-2 border-ink/10 ml-3 flex flex-col gap-4">
                @forelse($timeline as $pv)
                    <li class="ml-5">
                        <span class="absolute -left-[9px] mt-5 w-4 h-4 rounded-full {{ $pv->product_id ? 'bg-terracotta-500' : 'bg-ink/30' }} ring-4 ring-ivory-100"></span>
                        <div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft">
                            <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3 {{ $pv->events->isNotEmpty() ? 'border-b border-ink/5' : '' }}">
                                <div class="flex items-center gap-3 min-w-0">
                                    @if($pv->product?->featured_image_url)
                                        <img src="{{ $pv->product->featured_image_url }}" alt="" class="w-10 h-10 rounded-lg object-cover ring-1 ring-ink/5 shrink-0">
                                    @endif
                                    <div class="min-w-0">
                                        <p class="text-xs text-ink-muted">{{ $pv->created_at->format('H:i:s') }}</p>
                                        <p class="font-semibold">
                                            @if($pv->product)
                                                <a href="{{ route('admin.visitors.product', $pv->product->id) }}" class="hover:text-terracotta-600">{{ $pv->page_label }}</a>
                                            @else
                                                {{ $pv->page_label }}
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap gap-1.5 text-[11px]">
                                    <span class="px-2 py-1 rounded-full bg-ivory-100" title="Temps passé sur la page"><i class="fa-regular fa-clock"></i> {{ $dur($pv->duration_ms) }}</span>
                                    <span class="px-2 py-1 rounded-full bg-ivory-100" title="Jusqu'où la page a été défilée"><i class="fa-solid fa-arrows-up-down"></i> {{ $pv->max_scroll_percent !== null ? $pv->max_scroll_percent.' %' : '—' }}</span>
                                </div>
                            </div>
                            @if($pv->events->isNotEmpty())
                                <ul class="p-2">
                                    @foreach($pv->events as $event)
                                        @include('admin.visitors.partials.event-row', ['event' => $event])
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="ml-5 text-sm text-ink-muted">Aucune page vue pendant cette visite.</li>
                @endforelse
            </ol>
        @else
            <p class="text-ink-muted">Aucune visite enregistrée pour cet appareil.</p>
        @endif
    </div>
</div>

@endsection
