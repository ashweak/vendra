<?php

namespace App\Http\Middleware\Control;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Control keeps its own session cookie (runs before StartSession): a Vendra owner's cookie means
 * nothing here, and Control's cookie is HTTPS-only, script-proof and never sent from other sites.
 */
class ControlCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $secure = $request->isSecure();
        config([
            'session.cookie' => ($secure ? '__Host-' : '').'vendra_ctl',
            'session.path' => '/',
            'session.domain' => null,
            'session.secure' => $secure,
            'session.http_only' => true,
            'session.same_site' => 'strict',
            'session.lifetime' => (int) config('control.absolute_hours') * 60,
            'session.expire_on_close' => true,
        ]);
        // The store may already exist (built with Vendra's cookie name): rename it for this request too.
        app('session')->driver()->setName(config('session.cookie'));

        return $next($request);
    }
}
