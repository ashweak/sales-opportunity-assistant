@php
    $cls = match($offer->status) { 'published' => 'badge-green', 'paused' => 'badge-amber', 'draft' => 'badge-gray', 'ended' => 'badge-gray', default => 'badge-gray' };
@endphp
<span class="badge {{ $cls }}">{{ ucfirst($offer->status) }}</span>
