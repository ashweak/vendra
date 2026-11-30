<?php

namespace App\Http\Controllers\Control;

use App\Control\Audit;
use App\Control\Passkeys;
use Illuminate\Http\Request;
use RuntimeException;

/** "Confirm it's you": a fresh passkey tap that unlocks risky actions for 5 minutes. */
class StepUpController extends Controller
{
    public function show()
    {
        abort_if($this->admin()->is_demo, 403, 'The Control demo is read-only.');

        return view('control.auth.step-up');
    }

    public function options()
    {
        return response()->json(Passkeys::requestOptions('step-up', $this->admin()));
    }

    public function verify(Request $request)
    {
        $admin = $this->admin();
        try {
            $passkey = Passkeys::verify($this->credential($request), 'step-up', $admin);
        } catch (RuntimeException $e) {
            SignIn::failed($request, $admin, 'step-up: '.$e->getMessage());

            return response()->json(['message' => "That passkey didn't work. Try again."], 422);
        }
        $this->controlSession()->forceFill(['stepped_up_at' => now()])->save();
        Audit::log('auth.stepped_up', $passkey);
        $back = $request->session()->pull('control.step_up_return');

        return response()->json(['redirect' => is_string($back) && str_starts_with($back, route('control.overview')) ? $back : route('control.overview')]);
    }
}
