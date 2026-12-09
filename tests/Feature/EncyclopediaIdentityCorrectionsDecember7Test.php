<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaArticlesBatch2Seeder;
use Database\Seeders\EncyclopediaIdentityCorrectionsDecember7Seeder as Identity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 2026_12_07_100000 identity corrections. One case per page, plus the
 * shared pin, the fresh-seed path, and a null molecular-field write.
 */
class EncyclopediaIdentityCorrectionsDecember7Test extends TestCase
{
    use RefreshDatabase;

    private const SHA = '6e0c918a8f72deb232a3196e380ef31ef3b6f44a100744e5b5646e480219f368';

    private const M = '2026_12_07_100000';

    private const STAMP = '2026-10-21 00:00:00';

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

    public static function pages(): array
    {
        $cases = [];
        foreach (Identity::SLUGS as $slug) {
            $cases[$slug] = [$slug];
        }

        return $cases;
    }

    public function test_migration_slot_payload_sha_and_copy_gates_are_pinned(): void
    {
        $files = array_map('basename', glob(database_path('migrations/2026_12_07_100000_*.php')) ?: []);
        sort($files);
        $this->assertSame([
            '2026_12_07_100000_encyclopedia_identity_corrections_december_7.php',
        ], $files);
        $this->assertSame(self::SHA, Identity::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Identity::PAYLOAD_PATH)));
        $this->assertSame(Identity::SLUGS, array_keys(Identity::COLUMNS));

        $payload = (new Identity)->payload();
        $this->assertSame(Identity::SLUGS, array_keys($payload['posts']));
        $lengths = [
            'bronchogen' => 151,
            'chonluten' => 153,
            'livagen' => 154,
            'ptd-dbm' => 155,
            'cartalax' => 141,
        ];
        foreach (Identity::SLUGS as $slug) {
            $post = $payload['posts'][$slug];
            $this->assertSame(Identity::COLUMNS[$slug], array_keys($post['columns']), $slug);
            $this->assertSame(['updated_at'], array_keys($post['drift']), $slug);
            $this->assertSame(['2026-10-21'], $post['drift']['updated_at']['expected'], $slug);
            foreach (Identity::COLUMNS[$slug] as $field) {
                $this->assertNotSame(
                    GuardedFieldWriter::comparable($post['columns'][$field]['target_value']),
                    GuardedFieldWriter::comparable($post['columns'][$field]['old_values'][0]),
                    $slug.'.'.$field
                );
                $this->assertStringNotContainsString('the developing group', $this->flatten($post['columns'][$field]['target_value']), $slug.'.'.$field);
            }
            if (isset($lengths[$slug])) {
                $this->assertSame($lengths[$slug], mb_strlen($post['columns']['overview']['target_value']), $slug);
            }
        }

        $this->assertSame('C₁₈H₃₀N₄O₉', $payload['posts']['bronchogen']['columns']['molecular_formula']['target_value']);
        $this->assertSame('446.46 g/mol', $payload['posts']['bronchogen']['columns']['molecular_weight']['target_value']);
        $this->assertSame('C₁₁H₁₇N₃O₈', $payload['posts']['chonluten']['columns']['molecular_formula']['target_value']);
        $this->assertSame('C₁₈H₃₁N₅O₉', $payload['posts']['livagen']['columns']['molecular_formula']['target_value']);
        $this->assertSame('C₁₂H₁₉N₃O₈', $payload['posts']['cartalax']['columns']['molecular_formula']['target_value']);
        $this->assertNull($payload['posts']['ptd-dbm']['columns']['molecular_formula']['target_value']);
        $this->assertNull($payload['posts']['ptd-dbm']['columns']['molecular_weight']['target_value']);
        $this->assertStringContainsString(
            'J Invest Dermatol. 2017;137(11):2260-2269.',
            $payload['posts']['ptd-dbm']['columns']['references']['target_value'][1]['citation']
        );
        $this->assertStringNotContainsString('137(9):1881-1889', $this->flatten($payload));
        $this->assertStringNotContainsString(
            'Note: Vesugen shares the KED sequence',
            $payload['posts']['vesugen']['columns']['description']['target_value']
        );
        $this->assertSame(
            'Cartalax is not Bronchogen. Bronchogen is Ala-Glu-Asp-Leu, a different peptide.',
            $payload['posts']['cartalax']['columns']['mechanism_subsections']['target_value'][0]['points'][5]
        );

        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaIdentityCorrectionsDecember7Seeder.php'));
        $migration = (string) file_get_contents(database_path('migrations/2026_12_07_100000_encyclopedia_identity_corrections_december_7.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf)\b/', $seeder);
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf)\b/', $migration);
        $this->assertStringContainsString('timestamps = false', $seeder);
        $this->assertStringContainsString('saveQuietly()', $seeder);
        $this->assertStringContainsString('Previous field values are not restored.', $migration);
    }

    #[DataProvider('pages')]
    public function test_page_lands_other_posts_stay_put_and_a_second_run_writes_nothing(string $slug): void
    {
        $ids = $this->seedLive();
        $before = $this->rawSnapshot();
        $seeder = new Identity;
        $seeder->run();

        foreach (Identity::SLUGS as $each) {
            $post = EducationPost::findOrFail($ids[$each]);
            foreach (Identity::COLUMNS[$each] as $field) {
                $this->assertSame(
                    GuardedFieldWriter::comparable($this->target($each, $field)),
                    GuardedFieldWriter::comparable($post->getAttribute($field)),
                    $each.'.'.$field
                );
                $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$each.'.'.$field], $each.'.'.$field);
            }
            $this->assertSame(self::STAMP, $post->updated_at->format('Y-m-d H:i:s'), $each);
            $this->assertSame('KEEP-'.$each, $post->seo_page_title, $each);
            $this->assertSame($before[$ids[$each]]['title'], $post->title, $each);
            if (! in_array('overview', Identity::COLUMNS[$each], true)) {
                $this->assertSame('KEEP-overview-'.$each, $post->overview, $each);
            }
        }

        $focus = EducationPost::findOrFail($ids[$slug]);
        $this->assertNotSame(
            GuardedFieldWriter::comparable($this->old($slug, Identity::COLUMNS[$slug][0])),
            GuardedFieldWriter::comparable($focus->getAttribute(Identity::COLUMNS[$slug][0])),
            $slug
        );
        $this->assertSame(Identity::SLUGS, $seeder->transactions);
        $this->assertSame('KEEP-CONTROL', EducationPost::findOrFail($ids['control'])->overview);
        $this->assertSame('LEGACY', EducationPost::findOrFail($ids['legacy'])->overview);
        $this->assertSame('CATEGORY-'.$slug, ProductCategory::findOrFail($ids['category-'.$slug])->description);

        if ($slug === 'ptd-dbm') {
            $row = DB::table('education_posts')->where('id', $ids[$slug])->first();
            $this->assertNull($row->molecular_formula);
            $this->assertNull($row->molecular_weight);
            $this->assertNull($focus->molecular_formula);
            $this->assertNull($focus->molecular_weight);
        }

        $snapshot = $this->rawSnapshot();
        $this->logged = [];
        $again = new Identity;
        $again->run();
        foreach (Identity::SLUGS as $each) {
            foreach (Identity::COLUMNS[$each] as $field) {
                $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$each.'.'.$field], $each.'.'.$field);
            }
        }
        $this->assertSame($snapshot, $this->rawSnapshot());
        $this->assertSame([], $this->warnings());
    }

    #[DataProvider('pages')]
    public function test_column_drift_skips_that_page_and_still_updates_the_others(string $slug): void
    {
        $ids = $this->seedLive();
        $field = Identity::COLUMNS[$slug][0];
        $post = EducationPost::findOrFail($ids[$slug]);
        $current = $post->getAttribute($field);
        $post->{$field} = is_array($current) ? array_merge($current, [['title' => 'ADMIN']]) : $current.' ADMIN-DRIFT';
        $post->timestamps = false;
        $post->saveQuietly();
        $before = EducationPost::findOrFail($ids[$slug])->getAttributes();
        $control = EducationPost::findOrFail($ids['control'])->getAttributes();

        $seeder = new Identity;
        $seeder->run();

        $this->assertSame($before, EducationPost::findOrFail($ids[$slug])->getAttributes(), $slug);
        $this->assertSame(Identity::GUARD_MISMATCH, $seeder->results[$slug.'.'.$field], $slug);
        foreach (Identity::COLUMNS[$slug] as $other) {
            $expected = $other === $field ? Identity::GUARD_MISMATCH : Identity::HELD;
            $this->assertSame($expected, $seeder->results[$slug.'.'.$other], $slug.'.'.$other);
        }
        $this->assertTrue($this->hasLog('warning', self::M.' '.$slug.'.'.$field.': guard mismatch — nothing written'), $slug);
        $this->assertNotContains($slug, $seeder->transactions, $slug);
        foreach (Identity::SLUGS as $each) {
            if ($each === $slug) {
                continue;
            }
            $this->assertSame(
                GuardedFieldWriter::comparable($this->target($each, Identity::COLUMNS[$each][0])),
                GuardedFieldWriter::comparable(EducationPost::findOrFail($ids[$each])->getAttribute(Identity::COLUMNS[$each][0])),
                $each
            );
            $this->assertContains($each, $seeder->transactions, $each);
        }
        $this->assertSame($control, EducationPost::findOrFail($ids['control'])->getAttributes());
    }

    #[DataProvider('pages')]
    public function test_updated_at_drift_skips_that_page(string $slug): void
    {
        $ids = $this->seedLive();
        $post = EducationPost::findOrFail($ids[$slug]);
        $post->timestamps = false;
        $post->updated_at = '2026-12-01 00:00:00';
        $post->saveQuietly();
        $before = EducationPost::findOrFail($ids[$slug])->getAttributes();

        $seeder = new Identity;
        $seeder->run();

        $this->assertSame($before, EducationPost::findOrFail($ids[$slug])->getAttributes(), $slug);
        foreach (Identity::COLUMNS[$slug] as $field) {
            $this->assertSame(Identity::DRIFT_PREFIX.'updated_at', $seeder->results[$slug.'.'.$field], $slug.'.'.$field);
        }
        $this->assertNotContains($slug, $seeder->transactions, $slug);
        $this->assertContains('bronchogen' === $slug ? 'chonluten' : 'bronchogen', $seeder->transactions);
    }

    public function test_batch2_seeder_on_a_fresh_install_stores_the_corrected_text(): void
    {
        foreach (Identity::SLUGS as $slug) {
            ProductCategory::create([
                'name' => $slug,
                'slug' => $slug,
                'is_active' => true,
            ]);
        }

        (new EncyclopediaArticlesBatch2Seeder)->run();

        foreach (Identity::SLUGS as $slug) {
            $post = EducationPost::query()->where('slug', $slug)->firstOrFail();
            foreach (Identity::COLUMNS[$slug] as $field) {
                $this->assertSame(
                    GuardedFieldWriter::comparable($this->target($slug, $field)),
                    GuardedFieldWriter::comparable($post->getAttribute($field)),
                    $slug.'.'.$field
                );
            }
        }
        $ptd = EducationPost::query()->where('slug', 'ptd-dbm')->firstOrFail();
        $this->assertNull($ptd->molecular_formula);
        $this->assertNull($ptd->molecular_weight);

        $seeder = new Identity;
        $seeder->run();
        foreach (Identity::SLUGS as $slug) {
            foreach (Identity::COLUMNS[$slug] as $field) {
                $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results[$slug.'.'.$field], $slug.'.'.$field);
            }
        }
    }

    public function test_guarded_field_writer_sets_molecular_fields_to_null(): void
    {
        $category = ProductCategory::create([
            'name' => 'PTD-DBM',
            'slug' => 'ptd-dbm',
            'is_active' => true,
        ]);
        $post = EducationPost::create([
            'title' => 'PTD-DBM',
            'slug' => 'ptd-dbm-linked',
            'product_category_id' => $category->id,
            'status' => 'published',
            'molecular_formula' => 'Fusion peptide (variable depending on construct)',
            'molecular_weight' => 'Variable (~3,000-5,000 g/mol depending on construct)',
        ]);

        $writer = new GuardedFieldWriter('2099_01_01_000000');
        $this->assertSame(
            GuardedFieldWriter::UPDATED,
            $writer->apply($post, 'ptd-dbm', 'molecular_formula', null, ['Fusion peptide (variable depending on construct)'])
        );
        $this->assertSame(
            GuardedFieldWriter::UPDATED,
            $writer->apply($post, 'ptd-dbm', 'molecular_weight', null, ['Variable (~3,000-5,000 g/mol depending on construct)'])
        );
        $this->assertNull($post->molecular_formula);
        $this->assertNull($post->molecular_weight);
        $post->timestamps = false;
        $post->saveQuietly();

        $row = DB::table('education_posts')->where('id', $post->id)->first();
        $this->assertNull($row->molecular_formula);
        $this->assertNull($row->molecular_weight);
        $this->assertNull($post->fresh()->molecular_formula);
        $this->assertNull($post->fresh()->molecular_weight);

        $again = new GuardedFieldWriter('2099_01_01_000000');
        $fresh = $post->fresh();
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->apply($fresh, 'ptd-dbm', 'molecular_formula', null, ['Fusion peptide (variable depending on construct)']));
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->apply($fresh, 'ptd-dbm', 'molecular_weight', null, ['Variable (~3,000-5,000 g/mol depending on construct)']));

        $fresh->molecular_formula = 'ADMIN-FORMULA';
        $this->assertSame(
            GuardedFieldWriter::MISMATCH,
            $again->apply($fresh, 'ptd-dbm', 'molecular_formula', null, ['Fusion peptide (variable depending on construct)'])
        );
        $this->assertSame('ADMIN-FORMULA', $fresh->molecular_formula);
        $this->assertNull($fresh->fresh()->molecular_formula);
    }

    /** @return array<string, int> */
    private function seedLive(): array
    {
        $payload = (new Identity)->payload()['posts'];
        $ids = [];
        foreach (Identity::SLUGS as $slug) {
            $category = ProductCategory::create([
                'name' => $slug,
                'slug' => $slug,
                'is_active' => true,
                'description' => 'CATEGORY-'.$slug,
            ]);
            $attrs = [
                'title' => $slug,
                'slug' => $slug.'-linked',
                'product_category_id' => $category->id,
                'status' => 'published',
                'show_in_encyclopedia' => true,
                'seo_page_title' => 'KEEP-'.$slug,
                'overview' => 'KEEP-overview-'.$slug,
            ];
            foreach ($payload[$slug]['columns'] as $field => $col) {
                $attrs[$field] = self::mysqlKeyOrder($col['old_values'][0]);
            }
            $post = EducationPost::create($attrs);
            $post->timestamps = false;
            $post->updated_at = self::STAMP;
            $post->saveQuietly();
            $ids[$slug] = $post->id;
            $ids['category-'.$slug] = $category->id;
        }

        $legacyCategorySlug = 'bronchogen';
        $legacy = EducationPost::create([
            'title' => 'Legacy bronchogen',
            'slug' => $legacyCategorySlug,
            'product_category_id' => null,
            'status' => 'published',
            'overview' => 'LEGACY',
            'description' => 'LEGACY-description',
        ]);
        $legacy->timestamps = false;
        $legacy->updated_at = '2026-01-01 00:00:00';
        $legacy->saveQuietly();
        $ids['legacy'] = $legacy->id;

        $controlCategory = ProductCategory::create([
            'name' => 'Pinealon',
            'slug' => 'pinealon',
            'is_active' => true,
            'description' => 'CATEGORY-pinealon',
        ]);
        $control = EducationPost::create([
            'title' => 'Pinealon',
            'slug' => 'pinealon-linked',
            'product_category_id' => $controlCategory->id,
            'status' => 'published',
            'overview' => 'KEEP-CONTROL',
            'description' => 'KEEP-CONTROL-description',
            'molecular_formula' => 'C₁₄H₂₃N₅O₈',
        ]);
        $control->timestamps = false;
        $control->updated_at = self::STAMP;
        $control->saveQuietly();
        $ids['control'] = $control->id;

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
        return (new Identity)->payload()['posts'][$slug]['columns'][$field]['target_value'];
    }

    private function old(string $slug, string $field): mixed
    {
        return (new Identity)->payload()['posts'][$slug]['columns'][$field]['old_values'][0];
    }

    /** @return array<int, array<string, mixed>> */
    private function rawSnapshot(): array
    {
        $rows = [];
        foreach (EducationPost::orderBy('id')->get() as $post) {
            $rows[$post->id] = $post->getAttributes();
        }

        return $rows;
    }

    private function flatten(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE);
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
