@extends('control.layout')
@section('title', 'Support · '.$business->name)
@section('content')
<a href="{{ route('control.support') }}" class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1.5 text-sm font-medium hover:border-ink-300"><span aria-hidden="true">←</span> Support</a>
<div class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900" role="status">You're viewing {{ $business->name }} under the owner's grant until {{ $grant->expires_at->toDayDateTimeString() }} (UTC). This view is logged and the owner can see it. Read-only.</div>
<h1 class="h1 mt-4">{{ $business->name }}</h1>
<p class="mt-1 text-sm text-ink-600">Reason given: “{{ $grant->reason }}”</p>
<section class="card mt-4">
    <h2 class="h2">Recent conversations</h2>
    <div class="mt-2 overflow-x-auto"><table class="table">
        <thead><tr><th>#</th><th>State</th><th>Customer</th><th>Summary</th><th>Last activity</th></tr></thead>
        <tbody>
            @forelse ($conversations as $c)
                <tr><td>{{ $c->id }}</td><td>{{ str_replace('_', ' ', $c->state) }}</td><td>{{ $mask($c->customer) }}</td><td>{{ \Illuminate\Support\Str::limit($c->handoff_summary ?? '—', 90) }}</td><td class="whitespace-nowrap">{{ $c->last_activity_at?->diffForHumans() }}</td></tr>
            @empty
                <tr><td colspan="5" class="text-ink-500">No conversations.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@endsection
