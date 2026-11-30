<?php

namespace App\Http\Controllers\Control;

use App\Control\Alerts;
use App\Control\Audit;
use App\Control\Passkeys;
use App\Models\Control\Admin;
use App\Models\Control\Recovery;
use App\Models\Control\RecoveryCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/**
 * Lost every passkey? Email + one recovery code starts a 24-hour wait (and an alert you can cancel
 * from). After the wait, the same email + code lets you register a new passkey once.
 */
class RecoveryController extends Controller
{
    private const SESSION = 'control.recovering';

    public function show()
    {
        return view('control.auth.recover', ['ready' => $this->ready()]);
    }

    public function submit(Request $request)
    {
        abort_if(config('control.lockdown'), 503);
        $data = $request->validate(['email' => 'required|email|max:255', 'code' => 'required|string|max:20']);
        $generic = back()->withErrors(['code' => "That email and code don't match an account."])->onlyInput('email');

        $admin = Admin::usable()->where('is_demo', false)->where('email', strtolower(trim($data['email'])))->first();
        $code = $admin ? $admin->recoveryCodes()->whereNull('used_at')->where('code_hash', RecoveryCode::hashOf($data['code']))->first() : null;
        if (! $admin || ! $code) {
            SignIn::failed($request, $admin, 'recovery code');

            return $generic;
        }

        $open = Recovery::where('control_recovery_code_id', $code->id)->whereNull('completed_at')->whereNull('cancelled_at')->first();
        if (! $open) {
            $r = Recovery::create(['control_admin_id' => $admin->id, 'control_recovery_code_id' => $code->id, 'ready_at' => now()->addHours(config('control.recovery_wait_hours'))]);
            $cancel = URL::temporarySignedRoute('control.recover.cancel', now()->addHours(config('control.recovery_wait_hours') + 24), ['recovery' => $r->id]);
            Audit::log('auth.recovery_requested', $r, ['ip' => $request->ip()], $admin);
            Alerts::send('Recovery code used', "Someone used one of {$admin->name}'s recovery codes from {$request->ip()}.\nThey can register a new passkey after {$r->ready_at->toDayDateTimeString()} (UTC).\nIf this wasn't you, cancel it now: {$cancel}", $admin->email);

            return back()->with('status', "Recovery started. For your safety it unlocks after {$r->ready_at->diffForHumans()} — come back then with the same email and code. We emailed you a cancel link.");
        }
        if ($open->ready_at->isFuture()) {
            return back()->with('status', "Your recovery unlocks {$open->ready_at->diffForHumans()}. Come back then with the same email and code.");
        }

        $request->session()->put(self::SESSION, ['admin' => $admin->id, 'recovery' => $open->id, 'expires' => time() + 600]);

        return redirect()->route('control.recover');
    }

    public function cancel(Recovery $recovery)
    {
        if ($recovery->isOpen()) {
            $recovery->forceFill(['cancelled_at' => now()])->save();
            Audit::log('auth.recovery_cancelled', $recovery, [], $recovery->admin);
            Alerts::send('Recovery cancelled', "The pending recovery for {$recovery->admin->name} was cancelled.");
        }

        return view('control.auth.message', ['title' => 'Recovery cancelled', 'body' => 'Nobody can use that recovery code now. If you didn\'t start it, someone has one of your codes: sign in and make new recovery codes (Security).']);
    }

    public function options()
    {
        [$admin] = $this->ready() ?? abort(403);

        return response()->json(Passkeys::creationOptions($admin, 'recover'));
    }

    public function register(Request $request)
    {
        [$admin, $recovery] = $this->ready() ?? abort(403);
        try {
            $passkey = Passkeys::register($admin, $this->credential($request), 'recover', 'Recovered passkey');
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $request->session()->forget(self::SESSION);
        RecoveryCode::whereKey($recovery->control_recovery_code_id)->update(['used_at' => now()]);
        $recovery->forceFill(['completed_at' => now()])->save();
        // Whoever had the lost device is signed out everywhere.
        $admin->sessions()->whereNull('ended_at')->get()->each->end('account recovered');
        $codes = RecoveryCodes::regenerate($admin);
        Audit::log('auth.recovered', $passkey, [], $admin);
        Alerts::send('Account recovered', "{$admin->name} registered a new passkey with a recovery code from {$request->ip()}. All other sessions were ended and new recovery codes were made.", $admin->email);
        SignIn::start($request, $admin, 'recovery');
        $request->session()->put('control.new_codes', $codes);

        return response()->json(['redirect' => route('control.codes')]);
    }

    /** @return array{0: Admin, 1: Recovery}|null */
    private function ready(): ?array
    {
        $s = session(self::SESSION);
        if (! is_array($s) || $s['expires'] < time()) {
            return null;
        }
        $r = Recovery::with('admin')->find($s['recovery']);
        if (! $r || ! $r->isOpen() || $r->ready_at->isFuture() || $r->control_admin_id !== $s['admin'] || ! $r->admin->isUsable()) {
            return null;
        }

        return [$r->admin, $r];
    }
}
