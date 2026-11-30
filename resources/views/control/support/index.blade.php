@extends('control.layout')
@section('title', 'Support')
@section('content')
<h1 class="h1">Support access</h1>
<p class="mt-1 text-sm text-ink-600">Owners grant access from their Settings → Data, support & plan, choosing a person and 1 hour to 3 days. While it's active they see a banner, and every page you open is logged.</p>
<ul class="mt-5 space-y-3">
    @forelse ($grants as $g)
        <li class="card flex flex-wrap items-center gap-3 text-sm">
            <div class="min-w-0 flex-1">
                <p class="font-semibold">{{ $g->business?->name }}</p>
                <p class="text-ink-600">“{{ $g->reason }}” · for {{ $g->admin?->name ?? '—' }}</p>
                <p class="text-xs text-ink-500">@if ($g->isActive()) Active until {{ $g->expires_at->toDayDateTimeString() }} (UTC) @elseif ($g->revoked_at) Revoked {{ $g->revoked_at->diffForHumans() }} @else Ended {{ $g->expires_at->diffForHumans() }} @endif</p>
            </div>
            @if ($g->isActive() && $g->control_admin_id === \App\Control\ControlContext::admin()->id)
                <a class="btn btn-primary btn-sm" href="{{ route('control.support.show', $g) }}">Open</a>
            @endif
        </li>
    @empty
        <li class="card text-sm text-ink-500">No support grants yet.</li>
    @endforelse
</ul>
@endsection
