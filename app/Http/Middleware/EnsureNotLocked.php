<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** An account locked from Vendra Control is signed out on its next request and can't sign back in. */
class EnsureNotLocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->locked_at) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account is locked. Contact Vendra support.']);
        }

        return $next($request);
    }
}
