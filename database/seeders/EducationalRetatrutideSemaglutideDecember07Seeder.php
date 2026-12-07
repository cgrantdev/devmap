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
 * 7 Dec 2026 update of the blog retatrutide-vs-semaglutide (Page Author
 * slot 210000; 200000 is the parallel China-export legality batch):
 * a company-reported evidence note with the TRANSCEND-T2D-2 figures by
 * dose arm (Lilly press release of 28 Oct 2026 and Lilly Medical
 * Information), the scoped Q1 2027 submission-plan line, the registry
 * summary, and a refreshed "Is retatrutide FDA-approved?" FAQ answer.
 * Read time 19 to 22.
 *
 * Guard accepts either of two old states: the served render read on
 * 7 Dec 2026 (0bccc1c4: main's render with the FAQ block stripped by BlogsController) or the main render at
 * 1487dc90 (b7d8521e). The matched state is logged as an info line
 * ("matched old state: live-state" or "matched old state: main render").
 * A matching row is passed to syncOnly, which writes content, read time
 * and seo_schema from the current catalog. A row that already equals the
 * current render is logged "already current" and is not written. Drift,
 * a missing row, duplicate slugs, a slug that does not match the catalog
 * slug exactly, or an admin edit to another catalog-owned column logs a
 * guard-mismatch WARNING and is skipped. A second run writes nothing.
 */
class EducationalRetatrutideSemaglutideDecember07Seeder extends Seeder
{
    public const MIGRATION = '2026_12_07_210000';

    /**
     * Slug order is the order syncOnly receives the rows that pass.
     * `old` maps each accepted old content sha256 to the read time that
     * commit's catalog published with it (documentation and tests only;
     * the guard is the content hash plus the column-drift check).
     *
     * @var array<string, array{table: string, read_column: string, old: array<string, string>, labels: array<string, string>}>
     */
    public const PAGES = [
        'retatrutide-vs-semaglutide' => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // Served render read 7 Dec 2026 (main's render with the FAQ block stripped by BlogsController).
                '0bccc1c4037a699a29258b294a73d6dea13c69ad4db3cf0cafb38f915dd6217c' => '19 Min Read',
                // main 1487dc90 publisher render.
                'b7d8521e037b5d84ccefa975a01e1e1a13feec7a0c7249c3e12232ba7ace77ba' => '19 Min Read',
            ],
            'labels' => [
                '0bccc1c4037a699a29258b294a73d6dea13c69ad4db3cf0cafb38f915dd6217c' => 'live-state',
                'b7d8521e037b5d84ccefa975a01e1e1a13feec7a0c7249c3e12232ba7ace77ba' => 'main render',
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
                    $line = self::MIGRATION.' '.$key.': blogs.faqs is set; the visible FAQ and FAQPage keep the saved list, so the two FAQ answer changes will not show';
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
            if (json_encode($row->getAttribute($column)) !== json_encode($page[$catalogKey] ?? null)) {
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
