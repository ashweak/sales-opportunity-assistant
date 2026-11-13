@extends('layouts.app')
@section('title', 'Import products')
@section('content')
<h1 class="h1 mb-1">Import products from CSV</h1>
<p class="muted mb-4">You'll see a preview with row errors first. Nothing changes until you confirm.</p>
<div class="grid gap-6 lg:grid-cols-2">
    <form method="post" action="{{ route('app.import.preview') }}" enctype="multipart/form-data" class="card card-pad space-y-4" data-once>
        @csrf
        <div><label class="label" for="file">CSV file (max 1 MB, 1,000 rows)</label><input class="input" id="file" type="file" name="file" accept=".csv,text/csv" required></div>
        <button class="btn btn-primary">Preview import</button>
    </form>
    <div class="card card-pad text-sm">
        <h2 class="h2 mb-2">Format</h2>
        <p>Columns: <code>sku, name, category, price, cost, opening_stock, active</code>. Required: sku, name, price.</p>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-gray-700">
            <li>Amounts in pesos, e.g. <code>150</code> or <code>150.50</code>.</li>
            <li>Opening stock applies to new SKUs only. Existing SKUs update name, category, price, cost and status.</li>
            <li>Imported opening balances do not prove that stock is old.</li>
        </ul>
        <a class="btn mt-3" href="{{ route('app.import.sample') }}">Download sample CSV</a>
    </div>
</div>
@if($recent->count())
<h2 class="h2 mb-2 mt-6">Recent imports</h2>
<ul class="card divide-y divide-gray-100 text-sm">
    @foreach($recent as $i)<li class="flex justify-between px-4 py-2"><a class="text-indigo-700 underline" href="{{ route('app.import.show', $i) }}">{{ $i->filename }}</a><span class="badge badge-gray">{{ $i->status }}</span></li>@endforeach
</ul>
@endif
@endsection
