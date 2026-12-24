<?php

namespace App\Support;

use App\Models\User;

/**
 * Who may see /admin/affiliates: one login (config affiliates.owner_email,
 * info@peptidemap.com unless .env says otherwise). No role opens it, and
 * with the email set empty nobody gets in.
 *
 * An admin signed in as someone else (impersonation), or previewing the
 * SEO agency view, is refused too, so the owner's login can't be borrowed
 * from inside the admin.
 */
class AffiliatesAccess
{
    public static function ownerEmail(): ?string
    {
        $email = strtolower(trim((string) config('affiliates.owner_email')));

        return $email === '' ? null : $email;
    }

    public static function isOwner(?User $user): bool
    {
        $owner = self::ownerEmail();

        return $owner !== null
            && $user !== null
            && strtolower((string) $user->email) === $owner;
    }

    public static function allows(?User $user): bool
    {
        if (!self::isOwner($user)) {
            return false;
        }

        return !session()->has('impersonating_from')
            && !session('preview_as_agency', false);
    }
}
