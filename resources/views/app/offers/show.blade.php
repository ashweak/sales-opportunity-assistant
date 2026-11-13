@extends('layouts.app')
@section('title', $offer->title)
@section('content')
@php
    $M = fn($v) => \App\Support\Money::format($v);
    $v = $offer->currentVersion;
    $canDraft = \App\Support\Tenant::can('draft_offers') && $offer->isEditable();
    $canPublish = \App\Support\Tenant::can('publish');
    $canCosts = \App\Support\Tenant::can('view_costs');
    $tz = $b->timezone;
@endphp
<a href="{{ route('app.offers.index') }}" class="text-sm text-indigo-700 underline">← Offers</a>
<div class="mb-5 mt-2 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="h1">{{ $offer->title }}</h1>
        <p class="mt-1 flex flex-wrap items-center gap-2 text-sm">
            @include('partials.offer-status', ['offer' => $offer])
            @if($v)<span class="text-gray-600">Public version v{{ $v->version }} · approved {{ $b->local($v->approved_at, 'M j g:i A') }} by {{ $v->approver?->name }}</span>@else<span class="text-gray-600">Never published</span>@endif
        </p>
        @if($offer->pause_reason && $offer->status === 'paused')<p class="mt-2 text-sm text-amber-800">Paused: {{ $offer->pause_reason }}</p>@endif
        @if($offer->opportunity_reason)<p class="mt-1 text-xs text-gray-500">From suggestion: {{ $offer->opportunity_reason }}</p>@endif
    </div>
    <div class="flex flex-wrap gap-2">
        @if($canPublish && $offer->status === 'published')
            <form method="post" action="{{ route('app.offers.pause', $offer) }}">@csrf<button class="btn">Pause new requests</button></form>
        @endif
        @if($canPublish && in_array($offer->status, ['published', 'paused']))
            <form method="post" action="{{ route('app.offers.end', $offer) }}">@csrf<button class="btn">End offer</button></form>
        @endif
        @if($canDraft && $offer->status !== 'published')
            <form method="post" action="{{ route('app.offers.archive', $offer) }}">@csrf<button class="btn btn-danger">Archive</button></form>
        @endif
    </div>
</div>

@if($draftDiffers)
    <div class="mb-4 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">You have unpublished changes. Customers still see v{{ $v->version }}. Existing orders keep their agreed terms.</div>
@endif

@if($v && in_array($offer->status, ['published', 'paused', 'ended']))
<section class="card card-pad mb-6" aria-labelledby="share-h">
    <h2 id="share-h" class="h2 mb-3">Share</h2>
    <div class="grid gap-4 md:grid-cols-[auto_1fr]">
        <div class="h-40 w-40 rounded-lg border border-gray-200 bg-white p-1" data-qr="{{ $offer->publicUrl('qr') }}" data-qr-label="QR code for the offer page"></div>
        <div class="space-y-3 text-sm">
            @foreach(['facebook' => 'Facebook post', 'messenger' => 'Messenger / chat', 'other' => 'Other'] as $src => $lbl)
                <div class="flex flex-wrap items-center gap-2">
                    <span class="w-full text-gray-600 sm:w-36">{{ $lbl }} link</span>
                    <input class="input max-w-md flex-1" id="link-{{ $src }}" value="{{ $offer->publicUrl($src) }}" readonly aria-label="{{ $lbl }} link">
                    <button type="button" class="btn btn-sm" data-copy="#link-{{ $src }}">Copy</button>
                </div>
            @endforeach
            <p class="text-xs text-gray-500">The QR code links with source “qr”. Sharing is manual: post the link or print the QR. No messages are sent automatically.</p>
            @if($v->caption)
                <div class="flex items-start gap-2"><textarea class="input" id="pub-caption" rows="3" readonly aria-label="Published caption">{{ $v->caption }}
{{ $offer->publicUrl('facebook') }}</textarea><button type="button" class="btn btn-sm" data-copy="#pub-caption">Copy caption</button></div>
            @endif
            <a class="text-indigo-700 underline" href="{{ $offer->publicUrl() }}" target="_blank" rel="noopener">Open customer page ↗</a>
        </div>
    </div>
</section>
@endif

<div class="grid gap-6 lg:grid-cols-[1.3fr_1fr]">
    {{-- Editor --}}
    <form method="post" action="{{ route('app.offers.update', $offer) }}" class="card card-pad space-y-4" id="offer-form"
          @if($canCosts) data-calc data-cost="{{ $eval['cost_total'] }}" data-fixed="{{ $eval['fixed_cost'] }}" data-fee="{{ $eval['fee_bps'] }}" data-floor="{{ $eval['floor_bps'] }}" data-missing="{{ $eval['missing_cost'] ? 1 : 0 }}" @endif>
        @csrf @method('put')
        <h2 class="h2">Offer details</h2>
        <fieldset @disabled(! $canDraft) class="space-y-4">
            <div><label class="label" for="title">Title</label><input class="input" id="title" name="title" value="{{ old('title', $offer->title) }}" required maxlength="120"></div>
            <div>
                <p class="label">Bundle contents</p>
                @php $lines = $offer->items->values(); @endphp
                @for($i = 0; $i < 3; $i++)
                    @php $it = $lines[$i] ?? null; @endphp
                    <div class="mb-2 grid grid-cols-[1fr_5.5rem] gap-2">
                        <label class="sr-only" for="lp{{ $i }}">Product {{ $i + 1 }}</label>
                        <select class="input" id="lp{{ $i }}" name="lines[{{ $i }}][product_id]"><option value="">—</option>
                            @foreach($products as $p)<option value="{{ $p->id }}" @selected(($it?->product_id) === $p->id)>{{ $p->name }} · @money($p->price)</option>@endforeach
                        </select>
                        <label class="sr-only" for="lq{{ $i }}">Quantity {{ $i + 1 }}</label>
                        <input class="input" id="lq{{ $i }}" type="number" min="0" max="20" name="lines[{{ $i }}][quantity]" value="{{ $it?->quantity ?? 0 }}">
                    </div>
                @endfor
                <p class="text-xs text-gray-500">Change products or quantities, then save to recalculate costs and capacity.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="price">Bundle price (₱)</label><input class="input" id="price" name="price" inputmode="decimal" value="{{ old('price', \App\Support\Money::input($offer->price)) }}" required></div>
                <div><label class="label" for="unit_cap">Offer quantity cap (bundles)</label><input class="input" id="unit_cap" name="unit_cap" type="number" min="1" value="{{ old('unit_cap', $offer->unit_cap) }}" required aria-describedby="cap-help">
                    <p id="cap-help" class="mt-1 text-xs text-gray-500">Limits requests; does not reserve stock by itself.</p></div>
                <div><label class="label" for="starts_at">Starts ({{ $tz }})</label><input class="input" id="starts_at" name="starts_at" type="datetime-local" value="{{ old('starts_at', $offer->starts_at?->copy()->setTimezone($tz)->format('Y-m-d\TH:i')) }}" required></div>
                <div><label class="label" for="ends_at">Ends ({{ $tz }})</label><input class="input" id="ends_at" name="ends_at" type="datetime-local" value="{{ old('ends_at', $offer->ends_at?->copy()->setTimezone($tz)->format('Y-m-d\TH:i')) }}" required></div>
            </div>
            <div>
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <label class="label" for="caption">Caption</label>
                    @cap('use_ai')
                    @if($canDraft)
                    <span class="flex items-center gap-1">
                        <label class="sr-only" for="cap-lang">Caption language</label>
                        <select id="cap-lang" form="caption-form" name="language" class="input w-auto py-1 text-xs">
                            <option value="en">English</option><option value="tl">Tagalog</option><option value="taglish">Taglish</option>
                        </select>
                        <button form="caption-form" class="btn btn-sm">Draft caption</button>
                    </span>
                    @endif
                    @endcap
                </div>
                <textarea class="input mt-1" id="caption" name="caption" rows="5" maxlength="2000">{{ old('caption', session('caption_draft') ?? $offer->caption) }}</textarea>
                @if(session('caption_draft'))<p class="mt-1 text-xs text-sky-800">Draft inserted ({{ session('caption_provider') === 'template' ? 'template' : 'AI-assisted' }}). Review it, then Save.</p>@endif
            </div>
            <div><label class="label" for="pickup_note">Extra pickup note <span class="font-normal text-gray-500">(optional)</span></label><input class="input" id="pickup_note" name="pickup_note" value="{{ old('pickup_note', $offer->pickup_note) }}" maxlength="500"></div>
        </fieldset>
        @if($canDraft)<button class="btn btn-primary">Save draft</button>@endif
    </form>
    <form method="post" action="{{ route('app.offers.caption', $offer) }}" id="caption-form" class="hidden">@csrf</form>

    {{-- Financials + preview --}}
    <div class="space-y-6">
        @if($canCosts)
        <section class="card card-pad" aria-labelledby="fin-h">
            <div class="mb-3 flex items-center justify-between"><h2 id="fin-h" class="h2">Margin check</h2><span data-calc-out="status" class="badge"></span></div>
            <dl class="space-y-1.5 text-sm">
                <div class="flex justify-between"><dt class="text-gray-600">Regular total</dt><dd class="tabular-nums">{{ $M($eval['list_total']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Product cost (C)</dt><dd class="tabular-nums">{{ $eval['missing_cost'] ? 'missing' : $M($eval['cost_total']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Packaging per bundle (F)</dt><dd class="tabular-nums">{{ $M($eval['fixed_cost']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Payment fee (r)</dt><dd class="tabular-nums">{{ \App\Support\Money::pct($eval['fee_bps']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Margin floor</dt><dd class="tabular-nums">{{ \App\Support\Money::pct($eval['floor_bps']) }}</dd></div>
                <div class="flex justify-between border-t border-gray-100 pt-1.5"><dt class="font-medium">Minimum price</dt><dd class="font-medium tabular-nums">{{ $eval['min_price'] !== null ? $M($eval['min_price']) : '—' }}</dd></div>
                <div class="flex justify-between"><dt class="font-medium">Est. contribution / bundle</dt><dd class="font-medium tabular-nums" data-calc-out="contribution">{{ $eval['contribution'] !== null ? $M($eval['contribution']) : '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Contribution margin</dt><dd class="tabular-nums" data-calc-out="margin"></dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Bundles from free stock</dt><dd class="tabular-nums">{{ $eval['capacity'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Committed so far</dt><dd class="tabular-nums">{{ $committed }} / {{ $v?->unit_cap ?? $offer->unit_cap }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-gray-500">Contribution = P × (1 − r) − C − F. Excludes tax and overhead; not net profit. Figures update as you type; the server recalculates on save and publish.</p>
        </section>
        @endif

        <section class="card overflow-hidden" aria-labelledby="pv-h">
            <h2 id="pv-h" class="h2 border-b border-gray-100 px-4 py-3">Customer preview <span class="font-normal text-gray-500">(draft)</span></h2>
            <div class="p-4 text-sm">
                <p class="text-lg font-semibold">{{ $offer->title }}</p>
                <ul class="mt-2 space-y-1">@foreach($offer->items as $i)<li>{{ $i->quantity }} × {{ $i->product->name }}</li>@endforeach</ul>
                <p class="mt-3 text-2xl font-semibold text-indigo-700" data-calc-out="preview-price">{{ $M($offer->price) }}</p>
                @if($eval['list_total'] > $offer->price)<p class="text-xs text-gray-500">Regular total {{ $M($eval['list_total']) }}</p>@endif
                <p class="mt-2 whitespace-pre-line text-gray-700">{{ $offer->caption }}</p>
                <p class="mt-2 text-xs text-gray-500">Pickup at {{ $b->pickup_address ?? '— (set in Settings)' }}. Valid until {{ $offer->ends_at ? $b->local($offer->ends_at) : '—' }}.</p>
            </div>
        </section>

        <section class="card card-pad" aria-labelledby="pub-h">
            <h2 id="pub-h" class="h2 mb-2">{{ $v ? 'Publish changes' : 'Approve & publish' }}</h2>
            @if($problems && ! $canCosts)
                <p class="text-sm text-gray-700">Not ready to publish yet. An owner or manager needs to review it.</p>
            @elseif($problems)
                <p class="mb-2 text-sm text-gray-700">Before publishing:</p>
                <ul class="list-disc space-y-1 pl-5 text-sm text-red-800">@foreach($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
            @elseif(! $canPublish)
                <p class="text-sm text-gray-700">Ready for the owner to review and publish.</p>
            @elseif($offer->status === 'archived')
                <p class="text-sm text-gray-700">Archived.</p>
            @else
                <form method="post" action="{{ route('app.offers.publish', $offer) }}" class="space-y-3" data-once>
                    @csrf
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="approve" value="1" required class="mt-1">
                        <span>I approve this offer at {{ $M($offer->price) }} per bundle, up to {{ $offer->unit_cap }} bundle(s), and confirm the caption makes no claims I can't support.</span></label>
                    <button class="btn btn-primary w-full">{{ $offer->status === 'paused' ? 'Revalidate & resume' : ($v ? 'Publish new version' : 'Publish offer') }}</button>
                </form>
            @endif
        </section>
    </div>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card" aria-labelledby="ord-h">
        <h2 id="ord-h" class="h2 border-b border-gray-100 px-4 py-3">Recent requests</h2>
        <ul class="divide-y divide-gray-100 text-sm">
            @forelse($orders as $o)
                <li><a class="flex items-center justify-between gap-2 px-4 py-2 hover:bg-gray-50" href="{{ route('app.orders.show', $o) }}"><span>{{ $o->reference }} · {{ $o->customer_name }} × {{ $o->quantity }}</span>@include('partials.order-status', ['order' => $o, 'withPayment' => false])</a></li>
            @empty <li class="px-4 py-4 text-gray-500">No requests yet.</li> @endforelse
        </ul>
    </section>
    <section class="card" aria-labelledby="ver-h">
        <h2 id="ver-h" class="h2 border-b border-gray-100 px-4 py-3">Published versions</h2>
        <ul class="divide-y divide-gray-100 text-sm">
            @forelse($offer->versions as $ver)
                <li class="px-4 py-2">v{{ $ver->version }} · {{ $M($ver->price) }} · cap {{ $ver->unit_cap }} · {{ $b->local($ver->approved_at, 'M j g:i A') }} by {{ $ver->approver?->name }}
                    @if($canCosts)<span class="text-gray-500">· est. {{ $M($ver->contribution) }}/bundle</span>@endif</li>
            @empty <li class="px-4 py-4 text-gray-500">Not published yet.</li> @endforelse
        </ul>
    </section>
</div>
@endsection
