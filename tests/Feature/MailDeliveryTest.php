<?php

namespace Tests\Feature;

use App\Mail\BrevoTransport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Email through Brevo's HTTPS API (free hosts block SMTP ports), and pages that cope when sending fails. */
class MailDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function useBrevo(string $key = 'test-key'): void
    {
        config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => $key, 'mail.from.address' => 'hello@example.test', 'mail.from.name' => 'Vendra']);
        Mail::purge('brevo');
    }

    public function test_mail_is_sent_through_the_brevo_api(): void
    {
        $this->useBrevo();
        Http::fake([BrevoTransport::ENDPOINT => Http::response(['messageId' => '<abc@brevo>'], 201)]);

        Mail::raw('Hello there', fn ($m) => $m->to('ana@example.test', 'Ana')->subject('Test subject'));

        Http::assertSent(function (Request $r) {
            return $r->url() === BrevoTransport::ENDPOINT && $r->hasHeader('api-key', 'test-key')
                && $r['sender'] === ['email' => 'hello@example.test', 'name' => 'Vendra']
                && $r['to'] === [['email' => 'ana@example.test', 'name' => 'Ana']]
                && $r['subject'] === 'Test subject' && str_contains($r['textContent'], 'Hello there');
        });
    }

    public function test_cc_reply_to_and_attachments_reach_brevo(): void
    {
        $this->useBrevo();
        Http::fake([BrevoTransport::ENDPOINT => Http::response(['messageId' => 'x'], 201)]);

        Mail::raw('See attached', function ($m) {
            $m->to('ana@example.test')->cc('ben@example.test')->replyTo('shop@example.test', 'Shop')
                ->subject('Receipt')->attachData('hello,world', 'receipt.csv', ['mime' => 'text/csv']);
        });

        Http::assertSent(fn (Request $r) => $r['cc'] === [['email' => 'ben@example.test']]
            && $r['replyTo'] === ['email' => 'shop@example.test', 'name' => 'Shop']
            && $r['attachment'] === [['name' => 'receipt.csv', 'content' => base64_encode('hello,world')]]);
    }

    public function test_verification_email_goes_out_and_failures_are_explained(): void
    {
        $this->useBrevo();
        $ok = true;
        Http::fake([BrevoTransport::ENDPOINT => function () use (&$ok) {
            return $ok ? Http::response(['messageId' => 'x'], 201) : Http::response(['message' => 'Key not found'], 401);
        }]);
        $user = User::factory()->unverified()->create(['email' => 'owner@example.test']);

        $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('status');
        Http::assertSent(fn (Request $r) => $r['to'][0]['email'] === 'owner@example.test' && str_contains((string) ($r['htmlContent'] ?? ''), '/email/verify/'));

        // Brevo says no (e.g. wrong key): the page says it wasn't sent instead of claiming it was.
        $ok = false;
        $this->actingAs($user)->post(route('verification.send'))->assertSessionHasErrors('email')->assertSessionMissing('status');
    }

    public function test_sign_up_still_works_when_email_cannot_be_sent(): void
    {
        $this->useBrevo('');
        $this->post(route('register'), ['name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])
            ->assertRedirect(route('onboarding.business'));
        $this->assertAuthenticated();
    }
}
