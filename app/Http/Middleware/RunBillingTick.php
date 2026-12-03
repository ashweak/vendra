<?php

namespace App\Http\Middleware;

use App\Services\Billing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Free hosts sleep, so billing reminders and grace periods also run after ordinary requests (every 3 hours at most). */
class RunBillingTick
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (config('vendra.public_demo') || app()->runningUnitTests()) {
            return; // the demo's fictional plans never lapse; tests call Billing::run() directly
        }
        try {
            Billing::run();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
