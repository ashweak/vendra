{{-- Six boxes for a 6-digit authenticator code. Typing moves to the next box; pasting or the phone's
     code suggestion fills all six. On submit the boxes turn green one by one, then the form is sent. --}}
@props(['label' => '6-digit code from the app'])
@php $bad = $errors->has('code'); @endphp
<fieldset data-code-input class="min-w-0">
    <legend class="label">{{ $label }}</legend>
    <div @class(['mt-1 flex justify-between gap-2 sm:gap-3', 'code-shake' => $bad])>
        @for ($i = 0; $i < 6; $i++)
            <input name="digits[]" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6"
                   @if ($i === 0) autocomplete="one-time-code" autofocus @else autocomplete="off" @endif
                   aria-label="Digit {{ $i + 1 }} of 6" @if ($bad) aria-invalid="true" @endif
                   @class(['code-box h-14 w-full min-w-0 rounded-xl border bg-white text-center font-mono text-2xl font-semibold text-ink-900 focus:outline-none focus:ring-4 focus:ring-sun/40 sm:h-16',
                       'border-red-500' => $bad, 'border-line focus:border-ink-900' => ! $bad])>
        @endfor
    </div>
    <p class="hint mt-2" data-code-hint aria-live="polite">You can paste the whole code into the first box.</p>
</fieldset>
@once
    @push('scripts')<script src="{{ asset('js/code-input.js') }}?v={{ @filemtime(public_path('js/code-input.js')) }}" defer></script>@endpush
@endonce
