<?php

namespace App\Http\Controllers\Control;

use App\Control\Audit;
use App\Control\Mask;
use App\Models\SupportGrant;

/** Business content is visible only under the owner's own, time-limited grant to this admin. */
class SupportController extends Controller
{
    public function index()
    {
        $admin = $this->admin();
        $grants = SupportGrant::with(['business:id,name,slug', 'admin:id,name'])
            ->when(! $admin->can('audit.all'), fn ($q) => $q->where('control_admin_id', $admin->id))
            ->whereNotNull('control_admin_id')
            ->latest()->limit(50)->get();

        return view('control.support.index', ['grants' => $grants]);
    }

    public function show(SupportGrant $grant)
    {
        $admin = $this->admin();
        abort_unless($grant->control_admin_id === $admin->id && $grant->isActive(), 403, 'This grant is not yours or has ended.');
        $business = $grant->business;
        Audit::log('support.viewed', $business, ['grant_id' => $grant->id]);

        return view('control.support.show', [
            'grant' => $grant,
            'business' => $business,
            'conversations' => $business->conversations()->with('customer')->latest('last_activity_at')->limit(20)->get(),
            'mask' => fn ($c) => $c ? Mask::email($c->email).' · '.Mask::phone($c->phone) : '—',
        ]);
    }
}
