@extends('layouts.settings')
@section('title', 'Appearance')
@section('heading', 'Settings')
@section('settings')
<x-plan-note feature="custom_look" class="mb-4" />
@php
    $b = $currentBusiness;
    // Pre-select from a preview ("Use this look") when given, otherwise the saved choice.
    $qLayout = request()->query('layout');
    $qPalette = request()->query('palette');
    $selLayout = old('layout', is_string($qLayout) && isset($layouts[$qLayout]) ? $qLayout : \App\Support\Appearance::resolveLayout($b->layout));
    $selPalette = old('palette', is_string($qPalette) && isset($palettes[$qPalette]) ? $qPalette : \App\Support\Appearance::resolvePalette($b->palette));
@endphp
<form method="POST" action="{{ route('dashboard.settings.appearance') }}" class="max-w-5xl" id="appearance-form">
    @csrf @method('PUT')
    <p class="text-sm text-ink-600">Choose a page layout and a color palette — separately, in any combination. You can change both anytime; your menu, bookings and chat stay the same.</p>

    <fieldset class="mt-6">
        <legend class="h2">1. Layout</legend>
        <p class="mt-1 text-sm text-ink-600">The structure of your page, its header and footer, and its headline font. Shown here in your selected colors.</p>
        <div class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($layouts as $key => $l)
                <div class="relative">
                <button type="button" data-preview-layout="{{ $key }}" class="absolute top-3.5 left-3.5 z-10 flex h-9 w-9 items-center justify-center rounded-full bg-white/95 text-ink-800 shadow-sm ring-1 ring-line hover:bg-white hover:text-ink-900" aria-label="Preview {{ $l['name'].' layout' }}" title="Preview"><x-icon name="eye" class="h-[18px] w-[18px]" /></button>
                <label class="relative block h-full cursor-pointer rounded-[22px] border-2 border-line bg-white p-2 transition has-checked:border-ink-900 has-checked:shadow-[0_12px_30px_-18px_rgba(0,0,0,.45)]">
                    <input type="radio" name="layout" value="{{ $key }}" class="peer sr-only" @checked($selLayout === $key)>
                    <span data-thumb-palette>@include('dashboard.settings.layout-thumb', ['key' => $key, 'palette' => $selPalette])</span>
                    <span class="mt-3 block px-1 font-semibold">{{ $l['name'] }} @if ($key === \App\Support\Appearance::DEFAULT_LAYOUT)<span class="text-xs font-normal text-ink-500">(default)</span>@endif</span>
                    <span class="mt-1 block px-1 text-xs text-ink-600">{{ $l['description'] }}</span>
                    <span class="mt-1 mb-1 block px-1 text-[11px] text-ink-500">Headlines: {{ $l['font'] }}</span>
                    <span class="absolute -top-2.5 -right-2.5 hidden h-7 w-7 items-center justify-center rounded-full bg-ink-900 text-white ring-4 ring-paper peer-checked:flex"><x-icon name="check" class="h-4 w-4" /></span>
                </label>
                </div>
            @endforeach
        </div>
        <x-field-error name="layout" />
    </fieldset>

    <fieldset class="mt-10">
        <legend class="h2">2. Colors</legend>
        <p class="mt-1 text-sm text-ink-600">The color mood of your page. Every palette is checked for readable text.</p>
        <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
            @foreach ($palettes as $key => $p)
                <div class="relative">
                <button type="button" data-preview-palette="{{ $key }}" class="absolute top-3.5 left-3.5 z-10 flex h-9 w-9 items-center justify-center rounded-full bg-white/95 text-ink-800 shadow-sm ring-1 ring-line hover:bg-white hover:text-ink-900" aria-label="Preview {{ $p['name'].' colors' }}" title="Preview"><x-icon name="eye" class="h-[18px] w-[18px]" /></button>
                <label class="relative block h-full cursor-pointer rounded-[20px] border-2 border-line bg-white p-2 transition has-checked:border-ink-900 has-checked:shadow-[0_12px_30px_-18px_rgba(0,0,0,.45)]">
                    <input type="radio" name="palette" value="{{ $key }}" class="peer sr-only" @checked($selPalette === $key)>
                    <span data-palette="{{ $key }}" class="block overflow-hidden rounded-2xl border border-line bg-paper p-3" aria-hidden="true">
                        <span class="flex items-center justify-between"><span class="h-2 w-12 rounded-full bg-ink-800"></span><span class="h-3 w-3 rounded-full bg-sun"></span></span>
                        <span class="mt-2 block h-1.5 w-20 rounded-full bg-ink-300"></span>
                        <span class="mt-3 flex items-center gap-1.5"><span class="rounded-full bg-sun px-2 py-0.5 text-[10px] font-semibold text-ink-900">Book</span><span class="rounded-full bg-ink-900 px-2 py-0.5 text-[10px] font-semibold text-white">Call</span></span>
                        <span class="mt-3 grid grid-cols-3 gap-1"><span class="h-5 rounded-md bg-tile"></span><span class="h-5 rounded-md bg-sun-soft"></span><span class="h-5 rounded-md bg-white ring-1 ring-line"></span></span>
                    </span>
                    <span class="mt-2 flex items-center justify-between gap-2 px-1">
                        <span class="text-sm font-semibold">{{ $p['name'] }}</span>
                        <span class="flex gap-0.5">@foreach ($p['swatches'] as $c)<span class="h-3.5 w-3.5 rounded-full border border-black/10" style="background: {{ $c }}"></span>@endforeach</span>
                    </span>
                    <span class="mt-0.5 mb-1 block px-1 text-[11px] text-ink-600">{{ $p['description'] }}</span>
                    <span class="absolute -top-2.5 -right-2.5 hidden h-7 w-7 items-center justify-center rounded-full bg-ink-900 text-white ring-4 ring-paper peer-checked:flex"><x-icon name="check" class="h-4 w-4" /></span>
                </label>
                </div>
            @endforeach
        </div>
        <x-field-error name="palette" />
    </fieldset>

    <fieldset class="mt-10">
        <legend class="h2">Page language</legend>
        <p class="mt-1 text-sm text-ink-600">The language your customer page opens in. Visitors can switch between English and Filipino anytime, and the chat understands both (and Taglish).</p>
        <div class="mt-4 flex flex-wrap gap-3">
            @foreach (\App\Http\Middleware\PageLanguage::LANGUAGES as $code => $name)
                <label class="flex items-center gap-2 rounded-xl border border-line bg-white px-4 py-3 text-sm"><input type="radio" name="language" value="{{ $code }}" @checked(old('language', $b->setting('language', 'en')) === $code)> {{ $name }}</label>
            @endforeach
        </div>
        <x-field-error name="language" />
    </fieldset>

    <div class="sticky bottom-0 mt-8 flex flex-wrap items-center gap-3 border-t border-line bg-paper/95 py-4 backdrop-blur">
        <button class="btn btn-primary">Save appearance</button>
        <button type="button" data-preview-current class="btn btn-secondary inline-flex items-center gap-2"><x-icon name="eye" class="h-4 w-4" /> Preview selection</button>
        <a id="appearance-preview" href="{{ route('public.home', [$b, 'layout' => $selLayout, 'palette' => $selPalette]) }}" target="_blank" rel="noopener" class="link text-sm">Open in new tab ↗</a>
        <span class="text-xs text-ink-500">Your brand color ({{ $b->accent_color }}) and logo letter stay the same.</span>
    </div>
</form>

{{-- Preview window: the real customer page in a sandboxed frame (no scripts, no forms, links inert). Nothing is saved. --}}
<dialog id="preview-dialog" aria-labelledby="preview-title" class="m-auto h-[94dvh] max-h-none w-[min(1280px,96vw)] max-w-none overflow-hidden rounded-2xl bg-paper p-0 shadow-2xl backdrop:bg-ink-900/60">
    <div class="flex h-full flex-col">
        <div class="flex flex-wrap items-center gap-2 border-b border-line bg-white px-3 py-2 sm:gap-3 sm:px-4">
            <x-icon name="eye" class="h-5 w-5 shrink-0 text-ink-500" />
            <p id="preview-title" class="min-w-0 flex-1 truncate text-sm font-semibold">Preview</p>
            <div class="flex rounded-full border border-line p-0.5" role="group" aria-label="Preview width">
                <button type="button" data-width="full" aria-pressed="true" class="flex h-8 items-center gap-1.5 rounded-full px-3 text-xs font-medium aria-pressed:bg-ink-900 aria-pressed:text-white"><x-icon name="monitor" class="h-4 w-4" /><span class="hidden sm:inline">Desktop</span></button>
                <button type="button" data-width="tablet" aria-pressed="false" class="flex h-8 items-center gap-1.5 rounded-full px-3 text-xs font-medium aria-pressed:bg-ink-900 aria-pressed:text-white"><x-icon name="tablet" class="h-4 w-4" /><span class="hidden sm:inline">Tablet</span></button>
                <button type="button" data-width="phone" aria-pressed="false" class="flex h-8 items-center gap-1.5 rounded-full px-3 text-xs font-medium aria-pressed:bg-ink-900 aria-pressed:text-white"><x-icon name="mobile" class="h-4 w-4" /><span class="hidden sm:inline">Phone</span></button>
            </div>
            <button type="button" data-preview-use class="btn btn-primary hidden min-h-9 px-4 py-1.5 text-xs sm:inline-flex">Select this look</button>
            <button type="button" data-preview-close class="flex h-9 w-9 items-center justify-center rounded-full text-ink-700 hover:bg-ink-50" aria-label="Close preview" title="Close (Esc)"><x-icon name="x" class="h-5 w-5" /></button>
        </div>
        <div class="flex min-h-0 flex-1 justify-center overflow-hidden bg-ink-50 p-0 data-[width=phone]:p-4 data-[width=tablet]:p-4" id="preview-stage" data-width="full">
            <iframe id="preview-frame" title="Customer page preview" sandbox="allow-same-origin" loading="lazy" class="h-full w-full border-0 bg-white" data-phone-class="max-w-[390px] rounded-[28px] ring-8 ring-ink-900" data-tablet-class="max-w-[820px] rounded-[22px] ring-[10px] ring-ink-900"></iframe>
        </div>
    </div>
</dialog>
<script>
(() => {
    const form = document.getElementById('appearance-form');
    const preview = document.getElementById('appearance-preview');
    const base = @json(route('public.home', $b));
    function update() {
        const layout = form.querySelector('input[name=layout]:checked')?.value;
        const palette = form.querySelector('input[name=palette]:checked')?.value;
        if (!layout || !palette) return;
        preview.href = base + '?layout=' + encodeURIComponent(layout) + '&palette=' + encodeURIComponent(palette);
        // Show the layout sketches in the chosen colors.
        form.querySelectorAll('[data-thumb-palette] [data-palette]').forEach(el => el.setAttribute('data-palette', palette));
    }
    form.addEventListener('change', update);

    // Preview window.
    const names = {{ \Illuminate\Support\Js::from(['layouts' => collect($layouts)->map(fn ($l) => $l['name']), 'palettes' => collect($palettes)->map(fn ($p) => $p['name'])]) }};
    const dialog = document.getElementById('preview-dialog');
    const frame = document.getElementById('preview-frame');
    const stage = document.getElementById('preview-stage');
    const title = document.getElementById('preview-title');
    // Device frames: Phone 390px, Tablet 820px (iPad Air width), Desktop fills the window.
    const devices = { phone: frame.dataset.phoneClass.split(' '), tablet: frame.dataset.tabletClass.split(' ') };
    let shown = null;
    const checked = name => form.querySelector('input[name=' + name + ']:checked')?.value;
    function open(layout, palette) {
        shown = { layout, palette };
        title.textContent = names.layouts[layout] + ' layout · ' + names.palettes[palette] + ' colors';
        frame.src = base + '?frame=1&layout=' + encodeURIComponent(layout) + '&palette=' + encodeURIComponent(palette);
        if (!dialog.open) dialog.showModal();
    }
    function close() {
        dialog.close();
    }
    dialog.addEventListener('close', () => { frame.src = 'about:blank'; });
    // Click on the dimmed backdrop closes too.
    dialog.addEventListener('click', e => { if (e.target === dialog) close(); });
    dialog.querySelector('[data-preview-close]').addEventListener('click', close);
    dialog.querySelectorAll('[data-width]').forEach(btn => btn.addEventListener('click', () => {
        const size = btn.dataset.width;
        stage.dataset.width = size;
        Object.entries(devices).forEach(([name, classes]) => classes.forEach(c => frame.classList.remove(c)));
        (devices[size] || []).forEach(c => frame.classList.add(c));
        dialog.querySelectorAll('[data-width]').forEach(b => b.setAttribute('aria-pressed', String(b === btn)));
    }));
    dialog.querySelector('[data-preview-use]').addEventListener('click', () => {
        // Selects the previewed look in the form; the owner still presses Save.
        form.querySelector('input[name=layout][value="' + shown.layout + '"]').checked = true;
        form.querySelector('input[name=palette][value="' + shown.palette + '"]').checked = true;
        update();
        close();
    });
    form.querySelectorAll('[data-preview-layout]').forEach(btn => btn.addEventListener('click', () => open(btn.dataset.previewLayout, checked('palette'))));
    form.querySelectorAll('[data-preview-palette]').forEach(btn => btn.addEventListener('click', () => open(checked('layout'), btn.dataset.previewPalette)));
    form.querySelector('[data-preview-current]').addEventListener('click', () => open(checked('layout'), checked('palette')));
})();
</script>
@endsection
