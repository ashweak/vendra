{{-- Shared <head> for Vendra Control: no inline script or style (its CSP forbids both). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="#fbfaf6">
<title>@yield('title', 'Control') · Vendra Control</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><path d='M16 3a13 13 0 0 1 13 13 13 13 0 0 1-13 13H5.5a1.5 1.5 0 0 1-1.2-2.4L6.6 24A13 13 0 0 1 16 3z' fill='%23171612'/><path d='M10.5 12.5l5.5 8 5.5-8' fill='none' stroke='%23ffc83d' stroke-width='2.6' stroke-linecap='round' stroke-linejoin='round'/></svg>">
<link rel="stylesheet" href="{{ asset('css/vendra.css') }}?v={{ @filemtime(public_path('css/vendra.css')) }}">
<script src="{{ asset('js/control.js') }}?v={{ @filemtime(public_path('js/control.js')) }}" defer></script>
