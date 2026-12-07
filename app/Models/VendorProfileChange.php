<?php

namespace App\Models;

use App\Support\VendorPage\VendorPageFields;
use App\Support\VendorPage\VendorPageHtml;
use App\Support\VendorSubmissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A vendor's request to change public facts about itself: its city and
 * region (shown on the coupon page), and its legal company name and
 * one-line returns summary (shown on the vendor page). Waits for Julia;
 * approving it copies the values onto the vendor's settings. A vendor has
 * at most one waiting request; the location and business details forms
 * each replace only their own fields in it.
 */
class VendorProfileChange extends Model
{
    /** Fields a vendor can ask to change, with their labels. */
    public const FIELDS = [
        'city' => 'City',
        'region' => 'State or region',
        'legal_name' => 'Legal company name',
        'returns_summary' => 'Returns in one line',
    ];

    /** The location form's fields. */
    public const LOCATION = ['city', 'region'];

    /**
     * The business details form's fields. Their columns come from the
     * Dec 8 2026 vendor page migration (VendorPageFields::ready()).
     * Ratings, review counts and the reviews summary are never here:
     * only admin and the SEO agency set those.
     */
    public const DETAILS = ['legal_name', 'returns_summary'];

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
     * that from Dec 4 to Dec 8, 2026 (fixed on main in PR #113).
     *
     * @return array<string, mixed>
     */
    public function requestedValues(): array
    {
        $changes = $this->getAttribute('changes');

        return is_array($changes) ? $changes : [];
    }

    /**
     * The values this request asks for among $fields, keyed by field.
     * A field it does not ask about is left out; null means "clear it".
     *
     * @param  list<string>  $fields
     * @return array<string, string|null>
     */
    public function requested(array $fields): array
    {
        $changes = $this->requestedValues();
        $out = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $changes)) {
                $value = trim((string) ($changes[$field] ?? ''));
                $out[$field] = $value !== '' ? $value : null;
            }
        }

        return $out;
    }

    /**
     * Copy the requested values onto the vendor's settings. A blank value
     * clears the field. Does not change this row's status. The business
     * details are public page text, so they are saved as plain text, and
     * only once their columns exist.
     */
    public function applyTo(VendorSetting $settings): void
    {
        foreach ($this->requested(array_keys(self::FIELDS)) as $field => $value) {
            if (in_array($field, self::DETAILS, true)) {
                if (! VendorPageFields::ready()) {
                    continue;
                }
                $value = VendorPageHtml::text($value);
            }
            $settings->{$field} = $value;
        }
        $settings->save();
    }
}
