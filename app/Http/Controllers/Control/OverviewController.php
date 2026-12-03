<?php

namespace App\Http\Controllers\Control;

use App\Control\Audit;
use App\Models\AiUsage;
use App\Models\Business;
use App\Models\Control\PendingAction;
use App\Models\Control\Probe;
use App\Models\Control\SignInAttempt;
use App\Models\PaymentSubmission;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Facades\DB;

class OverviewController extends Controller
{
    public function index()
    {
        $period = now()->format('Y-m');
        $usage = AiUsage::where('period', $period)->with('business.subscription')->orderByDesc('requests')->limit(5)->get();
        $since = now()->subDays(30);
        $activeIds = collect(['appointments', 'orders', 'quotations', 'service_requests', 'conversations'])
            ->flatMap(fn ($t) => DB::table($t)->where('created_at', '>', $since)->distinct()->pluck('business_id'))->unique();

        return view('control.overview', [
            'byStatus' => Business::select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status'),
            'total' => Business::count(),
            'newThisWeek' => Business::where('created_at', '>', now()->subWeek())->count(),
            'active30' => $activeIds->count(),
            'trialsEnding' => Subscription::where('status', 'trial')->whereBetween('trial_ends_at', [now(), now()->addDays(7)])->count(),
            'paymentsWaiting' => PaymentSubmission::where('status', 'pending')->count(),
            'pastDue' => Subscription::where('status', 'past_due')->count(),
            'revenueMonth' => (int) SubscriptionPayment::where('verified_at', '>=', now()->startOfMonth())->sum('amount_cents'),
            'usage' => $usage,
            'jobs' => DB::table('jobs')->count(),
            'failedJobs' => DB::table('failed_jobs')->count(),
            'failedSignIns' => SignInAttempt::where('succeeded', false)->where('created_at', '>', now()->subDay())->count(),
            'probes' => Probe::where('created_at', '>', now()->subDay())->count(),
            'waiting' => PendingAction::waiting()->count(),
            'chainBroken' => Audit::chainBroken(),
            'recent' => Business::latest()->limit(5)->get(),
        ]);
    }

    /** Phone "More": the sections that don't fit in the bottom bar. */
    public function more()
    {
        return view('control.more');
    }
}
