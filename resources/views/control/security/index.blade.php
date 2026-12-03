@extends('control.layout')
@section('title', 'Security')
@section('content')
<h1 class="h1">Security</h1>
@if ($chainBroken)
    <p class="mt-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">The last audit log check failed. Open the audit log and run the check again; Control stays read-only until it passes.</p>
@endif

<div class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-2">
    <section class="card text-sm">
        <h2 class="h2">Your passkeys</h2>
        <ul class="mt-3 divide-y divide-line">
            @forelse ($passkeys as $p)
                <li class="flex items-center gap-3 py-2">
                    <x-icon name="key" class="h-4 w-4 shrink-0 text-ink-500" />
                    <span class="min-w-0 flex-1"><span class="font-medium">{{ $p->name }}</span><span class="block text-xs text-ink-500">Added {{ $p->created_at->format('M j, Y') }} · last used {{ $p->last_used_at?->diffForHumans() ?? 'never' }}</span></span>
                    @if ($passkeys->count() > 1)
                        <form method="POST" action="{{ route('control.security.passkeys.remove', $p) }}" data-confirm="Remove the passkey “{{ $p->name }}”?">@csrf @method('DELETE')<button class="btn btn-secondary btn-sm">Remove</button></form>
                    @endif
                </li>
            @empty
                <li class="py-2 text-ink-500">{{ $admin->is_demo ? 'The demo viewer has no passkeys.' : 'No passkeys.' }}</li>
            @endforelse
        </ul>
        @unless ($admin->is_demo)
            <div data-passkey data-mode="create" data-options="{{ route('control.security.passkeys.options') }}" data-submit="{{ route('control.security.passkeys.add') }}" class="mt-3">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <label class="sr-only" for="pk-name">Name for the new passkey</label><input id="pk-name" data-passkey-name class="input min-w-0 flex-1" maxlength="80" placeholder="e.g. Windows Hello">
                    <button type="button" data-passkey-start class="btn btn-secondary btn-sm shrink-0 whitespace-nowrap">Add a passkey</button>
                </div>
                <p data-passkey-error class="mt-2 hidden text-sm text-red-700" role="alert"></p>
            </div>
            <p class="hint">Keep at least two (for example your phone and a laptop or security key), so losing one never locks you out.</p>
            <div class="mt-4 flex items-center gap-3 border-t border-line pt-3">
                <span class="flex-1">{{ $codesLeft }} unused recovery code(s)</span>
                <form method="POST" action="{{ route('control.security.codes') }}" data-confirm="Make 10 new recovery codes? The old ones stop working.">@csrf<button class="btn btn-secondary btn-sm">New codes</button></form>
            </div>
        @endunless
    </section>

    <section class="card text-sm">
        <h2 class="h2">Signed-in sessions</h2>
        <ul class="mt-3 divide-y divide-line">
            @foreach ($sessions as $s)
                <li class="flex items-center gap-3 py-2">
                    <span class="min-w-0 flex-1"><span class="font-medium">{{ $s->admin?->name }}</span>@if ($s->id === \App\Control\ControlContext::session()?->id) <span class="badge badge-amber">This device</span>@endif
                        <span class="block truncate text-xs text-ink-500">{{ $s->ip }} · {{ \Illuminate\Support\Str::limit($s->user_agent, 60) }} · active {{ $s->last_seen_at->diffForHumans() }}</span></span>
                    @unless ($admin->is_demo)<form method="POST" action="{{ route('control.security.sessions.end', $s) }}">@csrf<button class="btn btn-secondary btn-sm">End</button></form>@endunless
                </li>
            @endforeach
        </ul>
        <p class="hint">Sessions end after {{ config('control.idle_minutes') }} minutes idle or {{ config('control.absolute_hours') }} hours in total, and if the browser changes.</p>
    </section>

    <section class="card text-sm lg:col-span-2">
        <h2 class="h2">Waiting changes</h2>
        <ul class="mt-3 divide-y divide-line">
            @forelse ($waiting as $w)
                <li class="flex flex-wrap items-center gap-3 py-2">
                    <span class="min-w-0 flex-1"><span class="font-medium">{{ $w->summary }}</span><span class="block text-xs text-ink-500">Runs {{ $w->run_at->diffForHumans() }} ({{ $w->run_at->toDayDateTimeString() }} UTC) · by {{ $w->admin?->name ?? '—' }}</span></span>
                    @if (! $admin->is_demo && ($w->control_admin_id === $admin->id || $admin->can('admins.manage')))
                        <form method="POST" action="{{ route('control.security.pending.cancel', $w) }}">@csrf<button class="btn btn-secondary btn-sm">Cancel</button></form>
                    @endif
                </li>
            @empty
                <li class="py-2 text-ink-500">Nothing is waiting.</li>
            @endforelse
        </ul>
        @if ($recentDone->isNotEmpty())
            <p class="mt-3 text-xs font-semibold text-ink-500 uppercase">Recent</p>
            <ul class="mt-1 space-y-1 text-xs text-ink-600">@foreach ($recentDone as $d)<li>{{ $d->summary }} — {{ $d->state() === 'cancelled' ? 'cancelled' : ($d->result ?? 'done') }}</li>@endforeach</ul>
        @endif
    </section>

    <section class="card text-sm">
        <h2 class="h2">Failed sign-ins (7 days)</h2>
        <ul class="mt-3 divide-y divide-line">
            @forelse ($attempts as $a)<li class="py-1.5"><span class="font-medium">{{ $a->ip }}</span> <span class="text-xs text-ink-500">{{ \Illuminate\Support\Carbon::parse($a->created_at)->diffForHumans() }} · {{ $a->reason }}</span></li>@empty<li class="py-1.5 text-ink-500">None.</li>@endforelse
        </ul>
    </section>

    <section class="card text-sm">
        <h2 class="h2">Scanner probes (24 hours)</h2>
        <p class="mt-1 text-xs text-ink-500">Hits on decoy addresses like /admin or /wp-login.php. An address with {{ $blockAfter }}+ hits a day is refused by Control.</p>
        <ul class="mt-3 divide-y divide-line">
            @forelse ($probeIps as $p)<li class="flex justify-between py-1.5"><span>{{ $p->ip }} @if ($p->hits >= $blockAfter)<span class="badge bg-red-50 text-red-800">Blocked</span>@endif</span><span class="text-ink-600">{{ $p->hits }} hit(s)</span></li>@empty<li class="py-1.5 text-ink-500">None.</li>@endforelse
        </ul>
        @if ($probePaths->isNotEmpty())<p class="mt-2 text-xs text-ink-500">Most tried: @foreach ($probePaths as $pp){{ $pp->path }} ({{ $pp->hits }})@if (! $loop->last), @endif @endforeach</p>@endif
    </section>

    <section class="card text-sm">
        <h2 class="h2">Audit log</h2>
        <p class="mt-1 text-ink-600">Every Control action, in a hash chain: editing or deleting any row breaks the check.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            <a href="{{ route('control.security.audit') }}" class="btn btn-secondary btn-sm">Open audit log</a>
            @unless ($admin->is_demo)<form method="POST" action="{{ route('control.security.verify') }}">@csrf<button class="btn btn-secondary btn-sm">Check it now</button></form>@endunless
        </div>
    </section>

    @if ($admin->can('admins.manage'))
        <section class="card text-sm">
            <h2 class="h2">Control admins</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach ($admins as $a)
                    <li class="py-2">
                        <p class="font-medium">{{ $a->name }} <span class="text-xs font-normal text-ink-500">{{ $a->email }}</span></p>
                        <p class="text-xs text-ink-500">{{ $a->roleLabel() }} · @if ($a->locked_at) removed @elseif (! $a->active_at) waiting to be added @else last sign-in {{ $a->last_login_at?->diffForHumans() ?? 'never' }} @endif</p>
                        @if ($a->active_at && ! $a->locked_at)
                            <div class="mt-1.5 flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('control.security.admins.role', $a) }}" class="flex gap-2">@csrf
                                    <label class="sr-only" for="role-{{ $a->id }}">Role for {{ $a->name }}</label>
                                    <select id="role-{{ $a->id }}" name="role" class="input h-9 py-1 text-xs">@foreach (\App\Models\Control\Admin::ROLES as $k => $l)<option value="{{ $k }}" @selected($a->role === $k)>{{ $l }}</option>@endforeach</select>
                                    <button class="btn btn-secondary btn-sm">Change</button>
                                </form>
                                <form method="POST" action="{{ route('control.security.admins.remove', $a) }}" data-confirm="Remove {{ $a->name }} from Control? It runs after {{ config('control.admin_change_hours') }} hours unless cancelled.">@csrf<button class="btn btn-danger btn-sm">Remove</button></form>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('control.security.admins.add') }}" class="mt-4 space-y-2 border-t border-line pt-4">@csrf
                <p class="font-medium">Add an admin</p>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <div><label class="label" for="na-name">Name</label><input id="na-name" name="name" class="input" maxlength="80" required></div>
                    <div><label class="label" for="na-email">Email</label><input id="na-email" name="email" type="email" class="input" maxlength="255" required></div>
                </div>
                <label class="label" for="na-role">Role</label>
                <select id="na-role" name="role" class="input">@foreach (\App\Models\Control\Admin::ROLES as $k => $l)<option value="{{ $k }}" @selected($k === 'support')>{{ $l }}</option>@endforeach</select>
                <button class="btn btn-secondary btn-sm">Add after {{ config('control.admin_change_hours') }} hours</button>
                <p class="hint">After the wait, they get a one-time passkey link by email and you get an alert.</p>
            </form>
        </section>
    @endif
</div>
@endsection
