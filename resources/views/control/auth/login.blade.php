@extends('control.auth.layout')
@section('title', 'Sign in')
@section('content')
<h1 class="h2">Sign in</h1>
@if ($lockdown)
    <p class="mt-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900">Control is locked down. Sign-ins are turned off until CONTROL_LOCKDOWN is removed on the server.</p>
@else
    <p class="mt-1 text-sm text-ink-600">Use the passkey on your phone, computer or security key. You'll confirm with your fingerprint, face or device PIN.</p>
    <div data-passkey data-mode="get" data-options="{{ route('control.login.options') }}" data-submit="{{ route('control.login.verify') }}" class="mt-5">
        <button type="button" data-passkey-start class="btn btn-primary w-full"><x-icon name="key" class="h-4 w-4" /> Sign in with a passkey</button>
        <p data-passkey-error class="mt-3 hidden text-sm text-red-700" role="alert"></p>
    </div>
    <p class="mt-4 text-center text-sm"><a class="link" href="{{ route('control.recover') }}">Lost your passkeys? Use a recovery code</a></p>
    @if ($demo)
        <form method="POST" action="{{ route('control.demo') }}" class="mt-5 border-t border-line pt-5">@csrf
            <button class="btn btn-secondary w-full">View the demo (read-only)</button>
            <p class="hint text-center">Fictional data. The demo viewer can't change anything.</p>
        </form>
    @endif
@endif
<noscript><p class="mt-4 text-sm text-red-700">Passkeys need JavaScript turned on.</p></noscript>
@endsection
