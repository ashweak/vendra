<?php

namespace App\Http\Middleware\Control;

use App\Control\ControlContext;
use App\Control\PendingActions;
use App\Models\Control\ControlSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A Control page needs a live Control session: not ended, used in the last 15 minutes, under 8 hours
 * old, from the same browser, for an admin who is active and not locked.
 */
class ControlAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        $sid = $request->session()->get('control.sid');
        $s = $sid ? ControlSession::with('admin')->find($sid) : null;
        $ok = $s && $s->isLive() && $s->admin && $s->admin->isUsable()
            && hash_equals((string) $s->user_agent, mb_substr((string) $request->userAgent(), 0, 255))
            && (! $s->admin->is_demo || config('control.demo'));

        if (! $ok) {
            if ($s && $s->ended_at === null) {
                $s->end($s->isLive() ? 'browser changed or account locked' : 'timed out');
            }
            $request->session()->forget('control.sid');
            if ($request->isMethodSafe() && ! $request->expectsJson()) {
                $request->session()->put('control.intended', $request->fullUrl());
            }

            return $request->expectsJson()
                ? response()->json(['message' => 'Sign in again.'], 401)
                : redirect()->route('control.login')->with('status', $s ? 'Your session ended. Sign in again.' : null);
        }

        if ($s->last_seen_at->lt(now()->subMinute())) {
            $s->forceFill(['last_seen_at' => now()])->save();
        }
        ControlContext::set($s->admin, $s);
        // The public demo's viewer can look at everything and change nothing.
        if ($s->admin->is_demo && ! $request->isMethodSafe() && ! $request->routeIs('control.logout')) {
            abort(403, 'The Control demo is read-only.');
        }
        PendingActions::runDue();

        return $next($request);
    }
}
