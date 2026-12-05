<?php

namespace App\Services\Messenger;

use App\Models\Business;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Sends messages to a customer through the business's Facebook Page (Messenger Send API). */
class MessengerClient
{
    public static function enabled(): bool
    {
        return filled(config('services.messenger.app_secret')) && filled(config('services.messenger.verify_token'));
    }

    private function url(string $path): string
    {
        return 'https://graph.facebook.com/'.config('services.messenger.graph_version', 'v21.0').'/'.$path;
    }

    /** Returns null on success, or a short reason it couldn't be delivered. */
    public function sendText(Business $b, string $psid, string $text): ?string
    {
        return $this->send($b, $psid, ['text' => Str::limit($text, 1990, '…')]);
    }

    /** A message with a "Review & confirm" button that opens the prepared form. */
    public function sendButton(Business $b, string $psid, string $text, string $title, string $url): ?string
    {
        return $this->send($b, $psid, ['attachment' => ['type' => 'template', 'payload' => [
            'template_type' => 'button',
            'text' => Str::limit($text, 630, '…'),
            'buttons' => [['type' => 'web_url', 'url' => $url, 'title' => Str::limit($title, 20, '')]],
        ]]]);
    }

    private function send(Business $b, string $psid, array $message): ?string
    {
        if (! $b->messengerConnected()) {
            return 'Messenger is not connected.';
        }
        try {
            $res = Http::timeout(10)->withToken($b->messenger_token)->post($this->url('me/messages'), [
                'recipient' => ['id' => $psid],
                'messaging_type' => 'RESPONSE',
                'message' => $message,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Messenger send failed: '.$e->getMessage(), ['business' => $b->id]);

            return 'Messenger could not be reached. Try again.';
        }
        if ($res->successful()) {
            return null;
        }
        $code = (int) $res->json('error.code');
        $sub = (int) $res->json('error.error_subcode');
        Log::warning('Messenger rejected a message', ['business' => $b->id, 'status' => $res->status(), 'code' => $code, 'subcode' => $sub]);

        return match (true) {
            $code === 10 || $sub === 2018278 => 'It’s been more than 24 hours since the customer’s last Messenger message, so Facebook won’t deliver a reply. Ask them to message the Page again.',
            $code === 190 => 'The Page access token expired or was revoked. Reconnect Messenger in Settings.',
            default => 'Facebook didn’t accept the message ('.($res->json('error.message') ? Str::limit((string) $res->json('error.message'), 120) : 'HTTP '.$res->status()).').',
        };
    }

    /**
     * Reads which Page (or person) a token belongs to: ['id' => ..., 'name' => ...], or a plain-language reason it
     * can't be used. Only "id" is requested first: Page tokens made in the Messenger settings often can't read other
     * Page fields until the app has more permissions, and Facebook then answers "(#100) Object does not exist".
     */
    public function page(string $token): array|string
    {
        try {
            $res = Http::timeout(10)->withToken($token)->get($this->url('me'), ['fields' => 'id']);
        } catch (\Throwable) {
            return 'Facebook couldn’t be reached. Try again in a minute.';
        }
        if (! $res->successful() || ! $res->json('id')) {
            if ((int) $res->json('error.code') === 190) {
                return 'Facebook says this token is invalid or expired. Click “Generate” next to your Page again and paste the whole token.';
            }
            $message = (string) $res->json('error.message');

            return 'Facebook didn’t accept this token'.($message !== '' ? ' ('.Str::limit($message, 120).')' : '').'.';
        }
        $name = null;
        try {
            $name = Http::timeout(10)->withToken($token)->get($this->url('me'), ['fields' => 'name'])->json('name');
        } catch (\Throwable) {
        }

        return ['id' => (string) $res->json('id'), 'name' => is_string($name) && $name !== '' ? $name : 'your Facebook Page'];
    }

    /**
     * Asks Facebook to send this Page's messages to Vendra's webhook.
     * Returns null when done, 'not_page' for a personal (user) token, or Facebook's reason.
     */
    public function subscribe(string $pageId, string $token): ?string
    {
        try {
            $res = Http::timeout(10)->withToken($token)->asForm()->post($this->url($pageId.'/subscribed_apps'), ['subscribed_fields' => 'messages']);
        } catch (\Throwable) {
            return 'Facebook couldn’t be reached';
        }
        if ($res->successful() && $res->json('success')) {
            return null;
        }
        $message = (string) $res->json('error.message');
        if ((int) $res->json('error.code') === 210 || stripos($message, 'page access token') !== false || stripos($message, 'node type (User)') !== false) {
            return 'not_page';
        }

        return $message !== '' ? $message : 'HTTP '.$res->status();
    }
}
