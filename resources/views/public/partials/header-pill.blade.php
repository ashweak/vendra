{{-- Header: floating pill (Classic). Icons on phones, labels from lg. --}}
    <div class="sticky top-0 z-30 px-3 pt-3 max-sm:fixed max-sm:inset-x-0 max-sm:top-auto max-sm:bottom-0 max-sm:pt-0 max-sm:pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:px-5">
        <nav class="mx-auto flex max-w-6xl items-center gap-1 rounded-full border border-line bg-white/85 py-1.5 pr-1.5 pl-1.5 shadow-[0_8px_30px_-18px_rgba(23,22,18,.35)] backdrop-blur sm:gap-2 sm:py-2 sm:pr-2 sm:pl-2.5" aria-label="{{ __('Business') }}">
            <a href="{{ route('public.home', $business) }}" class="flex min-w-0 shrink-0 items-center gap-2.5">
                <x-biz-mark :business="$business" class="h-10 w-10 rounded-full text-sm" />
                <span class="sr-only truncate font-display text-[15px] font-bold sm:not-sr-only">{{ $business->name }}</span>
            </a>
            <div class="no-scrollbar flex min-w-0 flex-1 items-center gap-2 overflow-x-auto text-sm [justify-content:safe_center] sm:gap-3 lg:gap-1">
                @foreach ($links as [$label, $route, $icon])
                    @php $active = request()->routeIs($route); @endphp
                    <a href="{{ route($route, $business) }}" title="{{ $label }}" aria-label="{{ $label }}" @if($active) aria-current="page" @endif
                       @class(['flex h-10 w-10 shrink-0 items-center justify-center rounded-full whitespace-nowrap lg:h-9 lg:w-auto lg:px-4', 'bg-sun-soft font-semibold text-ink-900' => $active, 'text-ink-600 hover:bg-tile hover:text-ink-900' => ! $active])>
                        <x-icon :name="$icon" class="h-[18px] w-[18px] shrink-0 lg:hidden" /><span class="hidden lg:inline">{{ $label }}</span>
                    </a>
                @endforeach
            </div>
            @include('public.partials.lang-switch', ['class' => 'hidden sm:flex'])
            @if ($business->phone)
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $business->phone) }}" class="btn btn-primary btn-sm h-10 min-h-0 w-10 shrink-0 px-0 sm:w-auto sm:px-4" aria-label="{{ __('Call :phone', ['phone' => $business->phone]) }}"><x-icon name="phone" class="h-4 w-4" /><span class="hidden sm:inline">{{ $business->phone }}</span></a>
            @endif
        </nav>
    </div>
