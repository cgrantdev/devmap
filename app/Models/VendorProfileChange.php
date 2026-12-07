<?php

namespace App\Models;

use App\Support\VendorSubmissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A vendor's request to change public facts about itself, today its city
 * and region (shown on the coupon page). Waits for Julia; approving it
 * copies the values onto the vendor's settings.
 */
class VendorProfileChange extends Model
{
    /** Fields a vendor can ask to change, with their labels. */
    public const FIELDS = [
        'city' => 'City',
        'region' => 'State or region',
    ];

    protected $fillable = [
        'brand_id',
        'changes',
        'status',
        'submitted_by_user_id',
        'reviewed_by_user_id',
        'reviewed_at',
        'review_note',
    ];

    protected $casts = [
        'changes' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function isPending(): bool
    {
        return $this->status === VendorSubmissions::PENDING;
    }

    /**
     * The requested values, from the "changes" column. Read it through
     * getAttribute(): inside this class $this->changes is Eloquent's own
     * protected property (what the last save changed), which is empty on a
     * row loaded from the database. Approvals copied nothing because of
     * that from Dec 4 to Dec 8, 2026.
     *
     * @return array<string, mixed>
     */
    public function requestedValues(): array
    {
        $changes = $this->getAttribute('changes');

        return is_array($changes) ? $changes : [];
    }

    /**
     * Copy the requested values onto the vendor's settings. A blank value
     * clears the field. Does not change this row's status.
     */
    public function applyTo(VendorSetting $settings): void
    {
        $changes = $this->requestedValues();
        foreach (array_keys(self::FIELDS) as $field) {
            if (array_key_exists($field, $changes)) {
                $value = trim((string) $changes[$field]);
                $settings->{$field} = $value !== '' ? $value : null;
            }
        }
        $settings->save();
    }
}
