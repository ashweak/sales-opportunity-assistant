@extends('layouts.app')
@section('title', 'Settings')
@section('content')
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <h1 class="h1">Settings</h1>
    <a class="btn" href="{{ route('app.activity') }}">Activity log</a>
</div>
<div class="grid gap-6 lg:grid-cols-2">
    <form method="post" action="{{ route('app.settings.business') }}" class="card card-pad space-y-3">
        @csrf <h2 class="h2">Business</h2>
        <div><label class="label" for="bn">Name</label><input class="input" id="bn" name="name" value="{{ $b->name }}" required></div>
        <div><label class="label" for="tz">Timezone</label><select class="input" id="tz" name="timezone">@foreach($timezones as $t)<option @selected($b->timezone === $t)>{{ $t }}</option>@endforeach</select></div>
        <p class="text-xs text-gray-500">Currency: PHP · One branch · Plan: {{ $b->planLimits()['label'] }} ({{ $b->planLimits()['products'] }} products, {{ $b->planLimits()['users'] }} users, {{ $b->planLimits()['active_offers'] }} active offers, {{ $b->planLimits()['ai_drafts'] }} AI drafts/month)</p>
        <button class="btn btn-primary">Save</button>
    </form>

    <form method="post" action="{{ route('app.settings.pickup') }}" class="card card-pad space-y-3">
        @csrf <h2 class="h2">Pickup policy</h2>
        <div><label class="label" for="pa">Pickup address</label><input class="input" id="pa" name="pickup_address" value="{{ $b->pickup_address }}" required></div>
        <div><label class="label" for="pi">Instructions (hours, landmarks, how to pay)</label><textarea class="input" id="pi" name="pickup_instructions" rows="3" required>{{ $b->pickup_instructions }}</textarea></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label" for="ph">Confirm requests within (hours)</label><input class="input" id="ph" type="number" name="pending_hours" value="{{ $b->pending_hours }}" min="1" max="168"></div>
            <div><label class="label" for="pd">Default pickup window (days)</label><input class="input" id="pd" type="number" name="pickup_days" value="{{ $b->pickup_days }}" min="1" max="30"></div>
        </div>
        <button class="btn btn-primary">Save</button>
    </form>

    <form method="post" action="{{ route('app.settings.pricing') }}" class="card card-pad space-y-3">
        @csrf <h2 class="h2">Pricing policy</h2>
        <p class="text-xs text-gray-500">Product defaults, not financial advice. Changes are recorded with your reason; offers that fall below the new floor are paused for review.</p>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label" for="mf">Margin floor (%)</label><input class="input" id="mf" name="margin_floor" type="number" step="0.01" min="0" max="90" value="{{ $b->margin_floor_bps / 100 }}"></div>
            <div><label class="label" for="pf">Payment fee (%)</label><input class="input" id="pf" name="payment_fee" type="number" step="0.01" min="0" max="20" value="{{ $b->payment_fee_bps / 100 }}"></div>
            <div><label class="label" for="pk">Packaging per bundle (₱)</label><input class="input" id="pk" name="packaging_cost" inputmode="decimal" value="{{ \App\Support\Money::input($b->packaging_cost) }}"></div>
            <div><label class="label" for="dd">Default suggestion discount (%)</label><input class="input" id="dd" name="default_discount" type="number" step="0.01" min="0" max="50" value="{{ $b->default_discount_bps / 100 }}"></div>
        </div>
        <div><label class="label" for="rs">Reason for change</label><input class="input" id="rs" name="reason" required minlength="5" maxlength="200"></div>
        <button class="btn btn-primary">Save policy</button>
    </form>

    <form method="post" action="{{ route('app.settings.data') }}" class="card card-pad space-y-3">
        @csrf <h2 class="h2">Data rules</h2>
        <div><label class="label" for="sc">All sales (including outside offers) recorded since</label><input class="input" id="sc" type="date" name="sales_capture_started_on" value="{{ $b->sales_capture_started_on?->format('Y-m-d') }}">
            <p class="mt-1 text-xs text-gray-500">Leave blank if external sales are not fully recorded — trend-based claims stay suppressed.</p></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label" for="sf">Stock freshness (hours)</label><input class="input" id="sf" type="number" name="stock_freshness_hours" value="{{ $b->stock_freshness_hours }}"></div>
            <div><label class="label" for="cr">Cost review after (days)</label><input class="input" id="cr" type="number" name="cost_review_days" value="{{ $b->cost_review_days }}"></div>
            <div><label class="label" for="sw">Slow-mover window (days)</label><input class="input" id="sw" type="number" name="slow_window_days" value="{{ $b->slow_window_days }}"></div>
            <div><label class="label" for="sm">Slow = at most (units sold)</label><input class="input" id="sm" type="number" name="slow_max_units" value="{{ $b->slow_max_units }}"></div>
        </div>
        <button class="btn btn-primary">Save</button>
    </form>

    <section class="card card-pad space-y-3">
        <h2 class="h2">Public requests</h2>
        <form method="post" action="{{ route('app.settings.intake') }}" class="flex flex-wrap items-center gap-3">
            @csrf
            <input type="hidden" name="accepting_orders" value="{{ $b->accepting_orders ? 0 : 1 }}">
            <span class="text-sm">{{ $b->accepting_orders ? 'Open — customers can submit requests.' : 'Paused — no new requests on any offer.' }}</span>
            <button class="btn {{ $b->accepting_orders ? 'btn-danger' : 'btn-primary' }}">{{ $b->accepting_orders ? 'Pause all requests' : 'Re-open requests' }}</button>
        </form>
        <p class="text-xs text-gray-500">Use during a stock discrepancy or incident. Existing orders are kept.</p>
    </section>

    <section class="card card-pad space-y-3">
        <h2 class="h2">Launch gate <span class="badge {{ $b->isLive() ? 'badge-green' : 'badge-indigo' }}">{{ $b->isLive() ? 'Live' : 'Test mode' }}</span></h2>
        <ul class="space-y-1 text-sm">@foreach($gate as $g)<li class="flex items-start gap-2"><span class="badge {{ $g['ok'] ? 'badge-green' : 'badge-gray' }}">{{ $g['ok'] ? 'Done' : 'Open' }}</span>{{ $g['label'] }}</li>@endforeach</ul>
        @if($b->isLive())
            <form method="post" action="{{ route('app.settings.live') }}">@csrf<input type="hidden" name="mode" value="test"><button class="btn">Return to test mode</button></form>
        @else
            <form method="post" action="{{ route('app.settings.live') }}" class="space-y-2">@csrf
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="ack" value="1" class="mt-1"> I will use real customer data only under the agreed data notice, retention and support hours.</label>
                <button class="btn btn-primary" @disabled(collect($gate)->contains(fn($g) => ! $g['ok']))>Activate live mode</button>
            </form>
        @endif
    </section>

    <section class="card card-pad space-y-3">
        <h2 class="h2">Support access</h2>
        @if($grant)
            <p class="text-sm">Platform support may view this business (read-only) until {{ $b->local($grant->expires_at) }}. Reason: {{ $grant->reason }}</p>
            <form method="post" action="{{ route('app.settings.support.revoke') }}">@csrf<button class="btn btn-danger">Revoke now</button></form>
        @else
            <p class="muted">Platform administrators cannot see your business content unless you grant time-limited access here. Every visit is logged.</p>
            <form method="post" action="{{ route('app.settings.support') }}" class="grid gap-2 sm:grid-cols-[1fr_6rem_auto] sm:items-end">@csrf
                <div><label class="label" for="sr">Reason</label><input class="input" id="sr" name="reason" required maxlength="200"></div>
                <div><label class="label" for="sh">Hours</label><input class="input" id="sh" type="number" name="hours" value="4" min="1" max="72"></div>
                <button class="btn">Grant</button>
            </form>
        @endif
    </section>

    <section class="card card-pad space-y-3">
        <h2 class="h2">Data export</h2>
        <div class="flex flex-wrap gap-2">
            <a class="btn" href="{{ route('app.export', 'all') }}">Full account export (JSON)</a>
            <a class="btn" href="{{ route('app.export', 'orders') }}">Orders CSV</a>
            <a class="btn" href="{{ route('app.export', 'products') }}">Products CSV</a>
        </div>
        <p class="text-xs text-gray-500">Exports contain customer contact details. Store them privately.</p>
    </section>

    <section class="card card-pad space-y-3 border-red-200 lg:col-span-2">
        <h2 class="h2 text-red-800">Close account</h2>
        @if($b->isClosing())
            <p class="text-sm">Closure requested {{ $b->local($b->closure_requested_at) }}. Data will be deleted after {{ $b->local($b->closure_requested_at->copy()->addDays(30)) }} unless you cancel. Finish open orders and export your data.</p>
            <form method="post" action="{{ route('app.settings.closure.cancel') }}">@csrf<button class="btn btn-primary">Cancel closure</button></form>
        @else
            <p class="muted">Stops new requests immediately and pauses offers. You keep access for 30 days to finish orders and export; then eligible data is deleted.</p>
            <form method="post" action="{{ route('app.settings.closure') }}" class="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end">@csrf
                <div><label class="label" for="cn">Type “{{ $b->name }}”</label><input class="input" id="cn" name="confirm_name" required></div>
                <div><label class="label" for="cp">Password</label><input class="input" id="cp" type="password" name="password" required autocomplete="current-password"></div>
                <button class="btn btn-danger">Request closure</button>
            </form>
        @endif
    </section>
</div>
@endsection
