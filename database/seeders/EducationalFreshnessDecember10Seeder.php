<?php

namespace Database\Seeders;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use App\Support\SimpleMarkdown;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;

/**
 * 10 Dec 2026 freshness update of two guides, adding the ABC News reports of
 * 9 Dec 2026 as attributed outside reporting (the /testing-labs note is Vue
 * copy and needs no migration):
 *
 * - compounded-vs-ruo-peptides: two sentences in "How this differs from
 *   RUO-labelled products" on ABC's test of 22 online-purchased vials, and
 *   source 26. Read time moves from 18 to 19 Min Read. The FAQ is unchanged.
 * - peptide-legality-fda-ruo-compounding: a dated bullet next to the
 *   senators' 14 Oct 2026 letter with the CBP seizure figures ABC reported,
 *   and source 10a. Read time stays 42 Min Read. The FAQ is unchanged.
 *
 * Neither title nor any SEO column changes, so no other seeder that
 * compares those columns can be tripped (the catalog-guard trap). seo_schema
 * is rewritten to the same FAQPage value.
 *
 * Guard: the only accepted old state per row is the publisher render on main
 * b6732fb2, which is byte-identical to the live content read on 10 Dec 2026
 * (so prod has run 2026_12_09_200000 and everything before it): compounded
 * 41d2c3c8..7542, legality 053838e3..7f19. Each row is checked on its own: a
 * row that matches is column-drift checked, logged "updated" and passed to
 * syncOnly, which writes content, read time and seo_schema from the current
 * catalog. A row that already equals the current render is logged "already
 * current" and is not written. Drift, a missing row, duplicate slugs, a
 * slug that does not match the catalog slug exactly, or an admin edit to
 * another catalog-owned column logs a guard-mismatch WARNING and is skipped
 * without stopping the other row. A second run writes nothing.
 */
class EducationalFreshnessDecember10Seeder extends Seeder
{
    public const MIGRATION = '2026_12_10_200000';

    /**
     * `old` maps each accepted old content sha256 to the read time that
     * commit's catalog published with it (documentation and tests only;
     * the guard is the content hash plus the column-drift check).
     *
     * @var array<string, array{table: string, read_column: string, old: array<string, string>}>
     */
    public const PAGES = [
        'compounded-vs-ruo-peptides' => [
            'table' => 'educational_guides',
            'read_column' => 'reading_time',
            'old' => [
                // main b6732fb2 render == live content read 10 Dec 2026.
                '41d2c3c8c59fbe4067ec9777dd5d4229f2b9b3439fd125c12634fb5f7c097542' => '18 Min Read',
            ],
        ],
        'peptide-legality-fda-ruo-compounding' => [
            'table' => 'educational_guides',
            'read_column' => 'reading_time',
            'old' => [
                // main b6732fb2 render == live content read 10 Dec 2026.
                '053838e3e70c59d32d0a54f3099542b09e0dfd10c79a4bdbfab2241f4b257f19' => '42 Min Read',
            ],
        ],
    ];

    /** @var array<string, string> */
    public array $results = [];

    /** @var list<string> */
    public array $lines = [];

    /** @var list<array<string, mixed>>|null */
    private ?array $catalog = null;

    public function run(): void
    {
        $this->results = [];
        $this->lines = [];
        $passed = [];

        foreach (self::PAGES as $slug => $spec) {
            $key = $this->key($slug);
            $model = $spec['table'] === 'educational_guides' ? EducationalGuide::class : Blog::class;
            $rows = $model::query()
                ->whereRaw('LOWER(TRIM(slug)) = ?', [strtolower(trim($slug))])
                ->orderBy('id')
                ->get();

            if ($rows->count() !== 1) {
                $this->warn($key, $rows->count() === 0 ? 'missing row' : 'duplicate slugs');

                continue;
            }

            /** @var Model $row */
            $row = $rows->first();
            if ((string) $row->getAttribute('slug') !== $slug) {
                $this->warn($key, 'slug form');

                continue;
            }

            $content = (string) $row->getAttribute('content');
            if (array_key_exists(hash('sha256', $content), $spec['old'])) {
                $drift = $this->columnDrift($row, $slug);
                if ($drift !== null) {
                    $this->warn($key, 'column drift: '.$drift);

                    continue;
                }
                $this->info($key, GuardedFieldWriter::UPDATED);
                $passed[] = $slug;

                continue;
            }

            if ($content === $this->render($slug)) {
                $this->info($key, GuardedFieldWriter::ALREADY);

                continue;
            }

            $this->warn($key, 'content drift');
        }

        EducationalContentPublisher::syncOnly($passed);
    }

    public function render(string $slug): string
    {
        foreach ($this->catalog() as $page) {
            if (($page['slug'] ?? null) !== $slug) {
                continue;
            }
            $markdown = (string) file_get_contents(resource_path('content/educational/'.$page['file']));

            return SimpleMarkdown::toHtml(EducationalContentPublisher::prepare($markdown));
        }

        throw new \RuntimeException(self::MIGRATION.': catalog has no page for '.$slug);
    }

    /**
     * syncOnly rewrites every catalog-owned column of a passing row, not
     * just content and read time. A row whose content still matches an
     * accepted old render but whose other catalog-owned columns were edited
     * (title, SEO, status, featured flag, guide cover or date) is skipped,
     * so an admin edit is never overwritten. Returns the first drifted
     * column, or null.
     */
    private function columnDrift(Model $row, string $slug): ?string
    {
        $page = null;
        foreach ($this->catalog() as $candidate) {
            if (($candidate['slug'] ?? null) === $slug) {
                $page = $candidate;
                break;
            }
        }
        if ($page === null) {
            return 'catalog';
        }

        $isGuide = self::PAGES[$slug]['table'] === 'educational_guides';
        $map = [
            'title' => 'h1',
            'description' => 'lede',
            'seo_page_title' => 'seo_title',
            'seo_description' => 'seo_description',
            'seo_og_title' => 'og_title',
            'seo_og_description' => 'og_description',
        ];
        $map += $isGuide
            ? ['tag' => 'tag']
            : ['blog_type' => 'blog_type', 'key_points' => 'key_points', 'tags' => 'tags'];

        foreach ($map as $column => $catalogKey) {
            if (json_encode($this->normalize($row->getAttribute($column))) !== json_encode($this->normalize($page[$catalogKey] ?? null))) {
                return $column;
            }
        }
        if ((string) $row->getAttribute('status') !== 'published') {
            return 'status';
        }
        if ($isGuide) {
            if ((bool) $row->getAttribute('is_featured')) {
                return 'is_featured';
            }
            $published = $row->getAttribute('published_at');
            if ($published === null || $published->toDateString() !== ($page['published_at'] ?? null)) {
                return 'published_at';
            }
            if (Schema::hasColumn('educational_guides', 'cover') && filled($page['image_file'] ?? null)
                && (string) $row->getAttribute('cover') !== '/images/educational/'.basename((string) $page['image_file'])) {
                return 'cover';
            }
        }

        return null;
    }

    /**
     * Compare values without caring about the key order of JSON-cast
     * columns: associative arrays are sorted by key, lists keep their order.
     */
    private function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(fn ($v) => $this->normalize($v), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private function key(string $slug): string
    {
        $prefix = self::PAGES[$slug]['table'] === 'educational_guides' ? 'guide:' : 'blog:';

        return $prefix.$slug.'.content';
    }

    private function info(string $key, string $status): void
    {
        $line = self::MIGRATION.' '.$key.': '.$status;
        $this->results[$key] = $status;
        $this->lines[] = $line;
        Log::info($line);
        $this->command?->info($line);
        $this->emit('stdout', $line);
    }

    private function warn(string $key, string $reason): void
    {
        $line = self::MIGRATION.' '.$key.': '.GuardedFieldWriter::MISMATCH.' ('.$reason.')';
        $this->results[$key] = GuardedFieldWriter::MISMATCH;
        $this->lines[] = $line;
        Log::warning($line, ['reason' => $reason]);
        $this->command?->error($line);
        $this->emit('stderr', $line);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function catalog(): array
    {
        if ($this->catalog === null) {
            $catalog = (new ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
            $this->catalog = is_array($catalog) ? $catalog : [];
        }

        return $this->catalog;
    }

    private function emit(string $stream, string $line): void
    {
        $handle = match ($stream) {
            'stderr' => defined('STDERR') ? STDERR : null,
            default => defined('STDOUT') ? STDOUT : null,
        };
        if (is_resource($handle)) {
            fwrite($handle, $line.PHP_EOL);
        }
    }
}
