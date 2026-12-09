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
 * 9 Dec 2026 update of the blog retatrutide-vs-tirzepatide (Page Author
 * slot 210000; 200000 is the parallel compounded-guide draft): a
 * company-reported evidence note on Lilly's 7 Dec 2026 TRIUMPH-5 topline
 * release (retatrutide versus tirzepatide, 80 weeks), the refreshed
 * registry line and source, one updated key point, and a refreshed
 * "Has TRIUMPH-5 already compared..." FAQ answer. Read time 7 to 11.
 *
 * The catalog title, h1, lede and every SEO column of this row are NOT
 * changed, so no earlier or later guard that compares those columns can
 * be tripped (the 220000 trap). Only content, read_time, key_points and
 * the FAQPage block in seo_schema change.
 *
 * Guard: the row's content must hash to the served render read on
 * 9 Dec 2026, which is byte-identical to the main render at b79a934e
 * (ab316710). The matched state is logged as an info line
 * ("matched old state: live and main render"). A matching row is passed
 * to syncOnly, which writes content, read time, key points and seo_schema
 * from the current catalog. A row that already equals the current render
 * is logged "already current" and is not written. Drift, a missing row,
 * duplicate slugs, a slug that does not match the catalog slug exactly,
 * an admin edit to another catalog-owned column, or an edited key-point
 * or FAQ list logs a guard-mismatch WARNING and is skipped. Key points
 * and the FAQ list may hold either the pinned old value or the new
 * catalog value, compared with the key-order-insensitive comparable()
 * of GuardedFieldWriter. A second run writes nothing.
 */
class EducationalRetatrutideTirzepatideDecember09Seeder extends Seeder
{
    public const MIGRATION = '2026_12_09_210000';

    /** sha256 of the comparable() JSON of the live and main key_points before this update. */
    public const OLD_KEY_POINTS_SHA = 'd56df41123f9c70f3742411c0643fba9fa46fc413cb0963cb298f9bb8cc35dfc';

    /** sha256 of the comparable() JSON of the live and main FAQ [question, answer] pairs before this update. */
    public const OLD_FAQ_SHA = '64b17ce72a8effe1d8a7af1febed9bd752a070e84ddc947fd289e1ed02081ca3';

    /**
     * Slug order is the order syncOnly receives the rows that pass.
     * `old` maps each accepted old content sha256 to the read time that
     * commit's catalog published with it (documentation and tests only;
     * the guard is the content hash plus the column-drift check). The live
     * render and the main render are the same bytes, so one hash covers both.
     *
     * @var array<string, array{table: string, read_column: string, old: array<string, string>, labels: array<string, string>}>
     */
    public const PAGES = [
        'retatrutide-vs-tirzepatide' => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // Served render read 9 Dec 2026 == main b79a934e publisher render.
                'ab316710e2ab01e32db5e38ae1d7663a549010eb96a57977bb1dd80705f1205f' => '7 Min Read',
            ],
            'labels' => [
                'ab316710e2ab01e32db5e38ae1d7663a549010eb96a57977bb1dd80705f1205f' => 'live and main render',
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
            $sha = hash('sha256', $content);
            if (array_key_exists($sha, $spec['old'])) {
                $drift = $this->columnDrift($row, $slug);
                if ($drift !== null) {
                    $this->warn($key, 'column drift: '.$drift);

                    continue;
                }
                $this->note($key, 'matched old state: '.$spec['labels'][$sha].' ('.substr($sha, 0, 8).')');
                if ($row instanceof Blog && $row->hasFaqColumn() && $row->getAttribute('faqs') !== null) {
                    $line = self::MIGRATION.' '.$key.': blogs.faqs is set; the visible FAQ and FAQPage keep the saved list, so the refreshed TRIUMPH-5 FAQ answer will not show';
                    $this->lines[] = $line;
                    Log::warning($line);
                    $this->command?->warn($line);
                    $this->emit('stderr', $line);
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
            $stored = $row->getAttribute($column);
            $target = $page[$catalogKey] ?? null;
            if ($column === 'key_points') {
                if (! $this->sameJson($stored, $target) && $this->jsonSha($stored) !== self::OLD_KEY_POINTS_SHA) {
                    return $column;
                }

                continue;
            }
            if (! $this->sameJson($stored, $target)) {
                return $column;
            }
        }
        if (! $isGuide) {
            $pairs = $this->faqPairs($row->getAttribute('seo_schema'));
            if ($pairs !== $this->faqPairs([$page['faq'] ?? null]) && $this->jsonSha($pairs) !== self::OLD_FAQ_SHA) {
                return 'seo_schema';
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

    private function sameJson(mixed $a, mixed $b): bool
    {
        return json_encode(GuardedFieldWriter::comparable($a)) === json_encode(GuardedFieldWriter::comparable($b));
    }

    private function jsonSha(mixed $value): string
    {
        return hash('sha256', (string) json_encode(GuardedFieldWriter::comparable($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * The FAQPage [question, answer] pairs of a stored seo_schema, ignoring
     * the block's @id and any other schema blocks.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function faqPairs(mixed $schema): array
    {
        if (is_string($schema)) {
            $schema = json_decode($schema, true);
        }
        if (is_array($schema) && isset($schema['@type'])) {
            $schema = [$schema];
        }
        $pairs = [];
        foreach (is_array($schema) ? $schema : [] as $block) {
            if (! is_array($block) || ($block['@type'] ?? null) !== 'FAQPage') {
                continue;
            }
            foreach ($block['mainEntity'] ?? [] as $entity) {
                if (is_array($entity)) {
                    $pairs[] = [(string) ($entity['name'] ?? ''), (string) ($entity['acceptedAnswer']['text'] ?? '')];
                }
            }
        }

        return $pairs;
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

    private function note(string $key, string $text): void
    {
        $line = self::MIGRATION.' '.$key.': '.$text;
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
