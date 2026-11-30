@extends('control.layout')
@section('title', 'Businesses')
@section('content')
<h1 class="h1">Businesses</h1>
<form method="GET" class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_10rem_10rem_auto]" role="search">
    <label class="sr-only" for="q">Search</label><input id="q" name="q" class="input" value="{{ $filters['q'] ?? '' }}" placeholder="Name or address (slug)">
    <label class="sr-only" for="status">Status</label>
    <select id="status" name="status" class="input"><option value="">Any status</option>@foreach (['active', 'suspended', 'closing'] as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
    <label class="sr-only" for="plan">Plan</label>
    <select id="plan" name="plan" class="input"><option value="">Any plan state</option>@foreach (['trial', 'active', 'past_due', 'cancelled'] as $s)<option value="{{ $s }}" @selected(($filters['plan'] ?? '') === $s)>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>@endforeach</select>
    <button class="btn btn-secondary">Filter</button>
</form>
<div class="card mt-4 overflow-x-auto p-0">
    <table class="table">
        <thead><tr><th>Business</th><th>Status</th><th>Plan</th><th class="text-right">Team</th><th class="text-right">Customers</th><th>Since</th></tr></thead>
        <tbody>
            @forelse ($businesses as $b)
                <tr>
                    <td><a class="link" href="{{ route('control.businesses.show', $b) }}">{{ $b->name }}</a><span class="block text-xs text-ink-500">/b/{{ $b->slug }}</span></td>
                    <td><span @class(['badge', 'badge-green' => $b->status === 'active', 'badge-amber' => $b->status === 'closing', 'bg-red-50 text-red-800' => $b->status === 'suspended'])>{{ ucfirst($b->status) }}</span></td>
                    <td>{{ $b->subscription?->plan_name ?? '—' }}<span class="block text-xs text-ink-500">{{ str_replace('_', ' ', $b->subscription?->status ?? '') }}</span></td>
                    <td class="text-right">{{ $b->memberships_count }}</td>
                    <td class="text-right">{{ $b->customers_count }}</td>
                    <td class="whitespace-nowrap">{{ $b->created_at->format('M j, Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-ink-500">No businesses match.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $businesses->links() }}</div>
@endsection
