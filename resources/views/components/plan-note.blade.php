{{-- Shown where a feature isn't in the business's plan: what it is part of, and where to upgrade. --}}
@props(['feature'])
@php $biz = app(\App\Support\CurrentBusiness::class)->business; @endphp
@if ($biz && ! $biz->hasFeature($feature))
    @php $in = \App\Models\Plan::orderBy('sort')->get()->filter->has($feature)->pluck('name')->join(' and '); @endphp
    <p {{ $attributes->merge(['class' => 'rounded-xl bg-sun-soft px-4 py-3 text-sm']) }}>
        <strong>{{ \App\Models\Plan::FEATURES[$feature] ?? 'This feature' }}</strong> — included in {{ $in ?: 'a higher plan' }}. You're on {{ $biz->plan()->name }}.
        <a href="{{ route('dashboard.settings.billing') }}" class="font-semibold underline underline-offset-2">See plans</a>
    </p>
@endif
