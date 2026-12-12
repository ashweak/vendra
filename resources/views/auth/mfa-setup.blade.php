@extends('layouts.guest')
@section('title', 'Set up two-factor authentication')
@push('scripts')
<script src="{{ asset('js/qrcode.js') }}?v={{ @filemtime(public_path('js/qrcode.js')) }}" defer></script>
<script src="{{ asset('js/mfa-qr.js') }}?v={{ @filemtime(public_path('js/mfa-qr.js')) }}" defer></script>
@endpush
@section('content')
<h1 class="font-display text-3xl font-bold tracking-tight">Turn on two-factor authentication</h1>
<p class="mt-2 text-sm text-ink-600">Owners and platform admins must use an authenticator app (Google Authenticator, Microsoft Authenticator, Aegis, 2FAS…).</p>

<div class="mt-5 flex flex-col items-center gap-5 sm:flex-row sm:items-start">
    <div data-otpauth="{{ $uri }}" aria-busy="true" class="flex h-44 w-44 shrink-0 items-center justify-center rounded-2xl border border-line bg-white p-2 text-center text-xs text-ink-500">
        <noscript>Turn on JavaScript to see the QR code, or use the key below.</noscript>
    </div>
    <ol class="list-decimal space-y-2 pl-5 text-sm">
        <li>In your app, tap <strong>+</strong> → <strong>Scan a QR code</strong>, and scan this code.</li>
        <li>It adds <strong>Vendra</strong> ({{ auth()->user()->email }}).</li>
        <li>Type the newest 6-digit code it shows below.</li>
    </ol>
</div>
<p class="mt-3 text-xs text-ink-500">Added Vendra before? Delete the older Vendra entries in your app first, so you don't use an old code.</p>

<details class="mt-3 rounded-xl border border-line bg-white px-3.5 py-2.5 text-sm">
    <summary class="cursor-pointer font-medium">Can't scan? Enter the key instead</summary>
    <ol class="mt-2 list-decimal space-y-1.5 pl-5">
        <li>In your app, choose <strong>Enter a setup key</strong>.</li>
        <li>Account: <span class="font-mono break-all">{{ auth()->user()->email }}</span>, type <strong>Time-based</strong>.</li>
        <li>Key: <span class="font-mono break-all rounded bg-ink-100 px-1.5 py-0.5 select-all">{{ trim(chunk_split($secret, 4, ' ')) }}</span>
            <button type="button" class="link ml-1 text-xs" data-copy-key="{{ $secret }}" hidden>Copy key</button></li>
    </ol>
</details>

<form method="POST" action="{{ route('mfa.setup') }}" class="mt-6 space-y-4">
    @csrf
    <x-code-input />
    <button type="submit" class="btn btn-primary w-full">Verify and turn on</button>
</form>
<form method="POST" action="{{ route('logout') }}" class="mt-3 text-center">@csrf<button class="link text-sm">Sign out</button></form>
@endsection
