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
 * Semax encyclopedia, 30 November 2026 (2026_11_30_100000).
 *
 * ProductCategory id 539, stored slug Semax. Fills the linked post when
 * every target field is empty or a known blank, or creates one when no
 * post is linked. An unlinked or unpublished row that already holds the
 * slug is attached and filled under the same rule. A non-empty unknown
 * value is drift: nothing is written. A slug held by a post linked to a
 * different category logs slug_taken_elsewhere and stops.
 *
 * One DB::transaction, saveQuietly() only when a value changed.
 * published_at is the Asia/Bangkok date of the run, and only when empty.
 * amino_acid_sequence stays empty. read_time is 5 when that column exists.
 * down() restores nothing. Stream writes run only when the CLI constants exist.
 */
class EncyclopediaSemaxFillNovember30Seeder extends Seeder
{
    public const MIGRATION = '2026_11_30_100000';

    public const LABEL = '2026_11_30_100000 semax fill';

    public const SLUG = 'Semax';

    public const CATEGORY_ID = 539;

    public const PAYLOAD_PATH = 'seeders/data/encyclopedia-field-updates/2026-11-30b/semax.json';

    public const PAYLOAD_SHA256 = '05a72d449d6037893a0808ab04802bc4004f6dda0c9d10b3a6fc8d1bfb86044a';

    public const OG_IMAGE = '/images/encyclopedia/semax-featured.png';

    public const READ_TIME = '5';

    /** @var list<string> */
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

        $payload = $this->payload();
        if (($payload['product_category_id'] ?? null) !== self::CATEGORY_ID || ($payload['slug'] ?? null) !== self::SLUG) {
            throw new RuntimeException(self::LABEL.': payload category id or slug does not match.');
        }
        if (($payload['seo_og_image'] ?? null) !== self::OG_IMAGE || ($payload['read_time'] ?? null) !== self::READ_TIME) {
            throw new RuntimeException(self::LABEL.': payload image or read_time does not match.');
        }
        if (! array_key_exists('amino_acid_sequence', $payload) || $payload['amino_acid_sequence'] !== null) {
            throw new RuntimeException(self::LABEL.': amino_acid_sequence must stay empty.');
        }

        $writer = new GuardedFieldWriter(self::MIGRATION, $this->command);
        $match = EncyclopediaPostMatch::find(self::SLUG, $this->command, self::LABEL);

        if ($match->status === 'collision' || $match->categoryCount > 1 || $match->linkedPostCount > 1) {
            $this->note('collision', true);

            return;
        }
        if ($match->categoryCount !== 1) {
            $this->note('missing', true);

            return;
        }

        $category = ProductCategory::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [strtolower(self::SLUG)])
            ->orderBy('id')
            ->first();
        if (! $category instanceof ProductCategory
            || (int) $category->id !== self::CATEGORY_ID
            || (string) $category->slug !== self::SLUG) {
            $this->note('collision', true);

            return;
        }

        $slugPosts = EducationPost::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [strtolower(self::SLUG)])
            ->orderBy('id')
            ->get();
        $elsewhere = $slugPosts->first(fn (EducationPost $post) => $post->product_category_id !== null
            && (int) $post->product_category_id !== self::CATEGORY_ID);
        if ($elsewhere instanceof EducationPost) {
            $this->skipFields($writer, $this->contentColumns($payload), 'slug_taken_elsewhere');
            $this->note('slug_taken_elsewhere', true);
            $this->results = $writer->results;
            $this->lines = $writer->lines;

            return;
        }

        $linked = EducationPost::query()
            ->where('product_category_id', self::CATEGORY_ID)
            ->orderBy('id')
            ->get();
        if ($linked->count() > 1) {
            $this->note('collision', true);

            return;
        }

        $attached = false;
        if ($linked->count() === 1) {
            $post = $linked->first();
        } else {
            $orphans = $slugPosts->filter(fn (EducationPost $post) => $post->product_category_id === null
                || (string) $post->status !== 'published')->values();
            if ($orphans->count() > 1) {
                $this->note('collision', true);

                return;
            }
            if ($orphans->count() === 1) {
                $post = $orphans->first();
                $attached = true;
            } else {
                $post = new EducationPost;
            }
        }
        if (! $post instanceof EducationPost) {
            $this->note('missing', true);

            return;
        }

        $columns = $this->contentColumns($payload);
        $drift = [];
        foreach ($columns as $field => $target) {
            $current = $post->getAttribute($field);
            $same = GuardedFieldWriter::comparable($current) === GuardedFieldWriter::comparable($target);
            if (! $same && ! $this->isBlank($field, $current)) {
                $drift[] = $field;
            }
        }
        if ($drift !== []) {
            foreach ($columns as $field => $target) {
                $writer->skip(
                    self::SLUG,
                    $field,
                    in_array($field, $drift, true) ? 'guard mismatch' : 'entry held: another column failed its guard'
                );
            }
            $this->note('guard mismatch', true);
            $this->results = $writer->results;
            $this->lines = $writer->lines;

            return;
        }

        $changed = false;
        $this->transactions[] = self::SLUG;
        DB::transaction(function () use ($writer, $post, $columns, $category, &$changed): void {
            foreach ($columns as $field => $target) {
                $current = $post->getAttribute($field);
                $same = GuardedFieldWriter::comparable($current) === GuardedFieldWriter::comparable($target);
                $status = $writer->apply($post, self::SLUG, $field, $target, $same ? [] : [$current]);
                if ($status === GuardedFieldWriter::MISMATCH) {
                    throw new RuntimeException(self::LABEL.': '.$field.' drifted after the blank check.');
                }
                $changed = $changed || $status === GuardedFieldWriter::UPDATED;
            }
            if ((int) $post->product_category_id !== (int) $category->id) {
                $post->product_category_id = $category->id;
                $changed = true;
            }
            if ((string) $post->slug !== (string) $category->slug) {
                $post->slug = $category->slug;
                $changed = true;
            }
            if ($post->published_at === null || $post->published_at === '') {
                $post->published_at = now('Asia/Bangkok')->toDateString();
                $changed = true;
            }
            if ($changed) {
                $post->saveQuietly();
            }
        });

        $this->results = $writer->results;
        $this->lines = $writer->lines;
        if ($attached) {
            $this->note('slug_taken resolved', false);
        }
        $this->note($changed ? 'filled' : 'already_filled', false);
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function skipFields(GuardedFieldWriter $writer, array $columns, string $reason): void
    {
        foreach (array_keys($columns) as $field) {
            $writer->skip(self::SLUG, (string) $field, $reason);
        }
    }

    /**
     * Content columns. product_category_id is applied separately so a
     * driver that returns the id as a string is not treated as drift.
     * read_time is written only when the column exists.
     *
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

    private function isBlank(string $field, mixed $current): bool
    {
        if ($current === null || $current === '' || $current === []) {
            return true;
        }
        if (is_string($current) && trim($current) === '') {
            return true;
        }
        if ($field === 'overview' && is_string($current) && mb_strlen(trim($current)) < 20) {
            return true;
        }
        if ($field === 'status' && $current === 'draft') {
            return true;
        }
        if ($field === 'show_in_encyclopedia' && in_array($current, [false, 0, '0'], true)) {
            return true;
        }
        if ($field === 'slug' && is_string($current) && strtolower(trim($current)) === strtolower(self::SLUG)) {
            return true;
        }

        return false;
    }

    private function note(string $outcome, bool $warning): void
    {
        $this->outcomes[] = $outcome;
        $line = self::MIGRATION.' '.self::SLUG.': '.$outcome.($warning ? ' — nothing written' : '');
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
    public function payload(): array
    {
        $raw = (string) file_get_contents(database_path(self::PAYLOAD_PATH));
        if (hash('sha256', $raw) !== self::PAYLOAD_SHA256) {
            throw new RuntimeException(self::LABEL.': payload sha256 does not match the pinned value.');
        }
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException(self::LABEL.': payload is not an object.');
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
