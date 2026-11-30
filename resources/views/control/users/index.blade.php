@extends('control.layout')
@section('title', 'Users')
@section('content')
@php $me = \App\Control\ControlContext::admin(); @endphp
<h1 class="h1">Users</h1>
<p class="mt-1 text-sm text-ink-600">Owner and staff accounts across every business. Emails stay hidden until revealed; every action needs a passkey tap and a reason.</p>
<form method="GET" class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_12rem_auto]" role="search">
    <label class="sr-only" for="q">Search</label><input id="q" name="q" class="input" value="{{ $filters['q'] ?? '' }}" placeholder="Name or email">
    <label class="sr-only" for="state">Show</label>
    <select id="state" name="state" class="input"><option value="">Everyone</option><option value="locked" @selected(($filters['state'] ?? '') === 'locked')>Locked</option><option value="no-mfa" @selected(($filters['state'] ?? '') === 'no-mfa')>Without two-step sign-in</option></select>
    <button class="btn btn-secondary">Filter</button>
</form>
<ul class="mt-4 space-y-3">
    @forelse ($users as $u)
        @php $shown = session('control.revealed_user.'.$u->id); @endphp
        <li class="card text-sm">
            <div class="flex flex-wrap items-start gap-3">
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">{{ $u->name }} @if ($u->locked_at)<span class="badge bg-red-50 text-red-800">Locked</span>@endif @if ($u->disabled_at)<span class="badge badge-gray">Disabled</span>@endif</p>
                    <p class="text-ink-600">{{ $shown ?: $mask($u->email) }} · two-step sign-in {{ $u->mfa_enabled_at ? 'on' : 'off' }}</p>
                    <p class="mt-1 text-xs text-ink-500">@forelse ($u->memberships as $m){{ $m->business?->name }} ({{ $m->role }})@if (! $loop->last), @endif @empty No active business @endforelse</p>
                </div>
                @if (! $shown && $me->can('reveal'))
                    <form method="POST" action="{{ route('control.users.reveal', $u) }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="eye" class="h-4 w-4" /> Reveal</button></form>
                @endif
            </div>
            @if ($me->can('users.lock'))
                <details class="mt-3 border-t border-line pt-3">
                    <summary class="cursor-pointer text-sm font-medium">Account actions</summary>
                    <form method="POST" action="{{ route('control.users.sign-out', $u) }}" class="mt-3 space-y-2" data-confirm="This affects {{ $u->name }}'s account right away. Continue?">@csrf
                        <label class="label" for="reason-{{ $u->id }}">Reason (logged)</label>
                        <input id="reason-{{ $u->id }}" name="reason" class="input" minlength="5" maxlength="255" required>
                        <div class="flex flex-wrap gap-2">
                            @if ($u->locked_at)
                                @if ($me->can('users.manage'))<button formaction="{{ route('control.users.unlock', $u) }}" class="btn btn-secondary btn-sm">Unlock</button>@endif
                            @else
                                <button formaction="{{ route('control.users.lock', $u) }}" class="btn btn-danger btn-sm">Lock account</button>
                            @endif
                            <button formaction="{{ route('control.users.sign-out', $u) }}" class="btn btn-secondary btn-sm">Sign out everywhere</button>
                            @if ($me->can('users.manage') && $u->mfa_enabled_at)<button formaction="{{ route('control.users.reset-mfa', $u) }}" class="btn btn-secondary btn-sm">Reset two-step sign-in</button>@endif
                        </div>
                        <p class="hint">Reset two-step sign-in only after confirming who you're talking to (for example, call back the number on file).</p>
                    </form>
                </details>
            @endif
        </li>
    @empty
        <li class="card text-sm text-ink-500">No users match.</li>
    @endforelse
</ul>
<div class="mt-4">{{ $users->links() }}</div>
@endsection
