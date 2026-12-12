{{-- Vendra Control app shell: slim top bar, content, and the navigation bar fixed at the bottom of the screen. --}}
@php
    $me = \App\Control\ControlContext::admin();
    // Payments waiting for confirmation, shown as a number on the Billing button.
    $waitingPayments = $me?->can('billing.manage') ? \App\Models\PaymentSubmission::where('status', 'pending')->count() : 0;
    $nav = [
        ['Overview', 'control.overview', 'home', ['control.overview']],
        ['Businesses', 'control.businesses', 'store', ['control.businesses*']],
        ['Billing', 'control.billing', 'tag', ['control.billing*']],
        ['Users', 'control.users', 'users', ['control.users*']],
        ['Support', 'control.support', 'lifebuoy', ['control.support*']],
        ['System', 'control.system', 'server', ['control.system*']],
        ['Security', 'control.security', 'shield', ['control.security*', 'control.step-up', 'control.codes']],
    ];
    $moreActive = request()->routeIs('control.more', 'control.users*', 'control.support*', 'control.system*', 'control.security*', 'control.step-up', 'control.codes');
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-paper">
<head>@include('control.head')</head>
<body class="min-h-full font-sans text-ink-900 antialiased">
<header class="sticky top-0 z-30 border-b border-line bg-paper/95 backdrop-blur">
    <div class="mx-auto flex h-14 max-w-6xl items-center gap-3 px-4 sm:px-6">
        <a href="{{ route('control.overview') }}" class="flex min-w-0 items-center gap-2.5">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-ink-900 font-display text-sm font-bold text-sun" aria-hidden="true">V</span>
            <span class="truncate font-display text-base font-bold">Vendra Control</span>
        </a>
        <span class="flex-1"></span>
        @if ($me)
            <span class="hidden text-right text-xs leading-tight sm:block"><span class="block font-semibold text-ink-900">{{ $me->name }}</span><span class="text-ink-500">{{ $me->roleLabel() }}</span></span>
            <form method="POST" action="{{ route('control.logout') }}">@csrf
                <button class="flex h-9 items-center gap-1.5 rounded-full border border-line bg-white px-3 text-xs font-semibold hover:border-ink-300" aria-label="Sign out of Control"><x-icon name="logout" class="h-4 w-4" /><span class="hidden sm:inline">Sign out</span></button>
            </form>
        @endif
    </div>
</header>
@if ($me?->is_demo)
    <div class="bg-ink-900 px-4 py-2 text-center text-xs text-white" role="status">Public demo: read-only, with fictional data. Real admins sign in with a passkey.</div>
@endif
@if (config('control.lockdown'))
    <div class="bg-red-700 px-4 py-2 text-center text-xs font-semibold text-white" role="alert">Lockdown is on: sign-ins and changes are blocked.</div>
@elseif (\App\Control\Audit::chainBroken())
    <div class="bg-red-700 px-4 py-2 text-center text-xs font-semibold text-white" role="alert">The audit log check failed. Control is read-only until it passes (Security).</div>
@endif

<main class="mx-auto w-full max-w-6xl px-4 pt-6 pb-32 sm:px-6 sm:pt-8">
    <x-flash />
    @yield('content')
</main>

{{-- Bottom navigation: always on screen. Phones show three sections and "More". --}}
<nav aria-label="Control" class="pointer-events-none fixed inset-x-0 bottom-0 z-40 flex justify-center px-3 pb-3">
    <div class="pointer-events-auto flex items-center gap-1 rounded-full border border-line bg-white/95 p-1.5 shadow-[0_12px_30px_-12px_rgba(23,22,18,.35)] backdrop-blur">
        @foreach ($nav as $i => [$label, $route, $icon, $match])
            @php $on = request()->routeIs(...$match); @endphp
            <a href="{{ route($route) }}" @if ($on) aria-current="page" @endif
               @class(['flex-col items-center justify-center gap-0.5 rounded-full px-3 py-1.5 text-[11px] font-medium sm:px-4',
                   'flex' => $i < 3, 'hidden md:flex' => $i >= 3,
                   'bg-sun-soft text-ink-900 font-semibold' => $on, 'text-ink-600 hover:bg-tile hover:text-ink-900' => ! $on])>
                <span class="relative"><x-icon :name="$icon" class="h-5 w-5" />
                    @if ($route === 'control.billing' && $waitingPayments > 0)
                        <span class="absolute -top-1.5 -right-2.5 min-w-4 rounded-full bg-red-600 px-1 text-center text-[10px] leading-4 font-semibold text-white" aria-hidden="true">{{ $waitingPayments > 9 ? '9+' : $waitingPayments }}</span>
                    @endif
                </span><span>{{ $label }}@if ($route === 'control.billing' && $waitingPayments > 0)<span class="sr-only"> ({{ $waitingPayments }} to confirm)</span>@endif</span>
            </a>
        @endforeach
        <a href="{{ route('control.more') }}" @if ($moreActive) aria-current="page" @endif
           @class(['flex flex-col items-center justify-center gap-0.5 rounded-full px-3 py-1.5 text-[11px] font-medium md:hidden',
               'bg-sun-soft text-ink-900 font-semibold' => $moreActive, 'text-ink-600 hover:bg-tile' => ! $moreActive])>
            <x-icon name="dots" class="h-5 w-5" /><span>More</span>
        </a>
    </div>
</nav>
</body>
</html>
