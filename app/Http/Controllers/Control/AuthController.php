<?php

namespace App\Http\Controllers\Control;

use App\Control\Audit;
use App\Control\Passkeys;
use App\Models\Control\Admin;
use App\Models\Control\ControlSession;
use App\Models\Control\Passkey;
use Illuminate\Http\Request;
use RuntimeException;

class AuthController extends Controller
{
    public function show(Request $request)
    {
        $sid = $request->session()->get('control.sid');
        if ($sid && ControlSession::find($sid)?->isLive()) {
            return redirect()->route('control.overview');
        }

        return view('control.auth.login', ['demo' => config('control.demo'), 'lockdown' => config('control.lockdown')]);
    }

    public function options()
    {
        abort_if(config('control.lockdown'), 503);

        return response()->json(Passkeys::requestOptions('login'));
    }

    public function verify(Request $request)
    {
        abort_if(config('control.lockdown'), 503);
        $credential = $this->credential($request);
        $known = Passkey::with('admin')->where('credential_id', (string) $credential['id'])->first()?->admin;
        try {
            $passkey = Passkeys::verify($credential, 'login');
        } catch (RuntimeException $e) {
            SignIn::failed($request, $known, $e->getMessage());

            return response()->json(['message' => "That passkey didn't work. Try again."], 422);
        }
        $admin = $passkey->admin;
        if (! $admin->isUsable() || $admin->is_demo) {
            SignIn::failed($request, $admin, 'account locked or inactive');

            return response()->json(['message' => "That passkey didn't work. Try again."], 422);
        }
        SignIn::start($request, $admin, 'passkey');

        return response()->json(['redirect' => SignIn::intended($request)]);
    }

    /** Public demo only: a read-only viewer with fictional data. */
    public function demo(Request $request)
    {
        abort_unless(config('control.demo'), 404);
        $admin = Admin::where('is_demo', true)->usable()->firstOrFail();
        SignIn::start($request, $admin, 'demo');

        return redirect()->route('control.overview');
    }

    public function logout(Request $request)
    {
        $s = $this->controlSession();
        Audit::log('auth.signed_out', $s);
        $s->end('signed out');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('control.login')->with('status', 'Signed out.');
    }
}
