<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\EncyclopediaFraming;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaEloralintideDecember14Seeder as Elora;
use Database\Seeders\EncyclopediaFreshnessOctober31Seeder as Fresh;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_14_110000: Eloralintide body expansion. old_values are the raw
 * columns the framing article stores (references are the 31 Oct freshness
 * target, which the framing extras also write). faqs is the exception:
 * the article stores one FAQ, migration 2026_11_14_100000 sets that column
 * to NULL because Eloralintide is not allowlisted, and the page renders [].
 *
 * Banned-word checks cover rendered text. references[].links[].url is
 * skipped.
 */
class EncyclopediaEloralintideDecember14Test extends TestCase
{
    use RefreshDatabase;

    private const SHA = '024bde4c791f2a40218cce2553f5e353225d49d15112ddec00e9f97f7ff97d50';

    private const M = '2026_12_14_110000';

    private const MIGRATION = '2026_12_14_110000_encyclopedia_eloralintide_december_14.php';

    private const HERO = 'Eloralintide (LY3841136) is an investigational selective amylin receptor agonist from Eli Lilly and Company. It is a long-acting analogue of amylin, a hormone that pancreatic beta cells release with insulin. It is not a GLP-1 receptor agonist, and it is not an approved drug. Research-chemical material that uses the name is not the investigational clinical product.';

    /** @var list<array{level: string, message: string}> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e): void {
            $this->logged[] = ['level' => $e->level, 'message' => $e->message];
        });
    }

    public function test_migration_slot_payload_sha_and_raw_columns_are_pinned(): void
    {
        $files = array_map('basename', glob(database_path('migrations/2026_12_14_110000*.php')) ?: []);
        sort($files);
        $this->assertSame([self::MIGRATION], $files);

        $this->assertSame(self::SHA, Elora::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Elora::PAYLOAD_PATH)));
        $this->assertSame(self::M, Elora::MIGRATION);
        $this->assertSame('Eloralintide', Elora::SLUG);

        $migration = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EncyclopediaEloralintideDecember14Seeder', $migration);
        $this->assertMatchesRegularExpression('/function down\(\): void\s*\{\s*\/\/ Previous field values are not restored\.\s*\}/', $migration);

        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaEloralintideDecember14Seeder.php'));
        $this->assertStringContainsString('EncyclopediaPostMatch::find', $seeder);
        $this->assertStringContainsString('saveQuietly()', $seeder);
        $this->assertStringContainsString('timestamps = false', $seeder);
        $this->assertStringContainsString('DB::transaction', $seeder);
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf|file_put_contents)\b/', $seeder);

        $payload = (new Elora)->payload();
        $this->assertSame([Elora::SLUG], array_keys($payload['posts']));
        $post = $payload['posts'][Elora::SLUG];
        $this->assertSame(Elora::SLUG, $post['category_slug']);
        $this->assertSame(Elora::COLUMNS, array_keys($post['columns']));
        $this->assertSame(Elora::DRIFT, array_keys($post['drift']));
        $this->assertSame([], array_intersect(Elora::COLUMNS, Elora::DRIFT));
        $this->assertArrayNotHasKey('human_use_intro', $post['columns']);
        $this->assertArrayNotHasKey('human_use_subsections', $post['columns']);
        $this->assertArrayNotHasKey('human_use_intro', $post['drift']);
        $this->assertArrayNotHasKey('human_use_subsections', $post['drift']);

        $article = EncyclopediaFraming::match('Eloralintide', 'Eloralintide')->articleAttributes();
        $freshRefs = json_decode((string) file_get_contents(database_path(Fresh::PAYLOAD_PATH)), true);
        $freshRefs = $freshRefs['posts']['eloralintide']['columns']['references']['target_value'];
        $this->assertSame(
            GuardedFieldWriter::comparable($freshRefs),
            GuardedFieldWriter::comparable($article['references'])
        );

        foreach (Elora::COLUMNS as $field) {
            $old = $post['columns'][$field]['old_values'][0];
            $target = $post['columns'][$field]['target_value'];
            $raw = $field === 'references' ? $freshRefs : $article[$field];
            $this->assertSame(
                GuardedFieldWriter::comparable($raw),
                GuardedFieldWriter::comparable($old),
                $field.' old_value is the raw column'
            );
            $this->assertNotSame(
                GuardedFieldWriter::comparable($target),
                GuardedFieldWriter::comparable($old),
                $field
            );
            $this->assertVisibleTextOmitsBannedWords($target, $field);
        }

        $oldFinding = $post['columns']['preclinical_subsections']['old_values'][0][0]['findings'][0];
        $newFinding = $post['columns']['preclinical_subsections']['target_value'][0]['findings'][0];
        $this->assertSame('Class', $oldFinding['title']);
        $this->assertArrayHasKey('description', $oldFinding);
        $this->assertArrayNotHasKey('content', $oldFinding);
        $this->assertSame($oldFinding['description'], $newFinding['content']);
        $this->assertArrayNotHasKey('description', $newFinding);
        $this->assertCount(11, $post['columns']['references']['target_value']);
        $this->assertSame(self::HERO, explode("\n\n", $post['columns']['overview']['target_value'])[0]);
        $this->assertSame(366, strlen(self::HERO));

        foreach (Elora::DRIFT as $field) {
            if ($field === 'faqs') {
                $this->assertSame([], $post['drift']['faqs']['expected'][0]);
                $this->assertNotSame([], $article['faqs']);

                continue;
            }
            $this->assertSame(
                GuardedFieldWriter::comparable($article[$field]),
                GuardedFieldWriter::comparable($post['drift'][$field]['expected'][0]),
                $field
            );
        }
    }

    public function test_new_values_land_other_posts_stay_and_second_run_is_a_no_op(): void
    {
        $ids = $this->seedLive();
        $beforeOthers = $this->untouchedSnapshot([$ids['linked']]);
        $seeder = new Elora;
        $seeder->run();

        $post = EducationPost::findOrFail($ids['linked']);
        $this->assertSame([Elora::SLUG], $seeder->transactions);
        $this->assertSame([], $this->warnings());
        foreach (Elora::COLUMNS as $field) {
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[Elora::SLUG.'.'.$field], $field);
            $this->assertSame($this->target($field), $post->{$field}, $field);
            $this->assertTrue($this->hasLog('info', self::M.' '.Elora::SLUG.'.'.$field.': updated'), $field);
        }
        $class = $post->preclinical_subsections[0]['findings'][0];
        $this->assertArrayHasKey('content', $class);
        $this->assertArrayNotHasKey('description', $class);
        $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame('KEEP-SEO', $post->seo_page_title);
        $this->assertSame('KEEP-HUMAN', $post->human_use_intro);
        $this->assertSame($beforeOthers, $this->untouchedSnapshot([$ids['linked']]));

        $this->get('/encyclopedia/Eloralintide')
            ->assertOk()
            ->assertInertia(function ($page) use ($post, $class) {
                $props = $page->toArray()['props'];
                $this->assertSame($post->overview, $props['overview']);
                $this->assertSame(self::HERO, $props['overviewShort']);
                $this->assertSame(366, strlen($props['overviewShort']));
                $this->assertSame($post->background, $props['background']);
                $this->assertSame($post->mechanism_of_action_intro, $props['mechanismOfActionIntro']);
                $this->assertSame($post->mechanism_subsections, $props['mechanismSubsections']);
                $this->assertSame($post->preclinical_intro, $props['preclinicalIntro']);
                $this->assertSame($post->preclinical_subsections, $props['preclinicalSubsections']);
                $this->assertSame($post->regulatory_subsections, $props['regulatorySubsections']);
                $this->assertSame($post->conclusion, $props['conclusion']);
                $this->assertSame($post->key_points, $props['keyPoints']);
                $this->assertSame($post->references, $props['references']);
                $this->assertSame([], $props['faqs']);
                $this->assertSame('19 November 2026', $props['lastUpdated']['label']);
                $this->assertArrayNotHasKey('humanUseIntro', $props);
                $this->assertArrayNotHasKey('humanUseSubsections', $props);
                $this->assertStringContainsString('AMPLIFY-2', json_encode($props['regulatorySubsections']));
                $this->assertStringContainsString($class['content'], json_encode($props['preclinicalSubsections']));
                $this->assertVisibleTextOmitsBannedWords([
                    $props['overview'],
                    $props['overviewShort'],
                    $props['background'],
                    $props['mechanismOfActionIntro'],
                    $props['mechanismSubsections'],
                    $props['preclinicalIntro'],
                    $props['preclinicalSubsections'],
                    $props['regulatorySubsections'],
                    $props['conclusion'],
                    $props['keyPoints'],
                    $props['references'],
                ], 'rendered');

                return true;
            });

        $snapshot = $this->rawSnapshot();
        $this->logged = [];
        $again = new Elora;
        $again->run();

        $post->refresh();
        foreach (Elora::COLUMNS as $field) {
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[Elora::SLUG.'.'.$field], $field);
            $this->assertTrue($this->hasLog('info', self::M.' '.Elora::SLUG.'.'.$field.': already current'), $field);
        }
        $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame($snapshot, $this->rawSnapshot());
        $this->assertSame([], $this->warnings());
    }

    public function test_lowercase_category_slug_still_matches(): void
    {
        $ids = $this->seedLive(['category_slug' => 'eloralintide']);
        $seeder = new Elora;
        $seeder->run();

        $post = EducationPost::findOrFail($ids['linked']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[Elora::SLUG.'.overview']);
        $this->assertSame($this->target('overview'), $post->overview);
        $this->assertSame('KEEP-overview', EducationPost::findOrFail($ids['legacy'])->overview);
    }

    public function test_null_faqs_column_is_not_drift(): void
    {
        $ids = $this->seedLive(['faqs' => null]);
        $seeder = new Elora;
        $seeder->run();

        $post = EducationPost::findOrFail($ids['linked']);
        $this->assertNull($post->faqs);
        $this->assertContains(Elora::SLUG, $seeder->transactions);
        foreach (Elora::COLUMNS as $field) {
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[Elora::SLUG.'.'.$field], $field);
            $this->assertSame($this->target($field), $post->{$field}, $field);
        }
        $this->assertSame('2026-11-19 00:00:00', $post->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame([], $this->warnings());
    }

    public function test_column_drift_holds_the_post(): void
    {
        foreach (Elora::COLUMNS as $column) {
            EducationPost::query()->delete();
            ProductCategory::query()->delete();
            $this->logged = [];
            $ids = $this->seedLive();
            $post = EducationPost::findOrFail($ids['linked']);
            $post->{$column} = is_array($post->{$column}) ? ['title' => 'ADMIN'] : 'ADMIN';
            $post->timestamps = false;
            $post->saveQuietly();
            $before = EducationPost::findOrFail($ids['linked'])->getAttributes();

            $seeder = new Elora;
            $seeder->run();

            $this->assertSame($before, EducationPost::findOrFail($ids['linked'])->getAttributes(), $column);
            $this->assertSame(Elora::GUARD_MISMATCH, $seeder->results[Elora::SLUG.'.'.$column], $column);
            foreach (Elora::COLUMNS as $other) {
                if ($other === $column) {
                    continue;
                }
                $this->assertSame(Elora::HELD, $seeder->results[Elora::SLUG.'.'.$other], $column.' holds '.$other);
            }
            $this->assertNotContains(Elora::SLUG, $seeder->transactions, $column);
            $this->assertTrue(
                $this->hasLog('warning', self::M.' '.Elora::SLUG.'.'.$column.': guard mismatch — nothing written'),
                $column
            );
            $this->assertSame('KEEP-overview', EducationPost::findOrFail($ids['other'])->overview);
        }
    }

    public function test_sibling_drift_holds_the_post(): void
    {
        foreach (Elora::DRIFT as $column) {
            EducationPost::query()->delete();
            ProductCategory::query()->delete();
            $this->logged = [];
            $ids = $this->seedLive();
            $post = EducationPost::findOrFail($ids['linked']);
            $post->{$column} = $column === 'faqs'
                ? [['question' => 'Stored?', 'answer' => 'Yes.']]
                : (is_array($post->{$column}) ? [['title' => 'ADMIN']] : 'ADMIN');
            $post->timestamps = false;
            $post->saveQuietly();
            $before = EducationPost::findOrFail($ids['linked'])->getAttributes();

            $seeder = new Elora;
            $seeder->run();

            $this->assertSame($before, EducationPost::findOrFail($ids['linked'])->getAttributes(), $column);
            foreach (Elora::COLUMNS as $field) {
                $this->assertSame(Elora::DRIFT_PREFIX.$column, $seeder->results[Elora::SLUG.'.'.$field], $column);
            }
            $this->assertNotContains(Elora::SLUG, $seeder->transactions, $column);
            $this->assertTrue(
                $this->hasLog('warning', self::M.' '.Elora::SLUG.'.overview: column drift: '.$column.' — nothing written'),
                $column
            );
        }
    }

    public function test_missing_post_is_skipped(): void
    {
        $before = $this->rawSnapshot();
        $seeder = new Elora;
        $seeder->run();

        foreach (Elora::COLUMNS as $field) {
            $this->assertSame('post lookup missing', $seeder->results[Elora::SLUG.'.'.$field], $field);
        }
        $this->assertSame([], $seeder->transactions);
        $this->assertSame($before, $this->rawSnapshot());
        $this->assertNull(
            ProductCategory::query()->whereRaw('LOWER(TRIM(slug)) = ?', ['eloralintide'])->first()
        );
    }

    private function assertVisibleTextOmitsBannedWords(mixed $value, string $label): void
    {
        $visible = [];
        $walk = function (mixed $item, ?string $key = null) use (&$walk, &$visible): void {
            if ($key === 'url') {
                return;
            }
            if (is_string($item)) {
                $visible[] = $item;

                return;
            }
            if (! is_array($item)) {
                return;
            }
            foreach ($item as $childKey => $child) {
                $walk($child, is_string($childKey) ? $childKey : null);
            }
        };
        $walk($value);
        $this->assertNotEmpty($visible, $label);
        foreach ($visible as $text) {
            $this->assertDoesNotMatchRegularExpression('/mg/i', $text, $label);
            $this->assertStringNotContainsString('%', $text, $label);
            $this->assertDoesNotMatchRegularExpression('/dosing/i', $text, $label);
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{linked: int, legacy: int, other: int}
     */
    private function seedLive(array $overrides = []): array
    {
        $spec = (new Elora)->payload()['posts'][Elora::SLUG];
        $article = EncyclopediaFraming::match('Eloralintide', 'Eloralintide')->articleAttributes();
        $categorySlug = $overrides['category_slug'] ?? $spec['category_slug'];
        $category = ProductCategory::create([
            'name' => 'Eloralintide',
            'slug' => $categorySlug,
            'is_active' => true,
            'description' => 'CATEGORY-eloralintide',
        ]);
        $attrs = [
            'title' => 'Eloralintide',
            'slug' => 'Eloralintide-linked',
            'product_category_id' => $category->id,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'seo_page_title' => 'KEEP-SEO',
            'human_use_intro' => 'KEEP-HUMAN',
            'human_use_subsections' => $article['human_use_subsections'],
        ];
        foreach ($spec['columns'] as $field => $col) {
            $attrs[$field] = self::mysqlKeyOrder($col['old_values'][0]);
        }
        foreach ($spec['drift'] as $field => $col) {
            $attrs[$field] = self::mysqlKeyOrder($col['expected'][0]);
        }
        if (array_key_exists('faqs', $overrides)) {
            $attrs['faqs'] = $overrides['faqs'];
        }
        $linked = EducationPost::create($attrs);
        $linked->timestamps = false;
        $linked->updated_at = '2026-11-19 00:00:00';
        $linked->saveQuietly();

        $legacy = EducationPost::create([
            'title' => 'Legacy Eloralintide',
            'slug' => 'Eloralintide',
            'product_category_id' => null,
            'status' => 'published',
            'overview' => 'KEEP-overview',
            'references' => [['title' => 'LEGACY', 'links' => []]],
        ]);
        $legacy->timestamps = false;
        $legacy->updated_at = '2026-11-01 00:00:00';
        $legacy->saveQuietly();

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
            'overview' => 'KEEP-overview',
            'references' => [['title' => 'OTHER', 'links' => []]],
            'seo_page_title' => 'OTHER-SEO',
        ]);
        $other->timestamps = false;
        $other->updated_at = '2026-11-19 00:00:00';
        $other->saveQuietly();

        return ['linked' => $linked->id, 'legacy' => $legacy->id, 'other' => $other->id];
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
        return (new Elora)->payload()['posts'][Elora::SLUG]['columns'][$field]['target_value'];
    }

    /** @return list<array<string, mixed>> */
    private function rawSnapshot(): array
    {
        return EducationPost::orderBy('id')->get()->map(fn ($p) => $p->getAttributes())->all();
    }

    /**
     * Every stored post except the columns this migration is allowed to
     * change on the linked row.
     *
     * @param  list<int>  $linkedIds
     * @return list<array<string, mixed>>
     */
    private function untouchedSnapshot(array $linkedIds): array
    {
        return EducationPost::orderBy('id')->get()->map(function (EducationPost $post) use ($linkedIds) {
            $attrs = $post->getAttributes();
            if (in_array((int) $post->id, $linkedIds, true)) {
                foreach (Elora::COLUMNS as $field) {
                    unset($attrs[$field]);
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
