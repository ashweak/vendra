<?php

namespace App\Http\Controllers\Control;

use App\Control\Alerts;
use App\Control\Audit;
use App\Control\ControlContext;
use App\Models\Control\Admin;
use App\Models\Control\ControlSession;
use App\Models\Control\SignInAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Starting and recording Control sessions. */
class SignIn
{
    public static function start(Request $request, Admin $admin, string $method): ControlSession
    {
        $request->session()->regenerate(true); // new session ID: a planted cookie is useless after sign-in
        $newPlace = ! $admin->is_demo && ! SignInAttempt::where('control_admin_id', $admin->id)->where('succeeded', true)
            ->where('ip', $request->ip())->where('created_at', '>', now()->subDays(30))->exists();

        $s = ControlSession::create([
            'id' => Str::random(48),
            'control_admin_id' => $admin->id,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'last_seen_at' => now(),
            // A passkey sign-in counts as a fresh tap for the next few minutes.
            'stepped_up_at' => $admin->is_demo ? null : now(),
        ]);
        $request->session()->put('control.sid', $s->id);
        $admin->forceFill(['last_login_at' => now()])->save();
        SignInAttempt::create(['control_admin_id' => $admin->id, 'ip' => (string) $request->ip(), 'succeeded' => true, 'reason' => $method, 'created_at' => now()]);
        ControlContext::set($admin, $s);
        Audit::log('auth.signed_in', $s, ['method' => $method], $admin);

        if ($newPlace) {
            Alerts::send('Sign-in from a new place', "{$admin->name} signed in to Control from {$request->ip()} ({$s->user_agent}).");
        }

        return $s;
    }

    public static function failed(Request $request, ?Admin $admin, string $reason): void
    {
        SignInAttempt::create(['control_admin_id' => $admin?->id, 'ip' => (string) $request->ip(), 'succeeded' => false, 'reason' => mb_substr($reason, 0, 60), 'created_at' => now()]);
        if ($admin) {
            $recent = SignInAttempt::where('control_admin_id', $admin->id)->where('succeeded', false)->where('created_at', '>', now()->subHour())->count();
            if ($recent >= 3 && Cache::add('control.failed_alert.'.$admin->id, 1, 3600)) {
                Alerts::send('Failed passkey attempts', "{$recent} failed passkey checks on {$admin->name}'s account in the last hour (latest from {$request->ip()}).");
            }
        }
    }

    public static function intended(Request $request): string
    {
        $url = $request->session()->pull('control.intended');

        // Only ever back into Control on this host.
        return is_string($url) && str_starts_with($url, route('control.overview')) ? $url : route('control.overview');
    }
}
