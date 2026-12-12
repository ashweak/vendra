<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\PaymentSubmission;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Services\Billing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Plans (Libre, Starter, Pro), what each unlocks, owners paying by GCash, reminders, grace and Libre. */
class PlanBillingTest extends TestCase
{
    use RefreshDatabase;

    private function onPlan(Business $b, string $key, string $status = 'active', array $extra = []): Subscription
    {
        $sub = new Subscription(['starts_on' => now()->toDateString()]);
        $sub->business_id = $b->id;
        Plan::byKey($key)->applyTo($sub);
        $sub->forceFill(array_merge(['status' => $status, 'billing_cycle' => 'monthly', 'renews_on' => $key === 'libre' ? null : now()->addDays(20)->toDateString()], $extra))->save();

        return $sub;
    }

    public function test_the_three_plans_are_seeded_with_their_limits(): void
    {
        $this->assertSame(['libre', 'starter', 'pro'], Plan::orderBy('sort')->pluck('key')->all());
        $libre = Plan::byKey('libre');
        $this->assertTrue($libre->isFree());
        $this->assertSame([0, 100, 1], [$libre->staff_limit, $libre->ai_monthly_limit, $libre->module_limit]);
        $starter = Plan::byKey('starter');
        $this->assertSame([29900, 299000, 3, 500], [$starter->price_monthly_cents, $starter->price_yearly_cents, $starter->staff_limit, $starter->ai_monthly_limit]);
        $this->assertFalse($starter->has('messenger'));
        $this->assertTrue(Plan::byKey('pro')->has('messenger'));
    }

    public function test_yearly_prices_give_two_months_free_and_limits_grow_with_the_plan(): void
    {
        $plans = Plan::orderBy('sort')->get();
        foreach ($plans->reject->isFree() as $p) {
            $this->assertSame($p->price_monthly_cents * 10, $p->price_yearly_cents, "{$p->name}: yearly is 10 months");
            $this->assertSame($p->price_yearly_cents, $p->price('yearly'));
            $this->assertSame($p->price_monthly_cents, $p->price('monthly'));
        }
        // Each plan allows at least as much as the one before it.
        foreach ($plans->values() as $i => $p) {
            if ($i === 0) {
                continue;
            }
            $prev = $plans->values()[$i - 1];
            $this->assertGreaterThanOrEqual($prev->staff_limit, $p->staff_limit);
            $this->assertGreaterThanOrEqual($prev->ai_monthly_limit, $p->ai_monthly_limit);
            $this->assertEmpty(array_diff($prev->features ?? [], $p->features ?? []), "{$p->name} keeps every feature of {$prev->name}");
        }
    }

    public function test_libre_locks_paid_features_and_keeps_one_module(): void
    {
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $this->onPlan($b, 'libre');
        $b->refresh();

        $this->assertSame(['appointments'], $b->activeModules());
        $this->assertSame(['orders', 'quotations', 'service_requests'], $b->pausedModules());
        $this->assertFalse($b->moduleEnabled('orders'));

        $this->actingAs($owner)->get(route('dashboard.reports'))->assertRedirect(route('dashboard.settings.billing'));
        $this->actingAs($owner)->get(route('dashboard.catalog.import'))->assertRedirect(route('dashboard.settings.billing'));
        $this->actingAs($owner)->put(route('dashboard.settings.appearance'), ['layout' => 'brochure', 'palette' => 'ocean'])->assertSessionHasErrors('layout');
        $this->actingAs($owner)->get(route('dashboard.settings.appearance'))->assertOk()->assertSee('See plans')
            ->assertSee('— included in Starter and Pro. You', false);
        $this->get(route('public.home', $b->slug))->assertOk()->assertSee('Made with Vendra');

        // Owner only: no team members on Libre.
        $this->actingAs($owner)->post(route('dashboard.team.store'), ['name' => 'Bea', 'email' => 'bea@example.test', 'role' => 'staff'])->assertSessionHasErrors('rule');
    }

    public function test_a_business_without_a_subscription_keeps_full_access(): void
    {
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $this->assertSame('pro', $b->plan()->key);
        $this->actingAs($owner)->get(route('dashboard.reports'))->assertOk();
        $this->get(route('public.home', $b->slug))->assertOk()->assertDontSee('Made with Vendra');
    }

    public function test_owner_sends_a_payment_and_control_confirms_it(): void
    {
        PlatformSetting::put('billing.pay', ['gcash_number' => '0917 000 0000', 'gcash_name' => 'L. A.', 'bank' => '']);
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $this->onPlan($b, 'libre');

        $this->actingAs($owner)->get(route('dashboard.settings.billing'))->assertOk()
            ->assertSee('0917 000 0000')->assertSee('Libre')->assertSee('₱299.00', false);

        $this->actingAs($owner)->post(route('dashboard.settings.billing.pay'), ['choice' => 'libre:monthly', 'reference' => 'ABCD1234'])->assertSessionHasErrors('choice');
        $this->actingAs($owner)->post(route('dashboard.settings.billing.pay'), [
            'choice' => 'starter:yearly', 'reference' => 'GC 1234 5678',
            'proof' => UploadedFile::fake()->image('receipt.png', 400, 700),
        ])->assertSessionHasNoErrors();
        $p = PaymentSubmission::firstOrFail();
        $this->assertSame([299000, 'yearly', 'pending'], [$p->amount_cents, $p->billing_cycle, $p->status]);
        $this->assertContains($p->proof_mime, ['image/webp', 'image/jpeg', 'image/png']);
        $this->assertNotEmpty($p->proof_data);

        // Only one waiting payment at a time.
        $this->actingAs($owner)->post(route('dashboard.settings.billing.pay'), ['choice' => 'pro:monthly', 'reference' => 'SECOND1'])->assertSessionHasErrors();
        $this->actingAs($owner)->get(route('dashboard.settings.billing'))->assertSee('checking the payment');

        $admin = \App\Models\Control\Admin::create(['name' => 'Lance', 'email' => 'l@example.test', 'role' => 'super', 'webauthn_handle' => bin2hex(random_bytes(16)), 'active_at' => now()]);
        $sub = Billing::approve($p, $admin);
        $this->assertSame(['starter', 'active', 'yearly'], [$sub->plan->key, $sub->status, $sub->billing_cycle]);
        $this->assertSame(now()->addYearNoOverflow()->toDateString(), $sub->renews_on->toDateString());
        $this->assertSame(3, $sub->staff_limit);
        $this->assertSame(1, $sub->payments()->count());
        $this->assertTrue($b->fresh()->hasFeature('reports'));
        $this->assertTrue($owner->notifications()->get()->contains(fn ($n) => ($n->data['title'] ?? '') === 'Payment confirmed'));

        $this->expectException(\RuntimeException::class);
        Billing::approve($p, $admin);
    }

    public function test_paying_during_the_trial_keeps_the_trial_days(): void
    {
        $b = $this->makeBusiness();
        $this->addMember($b, 'owner');
        $sub = Billing::startTrial($b);
        $this->assertSame('trial', $sub->status);
        $this->assertSame(now()->addDays(30)->toDateString(), $sub->trial_ends_at->toDateString());

        $p = new PaymentSubmission(['plan_id' => Plan::byKey('pro')->id, 'billing_cycle' => 'monthly', 'amount_cents' => 69900, 'reference' => 'REF-TRIAL', 'status' => 'pending']);
        $p->business_id = $b->id;
        $p->save();
        $admin = \App\Models\Control\Admin::create(['name' => 'Lance', 'email' => 'l@example.test', 'role' => 'super', 'webauthn_handle' => bin2hex(random_bytes(16)), 'active_at' => now()]);
        $sub = Billing::approve($p, $admin);
        $this->assertSame($sub->fresh()->renews_on->toDateString(), now()->timezone('Asia/Manila')->addDays(30)->startOfDay()->addMonthNoOverflow()->toDateString());
    }

    public function test_reminder_then_grace_then_libre_and_nothing_is_deleted(): void
    {
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $this->service($b);
        $sub = $this->onPlan($b, 'pro', 'active', ['renews_on' => now()->addDays(5)->toDateString()]);

        $this->assertSame(['reminded' => 1, 'overdue' => 0, 'libre' => 0], Billing::run(true));
        $this->assertSame(['reminded' => 0, 'overdue' => 0, 'libre' => 0], Billing::run(true), 'one reminder per period');
        $this->actingAs($owner)->get(route('dashboard.overview'))->assertOk()->assertSee('renews on');

        $this->travel(6)->days();
        $this->assertSame(1, Billing::run(true)['overdue']);
        $this->assertSame('past_due', $sub->fresh()->status);
        $this->assertTrue($b->fresh()->hasFeature('messenger'), 'still Pro during the grace period');
        $this->actingAs($owner)->get(route('dashboard.overview'))->assertOk()->assertSee('Renew by');

        $this->travel(8)->days();
        $this->assertSame(1, Billing::run(true)['libre']);
        $sub = $sub->fresh();
        $this->assertSame(['libre', 'active', 0], [$sub->plan->key, $sub->status, $sub->staff_limit]);
        $this->assertSame(1, $b->catalogItems()->count());
        $this->assertSame(['appointments', 'orders', 'quotations', 'service_requests'], $b->fresh()->modules, 'saved modules are kept, only paused');
        $this->assertSame(['reminded' => 0, 'overdue' => 0, 'libre' => 0], Billing::run(true), 'Libre has no end date');
    }

    public function test_owner_can_move_to_libre_only_after_confirming(): void
    {
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $this->onPlan($b, 'starter');
        $this->actingAs($owner)->post(route('dashboard.settings.billing.libre'))->assertSessionHasErrors('confirm');
        $this->actingAs($owner)->post(route('dashboard.settings.billing.libre'), ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame('libre', $b->fresh()->subscription->plan->key);
    }

    public function test_staff_cannot_open_billing(): void
    {
        $b = $this->makeBusiness();
        $staff = $this->addMember($b, 'staff');
        $this->actingAs($staff)->get(route('dashboard.settings.billing'))->assertForbidden();
    }

    public function test_payment_history_includes_payments_recorded_by_vendra(): void
    {
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $sub = $this->onPlan($b, 'starter');
        $sub->payments()->create(['amount_cents' => 299000, 'reference' => 'BANK-REC-777', 'verified_at' => now()]);

        $this->actingAs($owner)->get(route('dashboard.settings.billing'))->assertOk()
            ->assertSee('BANK-REC-777')->assertSee('₱2,990.00', false)->assertDontSee('No payments yet.');
    }

    public function test_the_automatic_check_runs_at_most_every_three_hours(): void
    {
        $b = $this->makeBusiness();
        $this->addMember($b, 'owner');
        $this->onPlan($b, 'pro', 'active', ['renews_on' => now()->addDays(3)->toDateString()]);
        \Illuminate\Support\Facades\Cache::forget('vendra.billing.tick');

        $this->assertSame(1, Billing::run()['reminded']);
        $this->onPlan($this->makeBusiness(), 'pro', 'active', ['renews_on' => now()->addDays(2)->toDateString()]);
        $this->assertSame(0, Billing::run()['reminded'], 'throttled: the second business waits for the next run');
        $this->travel(3)->hours();
        $this->travel(1)->minutes();
        $this->assertSame(1, Billing::run()['reminded']);
    }

    public function test_locked_features_answer_json_requests_with_402(): void
    {
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $this->onPlan($b, 'libre');
        $this->actingAs($owner)->getJson(route('dashboard.reports'))->assertStatus(402)->assertJsonStructure(['message']);
    }
}
