@extends('admin.layouts.app')

@section('title', 'Page vue — Visiteurs')
@section('page_title', $pageView->title ?: 'Page vue')

@section('breadcrumb')
    <a href="{{ route('admin.visitors.index') }}" class="hover:text-terracotta-500">Visiteurs</a>
    <i class="fa-solid fa-chevron-right text-[9px]"></i>
    <a href="{{ route('admin.visitors.show', [$pageView->device, 'visite_id' => $pageView->visitor_session_id]) }}" class="hover:text-terracotta-500">{{ $pageView->device->summary }}</a>
    <i class="fa-solid fa-chevron-right text-[9px]"></i>
    <span>Page</span>
@endsection

@section('content')
<div class="bg-white rounded-2xl ring-1 ring-ink/5 shadow-soft">
    <div class="px-5 py-4 border-b border-ink/5">
        <p class="text-xs text-ink-muted">{{ $pageView->created_at->format('d/m/Y H:i:s') }} @if($pageView->route_name)· {{ $pageView->route_name }}@endif</p>
        <p class="text-sm font-mono break-all">{{ $pageView->full_path }}</p>
        <p class="text-xs text-ink-muted mt-1">{{ $pageView->events_count }} action(s) · défilement max {{ $pageView->max_scroll_percent ?? 0 }} %</p>
    </div>
    <ul class="p-2">
        @foreach($events as $event)
            @include('admin.visitors.partials.event-row', ['event' => $event])
        @endforeach
    </ul>
    @if($events->hasPages())
        <div class="px-5 py-4 border-t border-ink/5">{{ $events->links() }}</div>
    @endif
</div>
@endsection
