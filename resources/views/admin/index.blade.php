@extends('layouts.guest')
@section('title', 'Platform admin')
@section('width', 'max-w-6xl')
@section('content')
<div class="mb-4 flex items-center justify-between">
    <h1 class="h1">Platform administration</h1>
    <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-sm">Sign out</button></form>
</div>
<p class="muted mb-4">Account health and limits only. Business content requires an owner-granted, time-limited support permission; every entry is logged.</p>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Business</th><th>Status</th><th>Plan</th><th class="text-right">Users</th><th class="text-right">Products</th><th class="text-right">Live offers</th><th class="text-right">Orders 30d</th><th class="text-right">AI this month</th><th>Support</th></tr></thead>
        <tbody>
        @foreach($rows as $r)
            <tr>
                <td class="font-medium">{{ $r['b']->name }}<br><span class="text-xs text-gray-500">#{{ $r['b']->id }} · {{ $r['b']->mode }}</span></td>
                <td>{{ $r['b']->status }}{{ $r['b']->accepting_orders ? '' : ' · intake paused' }}</td>
                <td><form method="post" action="{{ route('admin.plan', $r['b']) }}" class="flex gap-1">@csrf
                    <select name="plan" class="input w-auto py-1 text-xs" aria-label="Plan">@foreach(config('plans') as $k => $p)<option value="{{ $k }}" @selected($r['b']->plan === $k)>{{ $p['label'] }}</option>@endforeach</select>
                    <button class="btn btn-sm">Set</button></form></td>
                <td class="text-right">{{ $r['members'] }}</td><td class="text-right">{{ $r['products'] }}</td><td class="text-right">{{ $r['live_offers'] }}</td>
                <td class="text-right">{{ $r['orders_30d'] }}</td><td class="text-right">{{ $r['ai_month'] }}</td>
                <td>@if($r['grant'])<form method="post" action="{{ route('admin.support', $r['b']) }}">@csrf<button class="btn btn-sm">Enter (until {{ $r['grant']->expires_at->format('M j H:i') }})</button></form>@else<span class="text-xs text-gray-500">No grant</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
