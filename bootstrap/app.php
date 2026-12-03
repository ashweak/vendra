<?php

use App\Exceptions\RuleViolation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Vendra Control: only when a secret path is configured (or the public demo), never in the web group.
            $path = (string) config('control.path');
            if ($path === '') {
                return;
            }
            $routes = \Illuminate\Support\Facades\Route::middleware('control')->prefix($path)->name('control.');
            if ($host = config('control.host')) {
                $routes->domain($host);
            }
            $routes->group(base_path('routes/control.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Facebook signs its webhook calls (checked in the controller); they can't carry a CSRF token.
        $middleware->validateCsrfTokens(except: ['webhooks/messenger']);
        $middleware->alias([
            'mfa' => \App\Http\Middleware\EnsureMfa::class,
            'business' => \App\Http\Middleware\SetCurrentBusiness::class,
            'demo.lock' => \App\Http\Middleware\DemoLock::class,
            'spam.guard' => \App\Http\Middleware\SpamGuard::class,
            'page.language' => \App\Http\Middleware\PageLanguage::class,
            'plan.feature' => \App\Http\Middleware\PlanFeature::class,
            'control.auth' => \App\Http\Middleware\Control\ControlAuthenticate::class,
            'control.can' => \App\Http\Middleware\Control\ControlCan::class,
            'control.step-up' => \App\Http\Middleware\Control\ControlStepUp::class,
        ]);
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class, \App\Http\Middleware\EnsureNotLocked::class, \App\Http\Middleware\RunControlPending::class, \App\Http\Middleware\RunBillingTick::class]);
        // Vendra Control gets its own stack: separate cookie, strict headers, no Vendra session.
        $middleware->group('control', [
            \App\Http\Middleware\Control\ControlHeaders::class,
            \App\Http\Middleware\Control\ControlGate::class,
            \App\Http\Middleware\Control\ControlCookie::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        // Hosting platforms (e.g. Render) terminate HTTPS at a proxy; trust its forwarded headers
        // so generated URLs and secure cookies use https.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Business-rule failures return the user to the form with a safe message.
        $exceptions->render(function (RuleViolation $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'code' => $e->code_], 422);
            }

            return back()->withInput()->withErrors(['rule' => $e->getMessage()]);
        });
    })->create();
