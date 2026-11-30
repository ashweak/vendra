<?php

namespace App\Http\Middleware\Control;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Stricter than Vendra's pages: no inline scripts or styles, no frames, nothing from other sites. */
class ControlHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        \App\Control\ControlContext::set(null, null); // nothing carries over from an earlier request
        $response = $next($request);
        $h = $response->headers;
        $h->set('Content-Security-Policy', implode('; ', [
            "default-src 'none'",
            "script-src 'self'",
            "style-src 'self'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "form-action 'self'",
            "base-uri 'none'",
            "frame-ancestors 'none'",
            "object-src 'none'",
        ]).($request->isSecure() ? '; upgrade-insecure-requests' : ''));
        $h->set('X-Frame-Options', 'DENY');
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'same-origin'); // not no-referrer: that makes browsers send "Origin: null" on form posts
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), publickey-credentials-get=(self), publickey-credentials-create=(self)');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        $h->set('Cross-Origin-Resource-Policy', 'same-origin');
        $h->set('X-Robots-Tag', 'noindex, nofollow');
        $h->set('Cache-Control', 'no-store, private');
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
