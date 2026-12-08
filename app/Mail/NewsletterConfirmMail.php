<?php

namespace App\Mail;

use App\Models\NewsletterSubscriber;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "Confirm your email" (double opt-in). Sent when someone signs up and
 * the address is not confirmed yet. Not marketing: it only asks.
 */
class NewsletterConfirmMail extends Mailable
{
    /** @param  list<string>  $alertNames  compounds and vendors waiting on the confirmation */
    public function __construct(
        public NewsletterSubscriber $subscriber,
        public array $alertNames = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Confirm your email for Peptidemap');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.newsletter.confirm',
            text: 'emails.newsletter.confirm-text',
            with: [
                'confirmUrl' => $this->subscriber->confirmUrl(),
                'weekly' => (bool) $this->subscriber->wants_weekly,
                'alertNames' => array_values($this->alertNames),
                'days' => NewsletterSubscriber::CONFIRM_DAYS,
            ],
        );
    }
}
