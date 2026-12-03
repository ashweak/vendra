<?php

namespace App\Http\Controllers\Control;

use App\Control\Audit;
use App\Control\Mask;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Vendra owners and staff accounts. Each action needs a fresh passkey tap and a reason, and is logged. */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:80', 'state' => 'nullable|in:locked,no-mfa']);
        $q = trim((string) ($f['q'] ?? ''));
        $like = '%'.addcslashes($q, '%_\\').'%';
        $users = User::with(['memberships' => fn ($m) => $m->where('is_active', true)->with('business:id,name,slug')])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereLike('name', $like)->orWhereLike('email', $like)))
            ->when(($f['state'] ?? null) === 'locked', fn ($w) => $w->whereNotNull('locked_at'))
            ->when(($f['state'] ?? null) === 'no-mfa', fn ($w) => $w->whereNull('mfa_enabled_at'))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('control.users.index', ['users' => $users, 'filters' => $f, 'mask' => fn ($e) => Mask::email($e)]);
    }

    public function reveal(User $user)
    {
        session()->flash('control.revealed_user.'.$user->id, $user->email);
        Audit::log('user.contact_revealed', $user);

        return back();
    }

    public function lock(Request $request, User $user)
    {
        $reason = $this->reason($request);
        $user->forceFill(['locked_at' => now()])->save();
        $this->endSessions($user);
        Audit::log('user.locked', $user, ['reason' => $reason]);

        return back()->with('status', "{$user->name} is locked and signed out everywhere.");
    }

    public function unlock(Request $request, User $user)
    {
        $reason = $this->reason($request);
        $user->forceFill(['locked_at' => null])->save();
        Audit::log('user.unlocked', $user, ['reason' => $reason]);

        return back()->with('status', "{$user->name} can sign in again.");
    }

    public function signOut(Request $request, User $user)
    {
        $reason = $this->reason($request);
        $this->endSessions($user);
        Audit::log('user.signed_out', $user, ['reason' => $reason]);

        return back()->with('status', "{$user->name} was signed out on every device.");
    }

    /** After checking who they are (e.g. a call back to the number on file), clear their authenticator. */
    public function resetMfa(Request $request, User $user)
    {
        $reason = $this->reason($request);
        $user->forceFill(['mfa_secret' => null, 'mfa_pending_secret' => null, 'mfa_enabled_at' => null])->save();
        $this->endSessions($user);
        Audit::log('user.mfa_reset', $user, ['reason' => $reason]);

        return back()->with('status', "{$user->name}'s two-step sign-in was reset. They'll set it up again at their next sign-in.");
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => 'required|string|min:5|max:255'])['reason'];
    }

    private function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }
}
