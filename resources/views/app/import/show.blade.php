@extends('layouts.app')
@section('title', 'Import preview')
@section('content')
<h1 class="h1 mb-1">Import preview: {{ $import->filename }}</h1>
<p class="muted mb-4">{{ $import->rows_valid }} valid row(s), {{ count($import->errors) }} error(s). Status: {{ $import->status }}.</p>

@if(count($import->errors))
<div class="card mb-5 border-red-200">
    <h2 class="h2 border-b border-red-100 px-4 py-3 text-red-800">Rows with errors — fix these in your file and upload again</h2>
    <ul class="divide-y divide-gray-100 text-sm">
        @foreach($import->errors as $e)
            <li class="px-4 py-2"><strong>{{ $e['line'] ? 'Line '.$e['line'] : 'File' }}</strong>{{ ! empty($e['sku']) ? ' ('.$e['sku'].')' : '' }}: {{ implode(' ', $e['messages']) }}</li>
        @endforeach
    </ul>
</div>
@endif

<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Line</th><th>SKU</th><th>Name</th><th>Category</th><th class="text-right">Price</th><th class="text-right">Cost</th><th class="text-right">Opening</th><th>Action</th></tr></thead>
        <tbody>
        @foreach($import->rows as $r)
            <tr><td>{{ $r['line'] }}</td><td>{{ $r['sku'] }}</td><td>{{ $r['name'] }}</td><td>{{ $r['category'] ?? '—' }}</td>
                <td class="text-right">@money($r['price'])</td><td class="text-right">{{ $r['cost'] !== null ? \App\Support\Money::format($r['cost']) : 'missing' }}</td>
                <td class="text-right">{{ $r['exists'] ? '—' : $r['opening_stock'] }}</td>
                <td><span class="badge {{ $r['exists'] ? 'badge-blue' : 'badge-green' }}">{{ $r['exists'] ? 'Update' : 'New' }}</span></td></tr>
        @endforeach
        </tbody>
    </table>
</div>

@if($import->status === 'previewed')
<div class="mt-4 flex flex-wrap gap-2">
    @if(! count($import->errors) && $import->rows_valid)
        <form method="post" action="{{ route('app.import.confirm', $import) }}" data-once>@csrf<button class="btn btn-primary">Confirm import of {{ $import->rows_valid }} row(s)</button></form>
    @endif
    <form method="post" action="{{ route('app.import.discard', $import) }}">@csrf<button class="btn">Discard</button></form>
</div>
@endif
@endsection
