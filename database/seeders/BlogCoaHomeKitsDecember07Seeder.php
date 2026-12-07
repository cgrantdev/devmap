<?php

namespace Database\Seeders;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\AgencyFields;
use App\Support\GuardedFieldWriter;
use App\Support\SimpleMarkdown;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;

/**
 * 7 Dec 2026 update of one catalog blog:
 * how-to-verify-a-peptide-vendor-certificate-of-analysis (home
 * color-reaction kit literacy section, one FAQ pair, read time 9 to 11).
 *
 * Scope is deliberately narrow. A separate draft (2026_12_07_240000)
 * changes this row's title, H1, meta and OG fields, so this seeder does
 * NOT call syncOnly (which rewrites every catalog-owned column). It
 * reads and writes only:
 *   - content,
 *   - read_time,
 *   - the FAQPage block inside seo_schema (other blocks are kept as is),
 *   - blogs.faqs, only when it still holds the previous five pairs.
 * Title, description, SEO, OG, tags, key_points, blog_type, status,
 * image and every other column are neither compared nor written.
 *
 * Guard: content must hash to one of two accepted old states (the
 * 1487dc90 publisher render, or the display body read from the live page
 * on 7 Dec 2026, which is that render with the FAQ heading stripped), or
 * already equal the current render. read_time must be the old or the new
 * value. The seo_schema FAQPage block must be exactly one block holding
 * the old or the new pairs, and blogs.faqs must be null, the old pairs or
 * the new pairs. Comparisons are key-order-insensitive
 * (GuardedFieldWriter::comparable). Content, read_time and FAQ move
 * together or not at all, so the visible FAQ never disagrees with the
 * body. A second run logs "already current" and writes nothing.
 */
class BlogCoaHomeKitsDecember07Seeder extends Seeder
{
    public const MIGRATION = '2026_12_07_230000';

    public const SLUG = 'how-to-verify-a-peptide-vendor-certificate-of-analysis';

    public const OLD_READ_TIME = '9 Min Read';

    public const NEW_READ_TIME = '11 Min Read';

    /**
     * Accepted old content sha256 values and the read time published with
     * them (documentation and tests only; the guard is the hash plus the
     * read_time and FAQ checks).
     *
     * @var array<string, string>
     */
    public const OLD_CONTENT = [
        // main 1487dc90 publisher render (the stored body expected on production).
        'dd8d9346f61f9a22da5ed37da3c26115ebd47643237631a178c04605e3a74acd' => '9 Min Read',
        // Live Inertia display body read 7 Dec 2026 (FAQ heading stripped).
        '4d6fce3b850ce95b3a9a0ae3a28732a8b8bda8d6827151b8bb991a589ca2224d' => '9 Min Read',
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
        $key = $this->key();

        $rows = Blog::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [strtolower(self::SLUG)])
            ->orderBy('id')
            ->get();
        if ($rows->count() !== 1) {
            $this->warn($key, $rows->count() === 0 ? 'missing row' : 'duplicate slugs');

            return;
        }

        /** @var Blog $row */
        $row = $rows->first();
        if ((string) $row->getAttribute('slug') !== self::SLUG) {
            $this->warn($key, 'slug form');

            return;
        }

        $content = (string) $row->getAttribute('content');
        $isOld = array_key_exists(hash('sha256', $content), self::OLD_CONTENT);
        $isNew = ! $isOld && $content === $this->render();
        if (! $isOld && ! $isNew) {
            $this->warn($key, 'content drift');

            return;
        }

        $readTime = (string) $row->getAttribute('read_time');
        if (! in_array($readTime, [self::OLD_READ_TIME, self::NEW_READ_TIME], true)) {
            $this->warn($key, 'column drift: read_time');

            return;
        }

        $faq = $this->faqState($row);
        if (is_string($faq)) {
            $this->warn($key, 'column drift: '.$faq);

            return;
        }

        $current = $isNew
            && $readTime === self::NEW_READ_TIME
            && $faq['schema'] === 'new'
            && $faq['faqs'] !== 'old';
        if ($current) {
            $this->info($key, GuardedFieldWriter::ALREADY);

            return;
        }

        $attributes = [
            'content' => $this->render(),
            'read_time' => self::NEW_READ_TIME,
            'seo_schema' => $this->schemaWithNewFaq($row->getAttribute('seo_schema')),
        ];
        if ($faq['faqs'] === 'old') {
            $attributes['faqs'] = $this->newFaqPairs();
        }

        DB::transaction(function () use ($row, $attributes): void {
            $row->forceFill($attributes)->save();
        });
        $this->info($key, GuardedFieldWriter::UPDATED);
    }

    public function render(): string
    {
        $page = $this->page();
        $markdown = (string) file_get_contents(resource_path('content/educational/'.$page['file']));

        return SimpleMarkdown::toHtml(EducationalContentPublisher::prepare($markdown));
    }

    /**
     * The five pairs the catalog published on main 1487dc90.
     *
     * @return list<array{question: string, answer: string}>
     */
    public static function oldFaqPairs(): array
    {
        return [
            ['question' => 'Why do several vendors show the same COA?', 'answer' => 'Shared lot paperwork or copied PDFs. Shared paperwork is not proof your purchase matches the tested sample—lot match plus lab verification are.'],
            ['question' => 'The unique key is redacted. Is the COA fake?', 'answer' => 'Not necessarily. Supplier names are often redacted. If verification identifiers are missing and the report will not resolve on the lab tool, treat it as unverified.'],
            ['question' => 'Is a PDF enough if it looks professional?', 'answer' => 'No. Prefer independent lookup on the issuing lab’s site and field-by-field comparison.'],
            ['question' => 'Vial lot ≠ COA lot — can I use the purity number?', 'answer' => 'Not as documentation for that vial. A genuine report for another lot answers another question.'],
            ['question' => 'Does Peptidemap endorse Janoshik?', 'answer' => 'No. Janoshik is one lab with a public verify page common in circulating paperwork. Mention is process literacy, not endorsement.'],
        ];
    }

    /**
     * The current catalog pairs (the old five plus the home-kit pair).
     *
     * @return list<array{question: string, answer: string}>
     */
    public function newFaqPairs(): array
    {
        return self::pairsFromBlock($this->page()['faq'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return list<array{question: string, answer: string}>
     */
    public static function pairsFromBlock(array $block): array
    {
        $pairs = [];
        foreach ($block['mainEntity'] ?? [] as $entity) {
            $pairs[] = [
                'question' => (string) ($entity['name'] ?? ''),
                'answer' => (string) ($entity['acceptedAnswer']['text'] ?? ''),
            ];
        }

        return $pairs;
    }

    /**
     * Classify the FAQ columns. Returns the first drifted column name as a
     * string, or ['schema' => 'old'|'new', 'faqs' => 'old'|'new'|'null'|'absent'].
     *
     * @return string|array{schema: string, faqs: string}
     */
    private function faqState(Blog $row): string|array
    {
        $schema = $row->getAttribute('seo_schema');
        $blocks = [];
        foreach (is_array($schema) ? $schema : [] as $block) {
            if (is_array($block) && ($block['@type'] ?? null) === 'FAQPage') {
                $blocks[] = $block;
            }
        }
        if (count($blocks) !== 1) {
            return 'seo_schema';
        }
        $schemaState = $this->classify(self::pairsFromBlock($blocks[0]));
        if ($schemaState === null) {
            return 'seo_schema';
        }

        $faqsState = 'absent';
        if (Schema::hasColumn('blogs', 'faqs') && array_key_exists('faqs', $row->getAttributes())) {
            $value = $row->getAttribute('faqs');
            if ($value === null) {
                $faqsState = 'null';
            } else {
                $faqsState = $this->classify(AgencyFields::faqs($value));
                if ($faqsState === null) {
                    return 'faqs';
                }
            }
        }

        return ['schema' => $schemaState, 'faqs' => $faqsState];
    }

    /**
     * @param  list<array{question: string, answer: string}>  $pairs
     */
    private function classify(array $pairs): ?string
    {
        $comparable = GuardedFieldWriter::comparable($pairs);
        if ($comparable === GuardedFieldWriter::comparable(self::oldFaqPairs())) {
            return 'old';
        }
        if ($comparable === GuardedFieldWriter::comparable($this->newFaqPairs())) {
            return 'new';
        }

        return null;
    }

    /**
     * Keep every other schema block as stored; replace only the FAQPage block.
     *
     * @return list<array<string, mixed>>
     */
    private function schemaWithNewFaq(mixed $schema): array
    {
        $out = [];
        foreach (is_array($schema) ? $schema : [] as $block) {
            $out[] = (is_array($block) && ($block['@type'] ?? null) === 'FAQPage')
                ? $this->page()['faq']
                : $block;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function page(): array
    {
        foreach ($this->catalog() as $candidate) {
            if (($candidate['slug'] ?? null) === self::SLUG) {
                return $candidate;
            }
        }

        throw new \RuntimeException(self::MIGRATION.': catalog has no page for '.self::SLUG);
    }

    private function key(): string
    {
        return 'blog:'.self::SLUG.'.content';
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
