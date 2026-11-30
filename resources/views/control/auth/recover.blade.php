@extends('control.auth.layout')
@section('title', 'Recover access')
@section('content')
@if ($ready)
    <h1 class="h2">Register a new passkey</h1>
    <p class="mt-1 text-sm text-ink-600">Your recovery is ready. Registering a new passkey signs out every other device and makes new recovery codes.</p>
    <div data-passkey data-mode="create" data-options="{{ route('control.recover.options') }}" data-submit="{{ route('control.recover.passkey') }}" class="mt-5">
        <button type="button" data-passkey-start class="btn btn-primary w-full"><x-icon name="key" class="h-4 w-4" /> Create passkey</button>
        <p data-passkey-error class="mt-3 hidden text-sm text-red-700" role="alert"></p>
    </div>
@else
    <h1 class="h2">Use a recovery code</h1>
    <p class="mt-1 text-sm text-ink-600">For safety, a recovery code unlocks after {{ config('control.recovery_wait_hours') }} hours, and we email you a link to cancel it if it wasn't you.</p>
    <form method="POST" action="{{ route('control.recover.submit') }}" class="mt-5 space-y-3">@csrf
        <div><label class="label" for="email">Email</label><input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required autocomplete="username"></div>
        <div><label class="label" for="code">Recovery code</label><input id="code" name="code" class="input font-mono uppercase" placeholder="ABCDE-FGHJK" required autocomplete="off"></div>
        <button class="btn btn-primary w-full">Continue</button>
    </form>
@endif
<p class="mt-4 text-center text-sm"><a class="link" href="{{ route('control.login') }}">Back to sign in</a></p>
@endsection
