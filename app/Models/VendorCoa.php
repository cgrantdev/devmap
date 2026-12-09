<?php

namespace App\Models;

use App\Support\VendorSubmissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;

/**
 * One COA supplied by a vendor, shown on its coupon page. Peptidemap does
 * not test products: the page says these come from the vendor.
 *
 * The COA is an image (image_path) or a PDF (file_path, with an optional
 * picture of its first page in image_path). Julia's uploads are approved
 * at once; a vendor's wait for her (VendorSubmissions). The review
 * columns are set in code, never mass-assigned, and so are product_id
 * and batch (the listing the COA is for, from the Dec 8 2026 vendor page
 * migration; CoaUpload checks the listing is the vendor's own).
 */
class VendorCoa extends Model
{
    protected $fillable = [
        'brand_id',
        'compound',
        'lab',
        'purity',
        'tested_on',
        'image_path',
        'file_path',
        'sort_order',
    ];

    protected $casts = [
        'tested_on' => 'date',
        'sort_order' => 'integer',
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

    /** The listing this COA is for, when the vendor named one. */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** The picture on the card: the COA image or a PDF's first page. */
    public function imageUrl(): ?string
    {
        return $this->image_path ? asset('storage/'.$this->image_path) : null;
    }

    /** What the card opens: the PDF, or the image. */
    public function fileUrl(): ?string
    {
        $path = $this->file_path ?: $this->image_path;

        return $path ? asset('storage/'.$path) : null;
    }

    /** @return list<string> Paths on the public disk. */
    public function storedPaths(): array
    {
        return array_values(array_filter([$this->image_path, $this->file_path]));
    }

    /**
     * A vendor's approved COA cards, in upload order. Empty when the table
     * is not there yet: the deploy migrates after the new code is live,
     * and a failed migration must not take coupon pages down with it.
     *
     * @return list<array<string, mixed>>
     */
    public static function cardsFor(Brand $brand): array
    {
        try {
            $query = $brand->coas();
            if (VendorSubmissions::ready()) {
                $query->where('status', VendorSubmissions::APPROVED);
            }

            return $query->get()->map(fn (self $coa) => $coa->toCard())->values()->all();
        } catch (QueryException $e) {
            report($e);

            return [];
        }
    }

    /**
     * Every COA of a vendor with its review state, for the vendor's admin
     * page: Julia sees what is waiting as well as what is live.
     *
     * @return list<array<string, mixed>>
     */
    public static function adminCardsFor(Brand $brand): array
    {
        try {
            return $brand->coas()->get()->map(fn (self $coa) => $coa->toCard() + [
                'status' => $coa->status ?: VendorSubmissions::APPROVED,
                'from_vendor' => $coa->submitted_by_user_id !== null,
                'review_note' => $coa->review_note,
            ])->values()->all();
        } catch (QueryException $e) {
            report($e);

            return [];
        }
    }

    /**
     * The row the coupon page and the admin panel render.
     *
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'compound' => $this->compound,
            'lab' => $this->lab,
            'purity' => $this->purity,
            'tested_on' => $this->tested_on?->toDateString(),
            'tested_on_label' => $this->tested_on?->format('M j, Y'),
            // Null for a PDF without a picture of its first page.
            'image_url' => $this->imageUrl(),
            'file_url' => $this->fileUrl(),
            'is_pdf' => (bool) $this->file_path,
            // Null until the vendor page migration has run.
            'product_id' => $this->product_id !== null ? (int) $this->product_id : null,
            'batch' => $this->batch,
        ];
    }
}
