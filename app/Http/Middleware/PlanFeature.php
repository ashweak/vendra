<?php

namespace App\Http\Middleware;

use App\Models\Plan;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** plan.feature:<feature> — pages that are part of Starter or Pro send others to Plan & billing. */
class PlanFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $current = app(\App\Support\CurrentBusiness::class);
        $business = $current->business;
        if ($business && ! $business->hasFeature($feature)) {
            $label = Plan::FEATURES[$feature] ?? 'This feature';
            $message = "{$label} isn't included in your {$business->plan()->name} plan. Upgrade to use it.";

            return $request->expectsJson()
                ? response()->json(['message' => $message], 402)
                : redirect()->route('dashboard.settings.billing')->with('status', $message);
        }

        return $next($request);
    }
}
