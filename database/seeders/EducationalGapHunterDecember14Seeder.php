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
 * 14 Dec 2026 refresh of four catalog blogs from Gap Hunter's Dec 14 brief
 * (Page Author slot 210000; 200000 is reserved for the sibling NDAA patch,
 * 220000 publishes the new EloraTZP explainer):
 * - retatrutide-cagrilintide-blend: a dated "one rat study" section on
 *   Petersen et al., Nat Metab 2026 (PMID 42744908), labelled animal-only,
 *   a 14 Dec 2026 registry recheck, one new key point, sources 16-17.
 *   Read time 6 -> 7 Min Read. FAQ unchanged.
 * - selank-vs-semax: a "not studied together" recheck note (14 Dec 2026),
 *   key point 4 and one FAQ answer gain the recheck date. 20 -> 21 Min Read.
 * - bpc-157-vs-tb-500-evidence: "What about adding Cartalax?" (no
 *   combination data). Key points and FAQ unchanged. 19 -> 20 Min Read.
 * - eloralintide-tirzepatide-vs-retatrutide: a "not studied together"
 *   section on retatrutide with eloralintide, the stale "Lilly plans
 *   phase 3" lines replaced by the AMPLIFY-1/-2 registry status, one new
 *   FAQ, sources 13-15. 7 -> 8 Min Read.
 *
 * No title, h1, lede or SEO column of any row changes (catalog-guard trap).
 * Only content, read_time, key_points and the FAQPage block in seo_schema
 * change.
 *
 * Guard: each row's content must hash to the main 1aa64105 publisher
 * render. The served pages read on 14 Dec 2026 equal that render after
 * the request-time FAQ-section strip and compare-slug rewrite (the blend
 * page, which has no FAQ section, is byte-identical), so one hash per row
 * covers live and main. Each row is checked on its own: a match is
 * column-drift checked, logged "updated" and passed to syncOnly. A row that
 * already equals the current render logs "already current". Drift, a
 * missing row, duplicate slugs, a slug that does not match exactly, an
 * admin edit to another catalog-owned column, or an edited key-point or
 * FAQ list logs a guard-mismatch WARNING and is skipped without stopping
 * the other rows. Key points and FAQ may hold either the pinned old value
 * or the new catalog value, compared with the key-order-insensitive
 * comparable() of GuardedFieldWriter. A second run writes nothing.
 */
class EducationalGapHunterDecember14Seeder extends Seeder
{
    public const MIGRATION = '2026_12_14_210000';


    /**
     * Slug order is the order syncOnly receives the rows that pass.
     * `old` maps each accepted old content sha256 to the read time that
     * commit's catalog published with it (documentation and tests only;
     * the guard is the content hash plus the column-drift check).
     * `old_key_points` and `old_faq` are sha256 of the comparable() JSON of
     * the main 1aa64105 key_points and FAQ [question, answer] pairs.
     *
     * @var array<string, array{table: string, read_column: string, old: array<string, string>, labels: array<string, string>, old_key_points: string, old_faq: string}>
     */
    public const PAGES = [
        'retatrutide-cagrilintide-blend' => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // main 1aa64105 publisher render; live served view matches it (14 Dec 2026).
                '5593890c6e47ebea3d3ce0c07fb87a6b3c4a83dc3325cadb3239a08ca14cded8' => '6 Min Read',
            ],
            'labels' => [
                '5593890c6e47ebea3d3ce0c07fb87a6b3c4a83dc3325cadb3239a08ca14cded8' => 'live and main render',
            ],
            'old_key_points' => '2c37f4564fbdb1d80f0198a6708e13d47c6375ff260868eafe51483e4cebcea2',
            'old_faq' => 'd42f1c1a21fbac3515b7031b37f5e2da942dec0b1dd0f893eb9aaaf9f9c549fd',
        ],
        'selank-vs-semax' => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // main 1aa64105 publisher render; live served view matches it (14 Dec 2026).
                '9691c95abf5145725dcb7241fb771c48bf8a3de4ba32319a4b2bad97ed685f68' => '20 Min Read',
            ],
            'labels' => [
                '9691c95abf5145725dcb7241fb771c48bf8a3de4ba32319a4b2bad97ed685f68' => 'live and main render',
            ],
            'old_key_points' => '4f2e2a994e1671139d8b67dcf60017d59f1e3369d355663b071a8d5437f6645a',
            'old_faq' => '3159392db2f607cef67ac8a6665a35c8ed0418675a8ab2e28cd9050973944abd',
        ],
        'bpc-157-vs-tb-500-evidence' => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // main 1aa64105 publisher render; live served view matches it (14 Dec 2026).
                '9af6d86976a2363453a55bf3c1492c1a396a8a8d30d1adc8503bbf5599ba27e3' => '19 Min Read',
            ],
            'labels' => [
                '9af6d86976a2363453a55bf3c1492c1a396a8a8d30d1adc8503bbf5599ba27e3' => 'live and main render',
            ],
            'old_key_points' => '3f88279274c01a9084c5f99df73625bf1a2ca255a59faef5d4ba158344dff0cd',
            'old_faq' => 'c126adcc4736662bb9f35914a18ea716c2493b9598f6e56b3dfd02deb16dcf06',
        ],
        'eloralintide-tirzepatide-vs-retatrutide' => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // main 1aa64105 publisher render; live served view matches it (14 Dec 2026).
                'daf341979a8de7d57989426f3f676641c9a93822e3b60fe5cd9db787ddb34e9f' => '7 Min Read',
            ],
            'labels' => [
                'daf341979a8de7d57989426f3f676641c9a93822e3b60fe5cd9db787ddb34e9f' => 'live and main render',
            ],
            'old_key_points' => '551ab5d6ffa664e1e9dcdd560d0688f229bae656bae3432bf06a210a3e176733',
            'old_faq' => '4e1d338c901ed9d2f15a719d1c109f023aca2672fe987ad42db34e04d89d3ee5',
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
