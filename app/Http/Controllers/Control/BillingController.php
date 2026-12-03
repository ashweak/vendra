<?php

namespace App\Http\Controllers\Control;

use App\Control\Audit;
use App\Models\PaymentSubmission;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Services\Billing;
use App\Services\ImageStore;
use App\Support\Money;
use Illuminate\Http\Request;
use RuntimeException;

/** Payments owners sent (confirm or reject), how owners pay Vendra, and the plans themselves. */
class BillingController extends Controller
{
    public function index()
    {
        return view('control.billing', [
            'pending' => PaymentSubmission::with(['business:id,name,slug', 'plan', 'submitter:id,name'])->where('status', 'pending')->oldest()->get(),
            'reviewed' => PaymentSubmission::with(['business:id,name,slug', 'plan', 'reviewer:id,name'])->where('status', '!=', 'pending')->latest('reviewed_at')->limit(15)->get(),
            'plans' => Plan::orderBy('sort')->get(),
            'counts' => Subscription::withoutGlobalScopes()->selectRaw('plan_id, status, count(*) as n')->groupBy('plan_id', 'status')->get(),
            'pay' => PlatformSetting::get('billing.pay', []),
            'hasQr' => PlatformSetting::find('billing.qr') !== null,
        ]);
    }

    /** The owner's screenshot, only inside Control. */
    public function proof(PaymentSubmission $submission)
    {
        abort_unless($submission->hasProof(), 404);
        Audit::log('billing.proof_viewed', $submission->business, ['submission_id' => $submission->id]);

        return response(base64_decode($submission->proof_data), 200, [
            'Content-Type' => $submission->proof_mime, 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="payment-'.$submission->id.'"',
        ]);
    }

    public function approve(PaymentSubmission $submission)
    {
        try {
            $sub = Billing::approve($submission, $this->admin());
        } catch (RuntimeException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return back()->with('status', "Confirmed. {$submission->business->name} is on {$submission->plan->name} until {$sub->renews_on->format('M j, Y')}.");
    }

    public function reject(Request $request, PaymentSubmission $submission)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:255']);
        try {
            Billing::reject($submission, $this->admin(), $data['reason']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return back()->with('status', 'Rejected; the owner was told why.');
    }

    /** How owners pay: GCash number and name, bank details, and a QR picture. */
    public function settings(Request $request, ImageStore $images)
    {
        $data = $request->validate([
            'gcash_number' => ['nullable', 'string', 'max:20', 'regex:/^[0-9 +()-]*$/'], 'gcash_name' => 'nullable|string|max:80',
            'bank' => 'nullable|string|max:160', 'qr' => 'nullable|file|max:4096', 'remove_qr' => 'nullable|boolean',
        ]);
        PlatformSetting::put('billing.pay', ['gcash_number' => trim((string) ($data['gcash_number'] ?? '')), 'gcash_name' => trim((string) ($data['gcash_name'] ?? '')), 'bank' => trim((string) ($data['bank'] ?? ''))]);
        if ($request->hasFile('qr')) {
            [$bytes, $mime] = $images->reencode($request->file('qr'), 900, 900, 'qr');
            PlatformSetting::put('billing.qr', ['mime' => $mime, 'data' => base64_encode($bytes)]);
        } elseif ($request->boolean('remove_qr')) {
            PlatformSetting::whereKey('billing.qr')->delete();
        }
        Audit::log('billing.pay_details_changed', null, ['gcash_number' => $data['gcash_number'] ?? null, 'bank' => $data['bank'] ?? null, 'qr' => $request->hasFile('qr') ? 'replaced' : ($request->boolean('remove_qr') ? 'removed' : 'unchanged')]);

        return back()->with('status', 'Payment details saved. Owners see them in Plan & billing.');
    }

    /** Prices, limits and features. Limit changes apply to every business on the plan right away; prices apply to the next payment. */
    public function plan(Request $request, Plan $plan)
    {
        $data = $request->validate([
            'name' => 'required|string|max:60', 'tagline' => 'nullable|string|max:160',
            'price_monthly' => 'required|numeric|min:0|max:100000', 'price_yearly' => 'required|numeric|min:0|max:1000000',
            'staff_limit' => 'required|integer|min:0|max:500', 'ai_monthly_limit' => 'required|integer|min:0|max:1000000',
            'module_limit' => 'nullable|integer|min:1|max:4',
            'features' => 'array', 'features.*' => 'in:'.implode(',', array_keys(Plan::FEATURES)),
        ]);
        if ($plan->key === 'libre' && ((float) $data['price_monthly'] > 0 || (float) $data['price_yearly'] > 0)) {
            return back()->withErrors(['price_monthly' => 'Libre stays free (it is where unpaid plans go).']);
        }
        $before = $plan->only('name', 'price_monthly_cents', 'price_yearly_cents', 'staff_limit', 'ai_monthly_limit', 'module_limit', 'features');
        $plan->update([
            'name' => $data['name'], 'tagline' => $data['tagline'] ?? null,
            'price_monthly_cents' => Money::toCents($data['price_monthly']), 'price_yearly_cents' => Money::toCents($data['price_yearly']),
            'staff_limit' => (int) $data['staff_limit'], 'ai_monthly_limit' => (int) $data['ai_monthly_limit'],
            'module_limit' => $data['module_limit'] ?? null, 'features' => array_values($data['features'] ?? []),
        ]);
        foreach (Subscription::withoutGlobalScopes()->where('plan_id', $plan->id)->get() as $sub) {
            $plan->applyTo($sub)->save();
        }
        Audit::log('billing.plan_changed', $plan, ['before' => $before, 'after' => $plan->only(array_keys($before))]);

        return back()->with('status', "{$plan->name} saved.");
    }
}
