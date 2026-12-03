@extends('control.layout')
@section('title', $business->name)
@section('content')
@php $sub = $business->subscription; $me = \App\Control\ControlContext::admin(); @endphp
<a href="{{ route('control.businesses') }}" class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1.5 text-sm font-medium hover:border-ink-300"><span aria-hidden="true">←</span> Businesses</a>
<div class="mt-4 flex flex-wrap items-center gap-3">
    <h1 class="h1 min-w-0 flex-1">{{ $business->name }}</h1>
    <span @class(['badge', 'badge-green' => $business->status === 'active', 'badge-amber' => $business->status === 'closing', 'bg-red-50 text-red-800' => $business->status === 'suspended'])>{{ ucfirst($business->status) }}</span>
</div>
<p class="mt-1 text-sm text-ink-600">/b/{{ $business->slug }} · {{ $business->category }} · since {{ $business->created_at->format('M j, Y') }} · {{ $team }} active team member(s)</p>

<div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
    @foreach ($counts as $label => $n)<div class="card py-3"><p class="text-xs text-ink-500">{{ $label }}</p><p class="font-display text-xl font-bold">{{ $n }}</p></div>@endforeach
</div>

<div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
    <section class="card text-sm">
        <h2 class="h2">Owner</h2>
        <p class="mt-2">{{ $owner?->name ?? 'No active owner' }}</p>
        <p class="text-ink-600">{{ $revealed['email'] ?? $ownerEmail }} · {{ $revealed['phone'] ?? $ownerPhone }}</p>
        @if (! $revealed && $me->can('reveal'))
            <form method="POST" action="{{ route('control.businesses.reveal', $business) }}" class="mt-2">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="eye" class="h-4 w-4" /> Reveal contact</button></form>
            <p class="hint">Needs a passkey tap; each reveal is logged.</p>
        @endif
        <h2 class="h2 mt-5">Support access</h2>
        @if ($grant)
            <p class="mt-2">Granted to {{ $grant->admin?->name }} until {{ $grant->expires_at->toDayDateTimeString() }} (UTC) — “{{ $grant->reason }}”.</p>
            @if ($grant->control_admin_id === $me->id)<a class="link mt-1 inline-block" href="{{ route('control.support.show', $grant) }}">Open under this grant</a>@endif
        @else
            <p class="mt-2 text-ink-600">No active grant. Business content stays private unless the owner grants access from their Settings.</p>
        @endif
    </section>

    <section class="card text-sm">
        <h2 class="h2">Status</h2>
        @foreach ($waiting as $w)
            <div class="mt-2 rounded-xl bg-sun-soft px-3 py-2">
                <p><strong>Waiting:</strong> {{ $w->summary }}</p>
                <p class="text-xs text-ink-600">Runs {{ $w->run_at->diffForHumans() }} · scheduled by {{ $w->admin?->name ?? '—' }}</p>
                @if ($me->can('business.status'))
                    <form method="POST" action="{{ route('control.security.pending.cancel', $w) }}" class="mt-1">@csrf<button class="btn btn-secondary btn-sm">Cancel</button></form>
                @endif
            </div>
        @endforeach
        @if ($me->can('business.status') && $waiting->isEmpty())
            <form method="POST" action="{{ route('control.businesses.status', $business) }}" class="mt-2 space-y-2" data-confirm="This change runs after {{ config('control.delay_minutes') }} minutes unless cancelled. Continue?">@csrf
                <label class="label" for="reason">Reason (the owner will see it)</label>
                <input id="reason" name="reason" class="input" maxlength="255" required>
                @if ($business->status === 'suspended')
                    <button name="to" value="active" class="btn btn-secondary btn-sm">Reactivate</button>
                @else
                    <button name="to" value="suspended" class="btn btn-danger btn-sm">Suspend</button>
                @endif
                <p class="hint">Waits {{ config('control.delay_minutes') }} minutes and emails an alert; needs a passkey tap.</p>
            </form>
        @elseif (! $me->can('business.status'))
            <p class="mt-2 text-ink-600">Only a Super admin can suspend or reactivate.</p>
        @endif
    </section>

    <section class="card text-sm">
        <h2 class="h2">Plan</h2>
        @if ($me->can('billing.manage'))
            <form method="POST" action="{{ route('control.businesses.plan', $business) }}" class="mt-3 space-y-3">@csrf @method('PUT')
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div><label class="label" for="plan_id">Plan</label><select id="plan_id" name="plan_id" class="input">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected(($sub?->plan_id ?? $plans->firstWhere('key', 'pro')?->id) === $p->id)>{{ $p->name }} ({{ $p->isFree() ? 'free' : peso($p->price_monthly_cents).'/mo' }})</option>@endforeach</select></div>
                    <div><label class="label" for="pcycle">Paid</label><select id="pcycle" name="billing_cycle" class="input">@foreach (['monthly' => 'Monthly', 'yearly' => 'Yearly'] as $v => $l)<option value="{{ $v }}" @selected(($sub?->billing_cycle ?? 'monthly') === $v)>{{ $l }}</option>@endforeach</select></div>
                    <div><label class="label" for="pstatus">Plan state</label><select id="pstatus" name="status" class="input">@foreach (['trial', 'active', 'past_due', 'cancelled'] as $s)<option value="{{ $s }}" @selected($sub?->status === $s)>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>@endforeach</select></div>
                    <div><label class="label" for="renews">Paid until</label><input id="renews" name="renews_on" type="date" class="input" value="{{ $sub?->renews_on?->toDateString() }}"></div>
                    <div><label class="label" for="trialend">Trial ends</label><input id="trialend" name="trial_ends_at" type="date" class="input" value="{{ $sub?->trial_ends_at?->toDateString() }}"></div>
                </div>
                <p class="hint">Limits come from the plan (edit plans in Billing). Payments are confirmed in Billing; this form is for corrections.</p>
                <div><label class="label" for="pnotes">Notes</label><textarea id="pnotes" name="notes" class="input" rows="2" maxlength="1000">{{ $sub?->notes }}</textarea></div>
                <button class="btn btn-primary btn-sm">Save plan</button>
            </form>
        @else
            <p class="mt-2">{{ $sub?->plan_name ?? 'No plan' }} · {{ str_replace('_', ' ', $sub?->status ?? '') }} · {{ $sub?->billing_cycle }} · {{ $sub?->ai_monthly_limit ?? '—' }} auto-replies · owner + {{ $sub?->staff_limit ?? '—' }} staff</p>
        @endif
    </section>

    <section class="card text-sm">
        <h2 class="h2">Fee payments</h2>
        @if ($me->can('billing.manage') && $sub)
            <form method="POST" action="{{ route('control.businesses.payment', $business) }}" class="mt-3 space-y-2">@csrf
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <div><label class="label" for="amount">Amount (₱)</label><input id="amount" name="amount" type="number" step="0.01" min="1" class="input" required></div>
                    <div><label class="label" for="ref">GCash / bank reference</label><input id="ref" name="reference" class="input" maxlength="120" required></div>
                </div>
                <label class="flex items-center gap-2"><input type="checkbox" name="verified" value="1" required> I checked the money arrived</label>
                <button class="btn btn-secondary btn-sm">Record payment</button>
            </form>
        @endif
        <ul class="mt-3 divide-y divide-line">
            @forelse ($sub?->payments?->sortByDesc('verified_at') ?? [] as $p)
                <li class="flex justify-between py-1.5"><span>{{ $p->verified_at?->format('M j, Y') }} · {{ $p->reference }}</span><span class="font-medium">{{ peso($p->amount_cents) }}</span></li>
            @empty
                <li class="py-1.5 text-ink-500">No payments recorded.</li>
            @endforelse
        </ul>
    </section>

    <section class="card text-sm lg:col-span-2">
        <h2 class="h2">Internal notes</h2>
        @if ($me->can('business.notes'))
            <form method="POST" action="{{ route('control.businesses.note', $business) }}" class="mt-3 flex flex-col gap-2 sm:flex-row">@csrf
                <label class="sr-only" for="note">New note</label><textarea id="note" name="body" class="input" rows="2" maxlength="2000" required placeholder="Only Control admins see notes"></textarea>
                <button class="btn btn-secondary btn-sm shrink-0 self-start whitespace-nowrap">Add note</button>
            </form>
        @endif
        <ul class="mt-3 divide-y divide-line">
            @forelse ($notes as $n)<li class="py-2"><p class="whitespace-pre-line">{{ $n->body }}</p><p class="text-xs text-ink-500">{{ $n->admin?->name ?? '—' }} · {{ $n->created_at->diffForHumans() }}</p></li>@empty<li class="py-2 text-ink-500">No notes.</li>@endforelse
        </ul>
    </section>
</div>
@endsection
