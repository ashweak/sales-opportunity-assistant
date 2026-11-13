@extends('layouts.app')
@section('title', 'Activity log')
@section('content')
<a href="{{ route('app.settings') }}" class="text-sm text-indigo-700 underline">← Settings</a>
<h1 class="h1 mb-4 mt-2">Activity log</h1>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Subject</th><th>Details</th></tr></thead>
        <tbody>
        @foreach($logs as $l)
            <tr>
                <td class="whitespace-nowrap">{{ $b->local($l->created_at, 'M j g:i A') }}</td>
                <td>{{ $l->user?->name ?? 'Customer / system' }}</td>
                <td><code class="text-xs">{{ $l->action }}</code></td>
                <td class="text-gray-600">{{ $l->subject_type }}{{ $l->subject_id ? ' #'.$l->subject_id : '' }}</td>
                <td class="max-w-xs truncate text-xs text-gray-600" title="{{ json_encode($l->details) }}">{{ $l->details ? \Illuminate\Support\Str::limit(json_encode($l->details), 90) : '' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $logs->links() }}</div>
@endsection
