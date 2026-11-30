<?php

namespace App\Http\Controllers\Control;

use App\Control\Alerts;
use App\Control\Audit;
use App\Control\Passkeys;
use App\Models\Control\Enrolment;
use Illuminate\Http\Request;
use RuntimeException;

/** First passkey for a new admin, from the one-time link made by `control:admin` or "Add admin". */
class EnrolController extends Controller
{
    public function show(string $token)
    {
        $e = Enrolment::findUsable($token);

        return $e
            ? view('control.auth.enrol', ['enrolment' => $e, 'token' => $token])
            : response()->view('control.auth.message', ['title' => 'This link has expired', 'body' => 'Passkey links work once and expire. Ask a Super admin for a new one, or run php artisan control:admin again on the server.'], 404);
    }

    public function options(string $token)
    {
        abort_if(config('control.lockdown'), 503);
        $e = Enrolment::findUsable($token) ?? abort(404);

        return response()->json(Passkeys::creationOptions($e->admin, 'enrol:'.$e->id));
    }

    public function store(Request $request, string $token)
    {
        abort_if(config('control.lockdown'), 503);
        $e = Enrolment::findUsable($token) ?? abort(404);
        $credential = $this->credential($request);
        $name = (string) ($request->validate(['name' => 'nullable|string|max:80'])['name'] ?? '');
        $admin = $e->admin;
        abort_unless($admin->isUsable() && ! $admin->is_demo, 403);
        try {
            $passkey = Passkeys::register($admin, $credential, 'enrol:'.$e->id, $name ?: 'First passkey');
        } catch (RuntimeException $ex) {
            return response()->json(['message' => $ex->getMessage()], 422);
        }
        $e->forceFill(['used_at' => now()])->save();
        $codes = RecoveryCodes::regenerate($admin);
        Audit::log('auth.passkey_added', $passkey, ['name' => $passkey->name, 'via' => 'enrolment'], $admin);
        Alerts::send('Passkey registered', "{$admin->name} registered a passkey (\"{$passkey->name}\") from {$request->ip()}.");
        SignIn::start($request, $admin, 'enrolment');
        $request->session()->put('control.new_codes', $codes);

        return response()->json(['redirect' => route('control.codes')]);
    }

    /** Recovery codes, shown exactly once after they're made. */
    public function codes(Request $request)
    {
        $codes = $request->session()->pull('control.new_codes');
        if (! is_array($codes)) {
            return redirect()->route('control.security');
        }

        return view('control.auth.codes', ['codes' => $codes]);
    }
}
