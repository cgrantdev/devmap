<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaFda503aProposedRuleDecember16Seeder as Dec16;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_16_110000: append one FDA proposed-rule subsection (91 FR 82916)
 * and one reference on five encyclopedia posts. Existing FAQ lines stay
 * as they are. Live values are re-encoded in production MySQL key order
 * (shorter keys first) because sqlite keeps insertion order.
 *
 * The migration glob is the exact slot 2026_12_16_110000*. A separate
 * 2026_12_16_200000 migration must not be picked up by this test.
 */
class EncyclopediaFda503aProposedRuleDecember16Test extends TestCase
{
    use RefreshDatabase;

    private const SHA = '8f0caa079ad8493daca6e0a56e8dcc63a80b9f4290fb884a92780690a3ecaff3';

    private const M = '2026_12_16_110000';

    private const SUBSECTION_TITLE = 'FDA proposed rule on the 503A Bulks List (15 December 2026)';

    private const IPAMORELIN_PCAC = 'its advisory committee voted 0 yes, 12 no, 1 abstain on adding ipamorelin to the 503A bulks list on 29 October 2024.';

    private const KISSPEPTIN_CATEGORY_2 = 'FDA places kisspeptin-10 in 503A category 2 for significant safety risks';

    /** @var array<string, string> */
    private const APPENDED_SUBJECT = [
        'CJC-1295' => 'CJC-1295-related bulk drug substances (CJC-1295 (free base), CJC-1295 acetate, CJC-1295 with drug affinity complex (DAC) (free base), CJC-1295 DAC acetate, and CJC-1295 DAC trifluoroacetate (TFA))',
        'Ipamorelin' => 'ipamorelin-related bulk drug substances (ipamorelin (free base) and ipamorelin acetate)',
        'AOD-9604' => 'AOD-9604-related bulk drug substances (AOD-9604 (free base) and AOD-9604 acetate)',
        'thymosin-alpha-1' => 'thymosin alpha-1 (Ta1)-related bulk drug substances (thymosin alpha-1 (free base) and thymosin alpha-1 acetate)',
        'Kisspeptin' => 'kisspeptin-10',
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
        $files = array_map('basename', glob(database_path('migrations/2026_12_16_110000_*.php')) ?: []);
        sort($files);
        $this->assertSame([
            '2026_12_16_110000_encyclopedia_fda_503a_proposed_rule_december_16.php',
        ], $files);

        $this->assertSame(self::SHA, Dec16::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Dec16::PAYLOAD_PATH)));
        $this->assertSame(self::M, Dec16::MIGRATION);

        $migration = (string) file_get_contents(database_path('migrations/2026_12_16_110000_encyclopedia_fda_503a_proposed_rule_december_16.php'));
        $this->assertStringContainsString(self::SHA, $migration);
        $this->assertStringContainsString(Dec16::class, $migration);
        $this->assertMatchesRegularExpression('/function down\(\): void\s*\{\s*\/\/ Previous field values are not restored\.\s*\}/', $migration);
        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaFda503aProposedRuleDecember16Seeder.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf|file_put_contents)\b/', $seeder);
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf|file_put_contents)\b/', $migration);
        $this->assertStringContainsString('timestamps = false', $seeder);
        $this->assertStringContainsString('saveQuietly()', $seeder);

        $payload = (new Dec16)->payload();
        $this->assertSame(array_keys(Dec16::COLUMNS), array_keys($payload['posts']));

        foreach (Dec16::COLUMNS as $slug => $fields) {
            $post = $payload['posts'][$slug];
            $this->assertSame($slug, $post['category_slug'], $slug);
            $this->assertSame($fields, array_keys($post['columns']), $slug);
            $this->assertSame(Dec16::DRIFT, array_keys($post['drift']), $slug);
            $this->assertSame([], array_intersect($fields, array_keys($post['drift'])), $slug);

            foreach ($fields as $field) {
                $old = $post['columns'][$field]['old_values'][0];
                $target = $post['columns'][$field]['target_value'];
                $this->assertIsArray($old, $slug.'.'.$field);
                $this->assertIsArray($target, $slug.'.'.$field);
                $this->assertCount(count($old) + 1, $target, $slug.'.'.$field);
                $this->assertSame($old, array_slice($target, 0, count($old)), $slug.'.'.$field.' prefix');
                $this->assertNotSame(
                    GuardedFieldWriter::comparable($target),
                    GuardedFieldWriter::comparable($old),
                    $slug.'.'.$field
                );
            }

            $added = $post['columns']['regulatory_subsections']['target_value'];
            $added = $added[array_key_last($added)];
            $this->assertSame(self::SUBSECTION_TITLE, $added['title'], $slug);
            $this->assertSame('content', $added['entries'][0]['type'], $slug);
            $line = $added['entries'][0]['value'];
            $this->assertStringContainsString('On 15 December 2026, FDA published a proposed rule (91 FR 82916)', $line, $slug);
            $this->assertStringContainsString('proposes not to include '.self::APPENDED_SUBJECT[$slug], $line, $slug);
            $this->assertStringContainsString('the rule is not final and comments are due 16 February 2027.', $line, $slug);
            $this->assertStringNotContainsString(self::IPAMORELIN_PCAC, $line, $slug);
            $this->assertStringNotContainsString(self::KISSPEPTIN_CATEGORY_2, $line, $slug);

            $refs = $post['columns']['references']['target_value'];
            $ref = $refs[array_key_last($refs)];
            $this->assertSame('Federal Register', $ref['links'][0]['label'], $slug);
            $this->assertSame('GovInfo PDF', $ref['links'][1]['label'], $slug);
            $this->assertStringContainsString('91 FR 82916 (15 December 2026)', $ref['citation'], $slug);
            $this->assertSame('Proposed rule that proposes not to include certain bulk drug substances on the 503A Bulks List. Not final.', $ref['description'], $slug);
        }

        $ipamorelinFaqs = $payload['posts']['Ipamorelin']['drift']['faqs']['expected'][0];
        $this->assertStringContainsString(self::IPAMORELIN_PCAC, $ipamorelinFaqs[1]['answer']);
        $kisspeptinFaqs = $payload['posts']['Kisspeptin']['drift']['faqs']['expected'][0];
        $this->assertStringContainsString(self::KISSPEPTIN_CATEGORY_2, $kisspeptinFaqs[1]['answer']);
        $this->assertSame([], $payload['posts']['thymosin-alpha-1']['drift']['faqs']['expected'][0]);
    }

    public function test_apply_appends_the_note_leaves_faqs_unchanged_and_a_second_run_writes_nothing(): void
    {
        $ids = $this->seedLive();
        $beforeOthers = $this->untouchedSnapshot($this->linkedIds($ids));
        $seeder = new Dec16;
        $seeder->run();

        foreach (Dec16::COLUMNS as $slug => $fields) {
            $post = EducationPost::findOrFail($ids[$slug]);
            $oldSubs = $this->old($slug, 'regulatory_subsections');
            $oldRefs = $this->old($slug, 'references');
            $this->assertCount(count($oldSubs) + 1, $post->regulatory_subsections, $slug);
            $this->assertCount(count($oldRefs) + 1, $post->references, $slug);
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
            $this->assertSame(
                GuardedFieldWriter::comparable($oldSubs),
                GuardedFieldWriter::comparable(array_slice($post->regulatory_subsections, 0, count($oldSubs))),
                $slug.' subsection prefix'
            );
            $this->assertSame(self::SUBSECTION_TITLE, $post->regulatory_subsections[array_key_last($post->regulatory_subsections)]['title'], $slug);
            $this->assertSame(
                GuardedFieldWriter::comparable($this->expected($slug, 'faqs')),
                GuardedFieldWriter::comparable($this->storedFaqs($post)),
                $slug.' faqs'
            );
            $this->assertSame(
                GuardedFieldWriter::comparable($this->expected($slug, 'key_points')),
                GuardedFieldWriter::comparable($post->key_points ?? []),
                $slug.' key_points'
            );
            $this->assertSame($this->expected($slug, 'regulatory_important_note'), $post->regulatory_important_note, $slug.' note');
            $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'), $slug);
            $this->assertSame('KEEP-SEO-'.$slug, $post->seo_page_title, $slug);
            $this->assertSame('KEEP-overview-'.$slug, $post->overview, $slug);
            $this->assertSame('LEGACY-overview-'.$slug, EducationPost::findOrFail($ids['legacy-'.$slug])->overview, $slug);
            $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.regulatory_subsections: updated'), $slug);
            $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.references: updated'), $slug);
        }

        $ipamorelin = EducationPost::findOrFail($ids['Ipamorelin']);
        $this->assertStringContainsString(self::IPAMORELIN_PCAC, $ipamorelin->faqs[1]['answer']);
        $kisspeptin = EducationPost::findOrFail($ids['Kisspeptin']);
        $this->assertStringContainsString(self::KISSPEPTIN_CATEGORY_2, $kisspeptin->faqs[1]['answer']);
        $this->assertSame([], EducationPost::findOrFail($ids['thymosin-alpha-1'])->faqs);

        $this->assertSame(array_keys(Dec16::COLUMNS), $seeder->transactions);
        $this->assertSame([], $this->warnings());
        $this->assertSame($beforeOthers, $this->untouchedSnapshot($this->linkedIds($ids)));
        $this->assertSame('OTHER-overview', EducationPost::findOrFail($ids['other'])->overview);

        $snapshot = $this->rawSnapshot();
        $this->logged = [];
        $again = new Dec16;
        $again->run();

        foreach (array_keys(Dec16::COLUMNS) as $slug) {
            $post = EducationPost::findOrFail($ids[$slug]);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$slug.'.regulatory_subsections'], $slug);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$slug.'.references'], $slug);
            $this->assertSame(
                GuardedFieldWriter::comparable($this->expected($slug, 'faqs')),
                GuardedFieldWriter::comparable($this->storedFaqs($post)),
                $slug.' faqs'
            );
            $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'), $slug);
            $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.regulatory_subsections: already current'), $slug);
            $this->assertTrue($this->hasLog('info', self::M.' '.$slug.'.references: already current'), $slug);
        }

        $this->assertStringContainsString(self::IPAMORELIN_PCAC, EducationPost::findOrFail($ids['Ipamorelin'])->faqs[1]['answer']);
        $this->assertStringContainsString(self::KISSPEPTIN_CATEGORY_2, EducationPost::findOrFail($ids['Kisspeptin'])->faqs[1]['answer']);
        $this->assertSame($snapshot, $this->rawSnapshot());
        $this->assertSame([], $this->warnings());
    }

    public function test_lowercase_category_slug_still_matches(): void
    {
        $ids = $this->seedLive();
        $category = ProductCategory::query()->whereRaw('LOWER(TRIM(slug)) = ?', ['ipamorelin'])->firstOrFail();
        $category->slug = 'ipamorelin';
        $category->save();

        $seeder = new Dec16;
        $seeder->run();

        $post = EducationPost::findOrFail($ids['Ipamorelin']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['Ipamorelin.regulatory_subsections']);
        $this->assertSame(self::SUBSECTION_TITLE, $post->regulatory_subsections[array_key_last($post->regulatory_subsections)]['title']);
        $this->assertStringContainsString(self::IPAMORELIN_PCAC, $post->faqs[1]['answer']);
        $this->assertSame('LEGACY-overview-Ipamorelin', EducationPost::findOrFail($ids['legacy-Ipamorelin'])->overview);
    }

    public function test_null_empty_sibling_columns_are_not_drift_and_faqs_stay(): void
    {
        $ids = $this->seedLive();
        $payload = (new Dec16)->payload()['posts'];
        foreach (array_keys(Dec16::COLUMNS) as $slug) {
            $post = EducationPost::findOrFail($ids[$slug]);
            foreach ($payload[$slug]['drift'] as $column => $spec) {
                $expected = $spec['expected'][0];
                if ($expected === [] || $expected === '') {
                    $post->{$column} = null;
                }
            }
            $post->timestamps = false;
            $post->saveQuietly();
        }

        $seeder = new Dec16;
        $seeder->run();

        foreach (array_keys(Dec16::COLUMNS) as $slug) {
            $post = EducationPost::findOrFail($ids[$slug]);
            $this->assertContains($slug, $seeder->transactions, $slug);
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$slug.'.regulatory_subsections'], $slug);
            $this->assertSame(self::SUBSECTION_TITLE, $post->regulatory_subsections[array_key_last($post->regulatory_subsections)]['title'], $slug);
            $faqs = $payload[$slug]['drift']['faqs']['expected'][0];
            if ($faqs === []) {
                $this->assertNull($post->faqs, $slug);
            } else {
                $this->assertSame(
                    GuardedFieldWriter::comparable($faqs),
                    GuardedFieldWriter::comparable($post->faqs),
                    $slug
                );
            }
            $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'), $slug);
        }

        $this->assertStringContainsString(self::IPAMORELIN_PCAC, EducationPost::findOrFail($ids['Ipamorelin'])->faqs[1]['answer']);
        $this->assertStringContainsString(self::KISSPEPTIN_CATEGORY_2, EducationPost::findOrFail($ids['Kisspeptin'])->faqs[1]['answer']);
        $this->assertSame([], $this->warnings());
    }

    public function test_column_drift_holds_the_post_and_leaves_faqs_unchanged(): void
    {
        foreach (array_keys(Dec16::COLUMNS) as $slug) {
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

                $seeder = new Dec16;
                $seeder->run();

                $held = EducationPost::findOrFail($ids[$slug]);
                $this->assertSame($before, $held->getAttributes(), $slug.'.'.$column);
                $this->assertSame(
                    GuardedFieldWriter::comparable($this->expected($slug, 'faqs')),
                    GuardedFieldWriter::comparable($this->storedFaqs($held)),
                    $slug.'.'.$column.' faqs'
                );
                $this->assertSame(Dec16::GUARD_MISMATCH, $seeder->results[$slug.'.'.$column], $slug.'.'.$column);
                $other = $column === 'regulatory_subsections' ? 'references' : 'regulatory_subsections';
                $this->assertSame(Dec16::HELD, $seeder->results[$slug.'.'.$other], $slug.'.'.$column);
                $this->assertNotContains($slug, $seeder->transactions, $slug.'.'.$column);
                $this->assertTrue(
                    $this->hasLog('warning', self::M.' '.$slug.'.'.$column.': guard mismatch — nothing written'),
                    $slug.'.'.$column
                );

                foreach (array_keys(Dec16::COLUMNS) as $updatedSlug) {
                    if ($updatedSlug === $slug) {
                        continue;
                    }
                    $this->assertContains($updatedSlug, $seeder->transactions, $slug.' vs '.$updatedSlug);
                    $updated = EducationPost::findOrFail($ids[$updatedSlug]);
                    $this->assertSame(
                        GuardedFieldWriter::comparable($this->expected($updatedSlug, 'faqs')),
                        GuardedFieldWriter::comparable($this->storedFaqs($updated)),
                        $updatedSlug
                    );
                    $this->assertSame('2026-11-19 00:00:00', $updated->updated_at->format('Y-m-d H:i:s'), $updatedSlug);
                }
            }
        }

        $this->assertStringContainsString(self::IPAMORELIN_PCAC, $this->expected('Ipamorelin', 'faqs')[1]['answer']);
        $this->assertStringContainsString(self::KISSPEPTIN_CATEGORY_2, $this->expected('Kisspeptin', 'faqs')[1]['answer']);
    }

    public function test_sibling_drift_holds_the_post(): void
    {
        foreach (array_keys(Dec16::COLUMNS) as $slug) {
            foreach (Dec16::DRIFT as $column) {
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

                $seeder = new Dec16;
                $seeder->run();

                $held = EducationPost::findOrFail($ids[$slug]);
                $this->assertSame($before, $held->getAttributes(), $slug.'.'.$column);
                $this->assertSame(
                    GuardedFieldWriter::comparable($this->old($slug, 'regulatory_subsections')),
                    GuardedFieldWriter::comparable($held->regulatory_subsections),
                    $slug.'.'.$column
                );
                if ($column !== 'faqs') {
                    $this->assertSame(
                        GuardedFieldWriter::comparable($this->expected($slug, 'faqs')),
                        GuardedFieldWriter::comparable($this->storedFaqs($held)),
                        $slug.'.'.$column
                    );
                }
                $this->assertSame(Dec16::DRIFT_PREFIX.$column, $seeder->results[$slug.'.regulatory_subsections'], $slug.'.'.$column);
                $this->assertSame(Dec16::DRIFT_PREFIX.$column, $seeder->results[$slug.'.references'], $slug.'.'.$column);
                $this->assertNotContains($slug, $seeder->transactions, $slug.'.'.$column);
                $this->assertTrue(
                    $this->hasLog('warning', self::M.' '.$slug.'.regulatory_subsections: column drift: '.$column.' — nothing written'),
                    $slug.'.'.$column
                );

                foreach (array_keys(Dec16::COLUMNS) as $updatedSlug) {
                    if ($updatedSlug === $slug) {
                        continue;
                    }
                    $this->assertContains($updatedSlug, $seeder->transactions, $slug.' vs '.$updatedSlug);
                    $updated = EducationPost::findOrFail($ids[$updatedSlug]);
                    $this->assertCount(count($this->old($updatedSlug, 'regulatory_subsections')) + 1, $updated->regulatory_subsections, $updatedSlug);
                    $this->assertSame(
                        GuardedFieldWriter::comparable($this->expected($updatedSlug, 'faqs')),
                        GuardedFieldWriter::comparable($this->storedFaqs($updated)),
                        $updatedSlug
                    );
                    $this->assertSame('2026-11-19 00:00:00', $updated->updated_at->format('Y-m-d H:i:s'), $updatedSlug);
                }
            }
        }
    }

    /** @return array<string, int> */
    private function seedLive(): array
    {
        $posts = (new Dec16)->payload()['posts'];
        $ids = [];
        foreach (Dec16::COLUMNS as $slug => $fields) {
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
        return (new Dec16)->payload()['posts'][$slug]['columns'][$field]['target_value'];
    }

    private function old(string $slug, string $field): mixed
    {
        return (new Dec16)->payload()['posts'][$slug]['columns'][$field]['old_values'][0];
    }

    private function expected(string $slug, string $field): mixed
    {
        return (new Dec16)->payload()['posts'][$slug]['drift'][$field]['expected'][0];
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

    /**
     * @param  array<string, int>  $ids
     * @return list<int>
     */
    private function linkedIds(array $ids): array
    {
        $linked = [];
        foreach (array_keys(Dec16::COLUMNS) as $slug) {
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
