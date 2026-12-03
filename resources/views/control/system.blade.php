@extends('control.layout')
@section('title', 'System')
@section('content')
@php $me = \App\Control\ControlContext::admin(); @endphp
<h1 class="h1">System</h1>
<div class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-2">
    <section class="card text-sm">
        <h2 class="h2">Health checks</h2>
        <ul class="mt-3 divide-y divide-line">
            @foreach ($checks as [$label, $ok, $fix])
                <li class="flex gap-3 py-2"><x-icon :name="$ok ? 'check' : 'alert'" :class="'mt-0.5 h-4 w-4 shrink-0 '.($ok ? 'text-leaf' : 'text-red-700')" /><span class="flex-1"><span class="font-medium">{{ $label }}</span>@unless ($ok)<span class="block text-xs text-ink-600">{{ $fix }}</span>@endunless</span></li>
            @endforeach
        </ul>
    </section>
    <section class="card text-sm">
        <h2 class="h2">Backups</h2>
        @if ($backups)
            <ul class="mt-3 space-y-1 font-mono text-xs">@foreach ($backups as $b)<li>{{ basename($b) }}</li>@endforeach</ul>
        @else
            <p class="mt-2 text-ink-600">No backups found{{ config('control.demo') ? ' (the public demo resets itself instead)' : '' }}.</p>
        @endif
        <p class="hint">Encrypted nightly by <code>vendra:backup</code>. Restoring is done on the server with <code>vendra:restore</code>, never from the web.</p>
        <h2 class="h2 mt-5">Email</h2>
        <p class="mt-2">Sending through <strong>{{ config('mail.default') }}</strong> from {{ config('mail.from.address') }}.</p>
        @error('mail')<p class="mt-2 rounded-xl bg-red-50 px-3 py-2 text-red-800" role="alert">{{ $message }}</p>@enderror
        @if ($me->can('system.manage'))
            <form method="POST" action="{{ route('control.system.test-email') }}" class="mt-2">@csrf<button class="btn btn-secondary btn-sm">Send a test email</button></form>
            <p class="hint">Goes to {{ config('control.alert_email') ?: 'your Control email' }}.</p>
        @endif
        <h2 class="h2 mt-5">Messenger</h2>
        <p class="mt-2">{{ \App\Services\Messenger\MessengerClient::enabled() ? 'Turned on.' : 'Off: set FB_APP_SECRET and FB_VERIFY_TOKEN (see README → Messenger).' }}</p>
        <p class="hint">Webhook callback URL (subscribe to <code>messages</code>):</p>
        <p class="mt-1 break-all rounded-lg bg-tile px-3 py-2 font-mono text-xs">{{ route('webhooks.messenger') }}</p>
        <h2 class="h2 mt-5">Queue</h2>
        <p class="mt-2">{{ $jobs }} job(s) waiting.</p>
    </section>
</div>
<section class="card mt-4 text-sm">
    <h2 class="h2">Failed jobs</h2>
    <ul class="mt-3 divide-y divide-line">
        @forelse ($failed as $f)
            <li class="flex flex-wrap items-start gap-3 py-2">
                <div class="min-w-0 flex-1"><p class="font-medium">#{{ $f->id }} · {{ $f->queue }} · {{ \Illuminate\Support\Carbon::parse($f->failed_at)->diffForHumans() }}</p><p class="truncate text-xs text-ink-600">{{ \Illuminate\Support\Str::before($f->exception, "\n") }}</p></div>
                @if ($me->can('system.manage'))
                    <form method="POST" action="{{ route('control.system.retry', $f->id) }}">@csrf<button class="btn btn-secondary btn-sm">Retry</button></form>
                    <form method="POST" action="{{ route('control.system.forget', $f->id) }}" data-confirm="Remove this failed job for good?">@csrf<button class="btn btn-secondary btn-sm">Remove</button></form>
                @endif
            </li>
        @empty
            <li class="py-2 text-ink-500">No failed jobs.</li>
        @endforelse
    </ul>
</section>
@endsection
