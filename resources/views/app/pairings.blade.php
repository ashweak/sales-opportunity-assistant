@extends('layouts.app')
@section('title', 'Pairings')
@section('content')
<h1 class="h1 mb-1">Compatible pairings</h1>
<p class="muted mb-5">Suggestions only pair products you approve here — never random combinations just to clear stock.</p>
<div class="grid gap-6 lg:grid-cols-2">
    <section class="card card-pad">
        <h2 class="h2 mb-3">Product pairs</h2>
        <form method="post" action="{{ route('app.pairings.store') }}" class="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
            @csrf
            <label class="sr-only" for="pa">First product</label>
            <select class="input" id="pa" name="product_a_id" required><option value="">First product…</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
            <label class="sr-only" for="pb">Second product</label>
            <select class="input" id="pb" name="product_b_id" required><option value="">Goes well with…</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
            <button class="btn btn-primary">Approve</button>
        </form>
        <ul class="mt-4 divide-y divide-gray-100 text-sm">
            @forelse($pairs as $pair)
                <li class="flex items-center justify-between gap-2 py-2">
                    <span>{{ $pair->productA?->name }} + {{ $pair->productB?->name }}</span>
                    <form method="post" action="{{ route('app.pairings.destroy', $pair) }}">@csrf @method('delete')<button class="btn btn-sm btn-danger">Remove</button></form>
                </li>
            @empty <li class="py-3 text-gray-500">No pairs yet.</li> @endforelse
        </ul>
    </section>
    <section class="card card-pad">
        <h2 class="h2 mb-3">Category mappings</h2>
        <form method="post" action="{{ route('app.pairings.category') }}" class="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
            @csrf
            <label class="sr-only" for="ca">First category</label>
            <select class="input" id="ca" name="category_a" required><option value="">Category…</option>@foreach($categories as $c)<option>{{ $c }}</option>@endforeach</select>
            <label class="sr-only" for="cb">Second category</label>
            <select class="input" id="cb" name="category_b" required><option value="">Pairs with…</option>@foreach($categories as $c)<option>{{ $c }}</option>@endforeach</select>
            <button class="btn btn-primary">Save</button>
        </form>
        <p class="mt-2 text-xs text-gray-500">Mapping a category to itself allows pairs within it (e.g. Stationery + Stationery).</p>
        <ul class="mt-4 divide-y divide-gray-100 text-sm">
            @forelse($categoryPairs as $cp)
                <li class="flex items-center justify-between gap-2 py-2">
                    <span>{{ $cp->category_a }} ↔ {{ $cp->category_b }}</span>
                    <form method="post" action="{{ route('app.pairings.category.destroy', $cp) }}">@csrf @method('delete')<button class="btn btn-sm btn-danger">Remove</button></form>
                </li>
            @empty <li class="py-3 text-gray-500">No category mappings yet.</li> @endforelse
        </ul>
    </section>
</div>
@endsection
