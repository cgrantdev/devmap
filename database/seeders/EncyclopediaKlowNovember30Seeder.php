<?php

namespace Database\Seeders;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\EncyclopediaPostMatch;
use App\Support\GuardedFieldWriter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * KLOW encyclopedia fill, 30 November 2026 (2026_11_30_150000).
 *
 * Category slug klow-blend-ghk-cu-bpc-157-tb-500-kpv (production id 113)
 * is live and empty: the 5 October shell migration skipped it. This seeder
 * attaches an empty unlinked or unpublished row, or creates one published
 * post, then fills the QA-passed text. A row that already has article
 * text (the old shell, with milligram strings or compounding notes) is
 * not published and not written.
 *
 * Lookup starts with EncyclopediaPostMatch. One DB::transaction. Content
 * columns go through GuardedFieldWriter and saveQuietly. The payload file
 * is pinned by sha256. A second run logs already_filled and writes nothing.
 *
 * Outcomes: created, attached, filled, already_filled, drift, collision,
 * slug_taken_elsewhere, missing_category.
 */
class EncyclopediaKlowNovember30Seeder extends Seeder
{
    public const MIGRATION = '2026_11_30_150000';

    public const LABEL = '2026_11_30_150000 klow fill';

    public const SLUG = 'klow-blend-ghk-cu-bpc-157-tb-500-kpv';

    public const PAYLOAD_PATH = 'seeders/data/encyclopedia-field-updates/2026-11-30b/klow.json';

    public const PAYLOAD_SHA256 = 'cad26680230ee7cd9c6fd21d896337ba268d5197de4d525c092daff1d8ee1b73';

    public const IMAGE = '/images/encyclopedia/klow-featured.png';

    /** @var list<string> */
    public const COLUMNS = [
        'title',
        'peptide_full_name',
        'description',
        'overview',
        'background',
        'key_points',
        'areas_of_research',
        'areas_of_research_intro',
        'areas_of_research_note',
        'mechanism_of_action_intro',
        'mechanism_subsections',
        'preclinical_intro',
        'preclinical_subsections',
        'preclinical_disclaimer',
        'potential_applications_intro',
        'potential_applications',
        'potential_applications_important_context',
        'regulatory_subsections',
        'regulatory_important_note',
        'conclusion',
        'references',
        'faqs',
        'half_life',
        'seo_page_title',
        'seo_h1',
        'seo_description',
        'seo_og_title',
        'seo_og_description',
        'seo_og_image',
        'read_time',
    ];

    /**
     * SEO, title, read time, and the featured-image path may already hold a
     * placeholder on an otherwise empty row. They are replaced on fill.
     *
     * @var list<string>
     */
    private const PLACEHOLDERS = [
        'title',
        'seo_page_title',
        'seo_h1',
        'seo_description',
        'seo_og_title',
        'seo_og_description',
        'seo_og_image',
        'read_time',
    ];

    /**
     * Article body. Any one of these with text means the row is not an
     * empty shell. Chemistry and human-use columns count too, so a stale
     * shell is not published, and those columns are never written.
     *
     * @var list<string>
     */
    private const ARTICLE_FIELDS = [
        'peptide_full_name',
        'description',
        'overview',
        'background',
        'key_points',
        'areas_of_research',
        'areas_of_research_intro',
        'areas_of_research_note',
        'mechanism_of_action_intro',
        'mechanism_subsections',
        'preclinical_intro',
        'preclinical_subsections',
        'preclinical_disclaimer',
        'human_use_intro',
        'human_use_subsections',
        'potential_applications_intro',
        'potential_applications',
        'potential_applications_important_context',
        'regulatory_subsections',
        'regulatory_important_note',
        'conclusion',
        'references',
        'faqs',
        'half_life',
        'molecular_formula',
        'molecular_weight',
        'cas_registry_number',
        'amino_acid_sequence',
        'amino_acid_net_charge',
        'amino_acid_hydrophobic',
        'amino_acid_stability',
        'amino_acid_solubility',
    ];

    /** @var list<string> */
    public array $outcomes = [];

    /** @var list<string> */
    public array $lines = [];

    public function run(): void
    {
        $this->outcomes = [];
        $this->lines = [];

        $columns = $this->columns();

        DB::transaction(function () use ($columns): void {
            $this->apply($columns);
        });
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function apply(array $columns): void
    {
        $match = EncyclopediaPostMatch::find(self::SLUG, $this->command, self::LABEL);

        if ($match->status === 'ok' && $match->post instanceof EducationPost && $match->category instanceof ProductCategory) {
            $this->fillLinked($match->category, $match->post, $columns);

            return;
        }

        if ($match->categoryCount === 0) {
            $this->outcome('missing_category');

            return;
        }

        if ($match->categoryCount !== 1 || $match->linkedPostCount > 1) {
            $this->outcome('collision');

            return;
        }

        $category = ProductCategory::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])
            ->orderBy('id')
            ->first();
        if (! $category instanceof ProductCategory) {
            $this->outcome('missing_category');

            return;
        }

        $holders = EducationPost::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])
            ->orderBy('id')
            ->get();

        if ($holders->count() > 1) {
            $this->outcome('collision');

            return;
        }

        if ($holders->count() === 1) {
            /** @var EducationPost $holder */
            $holder = $holders->first();
            $linkedElsewhere = $holder->product_category_id !== null
                && (int) $holder->product_category_id !== (int) $category->id;
            if ($linkedElsewhere) {
                $this->outcome('slug_taken_elsewhere');

                return;
            }

            if (! $this->articleIsEmpty($holder)) {
                $this->outcome('drift');

                return;
            }

            $holder->product_category_id = $category->id;
            $holder->slug = $category->slug;
            $this->publishAndFill($holder, $columns, 'attached');

            return;
        }

        $post = new EducationPost;
        $post->product_category_id = $category->id;
        $post->slug = $category->slug;
        $this->publishAndFill($post, $columns, 'created');
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function fillLinked(ProductCategory $category, EducationPost $post, array $columns): void
    {
        if (! $this->articleIsEmpty($post)) {
            $this->outcome((string) $post->status === 'published' ? 'already_filled' : 'drift');

            return;
        }

        $post->slug = $category->slug;
        $action = (string) $post->status === 'published' ? null : 'attached';
        $this->publishAndFill($post, $columns, $action);
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function publishAndFill(EducationPost $post, array $columns, ?string $action): void
    {
        $image = $columns['seo_og_image'] ?? null;
        if (! is_string($image) || $image !== self::IMAGE || ! is_file(public_path(ltrim(self::IMAGE, '/')))) {
            throw new RuntimeException(self::LABEL.': featured image is not the existing encyclopedia file.');
        }

        $post->status = 'published';
        $post->show_in_encyclopedia = true;
        if ($post->published_at === null) {
            $post->published_at = now()->toDateString();
        }

        $writer = new GuardedFieldWriter(self::MIGRATION, $this->command);
        $changed = false;
        foreach (self::COLUMNS as $field) {
            $old = [null, '', []];
            $current = $post->getAttribute($field);
            if ($this->placeholder($field, $current)) {
                $old[] = $current;
            }
            $status = $writer->apply($post, self::SLUG, $field, $columns[$field], $old);
            if ($status === GuardedFieldWriter::MISMATCH) {
                throw new RuntimeException(self::LABEL.': '.$field.' guard mismatch on an empty article.');
            }
            $changed = $changed || $status === GuardedFieldWriter::UPDATED;
        }

        if ($changed || $post->isDirty() || ! $post->exists) {
            $post->saveQuietly();
        }

        if ($action !== null) {
            $this->outcome($action);
        }
        if ($changed) {
            $this->outcome('filled');
        } elseif ($action === null) {
            $this->outcome('already_filled');
        }
    }

    private function articleIsEmpty(EducationPost $post): bool
    {
        foreach (self::ARTICLE_FIELDS as $field) {
            if (! $this->fieldIsEmpty($field, $post->getAttribute($field))) {
                return false;
            }
        }

        return true;
    }

    private function fieldIsEmpty(string $field, mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_string($value)) {
            $text = trim(strip_tags($value));
            if ($field === 'overview') {
                return mb_strlen($text) < 20;
            }

            return $text === '';
        }
        if (is_array($value)) {
            return $value === [];
        }

        return false;
    }

    private function placeholder(string $field, mixed $current): bool
    {
        if (in_array($field, self::PLACEHOLDERS, true)) {
            return true;
        }
        if ($field === 'overview') {
            return mb_strlen(trim(strip_tags((string) $current))) < 20;
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        $payload = $this->payload();
        $columns = $payload['columns'] ?? null;
        if (($payload['slug'] ?? null) !== self::SLUG || ! is_array($columns) || array_keys($columns) !== self::COLUMNS) {
            throw new RuntimeException(self::LABEL.': payload columns do not match the seeder.');
        }
        if (($columns['seo_og_image'] ?? null) !== self::IMAGE || ($columns['read_time'] ?? null) !== '10') {
            throw new RuntimeException(self::LABEL.': payload image or read_time is not the pinned value.');
        }
        if (($columns['seo_page_title'] ?? null) !== ($columns['seo_og_title'] ?? null)) {
            throw new RuntimeException(self::LABEL.': OG title must reuse the SEO title.');
        }
        if (($columns['seo_description'] ?? null) !== ($columns['seo_og_description'] ?? null)) {
            throw new RuntimeException(self::LABEL.': OG description must reuse the meta description.');
        }

        return $columns;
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

    private function outcome(string $name): void
    {
        $this->outcomes[] = $name;
        $line = self::MIGRATION.' '.self::SLUG.': '.$name;
        $this->lines[] = $line;
        $warning = in_array($name, ['drift', 'collision', 'slug_taken_elsewhere', 'missing_category'], true);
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

    private function emit(string $stream, string $line): void
    {
        $handle = match ($stream) {
            'stderr' => defined('STDERR') ? STDERR : null,
            default => defined('STDOUT') ? STDOUT : null,
        };
        if (is_resource($handle)) {
            @fwrite($handle, $line.PHP_EOL);
        }
    }
}
