@extends('layouts.app')
@section('title', 'New offer')
@section('content')
<h1 class="h1 mb-1">New offer</h1>
<p class="muted mb-4">Pick one to three products (at least two units in total). You'll review price and margin next.</p>
<form method="post" action="{{ route('app.offers.store') }}" class="card card-pad max-w-2xl space-y-4" data-once>
    @csrf
    <div><label class="label" for="title">Offer title</label><input class="input" id="title" name="title" value="{{ old('title') }}" required maxlength="120" placeholder="e.g. Merienda Mug Set"></div>
    @for($i = 0; $i < 3; $i++)
        <div class="grid grid-cols-[1fr_6rem] gap-2">
            <div><label class="label" for="lp{{ $i }}">Product {{ $i + 1 }}{{ $i ? ' (optional)' : '' }}</label>
                <select class="input" id="lp{{ $i }}" name="lines[{{ $i }}][product_id]"><option value="">—</option>
                    @foreach($products as $p)<option value="{{ $p->id }}" @selected(old("lines.$i.product_id") == $p->id)>{{ $p->name }} · @money($p->price){{ $p->hasCost() ? '' : ' · cost missing' }}</option>@endforeach
                </select></div>
            <div><label class="label" for="lq{{ $i }}">Qty</label><input class="input" id="lq{{ $i }}" type="number" min="0" max="20" name="lines[{{ $i }}][quantity]" value="{{ old("lines.$i.quantity", $i ? 0 : 1) }}"></div>
        </div>
    @endfor
    <button class="btn btn-primary">Create draft</button>
</form>
@endsection
