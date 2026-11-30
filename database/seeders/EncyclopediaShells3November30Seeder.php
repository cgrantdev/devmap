<?php

namespace Database\Seeders;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\EncyclopediaPostMatch;
use App\Support\GuardedFieldWriter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * BPC-157-TB-500, Melanotan-I, and CJC-1295-Ipamorelin, 30 November 2026.
 *
 * One DB::transaction per slug, saveQuietly only when a value changed.
 * Payload files are pinned by sha256. A second run writes nothing.
 * down() is a no-op. Stream writes run only when the CLI constants exist.
 *
 * Outcomes: created, attached, filled, already_filled, skipped_drift,
 * collision, slug_taken_elsewhere, missing_category.
 */
class EncyclopediaShells3November30Seeder extends Seeder
{
    public const MIGRATION = '2026_11_30_170000';

    public const LABEL = '2026_11_30_170000 shells3 fill';

    public const BPC_FULL_NAME = 'BPC-157 and TB-500 (Ac-LKKTETQ fragment, not full-length thymosin β4)';

    public const MELANOTAN_SEQUENCE = 'Ac-Ser-Tyr-Ser-Nle-Glu-His-D-Phe-Arg-Trp-Gly-Lys-Pro-Val-NH2';

    /**
     * @var array<string, array{id: int, path: string, sha256: string, image: string, read_time: string}>
     */
    public const SLUGS = [
        'BPC-157-TB-500' => [
            'id' => 403,
            'path' => 'seeders/data/encyclopedia-field-updates/2026-11-30c/bpc-157-tb-500.json',
            'sha256' => 'a4fc47af34b721740e6a97bc040cf12ea43c84791adc2758514288a32bcbf51f',
            'image' => '/images/encyclopedia/bpc-157-tb-500-featured.png',
            'read_time' => '11',
        ],
        'Melanotan-I' => [
            'id' => 578,
            'path' => 'seeders/data/encyclopedia-field-updates/2026-11-30c/melanotan-i.json',
            'sha256' => '470aea8ee5f8d8d690b8c91a7f5318bd9181f515a7aeb9948a3a20e7f6e3699c',
            'image' => '/images/encyclopedia/melanotan-i-featured.png',
            'read_time' => '8',
        ],
        'CJC-1295-Ipamorelin' => [
            'id' => 11,
            'path' => 'seeders/data/encyclopedia-field-updates/2026-11-30c/cjc-1295-ipamorelin.json',
            'sha256' => '8e6ab5a4b48ed88c48558a9be9011a3da835f111edfac09bef1cc39d9146c2e6',
            'image' => '/images/encyclopedia/cjc-1295-ipamorelin-featured.png',
            'read_time' => '10',
        ],
    ];

    /** @var list<string> */
    private const STRUCTURAL = ['slug', 'status', 'show_in_encyclopedia'];

    /** @var array<string, list<string>> */
    public array $outcomes = [];

    /** @var array<string, string> */
    public array $results = [];

    /** @var list<string> */
    public array $lines = [];

    /** @var list<string> */
    public array $transactions = [];

    public function run(): void
    {
        $this->outcomes = [];
        $this->results = [];
        $this->lines = [];
        $this->transactions = [];

        foreach (self::SLUGS as $slug => $spec) {
            $this->outcomes[$slug] = [];
            $this->fillSlug($slug, $spec, $this->payload($slug));
        }
    }

    /**
     * @param  array{id: int, path: string, sha256: string, image: string, read_time: string}  $spec
     * @param  array<string, mixed>  $payload
     */
    private function fillSlug(string $slug, array $spec, array $payload): void
    {
        $columns = $this->contentColumns($payload);
        $match = EncyclopediaPostMatch::find($slug, $this->command, self::LABEL);

        if ($match->categoryCount === 0) {
            $this->note($slug, 'missing_category', true);

            return;
        }
        if ($match->categoryCount !== 1 || $match->linkedPostCount > 1) {
            $this->note($slug, 'collision', true);

            return;
        }

        $category = ProductCategory::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [strtolower($slug)])
            ->orderBy('id')
            ->first();
        if (! $category instanceof ProductCategory
            || (int) $category->id !== $spec['id']
            || (string) $category->slug !== $slug) {
            $this->note($slug, 'collision', true);

            return;
        }

        $holders = EducationPost::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [strtolower($slug)])
            ->orderBy('id')
            ->get();
        $elsewhere = $holders->first(fn (EducationPost $post) => $post->product_category_id !== null
            && (int) $post->product_category_id !== $spec['id']);
        if ($elsewhere instanceof EducationPost) {
            $this->note($slug, 'slug_taken_elsewhere', true);

            return;
        }

        $linked = EducationPost::query()
            ->where('product_category_id', $spec['id'])
            ->orderBy('id')
            ->get();
        if ($linked->count() > 1 || $holders->count() > 1) {
            $this->note($slug, 'collision', true);

            return;
        }

        $action = null;
        if ($linked->count() === 1) {
            $post = $linked->first();
            if ($post instanceof EducationPost && (string) $post->status !== 'published') {
                $action = 'attached';
            }
        } elseif ($holders->count() === 1) {
            $post = $holders->first();
            $action = 'attached';
        } else {
            $post = new EducationPost;
            $action = 'created';
        }
        if (! $post instanceof EducationPost) {
            $this->note($slug, 'missing_category', true);

            return;
        }

        if ($this->hasDrift($post, $columns)) {
            $this->note($slug, 'skipped_drift', true);

            return;
        }

        if (! is_file(public_path(ltrim($spec['image'], '/')))) {
            throw new RuntimeException(self::LABEL.': '.$slug.' featured image is missing.');
        }

        $writer = new GuardedFieldWriter(self::MIGRATION, $this->command);
        $contentChanged = false;
        $this->transactions[] = $slug;
        DB::transaction(function () use ($writer, $post, $columns, $category, $slug, &$contentChanged): void {
            foreach ($columns as $field => $target) {
                $current = $post->getAttribute($field);
                $same = GuardedFieldWriter::comparable($current) === GuardedFieldWriter::comparable($target);
                $status = $writer->apply($post, $slug, $field, $target, $same ? [] : [$current]);
                if ($status === GuardedFieldWriter::MISMATCH) {
                    throw new RuntimeException(self::LABEL.': '.$slug.'.'.$field.' drifted after the blank check.');
                }
                if ($status === GuardedFieldWriter::UPDATED && ! in_array($field, self::STRUCTURAL, true)) {
                    $contentChanged = true;
                }
            }
            if ((int) $post->product_category_id !== (int) $category->id) {
                $post->product_category_id = $category->id;
            }
            if ($post->published_at === null || $post->published_at === '') {
                $post->published_at = now()->toDateString();
            }
            if ($contentChanged || $post->isDirty() || ! $post->exists) {
                $post->saveQuietly();
            }
        });

        $this->results = array_merge($this->results, $writer->results);
        $this->lines = array_merge($this->lines, $writer->lines);

        if ($action !== null) {
            $this->note($slug, $action, false);
        }
        if ($contentChanged) {
            $this->note($slug, 'filled', false);
        } elseif ($action === null) {
            $this->note($slug, 'already_filled', false);
        }
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function hasDrift(EducationPost $post, array $columns): bool
    {
        foreach ($columns as $field => $target) {
            if (in_array($field, self::STRUCTURAL, true)) {
                continue;
            }
            $current = $post->getAttribute($field);
            if (GuardedFieldWriter::comparable($current) === GuardedFieldWriter::comparable($target)) {
                continue;
            }
            if (! $this->isBlank($field, $current)) {
                return true;
            }
        }

        return false;
    }

    private function isBlank(string $field, mixed $current): bool
    {
        if ($current === null || $current === '' || $current === []) {
            return true;
        }
        if (is_string($current) && trim($current) === '') {
            return true;
        }
        if ($field === 'overview' && is_string($current) && mb_strlen(trim(strip_tags($current))) < 20) {
            return true;
        }
        if ($field === 'seo_og_image' && ($current === null || $current === '')) {
            return true;
        }
        if (is_string($current) && $this->isStubText($current) && in_array($field, [
            'title', 'description', 'seo_page_title', 'seo_og_title', 'seo_h1',
            'seo_description', 'seo_og_description', 'research_title', 'research_outline',
        ], true)) {
            return true;
        }

        return false;
    }

    private function isStubText(string $text): bool
    {
        $text = strtolower(trim($text));

        return $text === ''
            || str_contains($text, 'peptide encyclopedia')
            || str_contains($text, ' peptides.');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function contentColumns(array $payload): array
    {
        unset($payload['product_category_id']);
        if (! Schema::hasColumn('education_posts', 'read_time')) {
            unset($payload['read_time']);
        }

        return $payload;
    }

    private function note(string $slug, string $outcome, bool $warning): void
    {
        $this->outcomes[$slug][] = $outcome;
        $line = self::MIGRATION.' '.$slug.': '.$outcome.($warning ? ' — nothing written' : '');
        $this->lines[] = $line;
        if ($warning) {
            Log::warning($line);
            $this->command?->error($line);
            $this->emit('stderr', $line);

            return;
        }
        Log::info($line);
        $this->command?->info($line);
        $this->emit('stdout', $line);
    }

    /** @return array<string, mixed> */
    public function payload(string $slug): array
    {
        $spec = self::SLUGS[$slug] ?? null;
        if ($spec === null) {
            throw new RuntimeException(self::LABEL.': unknown slug '.$slug.'.');
        }
        $raw = (string) file_get_contents(database_path($spec['path']));
        if (hash('sha256', $raw) !== $spec['sha256']) {
            throw new RuntimeException(self::LABEL.': '.$slug.' payload sha256 does not match the pinned value.');
        }
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException(self::LABEL.': '.$slug.' payload is not an object.');
        }
        if (($decoded['product_category_id'] ?? null) !== $spec['id'] || ($decoded['slug'] ?? null) !== $slug) {
            throw new RuntimeException(self::LABEL.': '.$slug.' payload category id or slug does not match.');
        }
        if (($decoded['seo_og_image'] ?? null) !== $spec['image'] || ($decoded['read_time'] ?? null) !== $spec['read_time']) {
            throw new RuntimeException(self::LABEL.': '.$slug.' payload image or read_time does not match.');
        }
        if (($decoded['status'] ?? null) !== 'published' || ($decoded['show_in_encyclopedia'] ?? null) !== true) {
            throw new RuntimeException(self::LABEL.': '.$slug.' payload must publish the encyclopedia row.');
        }
        if ($slug === 'BPC-157-TB-500' && ($decoded['peptide_full_name'] ?? null) !== self::BPC_FULL_NAME) {
            throw new RuntimeException(self::LABEL.': BPC-157-TB-500 peptide_full_name is not the locked identity string.');
        }
        $sequence = array_key_exists('amino_acid_sequence', $decoded) ? $decoded['amino_acid_sequence'] : 'missing';
        if ($slug === 'Melanotan-I' && $sequence !== self::MELANOTAN_SEQUENCE) {
            throw new RuntimeException(self::LABEL.': Melanotan-I amino_acid_sequence is not the full PubChem sequence.');
        }
        if ($slug !== 'Melanotan-I' && $sequence !== null) {
            throw new RuntimeException(self::LABEL.': '.$slug.' amino_acid_sequence must stay empty.');
        }
        if (in_array($slug, ['BPC-157-TB-500', 'CJC-1295-Ipamorelin'], true)) {
            foreach (['molecular_formula', 'molecular_weight', 'cas_registry_number'] as $field) {
                if (! array_key_exists($field, $decoded) || $decoded[$field] !== null) {
                    throw new RuntimeException(self::LABEL.': '.$slug.' '.$field.' must stay empty.');
                }
            }
        }

        return $decoded;
    }

    public static function streamHandle(string $stream): mixed
    {
        return match ($stream) {
            'stderr' => defined('STDERR') ? STDERR : null,
            default => defined('STDOUT') ? STDOUT : null,
        };
    }

    public static function write(mixed $handle, string $line): void
    {
        if (is_resource($handle)) {
            @fwrite($handle, $line.PHP_EOL);
        }
    }

    private function emit(string $stream, string $line): void
    {
        self::write(self::streamHandle($stream), $line);
    }
}
