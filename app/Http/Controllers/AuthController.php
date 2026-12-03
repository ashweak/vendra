<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required']);
        $key = 'login:'.strtolower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.'])->onlyInput('email');
        }
        if (! Auth::attempt($data, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['email' => 'These credentials do not match our records.'])->onlyInput('email');
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        if (Auth::user()->locked_at) {
            Auth::logout();

            return back()->withErrors(['email' => 'This account is locked. Contact Vendra support.']);
        }
        if (Auth::user()->isDisabled()) {
            Auth::logout();

            return back()->withErrors(['email' => 'This account has been disabled.']);
        }

        return redirect()->intended(route('dashboard.overview'));
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(10)],
        ]);
        $user = User::create($data);
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e); // the account still works; "Send the link again" retries
        }
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('onboarding.business');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function showMfaSetup(Request $request)
    {
        $user = $request->user();
        if ($user->hasMfa()) {
            return redirect()->route('mfa.challenge');
        }
        // One key per account until it's confirmed: reloading, signing in again or using another browser shows the same key.
        if (! $user->mfa_pending_secret) {
            $user->forceFill(['mfa_pending_secret' => Totp::generateSecret()])->save();
        }
        $secret = $user->mfa_pending_secret;

        return view('auth.mfa-setup', ['secret' => $secret, 'uri' => Totp::uri($secret, $user->email)]);
    }

    public function confirmMfaSetup(Request $request)
    {
        $code = $this->codeFrom($request);
        $user = $request->user();
        $key = 'mfa-setup:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return back()->withErrors(['code' => 'Too many attempts. Wait a minute and try again.']);
        }
        $secret = $user->mfa_pending_secret;
        // Setup allows a minute either way, for phones whose clock is slightly off.
        if (! $secret || ! Totp::verify($secret, $code, 2)) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['code' => 'That code didn’t match. Use the newest code for Vendra in your app (delete any older Vendra entries) and check that your phone’s time is set automatically.']);
        }
        RateLimiter::clear($key);
        $user->mfa_secret = $secret;
        $user->mfa_pending_secret = null;
        $user->mfa_enabled_at = now();
        $user->save();
        $request->session()->put('mfa_passed', true);
        AuditLogger::log(null, 'user.mfa_enabled', $user);

        return redirect()->route('dashboard.overview')->with('status', 'Two-factor authentication is on.');
    }

    public function showMfaChallenge(Request $request)
    {
        if (! $request->user()->hasMfa()) {
            return redirect()->route('mfa.setup');
        }

        return view('auth.mfa-challenge');
    }

    public function verifyMfa(Request $request)
    {
        $code = $this->codeFrom($request);
        $key = 'mfa:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['code' => 'Too many attempts. Wait a minute and try again.']);
        }
        // Same tolerance as setup (a minute either way), so a phone clock that passed setup also passes here.
        if (! Totp::verify($request->user()->mfa_secret, $code, 2)) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['code' => 'That code didn’t match. Use the newest code from the Vendra entry you added last (delete older Vendra entries), and check that your phone’s time is set automatically.']);
        }
        RateLimiter::clear($key);
        $request->session()->put('mfa_passed', true);

        return redirect()->intended(route('dashboard.overview'));
    }

    /** The 6-digit code, from the six boxes (digits[]) or a single "code" field (pasted, older pages, tests). */
    private function codeFrom(Request $request): string
    {
        $request->validate(['code' => 'nullable|string|max:20', 'digits' => 'nullable|array|max:6', 'digits.*' => 'nullable|string|max:1']);
        $code = preg_replace('/\D/', '', (string) ($request->input('code') ?: implode('', (array) $request->input('digits', []))));
        if (strlen($code) !== 6) {
            throw \Illuminate\Validation\ValidationException::withMessages(['code' => 'Enter all 6 digits.']);
        }

        return $code;
    }
}
