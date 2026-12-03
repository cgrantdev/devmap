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
    /** @return array<string, string> */
    public static function rules(): array
    {
        return [
            // The COA: an image, or a PDF. 10 MB.
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            // For a PDF, a picture of its first page for the card. Optional.
            'thumbnail' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|max:4096',
            'compound' => 'required|string|max:120',
            'lab' => 'nullable|string|max:120',
            'purity' => 'nullable|string|max:40',
            'tested_on' => 'nullable|date|before_or_equal:today',
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'file.required' => 'Choose the COA file.',
            'file.mimes' => 'The COA must be a JPG, PNG, WebP or PDF file.',
            'file.max' => 'The COA file can be up to 10 MB.',
            'thumbnail.image' => 'The first-page picture must be a JPG, PNG or WebP image.',
            'thumbnail.mimes' => 'The first-page picture must be a JPG, PNG or WebP image.',
            'thumbnail.max' => 'The first-page picture can be up to 4 MB.',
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
