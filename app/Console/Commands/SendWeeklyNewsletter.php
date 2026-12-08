<?php

namespace App\Console\Commands;

use App\Mail\WeeklyDealsMail;
use App\Models\NewsletterSubscriber;
use App\Support\Newsletter\Newsletter;
use App\Support\Newsletter\WeeklyDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The weekly email (Colin, Dec 8 2026): price drops, sales and new vendors
 * from the last 7 days, to confirmed subscribers who want it. A week with
 * nothing in it sends nothing, and nothing sends until the mailing address
 * is set at /admin/subscribers (CAN-SPAM / CASL).
 */
class SendWeeklyNewsletter extends Command
{
    protected $signature = 'newsletter:send-weekly
        {--dry-run : List who would get it and what is in it; send nothing}
        {--to= : Send one test copy to this address and nobody else}';

    protected $description = 'Send the weekly price drops and sales email to confirmed subscribers.';

    /** Days that must pass before the same person gets it again. */
    private const GAP_DAYS = 6;

    public function handle(): int
    {
        if (! NewsletterSubscriber::ready()) {
            $this->error('The email list migrations have not run. Nothing sent.');

            return self::FAILURE;
        }

        $digest = WeeklyDigest::build();
        $this->line(sprintf(
            'This week: %d price drops, %d sales, %d new vendors.',
            count($digest['drops']),
            count($digest['sales']),
            count($digest['new_vendors'])
        ));

        $address = Newsletter::postalAddress();
        $to = trim((string) $this->option('to'));
        if ($to !== '') {
            return $this->sendTest($to, $digest, $address);
        }

        if (WeeklyDigest::isEmpty($digest)) {
            $this->info('Nothing new this week. No email sent.');

            return self::SUCCESS;
        }
        if ($address === null) {
            $this->warn('No mailing address is set (/admin/subscribers). No email sent.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $this->line('Subject: '.WeeklyDigest::subject($digest));

        $sent = 0;
        $failed = 0;
        NewsletterSubscriber::query()
            ->reachable()
            ->where('wants_weekly', true)
            ->where(fn ($q) => $q->whereNull('last_weekly_sent_at')
                ->orWhere('last_weekly_sent_at', '<=', now()->subDays(self::GAP_DAYS)))
            ->chunkById(200, function ($subscribers) use ($digest, $address, $dryRun, &$sent, &$failed) {
                foreach ($subscribers as $subscriber) {
                    if ($dryRun) {
                        $this->line("[DRY-RUN] would send to subscriber #{$subscriber->id}");
                        $sent++;

                        continue;
                    }
                    try {
                        Mail::to($subscriber->email)->send(new WeeklyDealsMail($subscriber, $digest, $address));
                        $subscriber->forceFill(['last_weekly_sent_at' => now()])->save();
                        $sent++;
                    } catch (\Throwable $e) {
                        $failed++;
                        Log::warning('Weekly email failed', ['subscriber_id' => $subscriber->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        $mode = $dryRun ? ' [DRY-RUN]' : '';
        $this->info("Weekly email done{$mode}. sent={$sent} failed={$failed}");

        return self::SUCCESS;
    }

    /** @param  array<string, list<array<string, mixed>>>  $digest */
    private function sendTest(string $to, array $digest, ?string $address): int
    {
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('--to needs an email address.');

            return self::FAILURE;
        }

        // An unsaved subscriber: the test copy's unsubscribe links lead nowhere.
        $sample = new NewsletterSubscriber(['email' => $to, 'source' => 'footer']);
        $sample->wants_weekly = true;
        $sample->confirm_token = Str::random(48);
        $sample->unsubscribe_token = Str::random(48);

        Mail::to($to)->send(new WeeklyDealsMail($sample, $digest, $address ?? Newsletter::ADDRESS_PLACEHOLDER));
        $this->info('Test copy sent to '.$to.'.');

        return self::SUCCESS;
    }
}
