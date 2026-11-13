@extends('layouts.app')
@section('title', 'Offers')
@section('content')
<div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="h1">Offers</h1><p class="muted">Bundles of two or three products, approved by the owner before going public.</p></div>
    @cap('draft_offers')<a class="btn btn-primary" href="{{ route('app.offers.create') }}">New offer</a>@endcap
</div>
<nav class="mb-4 flex flex-wrap gap-2" aria-label="Filter offers">
    @foreach(['' => 'All active', 'draft' => 'Drafts', 'published' => 'Published', 'paused' => 'Paused', 'ended' => 'Ended', 'archived' => 'Archived'] as $k => $l)
        <a href="{{ route('app.offers.index', $k ? ['status' => $k] : []) }}" class="btn btn-sm" @if(($status ?? '') === $k) aria-current="page" style="border-color:#4f46e5;color:#4338ca" @endif>{{ $l }}</a>
    @endforeach
</nav>
<div class="grid gap-3">
    @forelse($offers as $o)
        <a href="{{ route('app.offers.show', $o) }}" class="card card-pad flex flex-wrap items-center justify-between gap-3 hover:border-indigo-300">
            <div class="min-w-0">
                <p class="font-medium">{{ $o->title }}</p>
                <p class="text-xs text-gray-500">{{ $o->items->map(fn($i) => $i->quantity.'× '.$i->product?->name)->implode(' + ') }}</p>
            </div>
            <div class="flex items-center gap-3 text-sm">
                <span class="tabular-nums">@money($o->currentVersion?->price ?? $o->price)</span>
                @include('partials.offer-status', ['offer' => $o])
                @if($o->currentVersion)<span class="text-xs text-gray-500">v{{ $o->currentVersion->version }} · ends {{ $tenant->local($o->currentVersion->ends_at, 'M j') }}</span>@endif
            </div>
        </a>
    @empty
        <div class="card card-pad text-sm text-gray-600">No offers yet. Start from <a class="text-indigo-700 underline" href="{{ route('app.opportunities') }}">Opportunities Today</a>.</div>
    @endforelse
</div>
<div class="mt-4">{{ $offers->links() }}</div>
@endsection
