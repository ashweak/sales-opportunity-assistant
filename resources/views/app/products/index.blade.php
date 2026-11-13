@extends('layouts.app')
@section('title', 'Products')
@section('content')
<div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="h1">Products</h1><p class="muted">Variants are separate SKUs. Costs stay private.</p></div>
    @cap('catalog')
    <div class="flex flex-wrap gap-2">
        <a class="btn" href="{{ route('app.pairings') }}">Pairings</a>
        <a class="btn" href="{{ route('app.import.create') }}">Import CSV</a>
        <a class="btn btn-primary" href="{{ route('app.products.create') }}">Add product</a>
    </div>
    @endcap
</div>
<form class="mb-4 flex flex-wrap gap-2" method="get">
    <label class="sr-only" for="q">Search</label>
    <input class="input max-w-xs" id="q" name="q" value="{{ request('q') }}" placeholder="Search name, SKU, category">
    <label class="sr-only" for="filter">Filter</label>
    <select class="input w-auto" id="filter" name="filter">
        <option value="">Active</option>
        <option value="missing_cost" @selected(request('filter') === 'missing_cost')>Missing cost</option>
        <option value="inactive" @selected(request('filter') === 'inactive')>Inactive</option>
        <option value="all" @selected(request('filter') === 'all')>All</option>
    </select>
    <button class="btn">Apply</button>
</form>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Product</th><th>Category</th><th class="text-right">Price</th>@cap('view_costs')<th class="text-right">Cost</th>@endcap<th class="text-right">Free / on hand</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        @forelse($products as $p)
            <tr>
                <td><span class="font-medium">{{ $p->name }}</span><br><span class="text-xs text-gray-500">{{ $p->sku }}</span> @unless($p->active)<span class="badge badge-gray">Inactive</span>@endunless @if($p->priority)<span class="badge badge-indigo">Priority {{ $p->priority }}</span>@endif</td>
                <td>{{ $p->category ?? '—' }}</td>
                <td class="text-right tabular-nums">@money($p->price)</td>
                @cap('view_costs')
                <td class="text-right tabular-nums">
                    @if(! $p->hasCost())<span class="badge badge-red">Missing</span>
                    @else @money($p->cost)
                        @if($p->costIsStale($b))<br><span class="badge badge-amber">Review</span>@endif
                    @endif
                </td>
                @endcap
                <td class="text-right tabular-nums">{{ $p->stock?->available() ?? 0 }} / {{ $p->stock?->on_hand ?? 0 }}</td>
                <td class="text-right whitespace-nowrap">
                    @cap('catalog')
                        @if($p->hasCost() && $p->costIsStale($b))
                            <form method="post" action="{{ route('app.products.confirm-cost', $p) }}" class="inline">@csrf<button class="btn btn-sm">Cost still correct</button></form>
                        @endif
                        <a class="btn btn-sm" href="{{ route('app.products.edit', $p) }}">Edit</a>
                    @endcap
                    <a class="btn btn-sm" href="{{ route('app.stock.show', $p) }}">Stock</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="py-8 text-center text-gray-500">No products yet. Add one or import a CSV.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $products->links() }}</div>
@endsection
