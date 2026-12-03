<?php

namespace App\Services;

use App\Control\Audit;
use App\Models\Business;
use App\Models\Control\Admin;
use App\Models\PaymentSubmission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Plans and payments. New businesses get a 30-day Pro trial. Owners pay by GCash/bank and submit the
 * reference; Vendra Control approves it and the plan is extended. A plan that isn't renewed gets a
 * reminder 7 days before, then 7 days' grace, then drops to Libre. Nothing is ever deleted.
 */
class Billing
{
    public const TRIAL_DAYS = 30;

    public const REMIND_DAYS = 7;

    public const GRACE_DAYS = 7;

    public static function startTrial(Business $business): Subscription
    {
        $pro = Plan::byKey('pro');
        $sub = new Subscription(['status' => 'trial', 'billing_cycle' => 'monthly', 'starts_on' => now()->toDateString(), 'trial_ends_at' => now()->addDays(self::TRIAL_DAYS)]);
        $sub->business_id = $business->id;
        $pro->applyTo($sub)->save();

        return $sub;
    }

    /** Approve an owner's payment: record it and extend (or start) their plan. */
    public static function approve(PaymentSubmission $p, Admin $admin): Subscription
    {
        return DB::transaction(function () use ($p, $admin) {
            $p = PaymentSubmission::whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($p->status !== 'pending') {
                throw new RuntimeException('This payment was already reviewed.');
            }
            $business = $p->business;
            $plan = $p->plan;
            $sub = $business->subscription ?? tap(new Subscription(['starts_on' => now()->toDateString()]), fn ($s) => $s->business_id = $business->id);

            // Paying early for the same plan and cycle adds to the time left; otherwise it starts today.
            $continuing = $sub->exists && $sub->status === 'active' && $sub->plan_id === $plan->id
                && $sub->billing_cycle === $p->billing_cycle && $sub->renews_on && $sub->renews_on->isFuture();
            // Paying during the free trial keeps the trial days: paid time starts when the trial ends.
            $from = match (true) {
                $continuing => $sub->renews_on->copy(),
                $sub->status === 'trial' && $sub->trial_ends_at?->isFuture() => $sub->trial_ends_at->copy()->timezone('Asia/Manila')->startOfDay(),
                default => today(),
            };
            $sub->billing_cycle = $p->billing_cycle;
            $sub->forceFill([
                'status' => 'active', 'renews_on' => $p->billing_cycle === 'yearly' ? $from->addYearNoOverflow() : $from->addMonthNoOverflow(),
                'trial_ends_at' => null, 'grace_ends_at' => null, 'reminded_for' => null,
            ]);
            $plan->applyTo($sub)->save();

            SubscriptionPayment::create([
                'subscription_id' => $sub->id, 'amount_cents' => $p->amount_cents, 'reference' => $p->reference,
                'control_admin_id' => $admin->id, 'verified_at' => now(),
            ]);
            $p->forceFill(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();
            Audit::log('billing.payment_approved', $business, ['submission_id' => $p->id, 'plan' => $plan->key, 'cycle' => $p->billing_cycle, 'amount_cents' => $p->amount_cents, 'renews_on' => $sub->renews_on->toDateString()], $admin);
            Notifier::owners($business, 'Payment confirmed',
                "Thank you! Your {$plan->name} plan is active until ".$sub->renews_on->format('M j, Y').'.', route('dashboard.settings.billing'));

            return $sub;
        });
    }

    public static function reject(PaymentSubmission $p, Admin $admin, string $reason): void
    {
        if ($p->status !== 'pending') {
            throw new RuntimeException('This payment was already reviewed.');
        }
        $p->forceFill(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'review_note' => $reason])->save();
        Audit::log('billing.payment_rejected', $p->business, ['submission_id' => $p->id, 'reason' => $reason], $admin);
        Notifier::owners($p->business, 'Payment not confirmed',
            "We couldn't confirm your payment (reference {$p->reference}): {$reason}. You can send it again from Plan & billing.", route('dashboard.settings.billing'));
    }

    /** Owner or Control moves a business to Libre now (or the grace period ran out). */
    public static function moveToLibre(Subscription $sub, string $why): void
    {
        $libre = Plan::byKey('libre');
        $sub->billing_cycle = 'monthly';
        $sub->forceFill(['status' => 'active', 'renews_on' => null, 'trial_ends_at' => null, 'grace_ends_at' => null, 'reminded_for' => null]);
        $libre->applyTo($sub)->save();
        $business = $sub->business;
        Notifier::owners($business, 'Your plan is now Libre',
            "{$why} Your business is on the free Libre plan: everything you saved is kept, and features beyond Libre are paused until you upgrade.", route('dashboard.settings.billing'));
    }

    /**
     * Reminders, grace periods and moving to Libre. Runs daily from the scheduler and, at most every
     * few hours, after ordinary requests (free hosts sleep). Each step happens once.
     * @return array{reminded: int, overdue: int, libre: int}
     */
    public static function run(bool $force = false): array
    {
        $done = ['reminded' => 0, 'overdue' => 0, 'libre' => 0];
        if (! $force && ! Cache::add('vendra.billing.tick', 1, 3 * 3600)) {
            return $done;
        }
        $now = now();
        $subs = Subscription::withoutGlobalScopes()->with(['plan', 'business'])->whereIn('status', ['trial', 'active', 'past_due'])->get();
        foreach ($subs as $sub) {
            if (! $sub->business || $sub->plan?->isFree()) {
                continue;
            }
            $ends = match ($sub->status) {
                'trial' => $sub->trial_ends_at,
                'active' => $sub->renews_on?->copy()->endOfDay(),
                default => null,
            };

            if ($sub->status === 'past_due') {
                if ($sub->grace_ends_at && $sub->grace_ends_at->lte($now)) {
                    self::moveToLibre($sub, 'Your '.$sub->plan->name.' plan ended and no payment came in during the grace period.');
                    $done['libre']++;
                }

                continue;
            }
            if (! $ends) {
                continue;
            }
            if ($ends->lte($now)) {
                $sub->forceFill(['status' => 'past_due', 'grace_ends_at' => $ends->copy()->addDays(self::GRACE_DAYS)])->save();
                Notifier::owners($sub->business, ($sub->trial_ends_at ? 'Your trial has ended' : 'Your plan has ended').' — 7 days to renew',
                    'You keep '.$sub->plan->name.' until '.$sub->grace_ends_at->format('M j').'. After that your business moves to the free Libre plan (nothing is deleted).', route('dashboard.settings.billing'));
                $done['overdue']++;
            } elseif ($ends->lte($now->copy()->addDays(self::REMIND_DAYS)) && ! $sub->reminded_for?->isSameDay($ends)) {
                $sub->forceFill(['reminded_for' => $ends->toDateString()])->save();
                Notifier::owners($sub->business, $sub->status === 'trial' ? 'Your Pro trial ends soon' : 'Your plan renews soon',
                    'It ends on '.$ends->format('M j, Y').'. Renew from Plan & billing to keep '.$sub->plan->name.'.', route('dashboard.settings.billing'));
                $done['reminded']++;
            }
        }

        return $done;
    }

    /** "Pay ₱299 for a month", for owners' screens. */
    public static function label(Plan $plan, string $cycle): string
    {
        return peso($plan->price($cycle)).($cycle === 'yearly' ? ' / year' : ' / month');
    }

    public static function daysLeft(?Carbon $until): ?int
    {
        return $until ? max(0, (int) ceil(now()->diffInHours($until, false) / 24)) : null;
    }
}
