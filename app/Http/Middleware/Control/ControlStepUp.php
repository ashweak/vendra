<?php

namespace App\Http\Middleware\Control;

use App\Control\ControlContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Risky actions need a passkey tap within the last 5 minutes, even in a signed-in session. */
class ControlStepUp
{
    public function handle(Request $request, Closure $next): Response
    {
        if (ControlContext::session()?->isSteppedUp()) {
            return $next($request);
        }
        $back = $request->isMethodSafe() ? $request->fullUrl() : url()->previous();
        $request->session()->put('control.step_up_return', $back);

        return $request->expectsJson()
            ? response()->json(['message' => 'Confirm with your passkey first.', 'step_up' => route('control.step-up')], 403)
            : redirect()->route('control.step-up')->with('status', 'Confirm it\'s you with your passkey, then try again.');
    }
}
