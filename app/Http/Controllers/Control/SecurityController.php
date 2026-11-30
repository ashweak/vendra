<?php

namespace App\Http\Controllers\Control;

use App\Control\Alerts;
use App\Control\Audit;
use App\Control\Passkeys;
use App\Control\PendingActions;
use App\Models\Control\Admin;
use App\Models\Control\AuditEntry;
use App\Models\Control\ControlSession;
use App\Models\Control\Passkey;
use App\Models\Control\PendingAction;
use App\Models\Control\Probe;
use App\Models\Control\SignInAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SecurityController extends Controller
{
    public function index()
    {
        $admin = $this->admin();
        $all = $admin->can('admins.manage') || $admin->can('audit.all');

        return view('control.security.index', [
            'admin' => $admin,
            'passkeys' => $admin->passkeys()->orderBy('created_at')->get(),
            'codesLeft' => $admin->recoveryCodes()->whereNull('used_at')->count(),
            'sessions' => ControlSession::with('admin:id,name')->whereNull('ended_at')->where('last_seen_at', '>', now()->subMinutes(config('control.idle_minutes')))
                ->when(! $all, fn ($q) => $q->where('control_admin_id', $admin->id))->latest('last_seen_at')->get(),
            'attempts' => SignInAttempt::where('succeeded', false)->where('created_at', '>', now()->subWeek())
                ->when(! $all, fn ($q) => $q->where('control_admin_id', $admin->id))->latest('created_at')->limit(20)->get(),
            'probeIps' => Probe::select('ip', DB::raw('count(*) as hits'), DB::raw('max(created_at) as last_at'))
                ->where('created_at', '>', now()->subDay())->groupBy('ip')->orderByDesc('hits')->limit(10)->get(),
            'probePaths' => Probe::select('path', DB::raw('count(*) as hits'))->where('created_at', '>', now()->subDay())->groupBy('path')->orderByDesc('hits')->limit(8)->get(),
            'waiting' => PendingAction::with('admin:id,name')->waiting()->orderBy('run_at')->get(),
            'recentDone' => PendingAction::with('admin:id,name')->whereNotNull('ran_at')->orWhereNotNull('cancelled_at')->latest('updated_at')->limit(5)->get(),
            'chainBroken' => Audit::chainBroken(),
            'admins' => $admin->can('admins.manage') ? Admin::where('is_demo', false)->orderBy('name')->get() : collect(),
            'blockAfter' => config('control.probe_block_after'),
        ]);
    }

    public function audit(Request $request)
    {
        $admin = $this->admin();
        $q = trim((string) ($request->validate(['q' => 'nullable|string|max:60'])['q'] ?? ''));
        $entries = AuditEntry::query()
            ->when(! $admin->can('audit.all'), fn ($w) => $w->where('control_admin_id', $admin->id))
            ->when($q !== '', fn ($w) => $w->where('action', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->orderByDesc('id')->paginate(40)->withQueryString();

        return view('control.security.audit', ['entries' => $entries, 'q' => $q, 'chainBroken' => Audit::chainBroken()]);
    }

    public function verifyChain()
    {
        $r = Audit::verify();
        if (! $r['ok']) {
            Alerts::send('Audit log check FAILED', "Row {$r['broken_at']} of the Control audit log doesn't match its hash: a row was edited or deleted. Control is read-only until the check passes.");

            return back()->withErrors(['chain' => "Check failed at row {$r['broken_at']}. Control is read-only until it passes."]);
        }
        Audit::log('audit.verified', null, ['rows' => $r['checked']]);

        return back()->with('status', "All {$r['checked']} log rows check out.");
    }

    public function endSession(ControlSession $session)
    {
        $admin = $this->admin();
        abort_unless($session->control_admin_id === $admin->id || $admin->can('admins.manage'), 403);
        $session->end('ended by '.$admin->name);
        Audit::log('auth.session_ended', $session, ['for_admin' => $session->control_admin_id]);

        return $session->id === $this->controlSession()->id
            ? redirect()->route('control.login')
            : back()->with('status', 'Session ended.');
    }

    public function passkeyOptions()
    {
        return response()->json(Passkeys::creationOptions($this->admin(), 'add-passkey'));
    }

    public function addPasskey(Request $request)
    {
        $admin = $this->admin();
        $name = (string) ($request->validate(['name' => 'nullable|string|max:80'])['name'] ?? '');
        try {
            $passkey = Passkeys::register($admin, $this->credential($request), 'add-passkey', $name ?: 'Passkey');
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        Audit::log('auth.passkey_added', $passkey, ['name' => $passkey->name]);
        Alerts::send('New passkey added', "{$admin->name} added a passkey (\"{$passkey->name}\") from {$request->ip()}.");

        return response()->json(['redirect' => route('control.security')]);
    }

    public function removePasskey(Passkey $passkey)
    {
        $admin = $this->admin();
        abort_unless($passkey->control_admin_id === $admin->id, 403);
        if ($admin->passkeys()->count() <= 1) {
            return back()->withErrors(['passkey' => 'Add another passkey before removing your last one.']);
        }
        $passkey->delete();
        Audit::log('auth.passkey_removed', $passkey, ['name' => $passkey->name]);
        Alerts::send('Passkey removed', "{$admin->name} removed the passkey \"{$passkey->name}\".");

        return back()->with('status', 'Passkey removed.');
    }

    public function newCodes(Request $request)
    {
        $admin = $this->admin();
        $request->session()->put('control.new_codes', RecoveryCodes::regenerate($admin));
        Audit::log('auth.codes_regenerated', $admin);
        Alerts::send('New recovery codes', "{$admin->name} made new recovery codes. The old ones no longer work.");

        return redirect()->route('control.codes');
    }

    public function cancelPending(PendingAction $pending)
    {
        $admin = $this->admin();
        abort_unless($pending->control_admin_id === $admin->id || $admin->can('admins.manage'), 403);
        try {
            PendingActions::cancel($pending);
        } catch (RuntimeException $e) {
            return back()->withErrors(['pending' => $e->getMessage()]);
        }

        return back()->with('status', 'Cancelled.');
    }

    /** New admins become active after 24 hours, then get a one-time passkey link by email. */
    public function addAdmin(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:80', 'email' => 'required|email|max:255|unique:control_admins,email',
            'role' => 'required|in:'.implode(',', array_keys(Admin::ROLES)),
        ]);
        $new = Admin::create([
            'name' => $data['name'], 'email' => strtolower($data['email']), 'role' => $data['role'],
            'webauthn_handle' => bin2hex(random_bytes(32)), 'active_at' => null,
        ]);
        PendingActions::schedule('admin.add', $new, ['role' => $data['role']], "Add {$new->name} ({$new->email}) as ".Admin::ROLES[$data['role']]);

        return back()->with('status', "{$new->name} will be added in ".config('control.admin_change_hours').' hours unless cancelled.');
    }

    public function changeRole(Request $request, Admin $admin)
    {
        abort_if($admin->is_demo, 404);
        $data = $request->validate(['role' => 'required|in:'.implode(',', array_keys(Admin::ROLES))]);
        if ($admin->role === 'super' && $data['role'] !== 'super' && $this->otherSupers($admin) === 0) {
            return back()->withErrors(['role' => 'Control needs at least one Super admin.']);
        }
        PendingActions::schedule('admin.role', $admin, ['role' => $data['role']], "Change {$admin->name}'s role to ".Admin::ROLES[$data['role']]);

        return back()->with('status', 'Role change scheduled.');
    }

    public function removeAdmin(Admin $admin)
    {
        abort_if($admin->is_demo, 404);
        if ($admin->role === 'super' && $this->otherSupers($admin) === 0) {
            return back()->withErrors(['role' => 'Control needs at least one Super admin.']);
        }
        PendingActions::schedule('admin.remove', $admin, [], "Remove {$admin->name} ({$admin->email}) from Control");

        return back()->with('status', 'Removal scheduled.');
    }

    private function otherSupers(Admin $admin): int
    {
        return Admin::usable()->where('is_demo', false)->where('role', 'super')->whereKeyNot($admin->id)->count();
    }
}
