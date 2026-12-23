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
 * 18 Dec 2026 update of two catalog blogs after the FDA approved Glemway
 * (semaglutide and cagrilintide) on 17 December 2026. Novo Nordisk's release
 * of the same date says Glemway was developed under the name CagriSema.
 *
 * - cagrisema-vs-tirzepatide: the "US status" table row, the CagriSema
 *   paragraph, the regulatory-status heading and its last bullet, the RUO
 *   context line, key point 5, the "Is CagriSema FDA-approved?" FAQ answer
 *   (markdown, faq() and FAQPage JSON-LD together) and sources 17-18 now
 *   record the 17 December 2026 approval and note that standalone
 *   cagrilintide remains unapproved by the FDA. Read time 12 -> 13 Min Read.
 * - cagrilintide-vs-eloralintide: the approval-status paragraph in "Two
 *   compounds, two sponsors" and sources 11-12. Key points and FAQ are
 *   unchanged. Read time stays 7 Min Read.
 *
 * No title, h1, lede or SEO column of either row changes (catalog-guard
 * trap). Only content, read_time, key_points and the FAQPage block in
 * seo_schema change.
 *
 * Guard: each row's content must hash to the main d7d90d0b publisher
 * render (cagrisema 5015db74..5a30, cagrilintide-vs-eloralintide
 * 4da67de5..1a9b). The live served pages read on 18 Dec 2026 equal that
 * render after the request-time FAQ-section strip, and blogs.faqs is null
 * on both, so one hash per row covers live and main. Each row is checked on
 * its own: a match is column-drift checked, logged "updated" and passed to
 * syncOnly. A row that already equals the current render logs "already
 * current". Drift, a missing row, duplicate slugs, a slug that does not
 * match exactly, an admin edit to another catalog-owned column, or an
 * edited key-point or FAQ list logs a guard-mismatch WARNING and is skipped
 * without stopping the other row. Key points and FAQ may hold either the
 * pinned old value or the new catalog value, compared with the
 * key-order-insensitive comparable() of GuardedFieldWriter. A second run
 * writes nothing.
 */
class EducationalGlemwayBlogsDecember18Seeder extends Seeder
{
    public const MIGRATION = '2026_12_18_210000';


    /**
     * Slug order is the order syncOnly receives the rows that pass.
     * `old` maps each accepted old content sha256 to the read time that
     * commit's catalog published with it (documentation and tests only;
     * the guard is the content hash plus the column-drift check).
     * `old_key_points` and `old_faq` are sha256 of the comparable() JSON of
     * the main d7d90d0b key_points and FAQ [question, answer] pairs.
     *
     * @var array<string, array{table: string, read_column: string, old: array<string, string>, labels: array<string, string>, old_key_points: string, old_faq: string}>
     */
    public const PAGES = [
        'cagrisema-vs-tirzepatide' => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // main d7d90d0b publisher render; live served view matches it after the FAQ strip (18 Dec 2026).
                '5015db748efea96b71351c2110869d6ae4d76045a6f9cb71e5e5f58380515a30' => '12 Min Read',
            ],
            'labels' => [
                '5015db748efea96b71351c2110869d6ae4d76045a6f9cb71e5e5f58380515a30' => 'live and main render',
            ],
            'old_key_points' => 'cd9a53a2fd292e470571f81dc08847bbb14d8ee8ba96e689ba866d94a8eec4db',
            'old_faq' => 'c20c9b0bf136d377b80d99cc247d91c0c2dd1956c245b315ec1ae800081bf954',
        ],
        'cagrilintide-vs-eloralintide' => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // main d7d90d0b publisher render; live served view matches it after the FAQ strip (18 Dec 2026).
                '4da67de5f84bd9c6128ffc90cc45c18cd009df3aca78b5617cc77f6bf1401a9b' => '7 Min Read',
            ],
            'labels' => [
                '4da67de5f84bd9c6128ffc90cc45c18cd009df3aca78b5617cc77f6bf1401a9b' => 'live and main render',
            ],
            'old_key_points' => 'c43dc96400235bb56b13cd7828de8845d7f5942d5d2cf7f227b869d813cea574',
            'old_faq' => '04cdcabfdf9fce2098d1c25c2039d2241ec1c9a8e1e6ae21db5d97040407c22b',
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
                    $line = self::MIGRATION.' '.$key.': blogs.faqs is set; the visible FAQ and FAQPage keep the saved list, so a refreshed FAQ answer will not show';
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
                if (! $this->sameJson($stored, $target) && $this->jsonSha($stored) !== self::PAGES[$slug]['old_key_points']) {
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
            if ($pairs !== $this->faqPairs([$page['faq'] ?? null]) && $this->jsonSha($pairs) !== self::PAGES[$slug]['old_faq']) {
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
