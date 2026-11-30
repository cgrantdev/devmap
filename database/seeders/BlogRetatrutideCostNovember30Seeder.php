<?php

namespace Database\Seeders;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\AgencyFields;
use App\Support\FaqPage;
use App\Support\GuardedFieldWriter;
use App\Support\SafeHtml;
use App\Support\SimpleMarkdown;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 30 Nov 2026 price refresh of /blog/retatrutide-cost-price-per-mg.
 *
 * The post is a blog-editor row (published 19 Nov 2026, author "Peptidemap
 * Research Team", FAQ list in blogs.faqs). It is not in the
 * EducationalContentPublisher catalog and this seeder does not add it, so
 * publisher sync() never touches it. The body source is
 * resources/content/blog-editor/retatrutide-cost-price-per-mg.md, rendered
 * with the publisher's prepare() and SimpleMarkdown, the same way catalog
 * posts are, then SafeHtml::clean as the blog editor stores it.
 *
 * Written columns: content, read_time, faqs and seo_schema (its FAQPage
 * block; any other block is kept). updated_at moves to the run time, which
 * is the post's new dateModified. Title, slug, description, SEO title and
 * meta, OG fields, tags, image, author and published_at are not written.
 *
 * Guard: the stored content must hash to OLD_SHA256 (the live content read
 * on 30 Nov 2026 08:55 ICT) and every column in columnDrift() must still
 * hold its 30 Nov live value, including updated_at (19 Nov 2026 20:44:06
 * UTC) and the six-question blogs.faqs list. A row that already equals the
 * new render, read time and FAQ list is logged "already current" and not
 * written. Drift, a missing row, duplicate slugs or a missing faqs column
 * log a guard-mismatch WARNING and nothing is written. A second run writes
 * nothing.
 */
class BlogRetatrutideCostNovember30Seeder extends Seeder
{
    public const MIGRATION = '2026_11_30_210000';

    public const SLUG = 'retatrutide-cost-price-per-mg';

    public const SOURCE = 'content/blog-editor/retatrutide-cost-price-per-mg.md';

    public const OLD_SHA256 = '2f3272a6d70b1809873a9590c3d3f1878f3b7f23c610eeb77954efd625ef320e';

    public const OLD_READ_TIME = '7 Min Read';

    public const NEW_READ_TIME = '10 Min Read';

    public const OLD_UPDATED_AT = '2026-11-19T20:44:06+00:00';

    public const FAQ_ID = 'https://peptidemap.com/blog/retatrutide-cost-price-per-mg#faq';

    /** Live column values on 30 Nov 2026 that the guard requires unchanged. */
    public const LIVE = [
        'title' => 'Retatrutide Cost: How Research Listings Are Priced Per Milligram',
        'description' => 'What retatrutide research listings cost on Peptidemap, how price per milligram is worked out, and why larger vials and different listings price so differently.',
        'seo_page_title' => 'Retatrutide Cost: Price Per mg Explained | Peptidemap',
        'seo_description' => 'What retatrutide research listings cost on Peptidemap, how price per milligram is worked out, and why larger vials and different listings price so differently.',
        'seo_og_title' => 'Retatrutide Cost: Price Per mg Explained',
        'blog_type' => 'Research',
        'author_name' => 'Peptidemap Research Team',
        'tags' => ['Retatrutide', 'Pricing', 'Research Use Only'],
        'key_points' => [],
        'published_at' => '2026-11-19',
        'image' => '/storage/blogs/lcC08NZkdLXK7n7AIVgqlMjvvkcpjHsF4MBYRLb7.webp',
    ];

    /** blogs.faqs as served on 30 Nov 2026 (16 Nov figures). */
    public const OLD_FAQS = [
        ['question' => 'How much does retatrutide cost?', 'answer' => 'On 16 November 2026, research listings for retatrutide on Peptidemap had a median of about $5.98 per milligram across 153 single-vial listings priced in US dollars. The most common size, a 10mg vial, had a median listed price of $72.75. Prices change often, so the comparison page shows the current figures.'],
        ['question' => 'What is the lowest retatrutide price per mg?', 'answer' => 'On 16 November 2026, the lowest per-milligram figure among single-vial US-dollar listings was $1.54, for a 100mg vial. Large vials make up most of the low end of the range.'],
        ['question' => 'Why is a larger vial cheaper per milligram?', 'answer' => 'A larger vial usually costs more in total but less for each milligram. On 16 November 2026, the median was about $9.40 per mg for 5mg vials and about $4.32 per mg for 60mg vials.'],
        ['question' => 'Does price per mg include coupons or shipping?', 'answer' => 'No. Peptidemap works out price per milligram from the listed price, before any coupon, and listed prices do not include shipping. A coupon or shipping cost changes the final price at checkout.'],
        ['question' => 'Is retatrutide FDA approved?', 'answer' => 'No. As of 16 November 2026, the FDA\'s Drugs@FDA data holds no approval record for retatrutide. It is an investigational compound, and Peptidemap lists it only as research catalog data.'],
        ['question' => 'Why doesn\'t Peptidemap show a cost per month?', 'answer' => 'A cost per month would depend on how much of a compound is used, which falls outside what a research-use catalog covers. Peptidemap compares listings by vial size, listed price and price per milligram only.'],
    ];

    /**
     * New FAQ pairs. The markdown ## FAQ section, blogs.faqs and the
     * FAQPage JSON-LD all carry exactly these, in this order. Twelve is
     * AgencyFields::MAX_FAQS.
     *
     * @var list<array{0: string, 1: string}>
     */
    public const FAQ = [
        ['How much does retatrutide cost?', 'On 30 November 2026, research listings for retatrutide on Peptidemap had a median of about $6.00 per milligram across 172 single-vial listings priced in US dollars. Per-milligram figures ran from $1.54, for a 100mg vial, to $17.98, for a 5mg vial. Prices change often, so the comparison page shows the current figures.'],
        ['What is the listed price of a 5mg retatrutide vial?', 'On 30 November 2026, 16 single-vial US-dollar listings for 5mg had a median listed price of $51.00, about $10.20 per mg. Listed prices ran from $35.00 to $89.90, before any coupon or shipping.'],
        ['What is the listed price of a 10mg retatrutide vial?', 'On 30 November 2026, 42 single-vial US-dollar listings for 10mg had a median listed price of $71.50, about $7.15 per mg. Listed prices ran from $26.50 to $169.00, before any coupon or shipping.'],
        ['What is the listed price of a 15mg retatrutide vial?', 'On 30 November 2026, 10 single-vial US-dollar listings for 15mg had a median listed price of $95.75, about $6.38 per mg. Listed prices ran from $44.97 to $189.90, before any coupon or shipping.'],
        ['What is the listed price of a 20mg retatrutide vial?', 'On 30 November 2026, 30 single-vial US-dollar listings for 20mg had a median listed price of $125.00, about $6.25 per mg. Listed prices ran from $40.00 to $219.90, before any coupon or shipping.'],
        ['What is the listed price of a 30mg retatrutide vial?', 'On 30 November 2026, 31 single-vial US-dollar listings for 30mg had a median listed price of $158.00, about $5.27 per mg. Listed prices ran from $58.50 to $299.90, before any coupon or shipping.'],
        ['What is the listed price of a 40mg retatrutide vial?', 'On 30 November 2026, 8 single-vial US-dollar listings for 40mg had a median listed price of $229.50, about $5.74 per mg. Listed prices ran from $103.99 to $349.99, before any coupon or shipping.'],
        ['What is the listed price of a 60mg retatrutide vial?', 'On 30 November 2026, 22 single-vial US-dollar listings for 60mg had a median listed price of $259.00, about $4.32 per mg. Listed prices ran from $108.50 to $589.90, before any coupon or shipping.'],
        ['What is the listed price of a 100mg retatrutide vial?', 'On 30 November 2026, 4 single-vial US-dollar listings for 100mg had a median listed price of $263.50, about $2.63 per mg. Listed prices ran from $153.50 to $460.00, before any coupon or shipping. Four listings is a small sample.'],
        ['Does price per mg include coupons or shipping?', 'No. Peptidemap works out price per milligram from the listed price, before any coupon, and listed prices do not include shipping. A coupon or shipping cost changes the final price at checkout.'],
        ['Is retatrutide FDA approved?', 'No. As of 30 November 2026, the FDA\'s Drugs@FDA data holds no approval record for retatrutide. It is an investigational compound, and Peptidemap lists it only as research catalog data.'],
        ['Why doesn\'t Peptidemap show a cost per month?', 'A cost per month would depend on how much of a compound is used, which falls outside what a research-use catalog covers. Peptidemap compares listings by vial size, listed price and price per milligram only.'],
    ];

    /** @var array<string, string> */
    public array $results = [];

    /** @var list<string> */
    public array $lines = [];

    public function run(): void
    {
        $this->results = [];
        $this->lines = [];
        $key = 'blog:'.self::SLUG.'.content';

        $rows = Blog::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])
            ->orderBy('id')
            ->get();
        if ($rows->count() !== 1) {
            $this->warn($key, $rows->count() === 0 ? 'missing row' : 'duplicate slugs');

            return;
        }

        /** @var Blog $row */
        $row = $rows->first();
        if ((string) $row->slug !== self::SLUG) {
            $this->warn($key, 'slug form');

            return;
        }
        if (! $row->hasFaqColumn()) {
            $this->warn($key, 'faqs column missing');

            return;
        }

        $content = (string) $row->content;
        $html = $this->render();
        if ($content === $html
            && (string) $row->read_time === self::NEW_READ_TIME
            && GuardedFieldWriter::comparable(AgencyFields::faqs($row->faqs)) === GuardedFieldWriter::comparable(self::faqs())) {
            $this->info($key, GuardedFieldWriter::ALREADY);

            return;
        }

        if (hash('sha256', $content) !== self::OLD_SHA256) {
            $this->warn($key, 'content drift');

            return;
        }

        $drift = $this->columnDrift($row);
        if ($drift !== null) {
            $this->warn($key, 'column drift: '.$drift);

            return;
        }

        DB::transaction(function () use ($row, $html): void {
            $row->forceFill([
                'content' => $html,
                'read_time' => self::NEW_READ_TIME,
                'faqs' => self::faqs(),
                'seo_schema' => $this->schemaWithFaq($row->seo_schema),
            ])->save();
        });
        $this->info($key, GuardedFieldWriter::UPDATED);
    }

    public function render(): string
    {
        $markdown = (string) file_get_contents(resource_path(self::SOURCE));

        // SafeHtml::clean is what the blog editor stores, so a later editor
        // save of this post is a no-op on the body.
        return (string) SafeHtml::clean(SimpleMarkdown::toHtml(EducationalContentPublisher::prepare($markdown)));
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    public static function faqs(): array
    {
        return array_map(fn (array $pair) => ['question' => $pair[0], 'answer' => $pair[1]], self::FAQ);
    }

    /**
     * FAQPage node for the same pairs, as the blog page builds it.
     *
     * @return array<string, mixed>
     */
    public static function faq(): array
    {
        return (array) FaqPage::schema(self::faqs(), self::FAQ_ID);
    }

    /**
     * Stored seo_schema with every FAQPage block replaced by faq(). Other
     * blocks are kept in order.
     *
     * @return list<array<string, mixed>>
     */
    private function schemaWithFaq(mixed $stored): array
    {
        if (is_string($stored)) {
            $stored = json_decode($stored, true);
        }
        if (is_array($stored) && isset($stored['@type'])) {
            $stored = [$stored];
        }
        $out = [];
        foreach (is_array($stored) ? $stored : [] as $block) {
            if (is_array($block) && ($block['@type'] ?? null) !== 'FAQPage') {
                $out[] = $block;
            }
        }
        $out[] = self::faq();

        return $out;
    }

    /**
     * Returns the first column that no longer holds its 30 Nov live value,
     * or null. Any edit since the 19 Nov save moves updated_at, so that
     * alone skips the row; the column checks name what changed.
     */
    private function columnDrift(Blog $row): ?string
    {
        foreach (self::LIVE as $column => $expected) {
            $actual = $column === 'published_at'
                ? $row->published_at?->toDateString()
                : $row->getAttribute($column);
            if (GuardedFieldWriter::comparable($actual) !== GuardedFieldWriter::comparable($expected)) {
                return $column;
            }
        }
        if ((string) $row->status !== 'published') {
            return 'status';
        }
        if ((bool) $row->is_featured) {
            return 'is_featured';
        }
        if ((string) $row->read_time !== self::OLD_READ_TIME) {
            return 'read_time';
        }
        // Stored as null (page falls back to the meta description) or as the
        // meta description itself; both render the live OG description.
        $ogDescription = $row->seo_og_description;
        if (filled($ogDescription) && $ogDescription !== self::LIVE['seo_description']) {
            return 'seo_og_description';
        }
        // Stored as null (page falls back to the blog image) or as that image.
        $ogImage = (string) $row->seo_og_image;
        if ($ogImage !== '' && ! str_ends_with($ogImage, basename(self::LIVE['image']))) {
            return 'seo_og_image';
        }
        if (GuardedFieldWriter::comparable(AgencyFields::faqs($row->faqs)) !== GuardedFieldWriter::comparable(self::OLD_FAQS)) {
            return 'faqs';
        }
        if ($row->updated_at?->copy()->utc()->toIso8601String() !== self::OLD_UPDATED_AT) {
            return 'updated_at';
        }

        return null;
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
