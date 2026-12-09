<?php

namespace App\Mail;

use App\Models\NewsletterSubscriber;
use App\Support\Newsletter\WeeklyDigest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * The weekly email: price drops, sales running now, new vendors
 * (WeeklyDigest). Sent by newsletter:send-weekly.
 */
class WeeklyDealsMail extends Mailable
{
    /** @param  array<string, list<array<string, mixed>>>  $digest  WeeklyDigest::build() */
    public function __construct(
        public NewsletterSubscriber $subscriber,
        public array $digest,
        public string $postalAddress,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: WeeklyDigest::subject($this->digest));
    }

    /** One-click unsubscribe (RFC 8058) from the weekly email. */
    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->subscriber->oneClickUnsubscribeUrl('weekly').'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        $drops = $this->digest['drops'] ?? [];
        $sales = $this->digest['sales'] ?? [];
        $parts = array_filter([
            $drops ? count($drops).' price drop'.(count($drops) === 1 ? '' : 's') : null,
            $sales ? count($sales).' sale'.(count($sales) === 1 ? '' : 's').' running now' : null,
        ]);

        return new Content(
            view: 'emails.newsletter.weekly',
            text: 'emails.newsletter.weekly-text',
            with: [
                'subjectLine' => WeeklyDigest::subject($this->digest),
                'preheader' => $parts ? ucfirst(implode(' and ', $parts)).' this week.' : 'New on Peptidemap this week.',
                'date' => now('America/New_York')->format('M j, Y'),
                'drops' => $drops,
                'sales' => $sales,
                'newVendors' => $this->digest['new_vendors'] ?? [],
                'compareUrl' => url('/compare'),
                'unsubscribeUrl' => $this->subscriber->unsubscribeUrl('weekly'),
                'unsubscribeAllUrl' => $this->subscriber->unsubscribeUrl(),
                'postalAddress' => $this->postalAddress,
            ],
        );
    }
}
