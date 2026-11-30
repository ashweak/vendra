{{-- Header: full-width bar with underlined tabs (Brochure, Panel). --}}
<header class="sticky top-0 z-30 border-b border-line bg-white/90 backdrop-blur max-sm:fixed max-sm:inset-x-0 max-sm:top-auto max-sm:bottom-0 max-sm:border-t max-sm:border-b-0 max-sm:pb-[env(safe-area-inset-bottom)]">
    <nav class="mx-auto flex h-16 max-w-6xl items-center gap-2 px-3 sm:gap-4 sm:px-8" aria-label="{{ __('Business') }}">
        <a href="{{ route('public.home', $business) }}" class="flex min-w-0 shrink-0 items-center gap-2.5">
            <x-biz-mark :business="$business" class="h-9 w-9 rounded-lg text-sm" />
            <span class="sr-only max-w-[14rem] truncate font-display text-base font-bold sm:not-sr-only">{{ $business->name }}</span>
        </a>
        <div class="no-scrollbar flex min-w-0 flex-1 items-center gap-1 overflow-x-auto [justify-content:safe_center] lg:ml-6 lg:justify-start lg:gap-2">
            @include('public.partials.nav-links', ['variant' => 'bar'])
        </div>
        @include('public.partials.lang-switch', ['class' => 'hidden sm:flex'])
        @include('public.partials.call-button', ['style' => 'btn-sun'])
    </nav>
</header>
