<?php

namespace App\Http\Middleware\Control;

use App\Control\ControlContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** control.can:<ability> — the signed-in admin's role must allow it (see Admin::ABILITIES). */
class ControlCan
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        abort_unless(ControlContext::admin()?->can($ability), 403, 'Your Control role does not allow this.');

        return $next($request);
    }
}
