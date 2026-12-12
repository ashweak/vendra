<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\PaymentSubmission;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Services\AuditLogger;
use App\Services\Billing;
use App\Services\ImageStore;
use Illuminate\Http\Request;

/** Settings → Plan & billing: the owner's plan, usage, and paying Vendra by GCash or bank transfer. */
class BillingController extends DashboardController
{
    public function show()
    {
        $this->authorizeAbility('settings.manage');
        $b = $this->business();
        $sub = $b->subscription;

        return view('dashboard.settings.billing', [
            'sub' => $sub,
            'plan' => $b->plan(),
            'plans' => Plan::orderBy('sort')->get(),
            'usage' => [
                'staff' => $b->memberships()->where('is_active', true)->count(),
                'replies' => (int) (\App\Models\AiUsage::where('business_id', $b->id)->where('period', now()->format('Y-m'))->value('requests') ?? 0),
            ],
            'paused' => $b->pausedModules(),
            'pay' => PlatformSetting::get('billing.pay', []),
            'hasQr' => PlatformSetting::find('billing.qr') !== null,
            'submissions' => $submissions = PaymentSubmission::with('plan')->where('business_id', $b->id)->latest()->limit(10)->get(),
            // Payments Vendra recorded directly (not sent through this page), so the history is complete.
            'recorded' => $b->subscription
                ? $b->subscription->payments()->whereNotIn('reference', PaymentSubmission::where('business_id', $b->id)->pluck('reference'))->latest()->limit(10)->get()
                : collect(),
            'pending' => PaymentSubmission::where('business_id', $b->id)->where('status', 'pending')->exists(),
        ]);
    }

    /** "I paid": plan, cycle, the reference number and (optionally) a screenshot. Vendra checks it in Control. */
    public function submit(Request $request, ImageStore $images)
    {
        $this->authorizeAbility('settings.manage');
        $b = $this->business();
        $data = $request->validate([
            'choice' => ['required', 'string', 'regex:/^[a-z]+:(monthly|yearly)$/'],
            'reference' => 'required|string|min:4|max:120',
            'proof' => 'nullable|file|max:5120',
        ]);
        [$key, $data['cycle']] = explode(':', $data['choice']);
        $plan = Plan::where('key', $key)->first();
        if (! $plan) {
            return back()->withErrors(['choice' => 'Choose a plan.'])->withInput();
        }
        if ($plan->isFree()) {
            return back()->withErrors(['choice' => 'Libre is free — no payment needed.']);
        }
        if (PaymentSubmission::where('business_id', $b->id)->where('status', 'pending')->exists()) {
            return back()->withErrors(['reference' => 'You already sent a payment that we\'re checking. We\'ll let you know soon.']);
        }
        $proof = [null, null];
        if ($request->hasFile('proof')) {
            $proof = $images->reencode($request->file('proof'), 1400, 2400, 'proof');
        }
        $p = PaymentSubmission::create([
            'business_id' => $b->id, 'plan_id' => $plan->id, 'billing_cycle' => $data['cycle'],
            'amount_cents' => $plan->price($data['cycle']), 'reference' => trim($data['reference']),
            'proof_mime' => $proof[1], 'proof_data' => $proof[0] !== null ? base64_encode($proof[0]) : null,
            'submitted_by' => $request->user()->id,
        ]);
        AuditLogger::log($b->id, 'billing.payment_submitted', $p, ['plan' => $plan->key, 'cycle' => $data['cycle'], 'amount_cents' => $p->amount_cents]);

        return back()->with('status', 'Thanks! We\'ll confirm your payment soon and let you know here and by email.');
    }

    /** Move to the free plan now (e.g. not renewing). Saved data and settings are kept. */
    public function downgrade(Request $request)
    {
        $this->authorizeAbility('settings.manage');
        $b = $this->business();
        $request->validate(['confirm' => 'accepted']);
        abort_unless($b->subscription, 404);
        Billing::moveToLibre($b->subscription, 'You chose to move to Libre.');
        AuditLogger::log($b->id, 'billing.moved_to_libre', $b->subscription);

        return back()->with('status', 'You\'re on Libre now. Upgrade any time — your saved look, photos and modules come back.');
    }

    /** Vendra's GCash QR, shown on this page. */
    public function qr()
    {
        $qr = PlatformSetting::get('billing.qr');
        abort_unless(is_array($qr) && isset($qr['data'], $qr['mime']), 404);

        return response(base64_decode($qr['data']), 200, ['Content-Type' => $qr['mime'], 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }
}
