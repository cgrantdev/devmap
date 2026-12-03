<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\VendorCoa;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Stores a COA for the coupon page, from Julia (vendor admin page) or the
 * vendor (vendor dashboard). Images or PDFs only, on the public disk under
 * vendor-coas/{brand_id}/, like the other site uploads.
 */
class CoaUpload
{
    /**
     * Largest upload in KB (4.5 MB), for the COA and a PDF's first-page
     * picture together. nginx refuses request bodies over 5 MB with its own
     * error page before Laravel runs, so raise both together. Both upload
     * pages get it as coaMaxKb and check files when they are picked.
     */
    public const MAX_KB = 4608;

    /** @return array<string, string> */
    public static function rules(): array
    {
        return [
            // The COA: an image, or a PDF.
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:'.self::MAX_KB,
            // For a PDF, a picture of its first page for the card. Optional.
            'thumbnail' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|max:'.self::MAX_KB,
            'compound' => 'required|string|max:120',
            'lab' => 'nullable|string|max:120',
            'purity' => 'nullable|string|max:40',
            'tested_on' => 'nullable|date|before_or_equal:today',
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $mb = self::maxMb();

        return [
            'file.required' => 'Choose the COA file.',
            'file.uploaded' => "The COA file didn't upload. Try again, or use a file under {$mb} MB.",
            'file.mimes' => 'The COA must be a JPG, PNG, WebP or PDF file.',
            'file.max' => "The COA file can be up to {$mb} MB.",
            'thumbnail.uploaded' => "The first-page picture didn't upload. Try again, or use a smaller picture.",
            'thumbnail.image' => 'The first-page picture must be a JPG, PNG or WebP image.',
            'thumbnail.mimes' => 'The first-page picture must be a JPG, PNG or WebP image.',
            'thumbnail.max' => "The first-page picture can be up to {$mb} MB.",
            'compound.required' => 'Say which product the COA is for.',
            'tested_on.before_or_equal' => 'The test date cannot be in the future.',
        ];
    }

    /**
     * Validates and stores one upload. $review sets the review columns
     * (status, submitted_by_user_id) once they exist.
     *
     * @param  array<string, mixed>  $review
     */
    public static function store(Request $request, Brand $brand, array $review): VendorCoa
    {
        $validated = $request->validate(self::rules(), self::messages());
        $file = $request->file('file');
        $isPdf = self::isPdf($file);
        $ready = VendorSubmissions::ready();
        if ($isPdf && ! $ready) {
            throw ValidationException::withMessages([
                'file' => 'PDF COAs turn on after the pending database update. Upload an image for now.',
            ]);
        }
        // The picture rides in the same request, so it counts toward the cap.
        $picture = $request->file('thumbnail');
        if ($isPdf && $picture && $file->getSize() + $picture->getSize() > self::MAX_KB * 1024) {
            throw ValidationException::withMessages([
                'thumbnail' => 'The PDF and its first-page picture can be up to '.self::maxMb().' MB together. Use a smaller picture, or leave it out.',
            ]);
        }

        $dir = 'vendor-coas/'.$brand->id;
        $stored = $file->store($dir, 'public');
        $thumbnail = $isPdf && $request->hasFile('thumbnail')
            ? $request->file('thumbnail')->store($dir, 'public')
            : null;

        $coa = new VendorCoa([
            'brand_id' => $brand->id,
            'compound' => trim($validated['compound']),
            'lab' => self::clean($validated['lab'] ?? null),
            'purity' => self::clean($validated['purity'] ?? null),
            'tested_on' => $validated['tested_on'] ?? null,
            'image_path' => $isPdf ? $thumbnail : $stored,
            'sort_order' => (int) VendorCoa::where('brand_id', $brand->id)->max('sort_order') + 1,
        ]);
        if ($isPdf) {
            $coa->file_path = $stored;
        }
        if ($ready) {
            $coa->forceFill($review);
        }
        $coa->save();

        return $coa;
    }

    /** MAX_KB for messages: 4.5. */
    private static function maxMb(): float
    {
        return round(self::MAX_KB / 1024, 1);
    }

    private static function isPdf(UploadedFile $file): bool
    {
        return $file->guessExtension() === 'pdf' || $file->getMimeType() === 'application/pdf';
    }

    private static function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
