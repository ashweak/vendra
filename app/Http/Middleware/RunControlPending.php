<?php

namespace App\Http\Middleware;

use App\Control\PendingActions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Hosts without a scheduler still run Control's due changes: checked after Vendra responses, once a minute at most. */
class RunControlPending
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ((string) config('control.path') === '') {
            return;
        }
        try {
            PendingActions::runDue();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
