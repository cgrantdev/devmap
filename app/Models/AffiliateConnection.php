<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

/**
 * The API key for one affiliate program (GoAffPro today), pasted into
 * /admin/affiliates by the one login allowed there.
 *
 * The key is encrypted at rest and write-only: no page, prop or log ever
 * gets it back. Only GoAffProClient reads it, through tokenFor().
 */
class AffiliateConnection extends Model
{
    protected $fillable = ['platform', 'token', 'saved_by'];

    protected $casts = ['token' => 'encrypted'];

    protected $hidden = ['token'];

    public static function tokenFor(string $platform): ?string
    {
        try {
            return static::query()->where('platform', $platform)->first()?->token;
        } catch (DecryptException) {
            // Saved under an older APP_KEY. Treat it as not saved.
            return null;
        }
    }

    public static function has(string $platform): bool
    {
        return static::query()->where('platform', $platform)->exists();
    }
}
