<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Product;
use App\Models\VendorCoa;
use App\Support\VendorPage\VendorPageFields;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Stores a COA for the coupon page, from Julia (vendor admin page) or the
 * vendor (vendor dashboard). Images or PDFs only, on the public disk under
 * vendor-coas/{brand_id}/, like the other site uploads.
 *
 * Once the vendor page migration has run, a COA can also name the listing
 * it is for and its batch (Advantage Collective spec, Dec 7 2026). The
 * vendor page's price table showed it until that table came off on
 * Dec 15 2026. The listing must be one of the vendor's own.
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
            'product_id.integer' => 'Pick one of your own products.',
            'product_id.exists' => 'Pick one of your own products.',
            'batch.max' => 'The batch number can be up to 80 characters.',
        ];
    }

    /**
     * Which listing the COA is for, and its batch. Both optional; nothing
     * until their columns exist.
     *
     * @return array<string, mixed>
     */
    public static function listingRules(Brand $brand): array
    {
        if (! VendorPageFields::ready()) {
            return [];
        }

        return [
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('brand_id', $brand->id)],
            'batch' => ['nullable', 'string', 'max:80'],
        ];
    }

    /**
     * The vendor's live listings for the COA form's product picker, by
     * name. Empty until the COA listing column exists.
     *
     * @return list<array{id: int, label: string}>
     */
    public static function productChoices(Brand $brand): array
    {
        if (! VendorPageFields::ready()) {
            return [];
        }
        $products = Product::query()
            ->where('brand_id', $brand->id)
            ->visible()
            ->where('status', 'active')
            ->orderBy('name')
            ->orderBy('id')
            ->limit(1000)
            ->get(['id', 'name']);
        $names = $products->countBy(fn (Product $p) => mb_strtolower(trim((string) $p->name)));

        return $products->map(function (Product $p) use ($names) {
            $name = trim((string) $p->name);
            $name = $name !== '' ? $name : 'Product';
            // Two listings with one name: the number tells them apart.
            $label = ($names[mb_strtolower($name)] ?? 0) > 1 ? "{$name} (#{$p->id})" : $name;

            return ['id' => (int) $p->id, 'label' => $label];
        })->values()->all();
    }

    /**
     * Validates and stores one upload. $review sets the review columns
     * (status, submitted_by_user_id) once they exist.
     *
     * @param  array<string, mixed>  $review
     */
    public static function store(Request $request, Brand $brand, array $review): VendorCoa
    {
        $validated = $request->validate(self::rules() + self::listingRules($brand), self::messages());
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
        if (VendorPageFields::ready()) {
            $coa->product_id = isset($validated['product_id']) ? (int) $validated['product_id'] : null;
            $coa->batch = self::clean($validated['batch'] ?? null);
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
