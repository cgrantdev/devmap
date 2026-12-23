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
 * 23 Dec 2026 freshness update for the HHS final 503A enforcement-discretion
 * policy notice (FR Doc. 2026-26219, filed 22 Dec 2026, scheduled for
 * publication 23 Dec 2026):
 *
 * - peptide-legality-fda-ruo-compounding (educational_guides): replaces
 *   "draft interim policy" / "Draft HHS policy; not finalized." wording with
 *   the final policy notice, adds a short dated 23 Dec 2026 update and source
 *   14a, updates the "Did FDA approve compounded peptides in October 2026?"
 *   FAQ (markdown, catalog faq(), and stored FAQPage JSON-LD), and moves read
 *   time from 47 Min Read (10,804 words) to 48 Min Read (10,927 words).
 * - bpc-157-vs-tb-500-evidence (blogs): updates the October 2026 HHS draft
 *   bullet to note the 22/23 Dec 2026 final policy notice and adds source 27.
 *   Read time stays 20 Min Read (4,557 words). FAQ and FAQPage schema are
 *   unchanged.
 *
 * Neither title nor any SEO title/description column changes, so no earlier
 * seeder that compares those columns is tripped.
 *
 * Guard: the only accepted old state per row is the publisher render on main
 * 73835ff0 (after 2026_12_18_200000 and 2026_12_18_210000): legality
 * 648c665d..4053, bpc-157-vs-tb-500-evidence 75064f44..e675. Each row is
 * checked on its own: matching rows are column-drift checked, logged "updated"
 * and passed to syncOnly; rows already matching the current render are logged
 * "already current" and left untouched; drift, missing rows, duplicate slugs
 * or admin edits to untouched catalog-owned columns log a guard-mismatch
 * WARNING and skip only that row. A second run writes nothing.
 */
class EducationalHhsFinal503aDecember23Seeder extends Seeder
{
    public const MIGRATION = '2026_12_23_200000';

    /**
     * @var array<string, array{table: string, read_column: string, old: array<string, string>}>
     */
    public const PAGES = [
        'peptide-legality-fda-ruo-compounding' => [
            'table' => 'educational_guides',
            'read_column' => 'reading_time',
            'old' => [
                // main 73835ff0 render (after 2026_12_18_200000).
                '648c665d12a061510bf8912b8b31510c0a746d1e36964943236940a73b724053' => '47 Min Read',
            ],
        ],
        'bpc-157-vs-tb-500-evidence' => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // main 73835ff0 render.
                '75064f444d7162877dfa5291c7a85e6e22ed424eab430395536c3004d907e675' => '20 Min Read',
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
            if (Schema::hasColumn('educational_guides', 'image') && $row->getAttribute('image') !== null) {
                $expectedImage = '/images/educational/'.($page['image_file'] ?? '');
                if ((string) $row->getAttribute('image') !== $expectedImage) {
                    return 'image';
                }
            }
        } else {
            if ((string) $row->getAttribute('author_name') !== (string) ($page['author_name'] ?? '')) {
                return 'author_name';
            }
            $published = $row->getAttribute('published_at');
            if ($published === null || $published->toDateString() !== ($page['published_at'] ?? null)) {
                return 'published_at';
            }
        }

        return null;
    }

    private function normalize(mixed $value): mixed
    {
        if (is_string($value)) {
            return trim($value);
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
