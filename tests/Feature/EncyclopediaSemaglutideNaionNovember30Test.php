<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaSemaglutideNaionNovember30Seeder as Naion;
use Database\Seeders\ExpandArticlesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_11_30_110000: one NAION regulatory subsection and two references
 * on the semaglutide encyclopedia post. Live values are re-encoded in
 * production MySQL key order (shorter keys first) because sqlite keeps
 * insertion order.
 */
class EncyclopediaSemaglutideNaionNovember30Test extends TestCase
{
    use RefreshDatabase;

    private const SHA = '82f8c2098342c7be94fcb8efebaa8df5fbbbf8982c58cb2d2a54167f697f94a6';

    private const M = '2026_11_30_110000';

    private const TITLE = 'NAION safety reviews (Health Canada, 25 November 2026; EMA)';

    private const NOTE = 'Semaglutide has multiple FDA approvals as branded products. Research-grade semaglutide is not equivalent and is for research use only.';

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
        $files = array_map('basename', glob(database_path('migrations/2026_11_30_*.php')) ?: []);
        sort($files);
        $this->assertSame([
            '2026_11_30_110000_encyclopedia_semaglutide_naion_november_30.php',
            '2026_11_30_160000_create_ghk_cu_kpv_encyclopedia_entry.php',
            '2026_11_30_200000_guides_freshness_november_30.php',
            '2026_11_30_210000_blog_retatrutide_cost_refresh_november_30.php',
        ], $files);
        foreach (['2026_11_30_100000', '2026_11_30_150000'] as $reserved) {
            $this->assertCount(0, array_filter($files, fn ($f) => str_starts_with($f, $reserved)), $reserved);
        }
        $this->assertSame(self::SHA, Naion::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Naion::PAYLOAD_PATH)));
        $this->assertSame(self::M, Naion::MIGRATION);

        $payload = (new Naion)->payload();
        $this->assertSame(array_keys(Naion::COLUMNS), array_keys($payload['posts']));
        $post = $payload['posts']['semaglutide'];
        $this->assertSame(Naion::COLUMNS['semaglutide'], array_keys($post['columns']));
        $this->assertSame(['regulatory_important_note'], array_keys($post['drift']));
        $this->assertSame([], array_intersect(Naion::COLUMNS['semaglutide'], array_keys($post['drift'])));

        foreach (Naion::COLUMNS['semaglutide'] as $field) {
            $this->assertNotSame(
                GuardedFieldWriter::comparable($post['columns'][$field]['target_value']),
                GuardedFieldWriter::comparable($post['columns'][$field]['old_values'][0]),
                $field
            );
        }

        $oldSubs = $post['columns']['regulatory_subsections']['old_values'][0];
        $newSubs = $post['columns']['regulatory_subsections']['target_value'];
        $this->assertSame($oldSubs, array_slice($newSubs, 0, count($oldSubs)));
        $this->assertSame(self::TITLE, $newSubs[array_key_last($newSubs)]['title']);
        $this->assertCount(1, array_filter($newSubs, fn ($s) => ($s['title'] ?? null) === self::TITLE));

        $line = (string) $newSubs[array_key_last($newSubs)]['entries'][0]['value'];
        $this->assertStringNotContainsString('likewise', $line);
        $this->assertStringContainsString('public advisory RA-83010', $line);
        $this->assertStringContainsString('very rare side effect of semaglutide medicines', $line);
        $this->assertStringContainsString('data from epidemiological studies indicates an increased risk for NAION during treatment with semaglutide', $line);
        $this->assertStringNotContainsString('FDA', $line);
        $this->assertStringNotContainsString('503A', $line);
        $this->assertStringNotContainsString('HHS', $line);
        $this->assertStringNotContainsString('InfoWatch', $line);
        $this->assertStringNotContainsString('monograph', $line);
        $this->assertStringNotContainsString('two-fold', $line);
        $this->assertStringNotContainsString('10,000', $line);
        $this->assertStringNotContainsString('10 000', $line);
        $this->assertDoesNotMatchRegularExpression('/\d\s?(mg|mcg|µg)\b/i', $line);
        foreach (['seek urgent', 'discontinue', 'contact their doctor', 'talk to your', 'healthcare provider', 'should be stopped', 'Ozempic', 'Wegovy', 'Rybelsus', 'Plosbrio', 'Poviztra', 'Greenwich', 'Clove'] as $banned) {
            $this->assertStringNotContainsString($banned, $line, $banned);
        }

        $oldRefs = $post['columns']['references']['old_values'][0];
        $newRefs = $post['columns']['references']['target_value'];
        $this->assertSame($oldRefs, array_slice($newRefs, 0, count($oldRefs)));
        $this->assertCount(count($oldRefs) + 2, $newRefs);
        $this->assertSame('Health Canada public advisory RA-83010, 25 November 2026.', $newRefs[count($oldRefs)]['citation']);
        $this->assertSame(
            'https://recalls-rappels.canada.ca/en/alert-recall/health-canada-warns-very-rare-serious-risk-vision-loss-semaglutide-drugs',
            $newRefs[count($oldRefs)]['links'][0]['url']
        );
        $this->assertSame(
            'https://www.ema.europa.eu/en/news/prac-concludes-eye-condition-naion-very-rare-side-effect-semaglutide-medicines-ozempic-rybelsus-wegovy',
            $newRefs[count($oldRefs) + 1]['links'][0]['url']
        );
        $raw = (string) file_get_contents(database_path(Naion::PAYLOAD_PATH));
        $this->assertStringNotContainsString('503A', $raw);
        $this->assertStringNotContainsString('HHS', $raw);

        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaSemaglutideNaionNovember30Seeder.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf)\b/', $seeder);
        $expand = (string) file_get_contents(database_path('seeders/ExpandArticlesSeeder.php'));
        $this->assertStringContainsString(self::TITLE, $expand);
        $this->assertStringContainsString('RA-83010', $expand);
    }

    public function test_subsection_is_appended_once_and_a_second_run_writes_nothing(): void
    {
        $ids = $this->seedLive();
        $beforeOthers = $this->untouchedSnapshot($ids['semaglutide']);
        $seeder = new Naion;
        $seeder->run();

        $post = EducationPost::findOrFail($ids['semaglutide']);
        $subs = $post->regulatory_subsections;
        $this->assertCount(2, $subs);
        $this->assertSame('FDA Status', $subs[0]['title']);
        $this->assertSame(self::TITLE, $subs[1]['title']);
        $this->assertCount(1, array_filter($subs, fn ($s) => ($s['title'] ?? null) === self::TITLE));
        $this->assertCount(8, $post->references);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['semaglutide.regulatory_subsections']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['semaglutide.references']);
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('regulatory_subsections')),
            GuardedFieldWriter::comparable($subs)
        );
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('references')),
            GuardedFieldWriter::comparable($post->references)
        );
        $this->assertTrue($this->hasLog('info', self::M.' semaglutide.regulatory_subsections: updated'));
        $this->assertTrue($this->hasLog('info', self::M.' semaglutide.references: updated'));
        $this->assertSame(['semaglutide'], $seeder->transactions);
        $this->assertSame([], $this->warnings());
        $this->assertSame(self::NOTE, $post->regulatory_important_note);
        $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame('KEEP-SEO', $post->seo_page_title);
        $this->assertSame($beforeOthers, $this->untouchedSnapshot($ids['semaglutide']));

        $snapshot = $this->rawSnapshot();
        $this->logged = [];
        $again = new Naion;
        $again->run();
        $post->refresh();
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results['semaglutide.regulatory_subsections']);
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results['semaglutide.references']);
        $this->assertSame($snapshot, $this->rawSnapshot());
        $this->assertCount(1, array_filter($post->regulatory_subsections, fn ($s) => ($s['title'] ?? null) === self::TITLE));
        $this->assertCount(8, $post->references);
        $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame([], $this->warnings());
    }

    public function test_guard_mismatch_on_either_column_skips_the_write(): void
    {
        foreach (['regulatory_subsections', 'references'] as $column) {
            EducationPost::query()->delete();
            ProductCategory::query()->delete();
            $this->logged = [];
            $ids = $this->seedLive();
            $post = EducationPost::findOrFail($ids['semaglutide']);
            $mutated = $post->{$column};
            $mutated[] = ['title' => 'ADMIN'];
            $post->{$column} = $mutated;
            $post->timestamps = false;
            $post->saveQuietly();
            $before = EducationPost::findOrFail($ids['semaglutide'])->getAttributes();
            $others = $this->untouchedSnapshot($ids['semaglutide']);

            $seeder = new Naion;
            $seeder->run();

            $this->assertSame($before, EducationPost::findOrFail($ids['semaglutide'])->getAttributes(), $column);
            $this->assertSame(Naion::GUARD_MISMATCH, $seeder->results['semaglutide.'.$column], $column);
            $other = $column === 'regulatory_subsections' ? 'references' : 'regulatory_subsections';
            $this->assertSame(Naion::HELD, $seeder->results['semaglutide.'.$other], $column);
            $this->assertTrue($this->hasLog('warning', self::M.' semaglutide.'.$column.': guard mismatch — nothing written'), $column);
            $this->assertNotContains('semaglutide', $seeder->transactions, $column);
            $this->assertSame($others, $this->untouchedSnapshot($ids['semaglutide']), $column);
        }
    }

    public function test_sibling_note_drift_skips_the_write(): void
    {
        $ids = $this->seedLive();
        $post = EducationPost::findOrFail($ids['semaglutide']);
        $post->regulatory_important_note = 'ADMIN-NOTE';
        $post->timestamps = false;
        $post->saveQuietly();
        $before = EducationPost::findOrFail($ids['semaglutide'])->getAttributes();

        $seeder = new Naion;
        $seeder->run();

        $this->assertSame($before, EducationPost::findOrFail($ids['semaglutide'])->getAttributes());
        $this->assertSame(Naion::DRIFT_PREFIX.'regulatory_important_note', $seeder->results['semaglutide.regulatory_subsections']);
        $this->assertSame(Naion::DRIFT_PREFIX.'regulatory_important_note', $seeder->results['semaglutide.references']);
        $this->assertNotContains('semaglutide', $seeder->transactions);
    }

    public function test_expand_articles_seeder_matches_the_migration_target(): void
    {
        $category = ProductCategory::create([
            'name' => 'Semaglutide',
            'slug' => 'semaglutide',
            'is_active' => true,
        ]);
        $post = EducationPost::create([
            'title' => 'Semaglutide',
            'slug' => 'semaglutide',
            'product_category_id' => $category->id,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'overview' => 'KEEP-overview',
        ]);

        (new ExpandArticlesSeeder)->run();
        $post->refresh();

        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('regulatory_subsections')),
            GuardedFieldWriter::comparable($post->regulatory_subsections)
        );
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('references')),
            GuardedFieldWriter::comparable($post->references)
        );
        $this->assertSame('KEEP-overview', $post->overview);
    }

    /** @return array<string, int> */
    private function seedLive(): array
    {
        $spec = (new Naion)->payload()['posts']['semaglutide'];
        $category = ProductCategory::create([
            'name' => 'Semaglutide',
            'slug' => 'semaglutide',
            'is_active' => true,
            'description' => 'CATEGORY-semaglutide',
        ]);
        $attrs = [
            'title' => 'Semaglutide',
            'slug' => 'semaglutide-linked',
            'product_category_id' => $category->id,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'overview' => 'KEEP-overview',
            'seo_page_title' => 'KEEP-SEO',
            'background' => 'KEEP-background',
            'conclusion' => 'KEEP-conclusion',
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

        $legacy = EducationPost::create([
            'title' => 'Legacy semaglutide',
            'slug' => 'semaglutide',
            'product_category_id' => null,
            'status' => 'published',
            'overview' => 'LEGACY-overview',
            'regulatory_subsections' => [['title' => 'LEGACY', 'entries' => []]],
            'references' => [['title' => 'LEGACY', 'links' => []]],
            'regulatory_important_note' => 'LEGACY-NOTE',
        ]);
        $legacy->timestamps = false;
        $legacy->updated_at = '2026-11-01 00:00:00';
        $legacy->saveQuietly();

        $otherCategory = ProductCategory::create([
            'name' => 'Tirzepatide',
            'slug' => 'tirzepatide',
            'is_active' => true,
        ]);
        $other = EducationPost::create([
            'title' => 'Tirzepatide',
            'slug' => 'tirzepatide-linked',
            'product_category_id' => $otherCategory->id,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'overview' => 'OTHER-overview',
            'regulatory_subsections' => [['title' => 'FDA Status', 'entries' => [['type' => 'content', 'value' => 'OTHER']]]],
            'references' => [['title' => 'OTHER', 'links' => []]],
            'regulatory_important_note' => 'OTHER-NOTE',
            'seo_page_title' => 'OTHER-SEO',
        ]);
        $other->timestamps = false;
        $other->updated_at = '2026-11-19 00:00:00';
        $other->saveQuietly();

        return [
            'semaglutide' => $linked->id,
            'legacy' => $legacy->id,
            'tirzepatide' => $other->id,
        ];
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

    private function target(string $field): mixed
    {
        return (new Naion)->payload()['posts']['semaglutide']['columns'][$field]['target_value'];
    }

    /** @return list<array<string, mixed>> */
    private function rawSnapshot(): array
    {
        return EducationPost::orderBy('id')->get()->map(fn ($p) => $p->getAttributes())->all();
    }

    /**
     * Every stored post except the two columns this migration is allowed
     * to change on the linked semaglutide row.
     *
     * @return list<array<string, mixed>>
     */
    private function untouchedSnapshot(int $semaglutideId): array
    {
        return EducationPost::orderBy('id')->get()->map(function (EducationPost $post) use ($semaglutideId) {
            $attrs = $post->getAttributes();
            if ((int) $post->id === $semaglutideId) {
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
