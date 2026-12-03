<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail through Brevo's HTTPS API (port 443). Free hosts such as Render's free plan block the
 * usual mail ports (465/587), so SMTP can't be used there. Brevo's free plan allows 300 emails a day.
 */
class BrevoTransport extends AbstractTransport
{
    public const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    public function __construct(private string $key)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if ($this->key === '') {
            throw new TransportException('BREVO_API_KEY is not set.');
        }
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $person = fn (Address $a) => array_filter(['email' => $a->getAddress(), 'name' => $a->getName()]);
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();

        $payload = array_filter([
            'sender' => $person($from),
            'to' => array_map($person, $email->getTo()),
            'cc' => array_map($person, $email->getCc()) ?: null,
            'bcc' => array_map($person, $email->getBcc()) ?: null,
            'replyTo' => ($r = $email->getReplyTo()[0] ?? null) ? $person($r) : null,
            'subject' => (string) $email->getSubject(),
            'htmlContent' => $email->getHtmlBody() !== null ? (string) $email->getHtmlBody() : null,
            'textContent' => $email->getTextBody() !== null ? (string) $email->getTextBody() : null,
            'attachment' => array_map(fn ($part) => [
                'name' => $part->getFilename() ?? 'attachment',
                'content' => base64_encode($part->getBody()),
            ], $email->getAttachments()) ?: null,
        ], fn ($v) => $v !== null && $v !== '');
        if (! isset($payload['htmlContent']) && ! isset($payload['textContent'])) {
            $payload['textContent'] = ' ';
        }

        try {
            $response = Http::withHeaders(['api-key' => $this->key, 'accept' => 'application/json'])
                ->timeout(15)->connectTimeout(5)->post(self::ENDPOINT, $payload);
        } catch (\Throwable $e) {
            throw new TransportException('Could not reach Brevo: '.$e->getMessage(), 0, $e);
        }
        if (! $response->successful()) {
            throw new TransportException('Brevo refused the email ('.$response->status().'): '.($response->json('message') ?? $response->body()));
        }
        if ($id = $response->json('messageId')) {
            $message->setMessageId(trim((string) $id, '<>'));
        }
    }

    public function __toString(): string
    {
        return 'brevo';
    }
}
