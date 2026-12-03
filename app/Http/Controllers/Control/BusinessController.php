<?php

namespace App\Http\Controllers\Control;

use App\Control\Audit;
use App\Control\Mask;
use App\Control\PendingActions;
use App\Models\Business;
use App\Models\Control\Note;
use App\Models\Control\PendingAction;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Support\Money;
use Illuminate\Http\Request;

class BusinessController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:80', 'status' => 'nullable|in:active,suspended,closing', 'plan' => 'nullable|in:trial,active,past_due,cancelled']);
        $q = trim((string) ($f['q'] ?? ''));
        $businesses = Business::with('subscription')->withCount(['memberships', 'customers'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereLike('name', '%'.addcslashes($q, '%_\\').'%')->orWhereLike('slug', '%'.addcslashes($q, '%_\\').'%')))
            ->when($f['status'] ?? null, fn ($w, $s) => $w->where('status', $s))
            ->when($f['plan'] ?? null, fn ($w, $p) => $w->whereHas('subscription', fn ($s) => $s->where('status', $p)))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('control.businesses.index', ['businesses' => $businesses, 'filters' => $f]);
    }

    public function show(Business $business)
    {
        $owner = $business->owner();
        $grant = $business->supportGrants()->whereNull('revoked_at')->where('expires_at', '>', now())->with('admin')->latest()->first();

        return view('control.businesses.show', [
            'business' => $business->load('subscription.payments'),
            'owner' => $owner,
            'ownerEmail' => Mask::email($owner?->email),
            'plans' => Plan::orderBy('sort')->get(),
            'ownerPhone' => Mask::phone($business->phone),
            'revealed' => session('control.revealed.'.$business->id),
            'team' => $business->memberships()->where('is_active', true)->count(),
            'counts' => [
                'Bookings' => $business->appointments()->count(), 'Orders' => $business->orders()->count(),
                'Quotes' => $business->quotations()->count(), 'Service requests' => $business->serviceRequests()->count(),
                'Customers' => $business->customers()->count(), 'Conversations' => $business->conversations()->count(),
            ],
            'notes' => Note::with('admin')->where('business_id', $business->id)->latest()->limit(20)->get(),
            'waiting' => PendingAction::waiting()->where('subject_type', 'Business')->where('subject_id', $business->id)->get(),
            'grant' => $grant,
        ]);
    }

    public function plan(Request $request, Business $business)
    {
        $data = $request->validate([
            'plan_id' => 'required|exists:plans,id', 'billing_cycle' => 'required|in:monthly,yearly',
            'status' => 'required|in:trial,active,past_due,cancelled',
            'renews_on' => 'nullable|date', 'trial_ends_at' => 'nullable|date', 'notes' => 'nullable|string|max:1000',
        ]);
        $plan = Plan::findOrFail($data['plan_id']);
        $sub = $business->subscription ?? $business->subscription()->make(['starts_on' => now()->toDateString()]);
        $keys = ['plan_name', 'status', 'billing_cycle', 'monthly_fee_cents', 'ai_monthly_limit', 'staff_limit', 'renews_on', 'trial_ends_at'];
        $before = $sub->exists ? $sub->only($keys) : [];
        $plan->applyTo($sub);
        $sub->fill([
            'status' => $plan->isFree() ? 'active' : $data['status'], 'billing_cycle' => $data['billing_cycle'],
            'renews_on' => $plan->isFree() ? null : ($data['renews_on'] ?? null),
            'trial_ends_at' => $data['status'] === 'trial' && ! $plan->isFree() && ! empty($data['trial_ends_at']) ? \Illuminate\Support\Carbon::parse($data['trial_ends_at'], 'Asia/Manila')->endOfDay()->utc() : null,
            'notes' => $data['notes'] ?? null,
        ]);
        if ($sub->status !== 'past_due') {
            $sub->grace_ends_at = null;
        }
        $sub->reminded_for = null;
        $sub->business_id = $business->id;
        $sub->save();
        Audit::log('business.plan_updated', $business, ['before' => $before, 'after' => $sub->only($keys)]);

        return back()->with('status', 'Plan saved.');
    }

    /** Vendra's own fees, recorded only after checking the money arrived (GCash/bank reference). */
    public function payment(Request $request, Business $business)
    {
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:1000000', 'reference' => 'required|string|max:120', 'verified' => 'accepted']);
        $sub = $business->subscription ?? abort(422, 'Save a plan first.');
        $p = SubscriptionPayment::create([
            'subscription_id' => $sub->id, 'amount_cents' => Money::toCents($data['amount']), 'reference' => $data['reference'],
            'control_admin_id' => $this->admin()->id, 'verified_at' => now(),
        ]);
        Audit::log('business.payment_recorded', $business, ['amount_cents' => $p->amount_cents, 'reference' => $p->reference]);

        return back()->with('status', 'Payment recorded.');
    }

    public function note(Request $request, Business $business)
    {
        $data = $request->validate(['body' => 'required|string|max:2000']);
        $n = Note::create(['business_id' => $business->id, 'control_admin_id' => $this->admin()->id, 'body' => $data['body']]);
        Audit::log('business.note_added', $business, ['note_id' => $n->id]);

        return back()->with('status', 'Note added.');
    }

    /** Suspending or reactivating waits 15 minutes and can be cancelled meanwhile. */
    public function status(Request $request, Business $business)
    {
        $data = $request->validate(['to' => 'required|in:suspended,active', 'reason' => 'required|string|max:255']);
        if ($business->status === $data['to']) {
            return back()->withErrors(['to' => "The business is already {$data['to']}."]);
        }
        if (PendingAction::waiting()->where('subject_type', 'Business')->where('subject_id', $business->id)->exists()) {
            return back()->withErrors(['to' => 'A change for this business is already waiting. Cancel it first.']);
        }
        $action = $data['to'] === 'suspended' ? 'business.suspend' : 'business.reactivate';
        $p = PendingActions::schedule($action, $business, ['reason' => $data['reason']], PendingActions::LABELS[$action].": {$business->name} — {$data['reason']}");

        return back()->with('status', "Scheduled for {$p->run_at->diffForHumans()}. You can cancel it until then.");
    }

    public function reveal(Business $business)
    {
        $owner = $business->owner();
        session()->flash('control.revealed.'.$business->id, ['email' => $owner?->email, 'phone' => $business->phone]);
        Audit::log('business.contact_revealed', $business, ['owner_user_id' => $owner?->id]);

        return back();
    }
}
