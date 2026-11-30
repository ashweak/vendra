{{-- Signed-out Control pages: one centered card, no navigation. --}}
<!DOCTYPE html>
<html lang="en" class="h-full bg-paper">
<head>@include('control.head')</head>
<body class="min-h-full font-sans text-ink-900 antialiased">
<main class="mx-auto flex min-h-dvh w-full max-w-md flex-col justify-center px-4 py-10">
    <div class="mb-6 flex items-center gap-2.5">
        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-ink-900 font-display font-bold text-sun" aria-hidden="true">V</span>
        <span class="font-display text-lg font-bold">Vendra Control</span>
    </div>
    <div class="card">
        <x-flash />
        @yield('content')
    </div>
    <p class="mt-6 text-center text-xs text-ink-500">Only Vendra's own administrators can sign in here. Every attempt is logged.</p>
</main>
</body>
</html>
