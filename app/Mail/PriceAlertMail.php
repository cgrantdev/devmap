<?php

namespace App\Mail;

use App\Models\NewsletterSubscriber;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * One email per subscriber per run, with every alert of theirs that
 * fired (alerts:send-email-alerts builds the items).
 */
class PriceAlertMail extends Mailable
{
    /** @param  list<array<string, mixed>>  $items */
    public function __construct(
        public NewsletterSubscriber $subscriber,
        public array $items,
        public string $postalAddress,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    /**
     * One-click unsubscribe (RFC 8058): the one alert when there is one,
     * else all price alerts.
     */
    public function headers(): Headers
    {
        $url = count($this->items) === 1
            ? $this->subscriber->oneClickUnsubscribeUrl(null, (int) $this->items[0]['alert_id'])
            : $this->subscriber->oneClickUnsubscribeUrl('alerts');

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$url.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.newsletter.price-alert',
            text: 'emails.newsletter.price-alert-text',
            with: [
                'subjectLine' => $this->subjectLine(),
                'preheader' => count($this->items) === 1
                    ? 'Your Peptidemap price alert for '.$this->items[0]['name'].'.'
                    : 'Your Peptidemap price alerts.',
                'items' => $this->items,
                'unsubscribeAlertsUrl' => $this->subscriber->unsubscribeUrl('alerts'),
                'unsubscribeAllUrl' => $this->subscriber->unsubscribeUrl(),
                'postalAddress' => $this->postalAddress,
            ],
        );
    }

    private function subjectLine(): string
    {
        if (count($this->items) === 1) {
            return (string) $this->items[0]['subject'];
        }

        return 'Price drops on '.count($this->items).' things you watch on Peptidemap';
    }
}
