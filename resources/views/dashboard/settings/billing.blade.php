@extends('layouts.settings')
@section('title', 'Plan & billing')
@section('heading', 'Settings')
@section('settings')
@php
    $tz = $currentBusiness->timezone;
    $state = $sub?->status;
    $ends = $state === 'trial' ? $sub->trial_ends_at : ($state === 'past_due' ? $sub->grace_ends_at : $sub?->renews_on);
    $pricedPlans = $plans->reject->isFree();
    $limitText = fn ($n, $word) => $n === null ? "All {$word}s" : $n.' '.$word.($n === 1 ? '' : 's');
@endphp
<h1 class="h1">Plan &amp; billing</h1>

<section class="card mt-4">
    <div class="flex flex-wrap items-start gap-3">
        <div class="min-w-0 flex-1">
            <p class="text-xs font-semibold tracking-wide text-ink-500 uppercase">Your plan</p>
            <p class="mt-1 font-display text-2xl font-bold">{{ $plan->name }}
                @if ($state === 'trial')<span class="badge badge-amber align-middle">Free trial</span>
                @elseif ($state === 'past_due')<span class="badge bg-red-50 text-red-800 align-middle">Renewal due</span>
                @else<span class="badge badge-green align-middle">Active</span>@endif
            </p>
            <p class="mt-1 text-sm text-ink-600">
                @if ($state === 'trial' && $ends) Your trial ends {{ local_time($ends, $tz) }}. Choose a plan below to keep these features.
                @elseif ($state === 'past_due' && $ends) Your plan ended. You keep {{ $plan->name }} until {{ local_time($ends, $tz) }}, then move to the free Libre plan — nothing is deleted.
                @elseif ($plan->isFree()) Free, with no end date. Upgrade any time.
                @elseif ($ends) Paid {{ $sub->billing_cycle === 'yearly' ? 'yearly' : 'monthly' }} · active until {{ $ends->format('M j, Y') }}. We remind you 7 days before.
                @endif
            </p>
        </div>
    </div>
    <dl class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
        <div class="rounded-xl bg-tile p-3"><dt class="text-ink-500">Team</dt><dd class="font-semibold">{{ $usage['staff'] }} of {{ $plan->staff_limit + 1 }} (owner + {{ $plan->staff_limit }})</dd></div>
        <div class="rounded-xl bg-tile p-3"><dt class="text-ink-500">Auto-replies this month</dt><dd class="font-semibold">{{ $usage['replies'] }} of {{ number_format($plan->ai_monthly_limit) }}</dd></div>
        <div class="rounded-xl bg-tile p-3"><dt class="text-ink-500">Modules</dt><dd class="font-semibold">{{ $limitText($plan->module_limit, 'module') }}</dd></div>
    </dl>
    @if ($paused)
        <p class="mt-3 rounded-xl bg-sun-soft px-4 py-3 text-sm">Paused by your plan (saved, not deleted): {{ collect($paused)->map(fn ($m) => config('vendra.modules.'.$m))->join(', ') }}. They come back when you upgrade.</p>
    @endif
</section>

<section class="mt-6" aria-labelledby="plans-title">
    <h2 id="plans-title" class="h2">Plans</h2>
    <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-3">
        @foreach ($plans as $p)
            @php $current = $p->id === $plan->id; @endphp
            <div @class(['card flex flex-col', 'ring-2 ring-ink-900' => $current])>
                <p class="font-display text-lg font-bold">{{ $p->name }} @if ($current)<span class="badge badge-gray align-middle">Current</span>@endif</p>
                <p class="text-sm text-ink-600">{{ $p->tagline }}</p>
                <p class="mt-3"><span class="font-display text-2xl font-bold">{{ $p->isFree() ? 'Free' : peso($p->price_monthly_cents) }}</span>@unless ($p->isFree())<span class="text-sm text-ink-500"> / month</span>@endunless</p>
                @unless ($p->isFree())<p class="text-xs text-ink-500">or {{ peso($p->price_yearly_cents) }} / year ({{ max(0, round(12 - $p->price_yearly_cents / max(1, $p->price_monthly_cents))) }} months free)</p>@endunless
                <ul class="mt-3 flex-1 space-y-1.5 text-sm">
                    <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-leaf" />Owner{{ $p->staff_limit ? ' + '.$p->staff_limit.' team member'.($p->staff_limit === 1 ? '' : 's') : ' only' }}</li>
                    <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-leaf" />{{ number_format($p->ai_monthly_limit) }} auto-replies a month</li>
                    <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-leaf" />{{ $p->module_limit === null ? 'Bookings, orders, quotes and service requests' : $limitText($p->module_limit, 'module').' (bookings, orders, quotes or requests)' }}</li>
                    @foreach (\App\Models\Plan::FEATURES as $key => $label)
                        @if ($p->has($key))<li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-leaf" />{{ $label }}</li>@endif
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</section>

<div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
    <section class="card" aria-labelledby="pay-title">
        <h2 id="pay-title" class="h2">Pay for a plan</h2>
        @if (empty($pay['gcash_number']) && empty($pay['bank']) && ! $hasQr)
            <p class="mt-2 text-sm text-ink-600">Payment details aren't set up yet. Please contact Vendra support.</p>
        @elseif ($pending)
            <p class="mt-2 rounded-xl bg-sun-soft px-4 py-3 text-sm">We're checking the payment you sent. You'll get a notification and an email when it's confirmed.</p>
        @else
            <ol class="mt-3 list-decimal space-y-1.5 pl-5 text-sm">
                <li>Send the amount for the plan you want
                    @if (! empty($pay['gcash_number'])) by GCash to <strong>{{ $pay['gcash_number'] }}</strong>@if (! empty($pay['gcash_name'])) ({{ $pay['gcash_name'] }})@endif @endif
                    @if (! empty($pay['bank'])) or by bank transfer: <strong>{{ $pay['bank'] }}</strong>@endif.
                </li>
                <li>Enter the reference number below. A screenshot helps us confirm faster.</li>
                <li>We confirm it (usually within a day) and your plan starts or extends automatically.</li>
            </ol>
            @if ($hasQr)<img src="{{ route('dashboard.settings.billing.qr') }}" alt="Vendra GCash QR code" class="mt-3 h-44 w-44 rounded-xl border border-line object-contain">@endif
            <form method="POST" action="{{ route('dashboard.settings.billing.pay') }}" enctype="multipart/form-data" class="mt-4 space-y-3">@csrf
                <fieldset>
                    <legend class="label">Plan and period</legend>
                    <div class="mt-1 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach ($pricedPlans as $p)
                            @foreach (['monthly' => 'month', 'yearly' => 'year'] as $cycle => $unit)
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line bg-white px-3 py-2 text-sm has-checked:border-ink-900">
                                    <input type="radio" name="choice" value="{{ $p->key }}:{{ $cycle }}" required @checked(old('choice', ($plan->isFree() || $state === 'trial' ? 'starter' : $plan->key).':'.($sub?->billing_cycle ?? 'monthly')) === $p->key.':'.$cycle)>
                                    <span><span class="font-semibold">{{ $p->name }}</span> · {{ peso($p->price($cycle)) }} / {{ $unit }}</span>
                                </label>
                            @endforeach
                        @endforeach
                    </div>
                </fieldset>
                <div><label class="label" for="reference">Reference number</label><input id="reference" name="reference" class="input" value="{{ old('reference') }}" required minlength="4" maxlength="120" placeholder="e.g. 1234 567 890123"></div>
                <div><label class="label" for="proof">Screenshot of the payment <span class="font-normal text-ink-500">(optional)</span></label><input id="proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp"><p class="hint">Hidden details (like location) are removed before saving.</p></div>
                <button class="btn btn-primary">Send for confirmation</button>
            </form>
        @endif
    </section>

    <section class="card text-sm">
        <h2 class="h2">Payment history</h2>
        <ul class="mt-3 divide-y divide-line">
            @foreach ($recorded as $r)
                <li class="py-2">
                    <p class="font-medium">Payment · {{ peso($r->amount_cents) }}</p>
                    <p class="text-xs text-ink-500">Ref {{ $r->reference }} · {{ local_time($r->verified_at ?? $r->created_at, $tz) }}</p>
                    <x-status value="confirmed" />
                </li>
            @endforeach
            @forelse ($submissions as $s)
                <li class="py-2">
                    <p class="font-medium">{{ $s->plan?->name }} · {{ $s->billing_cycle }} · {{ peso($s->amount_cents) }}</p>
                    <p class="text-xs text-ink-500">Ref {{ $s->reference }} · {{ local_time($s->created_at, $tz) }}</p>
                    <x-status :value="$s->status === 'approved' ? 'confirmed' : ($s->status === 'rejected' ? 'declined' : 'pending')" />
                    @if ($s->status === 'rejected' && $s->review_note)<p class="mt-1 text-xs text-red-800">{{ $s->review_note }}</p>@endif
                </li>
            @empty
                @if ($recorded->isEmpty())<li class="py-2 text-ink-500">No payments yet.</li>@endif
            @endforelse
        </ul>
        @if (! $plan->isFree())
            <form method="POST" action="{{ route('dashboard.settings.billing.libre') }}" class="mt-5 border-t border-line pt-4">@csrf
                <label class="flex items-start gap-2 text-xs text-ink-600"><input type="checkbox" name="confirm" value="1" required class="mt-0.5"> I want to move to the free Libre plan now (my data is kept).</label>
                <button class="btn btn-secondary btn-sm mt-2">Move to Libre</button>
            </form>
        @endif
    </section>
</div>
@endsection
