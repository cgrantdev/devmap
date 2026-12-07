<?php

namespace Database\Seeders;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\AgencyFields;
use App\Support\GuardedFieldWriter;
use App\Support\SimpleMarkdown;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;

/**
 * 7 Dec 2026 freshness update of one catalog blog:
 * retatrutide-testing-coa-limits (content-uniformity / USP <905>
 * section, a matching FAQ pair, and read_time 7 to 10 Min Read).
 *
 * Guard accepts either of two old stored states: the publisher
 * render on main 1487dc90 (sha 960c4b22…, also the inferred stored
 * live body — the public Inertia payload strips the FAQ heading at
 * render time) or the display-stripped body read from the live page
 * on 7 Dec 2026 (sha 2c9cbc76…). A matching row is logged "updated"
 * and passed to syncOnly, which writes content, read time and
 * seo_schema from the current catalog. Title, lede, SEO, tags and
 * key_points are unchanged, so the column-drift check compares those
 * fields to the current catalog (key-order-insensitive). A row that
 * already equals the current render is logged "already current" and
 * is not written. Drift, a missing row, duplicate slugs, a slug that
 * does not match the catalog slug exactly, or an admin edit to
 * another catalog-owned column logs a guard-mismatch WARNING and is
 * skipped. If blogs.faqs still holds the previous five catalog
 * pairs, it is updated to the new six after syncOnly; a null faqs
 * column is left null; any other faqs value is treated as column
 * drift and the row is skipped. A second run writes nothing.
 */
class BlogRetatrutideTestingUsp905December07Seeder extends Seeder
{
    public const MIGRATION = '2026_12_07_220000';

    public const SLUG = 'retatrutide-testing-coa-limits';

    /**
     * `old` maps each accepted old content sha256 to the read time that
     * commit's catalog published with it (documentation and tests only;
     * the guard is the content hash plus the column-drift check).
     *
     * @var array<string, array{table: string, read_column: string, old: array<string, string>}>
     */
    public const PAGES = [
        self::SLUG => [
            'table' => 'blogs',
            'read_column' => 'read_time',
            'old' => [
                // main 1487dc90 publisher render (inferred stored live body).
                '960c4b22bfc4eaff83c6d1bdfd115982d409e3bc9bc42140b585a2c6a7155eb9' => '7 Min Read',
                // Live Inertia display body read 7 Dec 2026 (FAQ heading stripped).
                '2c9cbc76990f18f3df62be7aec3a272bf233c6207dcc14bf806045f4e343e905' => '7 Min Read',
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
        $updateFaqs = [];

        foreach (self::PAGES as $slug => $spec) {
            $key = $this->key($slug);
            $model = $spec['table'] === 'educational_guides' ? \App\Models\EducationalGuide::class : Blog::class;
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
                if ($this->faqsNeedsUpdate($row)) {
                    $updateFaqs[] = $slug;
                }

                continue;
            }

            if ($content === $this->render($slug)) {
                $this->info($key, GuardedFieldWriter::ALREADY);
                if ($this->faqsNeedsUpdate($row)) {
                    $updateFaqs[] = $slug;
                    $this->writeCatalogFaqs($row);
                }

                continue;
            }

            $this->warn($key, 'content drift');
        }

        EducationalContentPublisher::syncOnly($passed);

        foreach ($updateFaqs as $slug) {
            if (! in_array($slug, $passed, true)) {
                continue;
            }
            $row = Blog::query()->where('slug', $slug)->first();
            if ($row !== null) {
                $this->writeCatalogFaqs($row);
            }
        }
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
     * @return list<array{question: string, answer: string}>
     */
    public static function oldFaqPairs(): array
    {
        return [
            ['question' => 'Does a 99% COA make a retatrutide-labeled vial safe?', 'answer' => 'No. Purity/identity of one sample is not sterility, not a contaminant clearance, not next-lot assurance, and not clinical safety.'],
            ['question' => 'Does Victoria prove retatrutide is hepatotoxic?', 'answer' => 'No. The CHO alert associates six acute liver injury cases with unapproved products labelled Retatrutide / Reta / R-10 / R-20, notes possible contaminants, and states investigations are ongoing. That is not a completed proof that the trial molecule causes the injuries.'],
            ['question' => 'Are buyer-submitted test dashboards a market quality score?', 'answer' => 'No. Sampling and publication are chosen by people with incentives. Useful as scattered data points; not as an audit.'],
            ['question' => 'Is a research-use vial the same as Lilly trial material?', 'answer' => 'No. Lilly states no retatrutide medicine is approved anywhere; research-use labels are outside that accountability chain.'],
            ['question' => 'Where should I read general COA verification steps?', 'answer' => 'How to verify a peptide vendor Certificate of Analysis — including shared-lot skepticism and verify-on-lab-site habits.'],
        ];
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    public function newFaqPairs(): array
    {
        $page = $this->page(self::SLUG);
        $pairs = [];
        foreach ($page['faq']['mainEntity'] ?? [] as $entity) {
            $pairs[] = [
                'question' => (string) $entity['name'],
                'answer' => (string) $entity['acceptedAnswer']['text'],
            ];
        }

        return $pairs;
    }

    /**
     * syncOnly rewrites every catalog-owned column of a passing row, not
     * just content and read time. A row whose content still matches an
     * accepted old render but whose other catalog-owned columns were edited
     * (title, SEO, status, type, tags or key points) is skipped, so an
     * admin edit is never overwritten. Returns the first drifted column,
     * or null. Comparison is key-order-insensitive.
     */
    private function columnDrift(Model $row, string $slug): ?string
    {
        $page = $this->page($slug);
        if ($page === null) {
            return 'catalog';
        }

        $map = [
            'title' => 'h1',
            'description' => 'lede',
            'seo_page_title' => 'seo_title',
            'seo_description' => 'seo_description',
            'seo_og_title' => 'og_title',
            'seo_og_description' => 'og_description',
            'blog_type' => 'blog_type',
            'key_points' => 'key_points',
            'tags' => 'tags',
        ];

        foreach ($map as $column => $catalogKey) {
            if (GuardedFieldWriter::comparable($row->getAttribute($column))
                !== GuardedFieldWriter::comparable($page[$catalogKey] ?? null)) {
                return $column;
            }
        }
        if ((string) $row->getAttribute('status') !== 'published') {
            return 'status';
        }

        $faqsDrift = $this->faqsDrift($row);
        if ($faqsDrift !== null) {
            return $faqsDrift;
        }

        return null;
    }

    /**
     * Null is fine (visible FAQ comes from seo_schema). The previous
     * five catalog pairs and the current six are also fine. Anything
     * else is an admin edit.
     */
    private function faqsDrift(Model $row): ?string
    {
        if (! Schema::hasColumn('blogs', 'faqs')) {
            return null;
        }
        if (! array_key_exists('faqs', $row->getAttributes())) {
            return null;
        }
        $current = $row->getAttribute('faqs');
        if ($current === null) {
            return null;
        }
        $pairs = AgencyFields::faqs($current);
        foreach ([self::oldFaqPairs(), $this->newFaqPairs()] as $allowed) {
            if (GuardedFieldWriter::comparable($pairs) === GuardedFieldWriter::comparable($allowed)) {
                return null;
            }
        }

        return 'faqs';
    }

    private function faqsNeedsUpdate(Model $row): bool
    {
        if (! Schema::hasColumn('blogs', 'faqs')) {
            return false;
        }
        if (! array_key_exists('faqs', $row->getAttributes())) {
            return false;
        }
        $current = $row->getAttribute('faqs');
        if ($current === null) {
            return false;
        }

        return GuardedFieldWriter::comparable(AgencyFields::faqs($current))
            === GuardedFieldWriter::comparable(self::oldFaqPairs());
    }

    private function writeCatalogFaqs(Model $row): void
    {
        $row->forceFill(['faqs' => $this->newFaqPairs()])->saveQuietly();
    }

    private function page(string $slug): ?array
    {
        foreach ($this->catalog() as $candidate) {
            if (($candidate['slug'] ?? null) === $slug) {
                return $candidate;
            }
        }

        return null;
    }

    private function key(string $slug): string
    {
        return 'blog:'.$slug.'.content';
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
