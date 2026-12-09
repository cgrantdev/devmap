<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaDec9RefreshSeeder as Dec9;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_09_110000: append regulatory subsections and references on six
 * encyclopedia posts. Live values are re-encoded in production MySQL key
 * order (shorter keys first) because sqlite keeps insertion order.
 *
 * Banned-word checks cover visible text only. references[].links[].url is
 * excluded: the Lilly release URL slug contains "superior" and "first",
 * and only the link label is shown.
 */
class EncyclopediaDec9RefreshTest extends TestCase
{
    use RefreshDatabase;

    private const SHA = '3a2ad13251a56cbb0d7d7f4b9c5d0c5c901fc4de587a179090bc9c99f2a9b764';

    private const M = '2026_12_09_110000';

    private const LILLY_TITLE = 'Lilly news release: TRIUMPH-5 topline results, retatrutide compared with Zepbound (tirzepatide)';

    private const NAION_TITLE = 'NAION safety reviews (Health Canada, 25 November 2026; EMA)';

    /** @var array<string, int> */
    private const SUBSECTION_COUNTS = [
        'retatrutide' => 4,
        'survodutide' => 2,
        'mazdutide' => 2,
        'semaglutide' => 3,
        'tirzepatide' => 2,
        'BPC-157' => 6,
    ];

    /** @var array<string, int> */
    private const REFERENCE_COUNTS = [
        'retatrutide' => 11,
        'survodutide' => 5,
        'mazdutide' => 5,
        'semaglutide' => 9,
        'tirzepatide' => 10,
        'BPC-157' => 13,
    ];

    /** @var list<array{level: string, message: string}> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e): void {
            $this->logged[] = ['level' => $e->level, 'message' => $e->message];
        });
    }

    public function test_migration_slot_payload_sha_and_copy_are_pinned(): void
    {
        $files = array_map('basename', glob(database_path('migrations/2026_12_09_110000_*.php')) ?: []);
        sort($files);
        $this->assertSame([
            '2026_12_09_110000_encyclopedia_dec9_refresh.php',
        ], $files);
        $vendorSync = array_map('basename', glob(database_path('migrations/2026_12_09_100000_*.php')) ?: []);
        sort($vendorSync);
        $this->assertSame(['2026_12_09_100000_vendor_sync_once_a_day.php'], $vendorSync);

        $this->assertSame(self::SHA, Dec9::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Dec9::PAYLOAD_PATH)));
        $this->assertSame(self::M, Dec9::MIGRATION);

        $raw = (string) file_get_contents(database_path(Dec9::PAYLOAD_PATH));
        $this->assertDoesNotMatchRegularExpression('/velempex/i', $raw);
        $this->assertStringNotContainsString('Velempex', $raw);

        $payload = (new Dec9)->payload();
        $this->assertSame(array_keys(Dec9::COLUMNS), array_keys($payload['posts']));

        $migration = (string) file_get_contents(database_path('migrations/2026_12_09_110000_encyclopedia_dec9_refresh.php'));
        $this->assertMatchesRegularExpression('/function down\(\): void\s*\{\s*\/\/ Previous field values are not restored\.\s*\}/', $migration);
        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaDec9RefreshSeeder.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf|file_put_contents)\b/', $seeder);

        foreach (Dec9::COLUMNS as $slug => $fields) {
            $post = $payload['posts'][$slug];
            $this->assertSame($fields, array_keys($post['columns']), $slug);
            $this->assertSame(['regulatory_important_note'], array_keys($post['drift']), $slug);
            $this->assertSame([], array_intersect($fields, array_keys($post['drift'])), $slug);

            foreach ($fields as $field) {
                $old = $post['columns'][$field]['old_values'][0];
                $target = $post['columns'][$field]['target_value'];
                $this->assertIsArray($old, $slug.'.'.$field);
                $this->assertIsArray($target, $slug.'.'.$field);
                $this->assertNotSame(
                    GuardedFieldWriter::comparable($target),
                    GuardedFieldWriter::comparable($old),
                    $slug.'.'.$field
                );
                $this->assertSame($old, array_slice($target, 0, count($old)), $slug.'.'.$field.' prefix');
                $this->assertSame(self::SUBSECTION_COUNTS[$slug], count($post['columns']['regulatory_subsections']['target_value']), $slug);
                $this->assertSame(self::REFERENCE_COUNTS[$slug], count($post['columns']['references']['target_value']), $slug);
                foreach ($old as $index => $entry) {
                    $this->assertSame(
                        json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        json_encode($target[$index], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        $slug.'.'.$field.'.'.$index
                    );
                }
                $this->assertVisibleTextOmitsBannedWords($target, count($old), $slug.'.'.$field);
            }
        }

        $retaRefs = $payload['posts']['retatrutide']['columns']['references']['target_value'];
        $lilly = $retaRefs[array_key_last($retaRefs)];
        $this->assertSame(self::LILLY_TITLE, $lilly['title']);
        $lillyUrl = $lilly['links'][0]['url'];
        $this->assertStringContainsString('superior', $lillyUrl);
        $this->assertStringContainsString('first', $lillyUrl);

        $semaSubs = $payload['posts']['semaglutide']['columns']['regulatory_subsections'];
        $this->assertSame(self::NAION_TITLE, $semaSubs['old_values'][0][1]['title']);
        $this->assertSame(self::NAION_TITLE, $semaSubs['target_value'][1]['title']);
        $this->assertSame(
            $semaSubs['old_values'][0][1],
            $semaSubs['target_value'][1]
        );

        $bpcRefs = $payload['posts']['BPC-157']['columns']['references']['target_value'];
        $bpcUrl = $bpcRefs[array_key_last($bpcRefs)]['links'][0]['url'];
        $this->assertSame('www.globenewswire.com', parse_url($bpcUrl, PHP_URL_HOST));
    }

    public function test_second_run_keeps_counts_and_logs_already_current(): void
    {
        $ids = $this->seedLive();
        $beforeOthers = $this->untouchedSnapshot($this->linkedIds($ids));
        $seeder = new Dec9;
        $seeder->run();

        foreach (Dec9::COLUMNS as $slug => $fields) {
            $post = EducationPost::findOrFail($ids[$slug]);
            $this->assertCount(self::SUBSECTION_COUNTS[$slug], $post->regulatory_subsections, $slug);
            $this->assertCount(self::REFERENCE_COUNTS[$slug], $post->references, $slug);
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$slug.'.regulatory_subsections'], $slug);
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$slug.'.references'], $slug);
            $this->assertSame(
                GuardedFieldWriter::comparable($this->target($slug, 'regulatory_subsections')),
                GuardedFieldWriter::comparable($post->regulatory_subsections),
                $slug
            );
            $this->assertSame(
                GuardedFieldWriter::comparable($this->target($slug, 'references')),
                GuardedFieldWriter::comparable($post->references),
                $slug
            );
            $oldSubs = $this->old($slug, 'regulatory_subsections');
            $oldRefs = $this->old($slug, 'references');
            $this->assertSame(
                GuardedFieldWriter::comparable($oldSubs),
                GuardedFieldWriter::comparable(array_slice($post->regulatory_subsections, 0, count($oldSubs))),
                $slug.' subsection prefix'
            );
            $this->assertSame(
                GuardedFieldWriter::comparable($oldRefs),
                GuardedFieldWriter::comparable(array_slice($post->references, 0, count($oldRefs))),
                $slug.' reference prefix'
            );
            $this->assertSame($this->expectedNote($slug), $post->regulatory_important_note, $slug);
            $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'), $slug);
            $this->assertSame('KEEP-SEO-'.$slug, $post->seo_page_title, $slug);
            $this->assertSame('KEEP-overview-'.$slug, $post->overview, $slug);
            $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.regulatory_subsections: updated'), $slug);
            $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.references: updated'), $slug);
        }

        $sema = EducationPost::findOrFail($ids['semaglutide']);
        $this->assertSame(self::NAION_TITLE, $sema->regulatory_subsections[1]['title']);
        $this->assertSame(
            GuardedFieldWriter::comparable($this->old('semaglutide', 'regulatory_subsections')[1]),
            GuardedFieldWriter::comparable($sema->regulatory_subsections[1])
        );

        $reta = EducationPost::findOrFail($ids['retatrutide']);
        $lilly = $reta->references[array_key_last($reta->references)];
        $this->assertSame(self::LILLY_TITLE, $lilly['title']);

        $bpc = EducationPost::findOrFail($ids['BPC-157']);
        $bpcUrl = $bpc->references[array_key_last($bpc->references)]['links'][0]['url'];
        $this->assertSame('www.globenewswire.com', parse_url($bpcUrl, PHP_URL_HOST));

        $this->assertSame(array_keys(Dec9::COLUMNS), $seeder->transactions);
        $this->assertSame([], $this->warnings());
        $this->assertSame($beforeOthers, $this->untouchedSnapshot($this->linkedIds($ids)));

        $snapshot = $this->rawSnapshot();
        $this->logged = [];
        $again = new Dec9;
        $again->run();

        foreach (Dec9::COLUMNS as $slug => $fields) {
            $post = EducationPost::findOrFail($ids[$slug]);
            $this->assertCount(self::SUBSECTION_COUNTS[$slug], $post->regulatory_subsections, $slug);
            $this->assertCount(self::REFERENCE_COUNTS[$slug], $post->references, $slug);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$slug.'.regulatory_subsections'], $slug);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$slug.'.references'], $slug);
            $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'), $slug);
            $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.regulatory_subsections: already current'), $slug);
            $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.references: already current'), $slug);
        }

        $this->assertSame($snapshot, $this->rawSnapshot());
        $this->assertSame([], $this->warnings());
    }

    public function test_column_drift_holds_the_post(): void
    {
        foreach (array_keys(Dec9::COLUMNS) as $slug) {
            foreach (['regulatory_subsections', 'references'] as $column) {
                EducationPost::query()->delete();
                ProductCategory::query()->delete();
                $this->logged = [];
                $ids = $this->seedLive();
                $post = EducationPost::findOrFail($ids[$slug]);
                $mutated = $post->{$column};
                $mutated[] = ['title' => 'ADMIN'];
                $post->{$column} = $mutated;
                $post->timestamps = false;
                $post->saveQuietly();
                $before = EducationPost::findOrFail($ids[$slug])->getAttributes();

                $seeder = new Dec9;
                $seeder->run();

                $this->assertSame($before, EducationPost::findOrFail($ids[$slug])->getAttributes(), $slug.'.'.$column);
                $this->assertSame(Dec9::GUARD_MISMATCH, $seeder->results[$slug.'.'.$column], $slug.'.'.$column);
                $other = $column === 'regulatory_subsections' ? 'references' : 'regulatory_subsections';
                $this->assertSame(Dec9::HELD, $seeder->results[$slug.'.'.$other], $slug.'.'.$column);
                $this->assertNotContains($slug, $seeder->transactions, $slug.'.'.$column);
                $this->assertTrue(
                    $this->hasLog('warning', self::M.' '.$slug.'.'.$column.': guard mismatch — nothing written'),
                    $slug.'.'.$column
                );
            }
        }
    }

    public function test_regulatory_important_note_drift_holds_the_post(): void
    {
        foreach (array_keys(Dec9::COLUMNS) as $slug) {
            EducationPost::query()->delete();
            ProductCategory::query()->delete();
            $this->logged = [];
            $ids = $this->seedLive();
            $post = EducationPost::findOrFail($ids[$slug]);
            $post->regulatory_important_note = 'ADMIN-NOTE';
            $post->timestamps = false;
            $post->saveQuietly();
            $before = EducationPost::findOrFail($ids[$slug])->getAttributes();

            $seeder = new Dec9;
            $seeder->run();

            $this->assertSame($before, EducationPost::findOrFail($ids[$slug])->getAttributes(), $slug);
            $this->assertSame(Dec9::DRIFT_PREFIX.'regulatory_important_note', $seeder->results[$slug.'.regulatory_subsections'], $slug);
            $this->assertSame(Dec9::DRIFT_PREFIX.'regulatory_important_note', $seeder->results[$slug.'.references'], $slug);
            $this->assertNotContains($slug, $seeder->transactions, $slug);
            $this->assertTrue(
                $this->hasLog('warning', self::M.' '.$slug.'.regulatory_subsections: column drift: regulatory_important_note — nothing written'),
                $slug
            );

            foreach (array_keys(Dec9::COLUMNS) as $other) {
                if ($other === $slug) {
                    continue;
                }
                $this->assertContains($other, $seeder->transactions, $slug.' vs '.$other);
                $updated = EducationPost::findOrFail($ids[$other]);
                $this->assertCount(self::SUBSECTION_COUNTS[$other], $updated->regulatory_subsections, $other);
                $this->assertCount(self::REFERENCE_COUNTS[$other], $updated->references, $other);
                $this->assertSame('2026-11-19 00:00:00', $updated->updated_at->format('Y-m-d H:i:s'), $other);
            }
        }
    }

    /**
     * Visible strings on the appended entries. links[].url is not visible
     * text (the Lilly URL itself contains "superior" and "first").
     *
     * @param  list<mixed>  $entries
     */
    private function assertVisibleTextOmitsBannedWords(array $entries, int $oldCount, string $label): void
    {
        $appended = array_slice($entries, $oldCount);
        $this->assertNotEmpty($appended, $label);
        $sawUrl = false;
        $visible = [];
        $walk = function (mixed $value, ?string $key = null) use (&$walk, &$visible, &$sawUrl): void {
            if ($key === 'url') {
                $sawUrl = true;

                return;
            }
            if (is_string($value)) {
                $visible[] = $value;

                return;
            }
            if (! is_array($value)) {
                return;
            }
            foreach ($value as $childKey => $child) {
                $walk($child, is_string($childKey) ? $childKey : null);
            }
        };
        $walk($appended);
        if ($label === 'retatrutide.references' || $label === 'BPC-157.references') {
            $this->assertTrue($sawUrl, $label);
        }
        $blob = implode("\n", $visible);
        $this->assertStringNotContainsString('investor.lilly.com', $blob, $label);
        $this->assertStringNotContainsString('globenewswire.com', $blob, $label);
        foreach ($visible as $text) {
            $lower = strtolower($text);
            $this->assertStringNotContainsString('superior', $lower, $label.': '.$text);
            $this->assertStringNotContainsString('first', $lower, $label.': '.$text);
            $this->assertStringNotContainsString('mg', $lower, $label.': '.$text);
            $this->assertStringNotContainsString('%', $text, $label.': '.$text);
        }
    }

    /** @return array<string, int> */
    private function seedLive(): array
    {
        $posts = (new Dec9)->payload()['posts'];
        $ids = [];
        foreach (Dec9::COLUMNS as $slug => $fields) {
            $spec = $posts[$slug];
            $categorySlug = $spec['category_slug'];
            $category = ProductCategory::create([
                'name' => $categorySlug,
                'slug' => $categorySlug,
                'is_active' => true,
                'description' => 'CATEGORY-'.$slug,
            ]);
            $attrs = [
                'title' => $categorySlug,
                'slug' => $categorySlug.'-linked',
                'product_category_id' => $category->id,
                'status' => 'published',
                'show_in_encyclopedia' => true,
                'overview' => 'KEEP-overview-'.$slug,
                'seo_page_title' => 'KEEP-SEO-'.$slug,
                'background' => 'KEEP-background-'.$slug,
                'conclusion' => 'KEEP-conclusion-'.$slug,
                'key_points' => ['KEEP-key-'.$slug],
            ];
            foreach ($spec['columns'] as $field => $col) {
                $attrs[$field] = self::mysqlKeyOrder($col['old_values'][0]);
            }
            foreach ($spec['drift'] as $field => $col) {
                $attrs[$field] = self::mysqlKeyOrder($col['expected'][0]);
            }
            $linked = EducationPost::create($attrs);
            $linked->timestamps = false;
            $linked->updated_at = '2026-11-19 00:00:00';
            $linked->saveQuietly();
            $ids[$slug] = $linked->id;

            $legacy = EducationPost::create([
                'title' => 'Legacy '.$slug,
                'slug' => $categorySlug,
                'product_category_id' => null,
                'status' => 'published',
                'overview' => 'LEGACY-overview-'.$slug,
                'regulatory_subsections' => [['title' => 'LEGACY-'.$slug, 'entries' => []]],
                'references' => [['title' => 'LEGACY-'.$slug, 'links' => []]],
                'regulatory_important_note' => 'LEGACY-NOTE-'.$slug,
            ]);
            $legacy->timestamps = false;
            $legacy->updated_at = '2026-11-01 00:00:00';
            $legacy->saveQuietly();
        }

        $otherCategory = ProductCategory::create([
            'name' => 'Other Peptide',
            'slug' => 'other-peptide',
            'is_active' => true,
        ]);
        $other = EducationPost::create([
            'title' => 'Other Peptide',
            'slug' => 'other-peptide-linked',
            'product_category_id' => $otherCategory->id,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'overview' => 'OTHER-overview',
            'regulatory_subsections' => [['title' => 'OTHER', 'entries' => [['type' => 'content', 'value' => 'OTHER']]]],
            'references' => [['title' => 'OTHER', 'links' => []]],
            'regulatory_important_note' => 'OTHER-NOTE',
            'seo_page_title' => 'OTHER-SEO',
        ]);
        $other->timestamps = false;
        $other->updated_at = '2026-11-19 00:00:00';
        $other->saveQuietly();
        $ids['other'] = $other->id;

        return $ids;
    }

    private static function mysqlKeyOrder(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[$k] = self::mysqlKeyOrder($v);
        }
        if (! array_is_list($out)) {
            uksort($out, fn ($a, $b) => [strlen((string) $a), (string) $a] <=> [strlen((string) $b), (string) $b]);
        }

        return $out;
    }

    private function target(string $slug, string $field): mixed
    {
        return (new Dec9)->payload()['posts'][$slug]['columns'][$field]['target_value'];
    }

    private function old(string $slug, string $field): mixed
    {
        return (new Dec9)->payload()['posts'][$slug]['columns'][$field]['old_values'][0];
    }

    private function expectedNote(string $slug): string
    {
        return (new Dec9)->payload()['posts'][$slug]['drift']['regulatory_important_note']['expected'][0];
    }

    /**
     * @param  array<string, int>  $ids
     * @return list<int>
     */
    private function linkedIds(array $ids): array
    {
        $linked = [];
        foreach (array_keys(Dec9::COLUMNS) as $slug) {
            $linked[] = $ids[$slug];
        }

        return $linked;
    }

    /** @return list<array<string, mixed>> */
    private function rawSnapshot(): array
    {
        return EducationPost::orderBy('id')->get()->map(fn ($p) => $p->getAttributes())->all();
    }

    /**
     * Every stored post except the two columns this migration is allowed
     * to change on the linked rows.
     *
     * @param  list<int>  $linkedIds
     * @return list<array<string, mixed>>
     */
    private function untouchedSnapshot(array $linkedIds): array
    {
        return EducationPost::orderBy('id')->get()->map(function (EducationPost $post) use ($linkedIds) {
            $attrs = $post->getAttributes();
            if (in_array((int) $post->id, $linkedIds, true)) {
                unset($attrs['regulatory_subsections'], $attrs['references']);
            }

            return $attrs;
        })->all();
    }

    private function hasLog(string $level, string $message): bool
    {
        foreach ($this->logged as $line) {
            if ($line['level'] === $level && $line['message'] === $message) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function warnings(): array
    {
        return array_values(array_map(
            fn ($l) => $l['message'],
            array_filter($this->logged, fn ($l) => $l['level'] === 'warning')
        ));
    }
}
