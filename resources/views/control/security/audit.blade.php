@extends('control.layout')
@section('title', 'Audit log')
@section('content')
<a href="{{ route('control.security') }}" class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1.5 text-sm font-medium hover:border-ink-300"><span aria-hidden="true">←</span> Security</a>
<h1 class="h1 mt-4">Audit log</h1>
<p class="mt-1 text-sm text-ink-600">Newest first. Each row's fingerprint covers the row and the one before it.</p>
<form method="GET" class="mt-4 flex gap-2" role="search"><label class="sr-only" for="q">Filter by action</label><input id="q" name="q" class="input" value="{{ $q }}" placeholder="Filter by action, e.g. user. or auth.signed_in"><button class="btn btn-secondary">Filter</button></form>
<div class="card mt-4 overflow-x-auto p-0">
    <table class="table">
        <thead><tr><th>When (UTC)</th><th>Who</th><th>Action</th><th>On</th><th>Details</th><th>Fingerprint</th></tr></thead>
        <tbody>
            @forelse ($entries as $e)
                <tr>
                    <td class="whitespace-nowrap">{{ $e->created_at->format('M j, H:i:s') }}</td>
                    <td>{{ $e->admin_name ?? 'system' }}<span class="block text-xs text-ink-500">{{ $e->ip }}</span></td>
                    <td class="font-mono text-xs">{{ $e->action }}</td>
                    <td class="text-xs">{{ $e->subject_type }}{{ $e->subject_id ? ' #'.$e->subject_id : '' }}</td>
                    <td class="max-w-[22rem] text-xs break-words text-ink-600">{{ $e->details ? \Illuminate\Support\Str::limit(json_encode($e->details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 160) : '' }}</td>
                    <td class="font-mono text-xs text-ink-500">{{ substr($e->hash, 0, 10) }}…</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-ink-500">No entries.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $entries->links() }}</div>
@endsection
