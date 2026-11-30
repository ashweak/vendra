@extends('control.auth.layout')
@section('title', 'Recovery codes')
@section('content')
<h1 class="h2">Save your recovery codes</h1>
<p class="mt-1 text-sm text-ink-600">If you lose every passkey, one code (plus a 24-hour wait) lets you register a new one. Each works once. Write them down or print this page and keep it offline. They won't be shown again.</p>
<ol class="mt-4 grid grid-cols-2 gap-2 font-mono text-sm" aria-label="Recovery codes">
    @foreach ($codes as $c)<li class="rounded-lg bg-tile px-3 py-2 text-center tracking-wider">{{ $c }}</li>@endforeach
</ol>
<a href="{{ route('control.overview') }}" class="btn btn-primary mt-5 w-full">I've saved them</a>
@endsection
