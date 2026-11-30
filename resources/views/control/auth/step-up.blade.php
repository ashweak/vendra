@extends('control.layout')
@section('title', 'Confirm it\'s you')
@section('content')
<div class="mx-auto max-w-md card">
    <h1 class="h2">Confirm it's you</h1>
    <p class="mt-1 text-sm text-ink-600">This action changes something important. Tap your passkey to continue; it stays unlocked for {{ config('control.step_up_minutes') }} minutes.</p>
    <div data-passkey data-mode="get" data-options="{{ route('control.step-up.options') }}" data-submit="{{ route('control.step-up.verify') }}" class="mt-5">
        <button type="button" data-passkey-start class="btn btn-primary w-full"><x-icon name="key" class="h-4 w-4" /> Confirm with passkey</button>
        <p data-passkey-error class="mt-3 hidden text-sm text-red-700" role="alert"></p>
    </div>
</div>
@endsection
