<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaDecember23UpdatesSeeder as Dec23;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_23_110000: BPC-157 faqs and orforglipron regulatory_subsections
 * and references. Sibling columns stay as they are. Live values are
 * re-encoded in production MySQL key order (shorter keys first) because
 * sqlite keeps insertion order.
 *
 * The migration glob is the exact slot 2026_12_23_110000*.
 */
class EncyclopediaDecember23UpdatesTest extends TestCase
{
    use RefreshDatabase;

    private const SHA = '4183be315b176116feb5d8685f9c8acf7e17fee80c50f9259f20206492ce2fa6';

    private const M = '2026_12_23_110000';

    private const BPC_FAQ_NEW = 'A Federal Register notice of availability (FR Doc. 2026-26219), scheduled for publication on 23 December 2026, announces the HHS Office of the Secretary\'s final enforcement discretion policy.';

    private const ORFO_T2D = 'On 11 December 2026 the FDA also approved Foundayo (orforglipron) tablets to improve glycemic control in adults with type 2 diabetes mellitus, used in conjunction with a reduced-calorie diet and increased physical activity.';

    private const ORFO_LABEL = 'https://www.accessdata.fda.gov/drugsatfda_docs/label/2026/220934s008lbl.pdf';

    private const FDA_T2D_URL = 'https://www.fda.gov/drugs/news-events-human-drugs/fda-approves-new-oral-glp-1-treatment-type-2-diabetes-mellitus';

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
        $files = array_map('basename', glob(database_path('migrations/2026_12_23_110000*')) ?: []);
        sort($files);
        $this->assertSame([
            '2026_12_23_110000_encyclopedia_december_23_updates.php',
        ], $files);

        $this->assertSame(self::SHA, Dec23::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Dec23::PAYLOAD_PATH)));
        $this->assertSame(self::M, Dec23::MIGRATION);

        $migration = (string) file_get_contents(database_path('migrations/2026_12_23_110000_encyclopedia_december_23_updates.php'));
        $this->assertStringContainsString(self::SHA, $migration);
        $this->assertStringContainsString(Dec23::class, $migration);
        $this->assertMatchesRegularExpression('/function down\(\): void\s*\{\s*\/\/ Previous field values are not restored\.\s*\}/', $migration);
        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaDecember23UpdatesSeeder.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf|file_put_contents)\b/', $seeder);
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf|file_put_contents)\b/', $migration);
        $this->assertStringContainsString('EncyclopediaPostMatch::find', $seeder);
        $this->assertStringContainsString('DB::transaction', $seeder);
        $this->assertStringContainsString('timestamps = false', $seeder);
        $this->assertStringContainsString('saveQuietly()', $seeder);
        $this->assertStringContainsString("defined('STDOUT') ? STDOUT : null", (string) file_get_contents(app_path('Support/GuardedFieldWriter.php')));
        $this->assertStringContainsString("defined('STDERR') ? STDERR : null", (string) file_get_contents(app_path('Support/GuardedFieldWriter.php')));
        $this->assertStringContainsString("defined('STDOUT') ? STDOUT : null", (string) file_get_contents(app_path('Support/EncyclopediaPostMatch.php')));
        $this->assertStringContainsString("defined('STDERR') ? STDERR : null", (string) file_get_contents(app_path('Support/EncyclopediaPostMatch.php')));
        $this->assertStringContainsString("whereRaw('LOWER(TRIM(slug)) = ?'", (string) file_get_contents(app_path('Support/EncyclopediaPostMatch.php')));

        $payload = (new Dec23)->payload();
        $this->assertSame(['BPC-157', 'orforglipron'], array_keys($payload['posts']));
        $this->assertSame(array_keys(Dec23::COLUMNS), array_keys($payload['posts']));
        $this->assertArrayNotHasKey('slu-pp-332', $payload['posts']);
        $this->assertArrayNotHasKey('tb-500', $payload['posts']);
        $this->assertArrayNotHasKey('kpv', $payload['posts']);
        $this->assertArrayNotHasKey('mots-c', $payload['posts']);
        $this->assertArrayNotHasKey('epitalon', $payload['posts']);
        $this->assertArrayNotHasKey('semax', $payload['posts']);
        $this->assertArrayNotHasKey('Cagrilintide', $payload['posts']);
        $this->assertArrayNotHasKey('semaglutide', $payload['posts']);

        foreach (Dec23::COLUMNS as $slug => $fields) {
            $post = $payload['posts'][$slug];
            $this->assertSame($slug, $post['category_slug'], $slug);
            $this->assertSame($fields, array_keys($post['columns']), $slug);
            $this->assertSame(Dec23::DRIFT[$slug], array_keys($post['drift']), $slug);
            $this->assertSame([], array_intersect($fields, array_keys($post['drift'])), $slug);

            foreach ($fields as $field) {
                $old = $post['columns'][$field]['old_values'][0];
                $target = $post['columns'][$field]['target_value'];
                $this->assertNotSame(
                    GuardedFieldWriter::comparable($target),
                    GuardedFieldWriter::comparable($old),
                    $slug.'.'.$field
                );
            }
        }

        $bpc = $payload['posts']['BPC-157'];
        $this->assertSame(['faqs'], array_keys($bpc['columns']));
        $this->assertStringContainsString(self::BPC_FAQ_NEW, $bpc['columns']['faqs']['target_value'][2]['answer']);
        $this->assertStringContainsString('State-licensed pharmacies when all of the policy\'s conditions are met', $bpc['columns']['faqs']['target_value'][2]['answer']);
        $this->assertStringNotContainsString('Federal facilities or licensed physicians', $bpc['columns']['faqs']['target_value'][2]['answer']);

        $orfo = $payload['posts']['orforglipron'];
        $this->assertSame(['regulatory_subsections', 'references'], array_keys($orfo['columns']));
        $this->assertStringContainsString(self::ORFO_T2D, $orfo['columns']['regulatory_subsections']['target_value'][1]['entries'][2]['value']);
        $this->assertSame(self::ORFO_LABEL, $orfo['columns']['references']['target_value'][4]['links'][1]['url']);
        $oldRefs = $orfo['columns']['references']['old_values'][0];
        $newRefs = $orfo['columns']['references']['target_value'];
        $this->assertCount(count($oldRefs) + 1, $newRefs);
        $this->assertSame(self::FDA_T2D_URL, $newRefs[array_key_last($newRefs)]['links'][0]['url']);
        $this->assertSame('FDA', $newRefs[array_key_last($newRefs)]['links'][0]['label']);
    }

    public function test_apply_updates_bpc_faqs_and_orforglipron_fields_then_a_second_run_writes_nothing(): void
    {
        $ids = $this->seedLive();
        $beforeOthers = $this->untouchedSnapshot($ids);
        $seeder = new Dec23;
        $seeder->run();

        $bpc = EducationPost::findOrFail($ids['BPC-157']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['BPC-157.faqs']);
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('BPC-157', 'faqs')),
            GuardedFieldWriter::comparable($bpc->faqs)
        );
        $this->assertStringContainsString(self::BPC_FAQ_NEW, $bpc->faqs[2]['answer']);
        $this->assertTrue($this->hasLog('info', self::M.' BPC-157.faqs: updated'));
        foreach (Dec23::DRIFT['BPC-157'] as $sibling) {
            $this->assertSame(
                GuardedFieldWriter::comparable($this->expected('BPC-157', $sibling)),
                GuardedFieldWriter::comparable($bpc->getAttribute($sibling)),
                $sibling
            );
        }
        $this->assertSame('2026-11-19 00:00:00', $bpc->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame('KEEP-SEO-BPC-157', $bpc->seo_page_title);
        $this->assertSame('LEGACY-overview-BPC-157', EducationPost::findOrFail($ids['legacy-BPC-157'])->overview);

        $orfo = EducationPost::findOrFail($ids['orforglipron']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['orforglipron.regulatory_subsections']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['orforglipron.references']);
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('orforglipron', 'regulatory_subsections')),
            GuardedFieldWriter::comparable($orfo->regulatory_subsections)
        );
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('orforglipron', 'references')),
            GuardedFieldWriter::comparable($orfo->references)
        );
        $this->assertStringContainsString(self::ORFO_T2D, $orfo->regulatory_subsections[1]['entries'][2]['value']);
        $this->assertSame(self::ORFO_LABEL, $orfo->references[4]['links'][1]['url']);
        $this->assertSame(self::FDA_T2D_URL, $orfo->references[array_key_last($orfo->references)]['links'][0]['url']);
        $this->assertTrue($this->hasLog('info', self::M.' orforglipron.regulatory_subsections: updated'));
        $this->assertTrue($this->hasLog('info', self::M.' orforglipron.references: updated'));
        foreach (Dec23::DRIFT['orforglipron'] as $sibling) {
            $this->assertSame(
                GuardedFieldWriter::comparable($this->expected('orforglipron', $sibling)),
                GuardedFieldWriter::comparable($orfo->getAttribute($sibling)),
                $sibling
            );
        }
        $this->assertSame('2026-11-19 00:00:00', $orfo->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame('KEEP-SEO-orforglipron', $orfo->seo_page_title);
        $this->assertSame('LEGACY-overview-orforglipron', EducationPost::findOrFail($ids['legacy-orforglipron'])->overview);

        $this->assertSame(array_keys(Dec23::COLUMNS), $seeder->transactions);
        $this->assertSame([], $this->warnings());
        $this->assertSame($beforeOthers, $this->untouchedSnapshot($ids));
        $this->assertSame('OTHER-overview', EducationPost::findOrFail($ids['other'])->overview);
        $this->assertSame('UNTOUCHED-tb-500', EducationPost::findOrFail($ids['tb-500'])->overview);
        $this->assertSame('UNTOUCHED-slu-pp-332', EducationPost::findOrFail($ids['slu-pp-332'])->overview);

        $snapshot = $this->rawSnapshot();
        $this->logged = [];
        $again = new Dec23;
        $again->run();

        foreach (Dec23::COLUMNS as $slug => $fields) {
            $post = EducationPost::findOrFail($ids[$slug]);
            foreach ($fields as $field) {
                $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$slug.'.'.$field], $slug.'.'.$field);
                $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.'.$field.': already current'), $slug.'.'.$field);
            }
            $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'), $slug);
            foreach (Dec23::DRIFT[$slug] as $sibling) {
                $this->assertSame(
                    GuardedFieldWriter::comparable($this->expected($slug, $sibling)),
                    GuardedFieldWriter::comparable($post->getAttribute($sibling)),
                    $slug.'.'.$sibling
                );
            }
        }

        $this->assertSame($snapshot, $this->rawSnapshot());
        $this->assertSame([], $this->warnings());
    }

    public function test_lowercase_trimmed_category_slug_still_matches(): void
    {
        $ids = $this->seedLive();
        $category = ProductCategory::query()->whereRaw('LOWER(TRIM(slug)) = ?', ['bpc-157'])->firstOrFail();
        DB::table('product_categories')->where('id', $category->id)->update(['slug' => ' bpc-157 ']);

        $seeder = new Dec23;
        $seeder->run();

        $post = EducationPost::findOrFail($ids['BPC-157']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['BPC-157.faqs']);
        $this->assertStringContainsString(self::BPC_FAQ_NEW, $post->faqs[2]['answer']);
        $this->assertSame(
            GuardedFieldWriter::comparable($this->expected('BPC-157', 'key_points')),
            GuardedFieldWriter::comparable($post->key_points)
        );
        $this->assertSame('LEGACY-overview-BPC-157', EducationPost::findOrFail($ids['legacy-BPC-157'])->overview);
        $this->assertSame(
            GuardedFieldWriter::comparable($this->expected('orforglipron', 'overview')),
            GuardedFieldWriter::comparable(EducationPost::findOrFail($ids['orforglipron'])->overview)
        );
    }

    public function test_column_drift_holds_that_post_and_leaves_the_other_updated(): void
    {
        foreach (Dec23::COLUMNS as $slug => $fields) {
            foreach ($fields as $column) {
                EducationPost::query()->delete();
                ProductCategory::query()->delete();
                $this->logged = [];
                $ids = $this->seedLive();
                $post = EducationPost::findOrFail($ids[$slug]);
                $current = $post->getAttribute($column);
                if (is_array($current)) {
                    $mutated = $current;
                    $mutated[] = ['title' => 'ADMIN'];
                    $post->{$column} = $mutated;
                } else {
                    $post->{$column} = ((string) $current).' ADMIN';
                }
                $post->timestamps = false;
                $post->saveQuietly();
                $before = EducationPost::findOrFail($ids[$slug])->getAttributes();

                $seeder = new Dec23;
                $seeder->run();

                $held = EducationPost::findOrFail($ids[$slug]);
                $this->assertSame($before, $held->getAttributes(), $slug.'.'.$column);
                $this->assertSame(Dec23::GUARD_MISMATCH, $seeder->results[$slug.'.'.$column], $slug.'.'.$column);
                foreach ($fields as $other) {
                    if ($other === $column) {
                        continue;
                    }
                    $this->assertSame(Dec23::HELD, $seeder->results[$slug.'.'.$other], $slug.'.'.$column.' '.$other);
                }
                $this->assertNotContains($slug, $seeder->transactions, $slug.'.'.$column);
                $this->assertTrue(
                    $this->hasLog('warning', self::M.' '.$slug.'.'.$column.': guard mismatch — nothing written'),
                    $slug.'.'.$column
                );
                foreach (Dec23::DRIFT[$slug] as $sibling) {
                    $this->assertSame(
                        GuardedFieldWriter::comparable($this->expected($slug, $sibling)),
                        GuardedFieldWriter::comparable($held->getAttribute($sibling)),
                        $slug.'.'.$column.' '.$sibling
                    );
                }

                foreach (array_keys(Dec23::COLUMNS) as $updatedSlug) {
                    if ($updatedSlug === $slug) {
                        continue;
                    }
                    $this->assertContains($updatedSlug, $seeder->transactions, $slug.' vs '.$updatedSlug);
                    $updated = EducationPost::findOrFail($ids[$updatedSlug]);
                    foreach (Dec23::COLUMNS[$updatedSlug] as $field) {
                        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$updatedSlug.'.'.$field], $updatedSlug.'.'.$field);
                    }
                    $this->assertSame('2026-11-19 00:00:00', $updated->updated_at->format('Y-m-d H:i:s'), $updatedSlug);
                    foreach (Dec23::DRIFT[$updatedSlug] as $sibling) {
                        $this->assertSame(
                            GuardedFieldWriter::comparable($this->expected($updatedSlug, $sibling)),
                            GuardedFieldWriter::comparable($updated->getAttribute($sibling)),
                            $updatedSlug.'.'.$sibling
                        );
                    }
                }
            }
        }
    }

    public function test_sibling_drift_holds_the_post(): void
    {
        foreach (Dec23::COLUMNS as $slug => $fields) {
            foreach (Dec23::DRIFT[$slug] as $column) {
                EducationPost::query()->delete();
                ProductCategory::query()->delete();
                $this->logged = [];
                $ids = $this->seedLive();
                $post = EducationPost::findOrFail($ids[$slug]);
                $current = $post->getAttribute($column);
                if (is_array($current)) {
                    $next = $current;
                    $next[] = 'ADMIN';
                    $post->{$column} = $next;
                } else {
                    $post->{$column} = 'ADMIN-NOTE';
                }
                $post->timestamps = false;
                $post->saveQuietly();
                $before = EducationPost::findOrFail($ids[$slug])->getAttributes();

                $seeder = new Dec23;
                $seeder->run();

                $held = EducationPost::findOrFail($ids[$slug]);
                $this->assertSame($before, $held->getAttributes(), $slug.'.'.$column);
                foreach ($fields as $field) {
                    $this->assertSame(Dec23::DRIFT_PREFIX.$column, $seeder->results[$slug.'.'.$field], $slug.'.'.$column.' '.$field);
                }
                $this->assertNotContains($slug, $seeder->transactions, $slug.'.'.$column);
                $this->assertTrue(
                    $this->hasLog('warning', self::M.' '.$slug.'.'.$fields[0].': column drift: '.$column.' — nothing written'),
                    $slug.'.'.$column
                );

                foreach (array_keys(Dec23::COLUMNS) as $updatedSlug) {
                    if ($updatedSlug === $slug) {
                        continue;
                    }
                    $this->assertContains($updatedSlug, $seeder->transactions, $slug.' vs '.$updatedSlug);
                    $updated = EducationPost::findOrFail($ids[$updatedSlug]);
                    $this->assertSame('2026-11-19 00:00:00', $updated->updated_at->format('Y-m-d H:i:s'), $updatedSlug);
                    foreach (Dec23::COLUMNS[$updatedSlug] as $field) {
                        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$updatedSlug.'.'.$field], $updatedSlug.'.'.$field);
                    }
                    foreach (Dec23::DRIFT[$updatedSlug] as $sibling) {
                        $this->assertSame(
                            GuardedFieldWriter::comparable($this->expected($updatedSlug, $sibling)),
                            GuardedFieldWriter::comparable($updated->getAttribute($sibling)),
                            $updatedSlug.'.'.$sibling
                        );
                    }
                }
            }
        }
    }

    /** @return array<string, int> */
    private function seedLive(): array
    {
        $posts = (new Dec23)->payload()['posts'];
        $ids = [];
        foreach (Dec23::COLUMNS as $slug => $fields) {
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
                'seo_page_title' => 'KEEP-SEO-'.$slug,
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
                'faqs' => [['question' => 'Legacy?', 'answer' => 'LEGACY-FAQ-'.$slug]],
            ]);
            $legacy->timestamps = false;
            $legacy->updated_at = '2026-11-01 00:00:00';
            $legacy->saveQuietly();
            $ids['legacy-'.$slug] = $legacy->id;
        }

        foreach (['tb-500', 'slu-pp-332'] as $untouched) {
            $category = ProductCategory::create([
                'name' => $untouched,
                'slug' => $untouched,
                'is_active' => true,
            ]);
            $post = EducationPost::create([
                'title' => $untouched,
                'slug' => $untouched.'-linked',
                'product_category_id' => $category->id,
                'status' => 'published',
                'show_in_encyclopedia' => true,
                'overview' => 'UNTOUCHED-'.$untouched,
                'regulatory_subsections' => [['title' => 'UNTOUCHED-'.$untouched, 'entries' => []]],
                'references' => [['title' => 'UNTOUCHED-'.$untouched, 'links' => []]],
                'faqs' => [['question' => 'Untouched?', 'answer' => 'UNTOUCHED-FAQ-'.$untouched]],
            ]);
            $post->timestamps = false;
            $post->updated_at = '2026-11-19 00:00:00';
            $post->saveQuietly();
            $ids[$untouched] = $post->id;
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
            'faqs' => [['question' => 'Other?', 'answer' => 'OTHER-FAQ']],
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
            uksort($out, fn ($a, $b) => [strlen((string) $a), (string) $b] <=> [strlen((string) $a), (string) $b]);
        }

        return $out;
    }

    private function target(string $slug, string $field): mixed
    {
        return (new Dec23)->payload()['posts'][$slug]['columns'][$field]['target_value'];
    }

    private function expected(string $slug, string $field): mixed
    {
        return (new Dec23)->payload()['posts'][$slug]['drift'][$field]['expected'][0];
    }

    /** @return list<array<string, mixed>> */
    private function rawSnapshot(): array
    {
        return EducationPost::orderBy('id')->get()->map(fn ($p) => $p->getAttributes())->all();
    }

    /**
     * Every stored post except the columns this migration is allowed to
     * change on the linked rows.
     *
     * @param  array<string, int>  $ids
     * @return list<array<string, mixed>>
     */
    private function untouchedSnapshot(array $ids): array
    {
        return EducationPost::orderBy('id')->get()->map(function (EducationPost $post) use ($ids) {
            $attrs = $post->getAttributes();
            foreach (Dec23::COLUMNS as $slug => $fields) {
                if ((int) $post->id === (int) $ids[$slug]) {
                    foreach ($fields as $field) {
                        unset($attrs[$field]);
                    }
                }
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
