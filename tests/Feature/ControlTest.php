<?php

namespace Tests\Feature;

use App\Control\Audit;
use App\Control\PendingActions;
use App\Models\Business;
use App\Models\Control\Admin;
use App\Models\Control\AuditEntry;
use App\Models\Control\ControlSession;
use App\Models\Control\Probe;
use App\Models\PaymentSubmission;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\SupportGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakePasskey;
use Tests\TestCase;

/** Vendra Control: separate app, passkey-only, step-up, delayed changes, tamper-evident log. */
class ControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['control.origin' => 'http://localhost', 'control.alert_email' => 'alerts@example.test']);
    }

    /** Creates an admin from the command line and registers a software passkey through the real enrolment page. */
    private function enrol(string $email = 'lance@example.test', string $role = 'super'): array
    {
        Artisan::call('control:admin', ['email' => $email, 'name' => 'Lance', '--role' => $role, '--url-only' => true]);
        $url = trim(Artisan::output());
        $this->assertStringContainsString('/ctl-test/enrol/', $url);
        $path = parse_url($url, PHP_URL_PATH);

        $this->get($path)->assertOk()->assertSee('Create passkey');
        $options = $this->postJson($path.'/options')->assertOk()->json();
        $this->assertSame('required', $options['publicKey']['authenticatorSelection']['userVerification']);
        $this->assertSame('required', $options['publicKey']['authenticatorSelection']['residentKey']);

        $pk = new FakePasskey('http://localhost');
        $this->postJson($path, ['credential' => $pk->create($options), 'name' => 'Test phone'])->assertOk()->assertJson(['redirect' => route('control.codes')]);
        $this->get(route('control.codes'))->assertOk()->assertSee('Save your recovery codes');
        $this->get($path)->assertNotFound(); // one use only

        return [Admin::where('email', $email)->firstOrFail(), $pk];
    }

    private function signIn(FakePasskey $pk): void
    {
        $options = $this->postJson(route('control.login.options'))->assertOk()->json();
        $this->postJson(route('control.login.verify'), ['credential' => $pk->get($options)])->assertOk()->assertJsonStructure(['redirect']);
    }

    /** After travelling in time: the session was in use and the passkey was just tapped. */
    private function stillHere(): void
    {
        ControlSession::whereNull('ended_at')->update(['last_seen_at' => now(), 'stepped_up_at' => now(), 'created_at' => now()]);
    }

    private function signOut(): void
    {
        $this->post(route('control.logout'))->assertRedirect(route('control.login'));
    }

    public function test_passkey_enrolment_sign_in_and_sign_out(): void
    {
        [$admin, $pk] = $this->enrol();
        $this->assertSame(1, $admin->passkeys()->count());
        $this->assertSame(10, $admin->recoveryCodes()->whereNull('used_at')->count());
        $this->get(route('control.overview'))->assertOk()->assertSee('Overview')->assertSee('aria-label="Control"', false);

        $this->signOut();
        $this->get(route('control.overview'))->assertRedirect(route('control.login'));
        $this->signIn($pk);
        $this->get(route('control.overview'))->assertOk();
        $this->assertSame(2, ControlSession::where('control_admin_id', $admin->id)->count());
        $this->assertTrue(AuditEntry::where('action', 'auth.signed_in')->exists());
    }

    public function test_bad_passkey_answers_are_refused(): void
    {
        [, $pk] = $this->enrol();
        $this->signOut();

        // A look-alike site: the browser reports its own origin, which isn't Control's.
        $options = $this->postJson(route('control.login.options'))->json();
        $this->postJson(route('control.login.verify'), ['credential' => $pk->get($options, 'http://evil.localhost')])->assertStatus(422);
        // The challenge was used up by that attempt; reusing an old answer fails too.
        $old = $pk->get($options);
        $this->postJson(route('control.login.verify'), ['credential' => $old])->assertStatus(422);
        // A passkey nobody registered.
        $stranger = new FakePasskey('http://localhost');
        $options = $this->postJson(route('control.login.options'))->json();
        $this->postJson(route('control.login.verify'), ['credential' => $stranger->get($options)])->assertStatus(422);
        // A device that skipped the fingerprint / PIN check.
        $pk->userVerified = false;
        $options = $this->postJson(route('control.login.options'))->json();
        $this->postJson(route('control.login.verify'), ['credential' => $pk->get($options)])->assertStatus(422);

        $this->get(route('control.overview'))->assertRedirect(route('control.login'));
        $this->assertGreaterThanOrEqual(3, DB::table('control_sign_in_attempts')->where('succeeded', false)->count());
    }

    public function test_control_is_isolated_from_vendra_accounts_and_sessions(): void
    {
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        // A signed-in Vendra owner is just a visitor to Control.
        $this->actingAs($owner)->get(route('control.overview'))->assertRedirect(route('control.login'));
        $this->actingAs($owner)->get('/admin')->assertNotFound();
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.index'));

        // Control pages have their own strict headers and cookie.
        $r = $this->get(route('control.login'))->assertOk();
        $csp = $r->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertSame('DENY', $r->headers->get('X-Frame-Options'));
        $this->assertSame('noindex, nofollow', $r->headers->get('X-Robots-Tag'));
        $this->assertSame('no-store, private', $r->headers->get('Cache-Control'));
        // Not no-referrer: browsers would then send "Origin: null" on form posts and every change would be refused.
        $this->assertSame('same-origin', $r->headers->get('Referrer-Policy'));
        $this->assertNotNull(collect($r->headers->getCookies())->first(fn ($c) => $c->getName() === 'vendra_ctl' && $c->isHttpOnly() && $c->getSameSite() === 'strict'));
        $this->assertStringNotContainsString('<script>', $r->getContent());
        $this->assertStringNotContainsString(' style="', $r->getContent());
    }

    public function test_risky_actions_need_a_fresh_passkey_tap(): void
    {
        [$admin, $pk] = $this->enrol();
        $b = $this->makeBusiness();
        ControlSession::where('control_admin_id', $admin->id)->update(['stepped_up_at' => now()->subMinutes(10)]);

        $this->post(route('control.businesses.status', $b), ['to' => 'suspended', 'reason' => 'Unpaid'])->assertRedirect(route('control.step-up'));
        $this->assertDatabaseCount('control_pending_actions', 0);

        $options = $this->postJson(route('control.step-up.options'))->assertOk()->json();
        $this->assertCount(1, $options['publicKey']['allowCredentials']); // only this admin's passkeys
        $this->postJson(route('control.step-up.verify'), ['credential' => $pk->get($options)])->assertOk();
        $this->from(route('control.businesses.show', $b))->post(route('control.businesses.status', $b), ['to' => 'suspended', 'reason' => 'Unpaid'])
            ->assertRedirect(route('control.businesses.show', $b));
        $this->assertDatabaseCount('control_pending_actions', 1);
    }

    public function test_suspending_waits_and_can_be_cancelled(): void
    {
        [$admin] = $this->enrol();
        $b = $this->makeBusiness();
        $this->post(route('control.businesses.status', $b), ['to' => 'suspended', 'reason' => 'Unpaid fees'])->assertSessionHasNoErrors();
        $this->assertSame('active', $b->fresh()->status);
        $this->assertSame(0, PendingActions::runDue(true)); // not yet

        $this->travel(16)->minutes();
        $this->assertSame(1, PendingActions::runDue(true));
        $this->assertSame('suspended', $b->fresh()->status);

        // Reactivating, then cancelling before it runs.
        $this->stillHere();
        $this->post(route('control.businesses.status', $b), ['to' => 'active', 'reason' => 'Paid'])->assertSessionHasNoErrors();
        $pending = \App\Models\Control\PendingAction::waiting()->firstOrFail();
        $this->post(route('control.security.pending.cancel', $pending))->assertSessionHasNoErrors();
        $this->travel(20)->minutes();
        $this->assertSame(0, PendingActions::runDue(true));
        $this->assertSame('suspended', $b->fresh()->status);
        $this->assertTrue(AuditEntry::where('action', 'pending.cancelled')->exists());
    }

    public function test_roles_limit_what_each_admin_can_do(): void
    {
        [, $super] = $this->enrol('boss@example.test', 'super');
        $this->signOut();
        [, $auditor] = $this->enrol('auditor@example.test', 'auditor');
        $b = $this->makeBusiness();

        $this->get(route('control.businesses.show', $b))->assertOk()->assertDontSee('Save plan')->assertDontSee('>Suspend<', false);
        $this->get(route('control.security.audit'))->assertOk();
        $this->put(route('control.businesses.plan', $b), ['plan_id' => Plan::byKey('starter')->id, 'billing_cycle' => 'monthly', 'status' => 'active'])->assertForbidden();
        $this->get(route('control.billing'))->assertOk()->assertDontSee('Save payment details')->assertDontSee('Save Starter');
        $this->post(route('control.businesses.status', $b), ['to' => 'suspended', 'reason' => 'x'])->assertForbidden();
        $this->post(route('control.security.admins.add'), ['name' => 'X', 'email' => 'x@example.test', 'role' => 'super'])->assertForbidden();
        $this->signOut();

        [, $billing] = $this->enrol('billing@example.test', 'billing');
        $this->put(route('control.businesses.plan', $b), ['plan_id' => Plan::byKey('starter')->id, 'billing_cycle' => 'monthly', 'status' => 'active', 'renews_on' => '2026-12-16'])->assertSessionHasNoErrors();
        $sub = $b->fresh()->subscription;
        $this->assertSame([29900, 500, 3, 'Starter'], [$sub->monthly_fee_cents, $sub->ai_monthly_limit, $sub->staff_limit, $sub->plan_name]);
        $this->put(route('control.billing.plan', Plan::byKey('starter')), ['name' => 'Starter', 'price_monthly' => 1, 'price_yearly' => 1, 'staff_limit' => 1, 'ai_monthly_limit' => 1])->assertForbidden();
        $this->post(route('control.businesses.status', $b), ['to' => 'suspended', 'reason' => 'x'])->assertForbidden();
    }

    public function test_audit_log_is_hash_chained_and_tampering_freezes_control(): void
    {
        [$admin] = $this->enrol();
        $b = $this->makeBusiness();
        $this->post(route('control.businesses.note', $b), ['body' => 'Called the owner.'])->assertRedirect();
        $this->assertDatabaseHas('control_notes', ['body' => 'Called the owner.']);
        $this->assertTrue(Audit::verify()['ok']);

        // Model-level edits are refused outright.
        try {
            AuditEntry::first()->update(['action' => 'nothing']);
            $this->fail('Audit rows must not be editable.');
        } catch (\LogicException) {
        }

        // A direct database edit is caught by the chain check, and Control turns read-only.
        DB::table('control_audit_logs')->where('action', 'business.note_added')->update(['admin_name' => 'Someone else']);
        $this->assertFalse(Audit::verify()['ok']);
        $this->post(route('control.businesses.note', $b), ['body' => 'More'])->assertStatus(423);
        $this->get(route('control.overview'))->assertOk()->assertSee('The audit log check failed');
        DB::table('control_audit_logs')->where('action', 'business.note_added')->update(['admin_name' => $admin->name]);
        $this->assertTrue(Audit::verify()['ok']);
        $this->post(route('control.businesses.note', $b), ['body' => 'Back to normal'])->assertRedirect();
        $this->assertDatabaseHas('control_notes', ['body' => 'Back to normal']);
    }

    public function test_scanners_hitting_decoys_are_logged_and_blocked(): void
    {
        foreach (['/admin', '/wp-login.php', '/admin/users', '/.env'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->post('/wp-admin/setup')->assertNotFound();
        $this->assertSame(5, Probe::count());
        $this->get(route('control.login'))->assertOk();

        Probe::insert(array_fill(0, 20, ['ip' => '127.0.0.1', 'path' => '/admin', 'user_agent' => 'bot', 'created_at' => now()]));
        $this->get(route('control.login'))->assertNotFound();
    }

    public function test_lockdown_cross_site_posts_and_demo_viewer(): void
    {
        [, $pk] = $this->enrol();
        $b = $this->makeBusiness();
        // Another site can't post into Control, even with the cookie.
        $this->withHeaders(['Origin' => 'https://evil.example'])->post(route('control.businesses.note', $b), ['body' => 'x'])->assertForbidden();
        $u = parse_url(route('control.login'));
        $origin = $u['scheme'].'://'.$u['host'].(isset($u['port']) ? ':'.$u['port'] : '');
        $this->withHeaders(['Origin' => $origin, 'Sec-Fetch-Site' => 'cross-site'])->post(route('control.businesses.note', $b), ['body' => 'x'])->assertForbidden();
        $this->withHeaders(['Origin' => $origin, 'Sec-Fetch-Site' => 'same-origin'])->from(route('control.businesses.show', $b))
            ->post(route('control.businesses.note', $b), ['body' => 'ok'])->assertRedirect(route('control.businesses.show', $b));
        $this->assertDatabaseHas('control_notes', ['body' => 'ok']);
        $this->assertDatabaseMissing('control_notes', ['body' => 'x']);

        config(['control.lockdown' => true]);
        $this->post(route('control.businesses.note', $b), ['body' => 'x'])->assertStatus(503);
        $this->postJson(route('control.login.options'))->assertStatus(503);
        $this->get(route('control.overview'))->assertOk()->assertSee('Lockdown is on');
        config(['control.lockdown' => false]);
        $this->signOut();

        config(['control.lockdown' => true]);
        $this->get(route('control.login'))->assertOk()->assertSee('locked down');
        config(['control.lockdown' => false]);

        // Demo viewer: only in demo mode, and read-only.
        $this->post(route('control.demo'))->assertNotFound();
        config(['control.demo' => true]);
        Admin::create(['name' => 'Demo viewer', 'email' => 'viewer@control.vendra.test', 'role' => 'auditor', 'is_demo' => true, 'webauthn_handle' => bin2hex(random_bytes(32)), 'active_at' => now()]);
        $this->post(route('control.demo'))->assertRedirect(route('control.overview'));
        $this->get(route('control.overview'))->assertOk()->assertSee('Public demo: read-only');
        foreach (['control.businesses', 'control.users', 'control.support', 'control.system', 'control.security', 'control.security.audit', 'control.more'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->post(route('control.businesses.note', $b), ['body' => 'x'])->assertForbidden();
        $this->post(route('control.security.verify'))->assertForbidden();
        $this->get(route('control.step-up'))->assertForbidden();
    }

    public function test_locking_a_vendra_user_signs_them_out_and_blocks_sign_in(): void
    {
        $this->enrol();
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $owner->forceFill(['password' => 'secret-pass-123'])->save();

        $this->get(route('control.users', ['q' => $owner->name]))->assertOk()->assertDontSee($owner->email);
        $this->post(route('control.users.reveal', $owner))->assertRedirect();
        $this->post(route('control.users.lock', $owner), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('control.users.lock', $owner), ['reason' => 'Reported stolen phone'])->assertSessionHasNoErrors();
        $this->assertNotNull($owner->fresh()->locked_at);

        // Their existing session ends on the next request, and they can't sign back in.
        $this->actingAs($owner->fresh(), 'web')->get(route('dashboard.overview'))->assertRedirect(route('login'));
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        $this->post(route('login'), ['email' => $owner->email, 'password' => 'secret-pass-123'])->assertSessionHasErrors('email');
        $this->assertTrue(AuditEntry::where('action', 'user.locked')->exists());
    }

    public function test_support_view_needs_the_owners_grant_to_this_admin(): void
    {
        [$admin] = $this->enrol();
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');

        // The owner sees Control support people and grants access to one of them.
        $this->actingAs($owner, 'web')->get(route('dashboard.settings.data'))->assertOk()->assertSee('Lance');
        $this->actingAs($owner, 'web')->post(route('dashboard.settings.support.grant'), ['control_admin_id' => $admin->id, 'hours' => 1, 'reason' => 'Booking help'])->assertSessionHasNoErrors();
        $grant = SupportGrant::firstOrFail();
        $this->actingAs($owner, 'web')->get(route('dashboard.overview'))->assertSee('Vendra support (Lance) can view this business');

        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        $this->get(route('control.support.show', $grant))->assertOk()->assertSee('under the owner')->assertSee('Read-only');
        $this->assertTrue(AuditEntry::where('action', 'support.viewed')->exists());
    }

    public function test_expired_or_foreign_grants_are_refused(): void
    {
        [$admin] = $this->enrol('one@example.test');
        $other = Admin::create(['name' => 'Other', 'email' => 'other@example.test', 'role' => 'support', 'webauthn_handle' => bin2hex(random_bytes(32)), 'active_at' => now()]);
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $g = SupportGrant::create(['business_id' => $b->id, 'granted_by' => $owner->id, 'control_admin_id' => $other->id, 'reason' => 'x', 'expires_at' => now()->addHour()]);
        $this->get(route('control.support.show', $g))->assertForbidden();
        $mine = SupportGrant::create(['business_id' => $b->id, 'granted_by' => $owner->id, 'control_admin_id' => $admin->id, 'reason' => 'x', 'expires_at' => now()->subMinute()]);
        $this->get(route('control.support.show', $mine))->assertForbidden();
    }

    public function test_sessions_time_out_and_end_when_the_browser_changes(): void
    {
        [$admin] = $this->enrol();
        $this->get(route('control.overview'))->assertOk();
        $this->travel(16)->minutes();
        $this->get(route('control.overview'))->assertRedirect(route('control.login'));
        $this->assertNotNull(ControlSession::where('control_admin_id', $admin->id)->first()->ended_at);
    }

    public function test_a_copied_cookie_in_another_browser_is_useless(): void
    {
        $this->enrol();
        $this->get(route('control.overview'))->assertOk();
        $this->withHeaders(['User-Agent' => 'SomeOtherBrowser/1.0'])->get(route('control.overview'))->assertRedirect(route('control.login'));
    }

    public function test_recovery_code_waits_a_day_then_replaces_the_passkey(): void
    {
        Artisan::call('control:admin', ['email' => 'lance@example.test', 'name' => 'Lance', '--url-only' => true]);
        $path = parse_url(trim(Artisan::output()), PHP_URL_PATH);
        $options = $this->postJson($path.'/options')->json();
        $pk = new FakePasskey('http://localhost');
        $this->postJson($path, ['credential' => $pk->create($options)])->assertOk();
        $html = $this->get(route('control.codes'))->getContent();
        preg_match_all('/[A-Z2-9]{5}-[A-Z2-9]{5}/', $html, $m);
        $this->assertCount(10, $m[0]);
        $code = $m[0][0];
        $this->signOut();

        $this->post(route('control.recover.submit'), ['email' => 'lance@example.test', 'code' => 'WRONG-CODE1'])->assertSessionHasErrors('code');
        $this->post(route('control.recover.submit'), ['email' => 'lance@example.test', 'code' => $code])->assertSessionHas('status');
        $this->post(route('control.recover.submit'), ['email' => 'lance@example.test', 'code' => $code])->assertSessionHas('status');
        $this->postJson(route('control.recover.options'))->assertForbidden(); // still waiting

        $this->travel(25)->hours();
        $this->post(route('control.recover.submit'), ['email' => 'lance@example.test', 'code' => $code])->assertRedirect(route('control.recover'));
        $this->get(route('control.recover'))->assertSee('Register a new passkey');
        $options = $this->postJson(route('control.recover.options'))->assertOk()->json();
        $new = new FakePasskey('http://localhost');
        $this->postJson(route('control.recover.passkey'), ['credential' => $new->create($options)])->assertOk();
        $this->get(route('control.codes'))->assertOk();

        $admin = Admin::where('email', 'lance@example.test')->first();
        $this->assertSame(2, $admin->passkeys()->count());
        $this->assertSame(10, $admin->recoveryCodes()->whereNull('used_at')->count()); // fresh set; old ones retired
        $this->post(route('control.recover.submit'), ['email' => 'lance@example.test', 'code' => $code])->assertSessionHasErrors('code');
    }

    public function test_adding_an_admin_waits_then_emails_a_one_time_link(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->enrol();
        $this->post(route('control.security.admins.add'), ['name' => 'Helper', 'email' => 'helper@example.test', 'role' => 'support'])->assertSessionHasNoErrors();
        $helper = Admin::where('email', 'helper@example.test')->first();
        $this->assertNull($helper->active_at);
        $this->assertDatabaseCount('control_enrolments', 1); // only the first admin's

        $this->travel(25)->hours();
        PendingActions::runDue(true);
        $this->stillHere();
        $this->assertNotNull($helper->fresh()->active_at);
        $this->assertDatabaseCount('control_enrolments', 2);
    }

    public function test_the_last_super_admin_cannot_be_removed_or_demoted(): void
    {
        [$admin] = $this->enrol();
        $this->post(route('control.security.admins.remove', $admin))->assertSessionHasErrors('role');
        $this->post(route('control.security.admins.role', $admin), ['role' => 'auditor'])->assertSessionHasErrors('role');
        $this->assertDatabaseCount('control_pending_actions', 0);
    }

    public function test_passkeys_and_sessions_are_managed_from_security(): void
    {
        [$admin, $pk] = $this->enrol();
        $this->get(route('control.security'))->assertOk()->assertSee('Test phone')->assertSee('This device');

        $options = $this->postJson(route('control.security.passkeys.options'))->assertOk()->json();
        $this->assertCount(1, $options['publicKey']['excludeCredentials']); // can't register the same one twice
        $second = new FakePasskey('http://localhost');
        $this->postJson(route('control.security.passkeys.add'), ['credential' => $second->create($options), 'name' => 'Laptop'])->assertOk();
        $this->assertSame(2, $admin->passkeys()->count());

        $first = $admin->passkeys()->where('name', 'Test phone')->first();
        $this->delete(route('control.security.passkeys.remove', $first))->assertSessionHasNoErrors();
        $last = $admin->passkeys()->first();
        $this->delete(route('control.security.passkeys.remove', $last))->assertSessionHasErrors('passkey');

        $this->post(route('control.security.verify'))->assertSessionHas('status');
    }

    public function test_every_control_page_renders_for_a_super_admin(): void
    {
        [$admin] = $this->enrol();
        $b = $this->makeBusiness();
        $this->addMember($b, 'owner');
        foreach (['control.overview', 'control.more', 'control.businesses', 'control.users', 'control.support', 'control.system', 'control.security', 'control.security.audit'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('style="', false);
        }
        $this->get(route('control.businesses.show', $b))->assertOk()->assertSee($b->name);
        $this->get(route('control.businesses', ['q' => '%', 'status' => 'active']))->assertOk();
        $this->get(route('control.businesses', ['status' => 'bogus']))->assertSessionHasErrors('status');
    }

    public function test_bootstrap_prints_a_link_only_until_an_admin_has_a_passkey(): void
    {
        $this->artisan('control:bootstrap', ['email' => 'Lance@Example.test'])->assertSuccessful()->expectsOutputToContain('/ctl-test/enrol/');
        $admin = Admin::where('email', 'lance@example.test')->firstOrFail();
        $this->assertSame('super', $admin->role);

        // Restarting before the passkey is registered gives a fresh link for the same admin only.
        $this->artisan('control:bootstrap', ['email' => 'lance@example.test'])->assertSuccessful()->expectsOutputToContain('/ctl-test/enrol/');
        $this->artisan('control:bootstrap', ['email' => 'someone.else@example.test'])->assertFailed();
        $this->assertSame(1, Admin::count());

        // Once a passkey exists, bootstrap does nothing.
        $admin->passkeys()->create(['name' => 'Phone', 'credential_id' => 'abc', 'public_key' => 'pem', 'sign_count' => 0]);
        $before = \App\Models\Control\Enrolment::count();
        $this->artisan('control:bootstrap', ['email' => 'attacker@example.test'])->assertSuccessful()->expectsOutputToContain('bootstrap is off');
        $this->assertSame($before, \App\Models\Control\Enrolment::count());
        $this->assertSame(1, Admin::count());
    }

    public function test_billing_queue_confirms_or_rejects_payments_and_edits_plans(): void
    {
        [$admin] = $this->enrol();
        $b = $this->makeBusiness(['name' => 'Ganda Salon']);
        $owner = $this->addMember($b, 'owner');
        $make = function (string $ref) use ($b, $owner) {
            $p = new PaymentSubmission(['plan_id' => Plan::byKey('starter')->id, 'billing_cycle' => 'monthly', 'amount_cents' => 29900, 'reference' => $ref,
                'status' => 'pending', 'submitted_by' => $owner->id, 'proof_mime' => 'image/png', 'proof_data' => base64_encode('png-bytes')]);
            $p->business_id = $b->id;
            $p->save();

            return $p;
        };
        $p1 = $make('GC-111');

        $this->get(route('control.overview'))->assertOk()->assertSee('1 payment(s) to confirm')->assertSee('(1 to confirm)');
        $this->get(route('control.billing'))->assertOk()->assertSee('Ganda Salon')->assertSee('GC-111')->assertSee('₱299.00', false)
            ->assertSee('aria-label="Control"', false);
        $this->get(route('control.billing.proof', $p1))->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private');

        // Confirming needs a fresh passkey tap.
        ControlSession::whereNull('ended_at')->update(['stepped_up_at' => now()->subHour()]);
        $this->post(route('control.billing.approve', $p1))->assertRedirect(route('control.step-up'));
        $this->assertSame('pending', $p1->fresh()->status);
        $this->stillHere();
        $this->post(route('control.billing.approve', $p1))->assertSessionHasNoErrors();
        $this->assertSame('approved', $p1->fresh()->status);
        $this->assertSame($admin->id, $p1->fresh()->reviewed_by);
        $this->assertSame('starter', $b->fresh()->subscription->plan->key);
        $this->assertTrue(AuditEntry::where('action', 'billing.payment_approved')->exists());
        $this->post(route('control.billing.approve', $p1))->assertSessionHasErrors('payment');

        $p2 = $make('GC-222');
        $this->post(route('control.billing.reject', $p2), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('control.billing.reject', $p2), ['reason' => 'No GCash payment with this reference'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'No GCash payment with this reference'], [$p2->fresh()->status, $p2->fresh()->review_note]);

        // How owners pay, and plan edits that reach every business on the plan.
        $this->post(route('control.billing.settings'), ['gcash_number' => '0917 123 4567', 'gcash_name' => 'Lance A.', 'bank' => ''])->assertSessionHasNoErrors();
        $this->assertSame('0917 123 4567', PlatformSetting::get('billing.pay')['gcash_number']);
        $this->post(route('control.billing.settings'), ['gcash_number' => '<script>'])->assertSessionHasErrors('gcash_number');

        $starter = Plan::byKey('starter');
        $this->put(route('control.billing.plan', $starter), ['name' => 'Starter', 'tagline' => 'For growing shops', 'price_monthly' => 349, 'price_yearly' => 3490,
            'staff_limit' => 4, 'ai_monthly_limit' => 600, 'module_limit' => '', 'features' => ['reports', 'gallery']])->assertSessionHasNoErrors();
        $sub = $b->fresh()->subscription;
        $this->assertSame([4, 600, 34900], [$sub->staff_limit, $sub->ai_monthly_limit, $sub->monthly_fee_cents]);
        $this->assertFalse($b->fresh()->hasFeature('csv_import'));
        $this->put(route('control.billing.plan', Plan::byKey('libre')), ['name' => 'Libre', 'price_monthly' => 10, 'price_yearly' => 0, 'staff_limit' => 0, 'ai_monthly_limit' => 100, 'module_limit' => 1])
            ->assertSessionHasErrors('price_monthly');
        $this->assertTrue(AuditEntry::where('action', 'billing.plan_changed')->exists());
    }

    public function test_system_page_sends_a_test_email(): void
    {
        $this->enrol();
        config(['mail.default' => 'log']);
        $this->get(route('control.system'))->assertOk()->assertSee('Send a test email')->assertSee(route('webhooks.messenger'));
        $this->post(route('control.system.test-email'))->assertSessionHasErrors('mail');

        config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => 'k', 'mail.from.address' => 'hello@example.test']);
        \Illuminate\Support\Facades\Mail::purge('brevo');
        $ok = true;
        \Illuminate\Support\Facades\Http::fake([\App\Mail\BrevoTransport::ENDPOINT => function () use (&$ok) { return $ok
            ? \Illuminate\Support\Facades\Http::response(['messageId' => 'x'], 201)
            : \Illuminate\Support\Facades\Http::response(['message' => 'Key not found'], 401); }]);
        $this->post(route('control.system.test-email'))->assertSessionHasNoErrors()->assertSessionHas('status');
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['to'][0]['email'] === 'alerts@example.test' && $r['subject'] === 'Vendra test email');
        $this->assertTrue(AuditEntry::where('action', 'system.test_email_sent')->exists());

        $ok = false;
        $this->post(route('control.system.test-email'))->assertSessionHasErrors('mail');
    }
}
