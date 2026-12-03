@extends('control.layout')
@section('title', 'More')
@section('content')
<h1 class="h1">More</h1>
<ul class="mt-5 space-y-3">
    @foreach ([['Users', 'control.users', 'users', 'Every account across businesses'], ['Support', 'control.support', 'lifebuoy', 'Businesses that gave you access'], ['System', 'control.system', 'server', 'Health checks, jobs and backups'], ['Security', 'control.security', 'shield', 'Passkeys, sessions, audit log and alerts']] as [$label, $route, $icon, $sub])
        <li><a href="{{ route($route) }}" class="card flex items-center gap-4 hover:border-ink-300"><span class="flex h-10 w-10 items-center justify-center rounded-full bg-sun-soft"><x-icon :name="$icon" class="h-5 w-5" /></span><span class="flex-1"><span class="block font-semibold">{{ $label }}</span><span class="text-sm text-ink-500">{{ $sub }}</span></span><x-icon name="arrow" class="h-4 w-4 text-ink-500" /></a></li>
    @endforeach
</ul>
@endsection
