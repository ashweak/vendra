@extends('control.auth.layout')
@section('title', 'Register your passkey')
@section('content')
<h1 class="h2">Welcome, {{ $enrolment->admin->name }}</h1>
<p class="mt-1 text-sm text-ink-600">Register a passkey on this device. It's how you'll sign in — there is no password. This link works once and expires {{ $enrolment->expires_at->diffForHumans() }}.</p>
<div data-passkey data-mode="create" data-options="{{ route('control.enrol.options', $token) }}" data-submit="{{ route('control.enrol.store', $token) }}" class="mt-5 space-y-3">
    <div><label class="label" for="pk-name">Name this passkey</label><input id="pk-name" data-passkey-name class="input" maxlength="80" placeholder="My phone"></div>
    <button type="button" data-passkey-start class="btn btn-primary w-full"><x-icon name="key" class="h-4 w-4" /> Create passkey</button>
    <p data-passkey-error class="hidden text-sm text-red-700" role="alert"></p>
</div>
@endsection
