<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MessengerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.messenger.app_secret' => 'app-secret', 'services.messenger.verify_token' => 'verify-me']);
    }

    private function connected(): Business
    {
        $b = $this->makeBusiness();
        $b->forceFill(['messenger_page_id' => '1234567890', 'messenger_token' => 'EAAG-page-token-for-tests-0001'])->save();

        return $b;
    }

    private function deliver(array $payload, ?string $secret = 'app-secret')
    {
        $raw = json_encode($payload);
        $headers = ['CONTENT_TYPE' => 'application/json'];
        if ($secret) {
            $headers['HTTP_X_HUB_SIGNATURE_256'] = 'sha256='.hash_hmac('sha256', $raw, $secret);
        }

        return $this->call('POST', '/webhooks/messenger', [], [], [], $headers, $raw);
    }

    private function message(string $text, string $mid = 'm1', string $psid = '555000111', string $page = '1234567890'): array
    {
        return ['object' => 'page', 'entry' => [['id' => $page, 'messaging' => [[
            'sender' => ['id' => $psid], 'recipient' => ['id' => $page], 'timestamp' => 1, 'message' => ['mid' => $mid, 'text' => $text],
        ]]]]];
    }

    public function test_webhook_verification_and_signature(): void
    {
        $this->get('/webhooks/messenger?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=abc123')->assertOk()->assertSeeText('abc123');
        $this->get('/webhooks/messenger?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=abc123')->assertForbidden();

        Http::fake();
        $this->connected();
        $this->deliver($this->message('Magkano haircut?'), secret: null)->assertForbidden();
        $this->deliver($this->message('Magkano haircut?'), secret: 'someone-else')->assertForbidden();
        $this->assertSame(0, Message::count());
        Http::assertNothingSent();

        config(['services.messenger.app_secret' => null]);
        $this->deliver($this->message('hi'))->assertNotFound();
    }

    public function test_messages_reach_the_inbox_and_the_assistant_replies_in_messenger(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['recipient_id' => '555000111', 'message_id' => 'x'])]);
        $b = $this->connected();
        $this->service($b, ['name' => 'Haircut', 'price_cents' => 25000]);

        $this->deliver($this->message('Magkano po ang haircut?'))->assertOk()->assertSeeText('EVENT_RECEIVED');
        $this->deliver($this->message('Magkano po ang haircut?'))->assertOk(); // Facebook retry: handled once
        $c = Conversation::sole();
        $this->assertSame('messenger', $c->channel);
        $this->assertSame('555000111', $c->external_id);
        $this->assertSame(1, $c->messages()->where('sender_type', 'customer')->count());

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === 'https://graph.facebook.com/v21.0/me/messages'
            && $r->hasHeader('Authorization', 'Bearer EAAG-page-token-for-tests-0001')
            && $r['recipient']['id'] === '555000111' && $r['messaging_type'] === 'RESPONSE'
            && str_contains($r['message']['text'], '₱250.00'));

        // A booking draft comes with a Review & confirm button that opens the prepared form.
        $this->deliver($this->message('Pa-book po ng haircut bukas 3pm', 'm2'))->assertOk();
        Http::assertSent(fn ($r) => ($r['message']['attachment']['payload']['buttons'][0]['title'] ?? null) === 'Review & confirm'
            && str_contains($r['message']['attachment']['payload']['buttons'][0]['url'], '/book?')
            && str_contains($r['message']['attachment']['payload']['text'], 'button sa ibaba'));
        $this->assertSame(1, Conversation::count(), 'same sender, same conversation');

        // Other pages, echoes of our own replies and unknown pages are ignored.
        $echo = $this->message('our reply', 'm3');
        $echo['entry'][0]['messaging'][0]['message']['is_echo'] = true;
        $this->deliver($echo)->assertOk();
        $this->deliver($this->message('hello', 'm4', page: '999'))->assertOk();
        $this->assertSame(2, $c->messages()->where('sender_type', 'customer')->count());
    }

    public function test_staff_replies_are_sent_to_messenger_and_failures_are_shown(): void
    {
        $b = $this->connected();
        $owner = $this->addMember($b, 'owner');
        Http::fake(['graph.facebook.com/*' => Http::sequence()
            ->push(['message_id' => 'a'])                        // assistant reply
            ->push(['message_id' => 'b'])                        // staff reply delivered
            ->push(['error' => ['code' => 10, 'error_subcode' => 2018278, 'message' => 'Outside window']], 400)]);
        $this->deliver($this->message('I want to talk to a real person'))->assertOk();
        $c = Conversation::sole();
        $this->assertSame('waiting_for_staff', $c->fresh()->state);

        $this->actingAs($owner)->get(route('dashboard.conversations.index'))->assertSee('Messenger visitor #'.$c->id);
        $this->actingAs($owner)->post(route('dashboard.conversations.reply', $c->id), ['body' => 'Hi! This is Lara, how can I help?'])->assertSessionHasNoErrors();
        Http::assertSent(fn ($r) => ($r['message']['text'] ?? null) === 'Hi! This is Lara, how can I help?');

        $this->actingAs($owner)->post(route('dashboard.conversations.reply', $c->id), ['body' => 'Are you still there?'])->assertSessionHasErrors('messenger');
        $this->assertTrue($c->messages()->where('is_internal', true)->where('body', 'like', 'Not delivered to Messenger:%24 hours%')->exists());
    }

    public function test_owner_connects_a_page_and_the_token_is_encrypted(): void
    {
        $tokenFor = fn ($r) => str_replace('Bearer ', '', $r->header('Authorization')[0] ?? '');
        Http::fake(function ($r) use ($tokenFor) {
            $t = $tokenFor($r);
            if (str_contains($r->url(), '/subscribed_apps')) {
                return match ($t) {
                    'EAAG-real-looking-page-token-123' => Http::response(['success' => true]),
                    'EAAG-user-token-not-a-page-000' => Http::response(['error' => ['message' => '(#210) A page access token is required to request this resource.', 'code' => 210]], 400),
                    default => Http::response(['error' => ['message' => '(#200) Requires pages_manage_metadata', 'code' => 200]], 403),
                };
            }
            // Like real Messenger-settings tokens: "id" works, other Page fields may not.
            $wantsName = str_contains(urldecode($r->url()), 'fields=name');

            return match ($t) {
                'EAAG-real-looking-page-token-123', 'EAAG-same-page-other-biz-000' => Http::response($wantsName ? ['name' => 'Lumina Studio', 'id' => '1234567890'] : ['id' => '1234567890']),
                'EAAG-page-without-subscribe-999' => $wantsName
                    ? Http::response(['error' => ['message' => '(#100) Object does not exist, cannot be loaded due to missing permission or reviewable feature', 'code' => 100]], 400)
                    : Http::response(['id' => '555555555']),
                'EAAG-user-token-not-a-page-000' => Http::response(['id' => '99999', 'name' => 'Juan Dela Cruz']),
                default => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 400),
            };
        });
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $this->actingAs($owner)->get(route('dashboard.settings.messenger'))->assertOk()->assertSee('Connect Messenger')
            ->assertDontSee('id="page_id"', false)->assertDontSee(route('webhooks.messenger'))->assertDontSee('For the administrator');

        // A personal token and an invalid token each get their own explanation.
        $this->actingAs($owner)->post(route('dashboard.settings.messenger'), ['token' => 'EAAG-user-token-not-a-page-000'])->assertSessionHasErrors(['token' => 'This is a personal (user) token, not a Page token. In Meta → Messenger API Settings → Generate access tokens, click “Generate” next to your Page and paste that token.']);
        $this->actingAs($owner)->post(route('dashboard.settings.messenger'), ['token' => 'EAAG-expired-or-wrong-token-1'])->assertSessionHasErrors(['token' => 'Facebook says this token is invalid or expired. Click “Generate” next to your Page again and paste the whole token.']);
        $this->assertFalse($b->fresh()->messengerConnected(), 'a personal token is never saved');

        // The Page comes from the token; spaces from copying are removed; the Page is subscribed to messages.
        $this->actingAs($owner)->post(route('dashboard.settings.messenger'), ['token' => " EAAG-real-looking-\npage-token-123 "])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Connected to Lumina Studio. New Messenger chats will appear in your inbox.');
        $this->assertSame('1234567890', $b->fresh()->messenger_page_id);
        $this->assertTrue($b->fresh()->messengerConnected());
        Http::assertSent(fn ($r) => str_contains($r->url(), '1234567890/subscribed_apps') && $r['subscribed_fields'] === 'messages');
        $stored = DB::table('businesses')->where('id', $b->id)->value('messenger_token');
        $this->assertStringNotContainsString('EAAG-real-looking-page-token-123', $stored);
        $this->assertArrayNotHasKey('messenger_token', $b->fresh()->toArray());

        // The same Page can't be connected to a second business.
        $other = $this->makeBusiness();
        $owner2 = $this->addMember($other, 'owner');
        $this->actingAs($owner2)->post(route('dashboard.settings.messenger'), ['token' => 'EAAG-same-page-other-biz-000'])->assertSessionHasErrors('token');
        $this->assertFalse($other->fresh()->messengerConnected());

        // Connected, but Facebook refused the automatic subscription: the owner is told the one manual step.
        $this->actingAs($owner2)->post(route('dashboard.settings.messenger'), ['token' => 'EAAG-page-without-subscribe-999'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Add subscriptions', session('status'));
        $this->assertStringContainsString('your Facebook Page', session('status'));
        $this->assertSame('555555555', $other->fresh()->messenger_page_id);

        $this->actingAs($owner)->post(route('dashboard.settings.messenger.disconnect'))->assertSessionHasNoErrors();
        $this->assertFalse($b->fresh()->messengerConnected());
        $staff = $this->addMember($b, 'staff');
        $this->actingAs($staff)->get(route('dashboard.settings.messenger'))->assertForbidden();
    }
}
