@extends('layouts.app')
@section('title', 'Team')
@section('content')
<h1 class="h1 mb-1">Team</h1>
<p class="muted mb-5">Plan allows {{ $b->planLimits()['users'] }} users. Managers handle catalog, stock, drafts and orders; staff prepare and complete orders assigned to them. Only the owner publishes offers and changes the margin policy.</p>
<div class="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Name</th><th>Role</th><th></th></tr></thead>
            <tbody>
            @foreach($members as $m)
                <tr>
                    <td><span class="font-medium">{{ $m->user->name }}</span><br><span class="text-xs text-gray-500">{{ $m->user->email }}</span></td>
                    <td>
                        @if($m->role === 'owner')<span class="badge badge-indigo">Owner</span>
                        @else
                        <form method="post" action="{{ route('app.team.update', $m) }}" class="flex gap-2">@csrf @method('put')
                            <label class="sr-only" for="r{{ $m->id }}">Role</label>
                            <select class="input w-auto py-1" id="r{{ $m->id }}" name="role"><option value="manager" @selected($m->role === 'manager')>Manager</option><option value="staff" @selected($m->role === 'staff')>Staff</option></select>
                            <button class="btn btn-sm">Save</button></form>
                        @endif
                    </td>
                    <td class="text-right">@unless($m->role === 'owner')<form method="post" action="{{ route('app.team.destroy', $m) }}">@csrf @method('delete')<button class="btn btn-sm btn-danger">Remove</button></form>@endunless</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <form method="post" action="{{ route('app.team.store') }}" class="card card-pad space-y-3" data-once>
        @csrf
        <h2 class="h2">Add a team member</h2>
        <div><label class="label" for="n">Name</label><input class="input" id="n" name="name" required maxlength="100"></div>
        <div><label class="label" for="e">Email</label><input class="input" id="e" type="email" name="email" required></div>
        <div><label class="label" for="r">Role</label><select class="input" id="r" name="role"><option value="staff">Staff</option><option value="manager">Manager</option></select></div>
        <div><label class="label" for="p">Initial password</label><input class="input" id="p" type="password" name="password" autocomplete="new-password" aria-describedby="p-h"><p id="p-h" class="mt-1 text-xs text-gray-500">Needed for new accounts. Hand it over in person; they can enable two-step verification after signing in.</p></div>
        <button class="btn btn-primary">Add</button>
    </form>
</div>
@endsection
