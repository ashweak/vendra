@extends('layouts.settings')
@section('title', 'Messenger')
@section('heading', 'Settings')
@section('settings')
<x-plan-note feature="messenger" class="mb-4" />
<div class="max-w-2xl">
    <p class="text-sm text-ink-600">Connect your Facebook Page and its Messenger chats come into the same inbox as your website chat: the auto-assistant answers, prepares drafts customers confirm with a button, and hands off to your team. Staff replies from Vendra are sent back to Messenger.</p>

    @if (! $enabled)
        <div class="card mt-5">
            <h2 class="h2">Not available yet</h2>
            <p class="mt-2 text-sm text-ink-600">Connecting Facebook Messenger isn’t available yet. We’ll let you know when it is.</p>
        </div>
    @elseif ($b->messengerConnected())
        <div class="card mt-5">
            <h2 class="h2">Connected</h2>
            <p class="mt-2 text-sm text-ink-600">Facebook Page ID <strong>{{ $b->messenger_page_id }}</strong>. Facebook only allows replies within 24 hours of the customer’s last message; Vendra tells you if a reply couldn’t be delivered.</p>
            <form method="POST" action="{{ route('dashboard.settings.messenger.disconnect') }}" class="mt-4">@csrf<button class="btn btn-secondary btn-sm" onclick="return confirm('Disconnect Messenger?')">Disconnect</button></form>
        </div>
    @else
        <ol class="card mt-5 list-decimal space-y-2 pl-9 text-sm text-ink-700">
            <li>In Meta for Developers, open the app → <strong>Messenger API Settings</strong> → <strong>Generate access tokens</strong>, and connect your Page.</li>
            <li>Click <strong>Generate</strong> next to the Page and copy the token (it starts with “EAA”).</li>
            <li>Paste it below. Vendra finds the Page from the token, checks it with Facebook and turns on message delivery. The token is stored encrypted.</li>
        </ol>
        <form method="POST" action="{{ route('dashboard.settings.messenger') }}" class="card mt-4 space-y-3">
            @csrf
            <div><label class="label" for="token">Page access token</label><input id="token" name="token" type="password" class="input" autocomplete="off" required><x-field-error name="token" /></div>
            <button class="btn btn-primary">Connect Messenger</button>
        </form>
    @endif

</div>
@endsection
