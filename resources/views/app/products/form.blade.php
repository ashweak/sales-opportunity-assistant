@extends('layouts.app')
@section('title', $product->exists ? 'Edit product' : 'Add product')
@section('content')
<h1 class="h1 mb-4">{{ $product->exists ? 'Edit '.$product->name : 'Add product' }}</h1>
<form method="post" enctype="multipart/form-data" action="{{ $product->exists ? route('app.products.update', $product) : route('app.products.store') }}" class="card card-pad max-w-2xl space-y-4" data-once>
    @csrf @if($product->exists) @method('put') @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="label" for="sku">SKU</label><input class="input" id="sku" name="sku" value="{{ old('sku', $product->sku) }}" required maxlength="64"></div>
        <div><label class="label" for="category">Category</label><input class="input" id="category" name="category" list="cats" value="{{ old('category', $product->category) }}" maxlength="60">
            <datalist id="cats">@foreach($categories as $c)<option value="{{ $c }}">@endforeach</datalist></div>
    </div>
    <div><label class="label" for="name">Product name</label><input class="input" id="name" name="name" value="{{ old('name', $product->name) }}" required maxlength="120"></div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="label" for="price">Selling price (₱)</label><input class="input" id="price" name="price" inputmode="decimal" value="{{ old('price', \App\Support\Money::input($product->price)) }}" required></div>
        <div><label class="label" for="cost">Unit cost (₱)</label><input class="input" id="cost" name="cost" inputmode="decimal" value="{{ old('cost', \App\Support\Money::input($product->cost)) }}" aria-describedby="cost-help">
            <p id="cost-help" class="mt-1 text-xs text-gray-500">What you paid per unit. Needed before this product can be in an offer. Never shown to customers.</p></div>
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="label" for="priority">Owner priority</label>
            <select class="input" id="priority" name="priority">@foreach([0 => 'Normal', 1 => 'Prefer', 2 => 'High', 3 => 'Top'] as $v => $l)<option value="{{ $v }}" @selected((int) old('priority', $product->priority) === $v)>{{ $l }}</option>@endforeach</select></div>
        @unless($product->exists)
            <div><label class="label" for="opening_stock">Opening stock</label><input class="input" id="opening_stock" name="opening_stock" type="number" min="0" value="{{ old('opening_stock', 0) }}"></div>
        @endunless
    </div>
    <div><label class="label" for="image">Image <span class="font-normal text-gray-500">(optional, JPG/PNG/WebP, max 2 MB)</span></label><input class="input" id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp"></div>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked(old('active', $product->active))> Active</label>
    <div class="flex gap-2"><button class="btn btn-primary">Save</button><a class="btn" href="{{ route('app.products.index') }}">Cancel</a></div>
</form>
@endsection
