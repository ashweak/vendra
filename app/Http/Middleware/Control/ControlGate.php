<?php

namespace App\Http\Middleware\Control;

use App\Control\Audit;
use App\Models\Control\Probe;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First line for every Control request: scanners that hit the decoys are refused; lockdown and a
 * failed audit-chain check stop every change (and lockdown every sign-in).
 */
class ControlGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Probe::isBlocked($request->ip())) {
            abort(404);
        }

        if (! $request->isMethodSafe()) {
            if (config('control.lockdown')) {
                abort(503, 'Vendra Control is locked down. Changes and sign-ins are turned off.');
            }
            $allowedWhileBroken = $request->routeIs('control.logout', 'control.security.verify');
            if (Audit::chainBroken() && ! $allowedWhileBroken) {
                abort(423, 'The audit log check failed, so Control is read-only until it passes again (Security → Audit log).');
            }
            // A change must come from a Control page in this browser, not another site.
            $origin = $request->headers->get('Origin');
            if ($origin !== null && $origin !== $request->getSchemeAndHttpHost()) {
                abort(403, 'This request came from another site.');
            }
            $site = $request->headers->get('Sec-Fetch-Site');
            if ($site !== null && ! in_array($site, ['same-origin', 'none'], true)) {
                abort(403, 'This request came from another site.');
            }
        }

        return $next($request);
    }
}
