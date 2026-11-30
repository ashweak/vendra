@extends('control.auth.layout')
@section('title', $title)
@section('content')
<h1 class="h2">{{ $title }}</h1>
<p class="mt-2 text-sm text-ink-600">{{ $body }}</p>
<p class="mt-5 text-sm"><a class="link" href="{{ route('control.login') }}">Go to sign in</a></p>
@endsection
