@extends('control.layout')
@section('title', 'Billing')
@section('content')
@php
    $me = \App\Control\ControlContext::admin();
    $canBill = $me->can('billing.manage');
    $canPlans = $me->can('plans.manage');
    $tally = fn ($planId, $status = null) => $counts->where('plan_id', $planId)->when($status, fn ($c) => $c->where('status', $status))->sum('n');
@endphp
<h1 class="h1">Billing</h1>
<p class="mt-1 text-sm text-ink-600">Owners pay by GCash or bank and send the reference. Check that the money arrived, then confirm. Confirming starts or extends their plan.</p>
@error('payment')<p class="mt-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror

<section class="mt-5" aria-labelledby="queue-title">
    <h2 id="queue-title" class="h2">To confirm <span class="badge badge-gray align-middle">{{ $pending->count() }}</span></h2>
    <div class="mt-3 grid grid-cols-1 gap-4 lg:grid-cols-2">
        @forelse ($pending as $s)
            <article class="card text-sm">
                <div class="flex flex-wrap items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold"><a class="hover:underline" href="{{ route('control.businesses.show', $s->business) }}">{{ $s->business->name }}</a></p>
                        <p class="text-ink-600">{{ $s->plan->name }} · {{ $s->billing_cycle }} · <strong>{{ peso($s->amount_cents) }}</strong></p>
                        <p class="text-ink-600">Reference <span class="font-mono">{{ $s->reference }}</span></p>
                        <p class="text-xs text-ink-500">Sent by {{ $s->submitter?->name ?? 'owner' }} · {{ $s->created_at->timezone('Asia/Manila')->format('M j, g:i A') }}</p>
                    </div>
                    @if ($s->hasProof() && $canBill)
                        <a href="{{ route('control.billing.proof', $s) }}" target="_blank" rel="noopener" class="shrink-0"><img src="{{ route('control.billing.proof', $s) }}" alt="Payment screenshot from {{ $s->business->name }}" class="h-24 w-24 rounded-lg border border-line object-cover"></a>
                    @endif
                </div>
                @if ($canBill)
                    <div class="mt-3 flex flex-wrap items-start gap-2 border-t border-line pt-3">
                        <form method="POST" action="{{ route('control.billing.approve', $s) }}">@csrf<button class="btn btn-primary btn-sm">Money arrived — confirm</button></form>
                        <form method="POST" action="{{ route('control.billing.reject', $s) }}" class="flex min-w-0 flex-1 flex-wrap gap-2">@csrf
                            <label class="sr-only" for="reason-{{ $s->id }}">Reason</label>
                            <input id="reason-{{ $s->id }}" name="reason" class="input min-w-0 flex-1 py-1.5 text-sm" required minlength="5" maxlength="255" placeholder="Why (the owner sees this)">
                            <button class="btn btn-secondary btn-sm">Reject</button>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            <p class="card text-sm text-ink-500">No payments waiting.</p>
        @endforelse
    </div>
</section>

<div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
    <section class="card text-sm" aria-labelledby="recent-title">
        <h2 id="recent-title" class="h2">Recently reviewed</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full min-w-[34rem] text-left">
                <thead class="text-xs text-ink-500"><tr><th class="py-1.5 pr-3 font-medium">Business</th><th class="pr-3 font-medium">Plan</th><th class="pr-3 font-medium">Amount</th><th class="pr-3 font-medium">Result</th><th class="font-medium">By</th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($reviewed as $s)
                        <tr><td class="py-2 pr-3">{{ $s->business?->name }}</td><td class="pr-3">{{ $s->plan?->name }} · {{ $s->billing_cycle }}</td><td class="pr-3">{{ peso($s->amount_cents) }}</td>
                            <td class="pr-3"><x-status :value="$s->status === 'approved' ? 'confirmed' : 'declined'" :label="$s->status === 'approved' ? 'Confirmed' : 'Rejected'" /></td>
                            <td class="text-ink-500">{{ $s->reviewer?->name ?? '—' }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="py-2 text-ink-500">Nothing yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card text-sm" aria-labelledby="paydetails-title">
        <h2 id="paydetails-title" class="h2">How owners pay you</h2>
        @if ($canBill)
            <form method="POST" action="{{ route('control.billing.settings') }}" enctype="multipart/form-data" class="mt-3 space-y-3">@csrf
                <div><label class="label" for="gcash_number">GCash number</label><input id="gcash_number" name="gcash_number" class="input" inputmode="tel" maxlength="20" value="{{ $pay['gcash_number'] ?? '' }}" placeholder="09XX XXX XXXX"></div>
                <div><label class="label" for="gcash_name">GCash account name</label><input id="gcash_name" name="gcash_name" class="input" maxlength="80" value="{{ $pay['gcash_name'] ?? '' }}"></div>
                <div><label class="label" for="bank">Bank transfer <span class="font-normal text-ink-500">(optional)</span></label><input id="bank" name="bank" class="input" maxlength="160" value="{{ $pay['bank'] ?? '' }}" placeholder="Bank · account name · number"></div>
                <div><label class="label" for="qr">GCash QR picture</label><input id="qr" name="qr" type="file" accept="image/jpeg,image/png,image/webp">
                    @if ($hasQr)<label class="mt-2 flex items-center gap-2 text-xs"><input type="checkbox" name="remove_qr" value="1"> Remove the current QR</label>@endif
                </div>
                <button class="btn btn-primary btn-sm">Save payment details</button>
                <p class="hint">Needs a passkey tap. Owners see these on their Plan &amp; billing page.</p>
            </form>
        @else
            <p class="mt-2 text-ink-600">{{ ($pay['gcash_number'] ?? '') ? 'GCash '.$pay['gcash_number'] : 'Not set up yet.' }}</p>
        @endif
    </section>
</div>

<section class="mt-6" aria-labelledby="plans-title">
    <h2 id="plans-title" class="h2">Plans</h2>
    <p class="mt-1 text-sm text-ink-600">Limit and feature changes apply to every business on that plan right away. Price changes apply to the next payment.</p>
    <div class="mt-3 grid grid-cols-1 gap-4 lg:grid-cols-3">
        @foreach ($plans as $p)
            <article class="card text-sm">
                <p class="font-display text-lg font-bold">{{ $p->name }}</p>
                <p class="text-xs text-ink-500">{{ $tally($p->id) }} business(es) · {{ $tally($p->id, 'trial') }} on trial · {{ $tally($p->id, 'past_due') }} in grace</p>
                @if ($canPlans)
                    <form method="POST" action="{{ route('control.billing.plan', $p) }}" class="mt-3 space-y-3">@csrf @method('PUT')
                        <div class="grid grid-cols-2 gap-3">
                            <div class="col-span-2"><label class="label" for="pn-{{ $p->id }}">Name</label><input id="pn-{{ $p->id }}" name="name" class="input" value="{{ $p->name }}" required maxlength="60"></div>
                            <div class="col-span-2"><label class="label" for="pt-{{ $p->id }}">Tagline</label><input id="pt-{{ $p->id }}" name="tagline" class="input" value="{{ $p->tagline }}" maxlength="160"></div>
                            <div><label class="label" for="pm-{{ $p->id }}">₱ / month</label><input id="pm-{{ $p->id }}" name="price_monthly" type="number" step="0.01" min="0" class="input" value="{{ $p->price_monthly_cents / 100 }}" required @readonly($p->key === 'libre')></div>
                            <div><label class="label" for="py-{{ $p->id }}">₱ / year</label><input id="py-{{ $p->id }}" name="price_yearly" type="number" step="0.01" min="0" class="input" value="{{ $p->price_yearly_cents / 100 }}" required @readonly($p->key === 'libre')></div>
                            <div><label class="label" for="ps-{{ $p->id }}">Staff besides owner</label><input id="ps-{{ $p->id }}" name="staff_limit" type="number" min="0" class="input" value="{{ $p->staff_limit }}" required></div>
                            <div><label class="label" for="pa-{{ $p->id }}">Auto-replies / month</label><input id="pa-{{ $p->id }}" name="ai_monthly_limit" type="number" min="0" class="input" value="{{ $p->ai_monthly_limit }}" required></div>
                            <div class="col-span-2"><label class="label" for="pl-{{ $p->id }}">Modules allowed</label><select id="pl-{{ $p->id }}" name="module_limit" class="input"><option value="">All</option>@foreach ([1, 2, 3] as $n)<option value="{{ $n }}" @selected($p->module_limit === $n)>{{ $n }}</option>@endforeach</select></div>
                        </div>
                        <fieldset><legend class="label">Features</legend>
                            <div class="mt-1 space-y-1">
                                @foreach (\App\Models\Plan::FEATURES as $key => $label)
                                    <label class="flex items-center gap-2"><input type="checkbox" name="features[]" value="{{ $key }}" @checked($p->has($key))> {{ $label }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                        <button class="btn btn-secondary btn-sm">Save {{ $p->name }}</button>
                    </form>
                @else
                    <p class="mt-2">{{ $p->isFree() ? 'Free' : peso($p->price_monthly_cents).'/month' }} · owner + {{ $p->staff_limit }} · {{ number_format($p->ai_monthly_limit) }} auto-replies</p>
                @endif
            </article>
        @endforeach
    </div>
</section>
@endsection
