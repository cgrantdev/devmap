<?php

namespace App\Support\Newsletter;

use App\Models\Setting;

/**
 * Settings for the email list.
 */
final class Newsletter
{
    /** settings.key for the mailing address, saved at /admin/subscribers. */
    public const ADDRESS_SETTING = 'newsletter_postal_address';

    /** Address shown in test copies and previews while none is saved. */
    public const ADDRESS_PLACEHOLDER = '[Mailing address: set it at /admin/subscribers]';

    /**
     * The postal address printed in every weekly email and price alert.
     * US (CAN-SPAM) and Canadian (CASL) rules require one in commercial
     * email, so while it is empty neither is sent. Saved at
     * /admin/subscribers; NEWSLETTER_POSTAL_ADDRESS is the fallback.
     */
    public static function postalAddress(): ?string
    {
        $saved = trim((string) Setting::query()->where('key', self::ADDRESS_SETTING)->value('value'));
        if ($saved !== '') {
            return $saved;
        }
        $configured = trim((string) config('peptidemap.newsletter.postal_address', ''));

        return $configured !== '' ? $configured : null;
    }

    /** /go/{id} with the src tag the click log keeps ("internal:{src}"). */
    public static function goUrl(int $productId, string $src): string
    {
        return url('/go/'.$productId).'?src='.rawurlencode($src);
    }
}
