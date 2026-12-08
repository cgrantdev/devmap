<?php

namespace App\Mail;

use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendLayerTransport extends AbstractTransport
{
    private const ENDPOINT = 'https://console.sendlayer.com/api/v1/email';

    /**
     * Headers passed on to SendLayer: the one-click unsubscribe pair the
     * list emails set (Gmail and Yahoo expect it from bulk senders).
     * Every other header is left out, as before.
     */
    private const PASSED_HEADERS = ['List-Unsubscribe', 'List-Unsubscribe-Post'];

    public function __construct(
        private string $apiKey,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $to = [];
        foreach ($email->getTo() as $address) {
            $to[] = [
                'name' => $address->getName() ?: $address->getAddress(),
                'email' => $address->getAddress(),
            ];
        }

        $from = $email->getFrom()[0] ?? null;

        $payload = [
            'From' => [
                'name' => $from?->getName() ?: 'PeptideMaps',
                'email' => $from?->getAddress() ?: 'info@peptidemap.com',
            ],
            'To' => $to,
            'Subject' => $email->getSubject() ?: '(no subject)',
            'ContentType' => 'HTML',
            'HTMLContent' => $email->getHtmlBody() ?: $email->getTextBody() ?: '',
        ];

        $extras = $this->extras($email);
        $response = $this->post($payload + $extras);

        // The text part and unsubscribe headers are extras. If SendLayer
        // turns them down, the email still goes out without them.
        if ($extras !== [] && $response->clientError()) {
            Log::warning('SendLayer refused the text part or headers; sending without them', [
                'status' => $response->status(),
                'fields' => array_keys($extras),
            ]);
            $response = $this->post($payload);
        }

        if (!$response->successful()) {
            Log::error('SendLayer API error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new \RuntimeException('SendLayer API error: ' . $response->status() . ' ' . $response->body());
        }
    }

    /**
     * PlainContent when the email has both an HTML and a text part, and
     * Headers for the allowed headers it sets.
     *
     * @return array<string, mixed>
     */
    private function extras(Email $email): array
    {
        $extras = [];

        $text = $email->getTextBody();
        if ($email->getHtmlBody() && is_string($text) && trim($text) !== '') {
            $extras['PlainContent'] = $text;
        }

        $headers = [];
        foreach (self::PASSED_HEADERS as $name) {
            $header = $email->getHeaders()->get($name);
            if ($header !== null) {
                $headers[$name] = $header->getBodyAsString();
            }
        }
        if ($headers !== []) {
            $extras['Headers'] = $headers;
        }

        return $extras;
    }

    /** @param  array<string, mixed>  $payload */
    private function post(array $payload): Response
    {
        return Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json',
        ])->post(self::ENDPOINT, $payload);
    }

    public function __toString(): string
    {
        return 'sendlayer';
    }
}
