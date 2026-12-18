<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaGlemwayApprovalDecember18Seeder as Dec18;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_18_110000: Glemway (semaglutide and cagrilintide) FDA approval
 * of 17 December 2026. Replaces nine Cagrilintide columns, including
 * potential_applications_important_context, and appends one semaglutide
 * regulatory subsection plus the FDA and Novo Nordisk references.
 * Existing semaglutide NAION and compounded-count subsections, and the
 * 20 Nov 2026 regulatory note, stay as they are. Live values are
 * re-encoded in production MySQL key order (shorter keys first) because
 * sqlite keeps insertion order.
 *
 * The migration glob is the exact slot 2026_12_18_110000*.
 */
class EncyclopediaGlemwayApprovalDecember18Test extends TestCase
{
    use RefreshDatabase;

    private const SHA = 'e80f48884cd80e94d6345b307f2829a57607177cac1c013e4cb99a26b873e72e';

    private const M = '2026_12_18_110000';

    private const NAION_TITLE = 'NAION safety reviews (Health Canada, 25 November 2026; EMA)';

    private const COMPOUNDED_TITLE = 'Compounded semaglutide: FDA adverse event reports (as of 31 October 2026)';

    private const GLEMWAY_SUBSECTION = 'FDA approval of Glemway (semaglutide and cagrilintide), 17 December 2026';

    private const FDA_URL = 'https://www.fda.gov/drugs/news-events-human-drugs/fda-approves-new-fixed-dose-combination-therapy-weight-reduction-and-long-term-maintenance';

    private const NOVO_URL = 'https://www.novonordisk-us.com/media/press-releases/fda-approves-glemway-obesity.html';

    private const NOV20_NOTE = 'Semaglutide has multiple FDA approvals as branded products. Research-grade semaglutide is not equivalent and is for research use only.';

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
        $files = array_map('basename', glob(database_path('migrations/2026_12_18_110000_*')) ?: []);
        sort($files);
        $this->assertSame([
            '2026_12_18_110000_encyclopedia_glemway_approval_december_18.php',
        ], $files);

        $this->assertSame(self::SHA, Dec18::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Dec18::PAYLOAD_PATH)));
        $this->assertSame(self::M, Dec18::MIGRATION);

        $migration = (string) file_get_contents(database_path('migrations/2026_12_18_110000_encyclopedia_glemway_approval_december_18.php'));
        $this->assertStringContainsString(self::SHA, $migration);
        $this->assertStringContainsString(Dec18::class, $migration);
        $this->assertMatchesRegularExpression('/function down\(\): void\s*\{\s*\/\/ Previous field values are not restored\.\s*\}/', $migration);
        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaGlemwayApprovalDecember18Seeder.php'));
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

        $payload = (new Dec18)->payload();
        $this->assertSame(array_keys(Dec18::COLUMNS), array_keys($payload['posts']));

        foreach (Dec18::COLUMNS as $slug => $fields) {
            $post = $payload['posts'][$slug];
            $this->assertSame($slug, $post['category_slug'], $slug);
            $this->assertSame($fields, array_keys($post['columns']), $slug);
            $this->assertSame(Dec18::DRIFT[$slug], array_keys($post['drift']), $slug);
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

        $cagrilintide = $payload['posts']['Cagrilintide'];
        $this->assertCount(9, Dec18::COLUMNS['Cagrilintide']);
        $this->assertContains('potential_applications_important_context', Dec18::COLUMNS['Cagrilintide']);
        $this->assertSame(
            'Development and regulatory status (as of 22 Oct 2026)',
            $cagrilintide['columns']['regulatory_subsections']['old_values'][0][0]['title']
        );
        $this->assertSame(
            'Development and regulatory status (as of 18 Dec 2026)',
            $cagrilintide['columns']['regulatory_subsections']['target_value'][0]['title']
        );
        $this->assertStringContainsString(
            'approved by the FDA as Glemway on 17 December 2026',
            $cagrilintide['columns']['potential_applications_important_context']['target_value']
        );
        $this->assertSame([], $cagrilintide['drift']['faqs']['expected'][0]);

        $semaglutide = $payload['posts']['semaglutide'];
        $this->assertSame(['regulatory_subsections', 'references'], array_keys($semaglutide['columns']));
        $oldSubs = $semaglutide['columns']['regulatory_subsections']['old_values'][0];
        $newSubs = $semaglutide['columns']['regulatory_subsections']['target_value'];
        $this->assertCount(count($oldSubs) + 1, $newSubs);
        $this->assertSame($oldSubs, array_slice($newSubs, 0, count($oldSubs)));
        $this->assertSame('FDA Status', $oldSubs[0]['title']);
        $this->assertSame(self::NAION_TITLE, $oldSubs[1]['title']);
        $this->assertSame(self::COMPOUNDED_TITLE, $oldSubs[2]['title']);
        $this->assertStringContainsString('more than 1,150 reports', $oldSubs[2]['entries'][0]['value']);
        $this->assertSame(self::GLEMWAY_SUBSECTION, $newSubs[array_key_last($newSubs)]['title']);

        $oldRefs = $semaglutide['columns']['references']['old_values'][0];
        $newRefs = $semaglutide['columns']['references']['target_value'];
        $this->assertCount(count($oldRefs) + 2, $newRefs);
        $this->assertSame($oldRefs, array_slice($newRefs, 0, count($oldRefs)));
        $added = array_slice($newRefs, count($oldRefs));
        $this->assertSame('FDA', $added[0]['links'][0]['label']);
        $this->assertSame(self::FDA_URL, $added[0]['links'][0]['url']);
        $this->assertSame('Novo Nordisk', $added[1]['links'][0]['label']);
        $this->assertSame(self::NOVO_URL, $added[1]['links'][0]['url']);
        $this->assertSame(self::NOV20_NOTE, $semaglutide['drift']['regulatory_important_note']['expected'][0]);
        $this->assertNotContains('regulatory_important_note', array_keys($semaglutide['columns']));
        $this->assertNotContains('overview', array_keys($semaglutide['columns']));
    }

    public function test_apply_updates_cagrilintide_and_appends_semaglutide_then_a_second_run_writes_nothing(): void
    {
        $ids = $this->seedLive();
        $beforeOthers = $this->untouchedSnapshot($ids);
        $seeder = new Dec18;
        $seeder->run();

        $cagrilintide = EducationPost::findOrFail($ids['Cagrilintide']);
        foreach (Dec18::COLUMNS['Cagrilintide'] as $field) {
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['Cagrilintide.'.$field], $field);
            $this->assertSame(
                GuardedFieldWriter::comparable($this->target('Cagrilintide', $field)),
                GuardedFieldWriter::comparable($cagrilintide->getAttribute($field)),
                $field
            );
            $this->assertTrue($this->hasLog('info', self::M.' Cagrilintide.'.$field.': updated'), $field);
        }
        $this->assertCount(9, Dec18::COLUMNS['Cagrilintide']);
        $this->assertStringContainsString(
            'not approved uses of cagrilintide alone',
            $cagrilintide->potential_applications_important_context
        );
        $this->assertStringContainsString(
            'approved by the FDA as Glemway on 17 December 2026',
            $cagrilintide->potential_applications_important_context
        );
        $this->assertSame(
            'Development and regulatory status (as of 18 Dec 2026)',
            $cagrilintide->regulatory_subsections[0]['title']
        );
        $this->assertSame(
            GuardedFieldWriter::comparable($this->expected('Cagrilintide', 'faqs')),
            GuardedFieldWriter::comparable($this->storedFaqs($cagrilintide))
        );
        $this->assertSame($this->expected('Cagrilintide', 'background'), $cagrilintide->background);
        $this->assertSame('2026-11-19 00:00:00', $cagrilintide->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame('KEEP-SEO-Cagrilintide', $cagrilintide->seo_page_title);
        $this->assertSame('LEGACY-overview-Cagrilintide', EducationPost::findOrFail($ids['legacy-Cagrilintide'])->overview);

        $semaglutide = EducationPost::findOrFail($ids['semaglutide']);
        $oldSubs = $this->old('semaglutide', 'regulatory_subsections');
        $oldRefs = $this->old('semaglutide', 'references');
        $this->assertCount(count($oldSubs) + 1, $semaglutide->regulatory_subsections);
        $this->assertCount(count($oldRefs) + 2, $semaglutide->references);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['semaglutide.regulatory_subsections']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['semaglutide.references']);
        $this->assertSame(
            GuardedFieldWriter::comparable($oldSubs),
            GuardedFieldWriter::comparable(array_slice($semaglutide->regulatory_subsections, 0, count($oldSubs)))
        );
        $this->assertSame(
            GuardedFieldWriter::comparable($oldRefs),
            GuardedFieldWriter::comparable(array_slice($semaglutide->references, 0, count($oldRefs)))
        );
        $this->assertSame('FDA Status', $semaglutide->regulatory_subsections[0]['title']);
        $this->assertSame(self::NAION_TITLE, $semaglutide->regulatory_subsections[1]['title']);
        $this->assertStringContainsString('RA-83010', $semaglutide->regulatory_subsections[1]['entries'][0]['value']);
        $this->assertSame(self::COMPOUNDED_TITLE, $semaglutide->regulatory_subsections[2]['title']);
        $this->assertStringContainsString('more than 1,150 reports', $semaglutide->regulatory_subsections[2]['entries'][0]['value']);
        $this->assertSame(self::GLEMWAY_SUBSECTION, $semaglutide->regulatory_subsections[array_key_last($semaglutide->regulatory_subsections)]['title']);
        $addedRefs = array_slice($semaglutide->references, count($oldRefs));
        $this->assertSame(self::FDA_URL, $addedRefs[0]['links'][0]['url']);
        $this->assertSame('FDA', $addedRefs[0]['links'][0]['label']);
        $this->assertSame(self::NOVO_URL, $addedRefs[1]['links'][0]['url']);
        $this->assertSame('Novo Nordisk', $addedRefs[1]['links'][0]['label']);
        $this->assertSame(self::NOV20_NOTE, $semaglutide->regulatory_important_note);
        $this->assertSame($this->expected('semaglutide', 'overview'), $semaglutide->overview);
        $this->assertSame('2026-11-19 00:00:00', $semaglutide->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame('KEEP-SEO-semaglutide', $semaglutide->seo_page_title);
        $this->assertSame('LEGACY-overview-semaglutide', EducationPost::findOrFail($ids['legacy-semaglutide'])->overview);
        $this->assertTrue($this->hasLog('info', self::M.' semaglutide.regulatory_subsections: updated'));
        $this->assertTrue($this->hasLog('info', self::M.' semaglutide.references: updated'));

        $this->assertSame(array_keys(Dec18::COLUMNS), $seeder->transactions);
        $this->assertSame([], $this->warnings());
        $this->assertSame($beforeOthers, $this->untouchedSnapshot($ids));
        $this->assertSame('OTHER-overview', EducationPost::findOrFail($ids['other'])->overview);

        $snapshot = $this->rawSnapshot();
        $this->logged = [];
        $again = new Dec18;
        $again->run();

        foreach (Dec18::COLUMNS as $slug => $fields) {
            $post = EducationPost::findOrFail($ids[$slug]);
            foreach ($fields as $field) {
                $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$slug.'.'.$field], $slug.'.'.$field);
                $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.'.$field.': already current'), $slug.'.'.$field);
            }
            $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'), $slug);
        }

        $semaglutide->refresh();
        $this->assertSame(self::NAION_TITLE, $semaglutide->regulatory_subsections[1]['title']);
        $this->assertSame(self::COMPOUNDED_TITLE, $semaglutide->regulatory_subsections[2]['title']);
        $this->assertSame(self::NOV20_NOTE, $semaglutide->regulatory_important_note);
        $this->assertCount(count($oldSubs) + 1, $semaglutide->regulatory_subsections);
        $this->assertCount(count($oldRefs) + 2, $semaglutide->references);
        $this->assertSame($snapshot, $this->rawSnapshot());
        $this->assertSame([], $this->warnings());
    }

    public function test_lowercase_trimmed_category_slug_still_matches(): void
    {
        $ids = $this->seedLive();
        $category = ProductCategory::query()->whereRaw('LOWER(TRIM(slug)) = ?', ['cagrilintide'])->firstOrFail();
        DB::table('product_categories')->where('id', $category->id)->update(['slug' => ' cagrilintide ']);

        $seeder = new Dec18;
        $seeder->run();

        $post = EducationPost::findOrFail($ids['Cagrilintide']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['Cagrilintide.potential_applications_important_context']);
        $this->assertStringContainsString('Glemway', $post->potential_applications_important_context);
        $this->assertSame($this->expected('Cagrilintide', 'background'), $post->background);
        $this->assertSame('LEGACY-overview-Cagrilintide', EducationPost::findOrFail($ids['legacy-Cagrilintide'])->overview);
        $this->assertSame(self::NOV20_NOTE, EducationPost::findOrFail($ids['semaglutide'])->regulatory_important_note);
    }

    public function test_null_empty_sibling_columns_are_not_drift(): void
    {
        $ids = $this->seedLive();
        $post = EducationPost::findOrFail($ids['Cagrilintide']);
        $post->faqs = null;
        $post->timestamps = false;
        $post->saveQuietly();

        $seeder = new Dec18;
        $seeder->run();

        $post = EducationPost::findOrFail($ids['Cagrilintide']);
        $this->assertContains('Cagrilintide', $seeder->transactions);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['Cagrilintide.overview']);
        $this->assertNull($post->faqs);
        $this->assertSame($this->expected('Cagrilintide', 'background'), $post->background);
        $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame(self::NOV20_NOTE, EducationPost::findOrFail($ids['semaglutide'])->regulatory_important_note);
        $this->assertSame([], $this->warnings());
    }

    public function test_column_drift_holds_that_post_and_leaves_the_other_updated(): void
    {
        foreach (Dec18::COLUMNS as $slug => $fields) {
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

                $seeder = new Dec18;
                $seeder->run();

                $held = EducationPost::findOrFail($ids[$slug]);
                $this->assertSame($before, $held->getAttributes(), $slug.'.'.$column);
                $this->assertSame(Dec18::GUARD_MISMATCH, $seeder->results[$slug.'.'.$column], $slug.'.'.$column);
                foreach ($fields as $other) {
                    if ($other === $column) {
                        continue;
                    }
                    $this->assertSame(Dec18::HELD, $seeder->results[$slug.'.'.$other], $slug.'.'.$column.' '.$other);
                }
                $this->assertNotContains($slug, $seeder->transactions, $slug.'.'.$column);
                $this->assertTrue(
                    $this->hasLog('warning', self::M.' '.$slug.'.'.$column.': guard mismatch — nothing written'),
                    $slug.'.'.$column
                );

                if ($slug === 'semaglutide') {
                    $this->assertSame(self::NOV20_NOTE, $held->regulatory_important_note);
                    if ($column !== 'regulatory_subsections') {
                        $this->assertSame(self::NAION_TITLE, $held->regulatory_subsections[1]['title']);
                        $this->assertSame(self::COMPOUNDED_TITLE, $held->regulatory_subsections[2]['title']);
                    }
                }

                foreach (array_keys(Dec18::COLUMNS) as $updatedSlug) {
                    if ($updatedSlug === $slug) {
                        continue;
                    }
                    $this->assertContains($updatedSlug, $seeder->transactions, $slug.' vs '.$updatedSlug);
                    $updated = EducationPost::findOrFail($ids[$updatedSlug]);
                    foreach (Dec18::COLUMNS[$updatedSlug] as $field) {
                        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$updatedSlug.'.'.$field], $updatedSlug.'.'.$field);
                    }
                    $this->assertSame('2026-11-19 00:00:00', $updated->updated_at->format('Y-m-d H:i:s'), $updatedSlug);
                    if ($updatedSlug === 'semaglutide') {
                        $this->assertSame(self::NAION_TITLE, $updated->regulatory_subsections[1]['title']);
                        $this->assertSame(self::COMPOUNDED_TITLE, $updated->regulatory_subsections[2]['title']);
                        $this->assertSame(self::NOV20_NOTE, $updated->regulatory_important_note);
                    }
                }
            }
        }
    }

    public function test_sibling_drift_holds_the_post(): void
    {
        foreach (Dec18::COLUMNS as $slug => $fields) {
            foreach (Dec18::DRIFT[$slug] as $column) {
                EducationPost::query()->delete();
                ProductCategory::query()->delete();
                $this->logged = [];
                $ids = $this->seedLive();
                $post = EducationPost::findOrFail($ids[$slug]);
                $current = $post->getAttribute($column);
                if ($column === 'faqs') {
                    $post->faqs = array_merge(is_array($current) ? $current : [], [['question' => 'ADMIN', 'answer' => 'DRIFT']]);
                } elseif (is_array($current)) {
                    $next = $current;
                    $next[] = 'ADMIN';
                    $post->{$column} = $next;
                } else {
                    $post->{$column} = 'ADMIN-NOTE';
                }
                $post->timestamps = false;
                $post->saveQuietly();
                $before = EducationPost::findOrFail($ids[$slug])->getAttributes();

                $seeder = new Dec18;
                $seeder->run();

                $held = EducationPost::findOrFail($ids[$slug]);
                $this->assertSame($before, $held->getAttributes(), $slug.'.'.$column);
                foreach ($fields as $field) {
                    $this->assertSame(Dec18::DRIFT_PREFIX.$column, $seeder->results[$slug.'.'.$field], $slug.'.'.$column.' '.$field);
                }
                $this->assertNotContains($slug, $seeder->transactions, $slug.'.'.$column);
                $this->assertTrue(
                    $this->hasLog('warning', self::M.' '.$slug.'.'.$fields[0].': column drift: '.$column.' — nothing written'),
                    $slug.'.'.$column
                );

                if ($slug === 'semaglutide' && $column !== 'regulatory_important_note') {
                    $this->assertSame(self::NOV20_NOTE, $held->regulatory_important_note);
                }
                if ($slug === 'semaglutide') {
                    $this->assertSame(self::NAION_TITLE, $held->regulatory_subsections[1]['title']);
                    $this->assertSame(self::COMPOUNDED_TITLE, $held->regulatory_subsections[2]['title']);
                    $this->assertStringContainsString('more than 1,150 reports', $held->regulatory_subsections[2]['entries'][0]['value']);
                }

                foreach (array_keys(Dec18::COLUMNS) as $updatedSlug) {
                    if ($updatedSlug === $slug) {
                        continue;
                    }
                    $this->assertContains($updatedSlug, $seeder->transactions, $slug.' vs '.$updatedSlug);
                    $updated = EducationPost::findOrFail($ids[$updatedSlug]);
                    $this->assertSame('2026-11-19 00:00:00', $updated->updated_at->format('Y-m-d H:i:s'), $updatedSlug);
                    if ($updatedSlug === 'semaglutide') {
                        $this->assertSame(self::NAION_TITLE, $updated->regulatory_subsections[1]['title']);
                        $this->assertSame(self::COMPOUNDED_TITLE, $updated->regulatory_subsections[2]['title']);
                        $this->assertSame(self::NOV20_NOTE, $updated->regulatory_important_note);
                    }
                }
            }
        }
    }

    /** @return array<string, int> */
    private function seedLive(): array
    {
        $posts = (new Dec18)->payload()['posts'];
        $ids = [];
        foreach (Dec18::COLUMNS as $slug => $fields) {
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
            uksort($out, fn ($a, $b) => [strlen((string) $a), (string) $a] <=> [strlen((string) $b), (string) $b]);
        }

        return $out;
    }

    private function target(string $slug, string $field): mixed
    {
        return (new Dec18)->payload()['posts'][$slug]['columns'][$field]['target_value'];
    }

    private function old(string $slug, string $field): mixed
    {
        return (new Dec18)->payload()['posts'][$slug]['columns'][$field]['old_values'][0];
    }

    private function expected(string $slug, string $field): mixed
    {
        return (new Dec18)->payload()['posts'][$slug]['drift'][$field]['expected'][0];
    }

    /**
     * Empty faqs are stored as [] by the array cast. A null column is the
     * other rendered-empty shape and is returned as null.
     *
     * @return list<mixed>
     */
    private function storedFaqs(EducationPost $post): array
    {
        return is_array($post->faqs) ? $post->faqs : [];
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
            foreach (Dec18::COLUMNS as $slug => $fields) {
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
