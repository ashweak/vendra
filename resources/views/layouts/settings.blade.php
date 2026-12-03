{{-- Settings pages: a side menu (grouped) beside the page on large screens; a swipeable row of tabs on phones. --}}
@extends('layouts.dashboard')
@section('content')
@php
    $openGaps = \App\Http\Controllers\Dashboard\AssistantGapController::openCount($currentBusiness->id);
    $groups = [
        'Your business' => [['Profile', 'dashboard.settings.profile', 'home'], ['Appearance', 'dashboard.settings.appearance', 'spark'], ['Photos', 'dashboard.settings.photos', 'folder'], ['Hours', 'dashboard.settings.hours', 'clock']],
        'Customers & chat' => [['Modules & workflow', 'dashboard.settings.workflow', 'list'], ['Policies & FAQ', 'dashboard.settings.knowledge', 'doc'], ['Unanswered questions', 'dashboard.settings.unanswered', 'inbox'], ['Auto-assistant', 'dashboard.settings.assistant', 'chat'], ['Messenger', 'dashboard.settings.messenger', 'globe']],
        'Account' => [['Plan & billing', 'dashboard.settings.billing', 'tag'], ['Data & support', 'dashboard.settings.data', 'shield'], ['Setup checklist', 'dashboard.onboarding', 'check']],
    ];
@endphp
@if (! $currentMembership->can('settings.manage'))
    {{-- Staff who may only edit hours see the page without the settings menu. --}}
    @yield('settings')
@else
<div class="lg:grid lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-8">
    <nav aria-label="Settings" class="-mx-4 mb-6 overflow-x-auto px-4 sm:-mx-8 sm:px-8 lg:sticky lg:top-24 lg:mx-0 lg:mb-0 lg:self-start lg:overflow-visible lg:px-0">
        <div class="flex w-max gap-1 border-b border-line pb-2 lg:w-auto lg:flex-col lg:gap-5 lg:border-0 lg:pb-0">
            @foreach ($groups as $group => $items)
                <div class="flex gap-1 lg:flex-col lg:gap-0.5">
                    <p class="hidden px-3 pb-1 text-[11px] font-semibold tracking-wide text-ink-500 uppercase lg:block">{{ $group }}</p>
                    @foreach ($items as [$label, $route, $icon])
                        @php $on = request()->routeIs($route); @endphp
                        <a href="{{ route($route) }}" @if ($on) aria-current="page" @endif
                           @class(['flex shrink-0 items-center gap-2.5 rounded-xl px-3 py-2 text-sm whitespace-nowrap',
                               'bg-sun-soft font-semibold text-ink-900' => $on, 'text-ink-700 hover:bg-ink-50' => ! $on])>
                            <x-icon :name="$icon" class="hidden h-4 w-4 shrink-0 text-ink-500 lg:block" />
                            <span class="lg:flex-1">{{ $label }}</span>
                            @if ($route === 'dashboard.settings.unanswered' && $openGaps)<span class="rounded-full bg-sun px-1.5 text-xs font-semibold text-ink-900">{{ $openGaps }}<span class="sr-only"> open</span></span>@endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </div>
    </nav>
    <div class="min-w-0">
        @yield('settings')
    </div>
</div>
@endif
@endsection
