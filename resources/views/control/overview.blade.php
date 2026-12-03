@extends('control.layout')
@section('title', 'Overview')
@section('content')
<h1 class="h1">Overview</h1>
<p class="mt-1 text-sm text-ink-600">The whole Vendra platform at a glance.</p>

<div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
    @foreach ([
        ['Businesses', $total, ($byStatus['active'] ?? 0).' active · '.($byStatus['suspended'] ?? 0).' suspended'],
        ['New this week', $newThisWeek, 'sign-ups in the last 7 days'],
        ['Active in 30 days', $active30, 'had bookings, orders or chats'],
        ['Fees recorded', peso($revenueMonth), 'verified this month'],
    ] as [$label, $value, $sub])
        <div class="card"><p class="text-xs text-ink-500">{{ $label }}</p><p class="mt-1 font-display text-2xl font-bold">{{ $value }}</p><p class="mt-0.5 text-xs text-ink-500">{{ $sub }}</p></div>
    @endforeach
</div>

<div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
    <section class="card">
        <h2 class="h2">Needs attention</h2>
        <ul class="mt-3 divide-y divide-line text-sm">
            @php $items = [
                [$chainBroken, 'Audit log check failed — Control is read-only', 'control.security', true],
                [$waiting > 0, $waiting.' change(s) waiting to run', 'control.security', false],
                [$failedSignIns > 0, $failedSignIns.' failed Control sign-in(s) in 24 hours', 'control.security', $failedSignIns >= 3],
                [$failedJobs > 0, $failedJobs.' failed background job(s)', 'control.system', false],
                [$paymentsWaiting > 0, $paymentsWaiting.' payment(s) to confirm', 'control.billing', true],
                [$pastDue > 0, $pastDue.' business(es) in the 7-day grace period', 'control.billing', false],
                [$trialsEnding > 0, $trialsEnding.' trial(s) end within 7 days', 'control.businesses', false],
                [$probes > 0, $probes.' scanner hit(s) on decoy addresses in 24 hours', 'control.security', false],
            ]; $any = collect($items)->contains(fn ($i) => $i[0]); @endphp
            @foreach ($items as [$show, $text, $route, $urgent])
                @if ($show)
                    <li class="flex items-center gap-3 py-2.5"><x-icon :name="$urgent ? 'alert' : 'bell'" :class="'h-4 w-4 shrink-0 '.($urgent ? 'text-red-700' : 'text-ink-500')" /><a class="flex-1 hover:underline" href="{{ route($route) }}">{{ $text }}</a></li>
                @endif
            @endforeach
            @unless ($any)<li class="py-2.5 text-ink-500">Nothing needs attention right now.</li>@endunless
        </ul>
    </section>
    <section class="card text-sm">
        <h2 class="h2">Queue</h2>
        <p class="mt-2">{{ $jobs }} waiting · {{ $failedJobs }} failed</p>
        <h2 class="h2 mt-5">Newest businesses</h2>
        <ul class="mt-2 space-y-1.5">
            @forelse ($recent as $b)<li><a class="link" href="{{ route('control.businesses.show', $b) }}">{{ $b->name }}</a> <span class="text-xs text-ink-500">{{ $b->created_at->diffForHumans() }}</span></li>@empty<li class="text-ink-500">None yet.</li>@endforelse
        </ul>
    </section>
</div>

<section class="card mt-4">
    <h2 class="h2">Auto-assistant use this month</h2>
    @if ($usage->isEmpty())
        <p class="mt-2 text-sm text-ink-500">No auto-replies yet this month.</p>
    @else
        <div class="mt-2 overflow-x-auto"><table class="table">
            <thead><tr><th>Business</th><th class="text-right">Replies</th><th class="text-right">Plan limit</th><th class="text-right">Used</th></tr></thead>
            <tbody>@foreach ($usage as $u)
                @php $limit = $u->business?->subscription?->ai_monthly_limit; @endphp
                <tr><td>@if ($u->business)<a class="link" href="{{ route('control.businesses.show', $u->business) }}">{{ $u->business->name }}</a>@else — @endif</td><td class="text-right">{{ $u->requests }}</td><td class="text-right">{{ $limit ?? '—' }}</td><td class="text-right">{{ $limit ? round($u->requests / max(1, $limit) * 100).'%' : '—' }}</td></tr>
            @endforeach</tbody>
        </table></div>
    @endif
</section>
@endsection
