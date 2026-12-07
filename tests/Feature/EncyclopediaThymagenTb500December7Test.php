<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaArticlesBatch3Seeder;
use Database\Seeders\EncyclopediaThymagenTb500December7Seeder as Dec7;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 2026_12_07_110000. Thymagen alias note and one appended TB-500 FAQ.
 */
class EncyclopediaThymagenTb500December7Test extends TestCase
{
    use RefreshDatabase;

    private const SHA = '3d110db838174acd9d1d497d80dc08a273b8d7bcd9f9c96dbd90485854d4350a';

    private const M = '2026_12_07_110000';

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
        return [
            'thymagen' => ['thymagen', '2026-10-21 00:00:00'],
            'TB-500' => ['TB-500', '2026-11-19 00:00:00'],
        ];
    }

    public function test_migration_slot_payload_sha_and_faq_gates_are_pinned(): void
    {
        $files = array_map('basename', glob(database_path('migrations/2026_12_07_110000_*.php')) ?: []);
        sort($files);
        $this->assertSame([
            '2026_12_07_110000_encyclopedia_thymagen_tb500_december_7.php',
        ], $files);
        $this->assertSame(self::SHA, Dec7::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Dec7::PAYLOAD_PATH)));
        $this->assertSame(Dec7::SLUGS, array_keys(Dec7::COLUMNS));

        $payload = (new Dec7)->payload();
        $this->assertSame(['thymagen', 'TB-500'], array_keys($payload['posts']));
        $this->assertSame(['peptide_full_name', 'background', 'references'], array_keys($payload['posts']['thymagen']['columns']));
        $this->assertSame(['faqs'], array_keys($payload['posts']['TB-500']['columns']));
        $this->assertSame(['2026-10-21'], $payload['posts']['thymagen']['drift']['updated_at']['expected']);
        $this->assertSame(['2026-11-19'], $payload['posts']['TB-500']['drift']['updated_at']['expected']);

        $background = $payload['posts']['thymagen']['columns']['background'];
        $this->assertSame($background['old_values'][0]."\n\n".$this->aliasParagraph(), $background['target_value']);
        $this->assertStringContainsString('also spelled Thymogen', $payload['posts']['thymagen']['columns']['peptide_full_name']['target_value']);
        $refs = $payload['posts']['thymagen']['columns']['references']['target_value'];
        $this->assertCount(4, $refs);
        $this->assertSame('Bulletin of Experimental Biology and Medicine (2003)', $refs[0]['title']);
        $this->assertSame('Peptides (2003)', $refs[1]['title']);
        $this->assertStringEndsWith('Developer-affiliated authors.', $refs[2]['description']);
        $this->assertStringEndsWith('Developer-affiliated authors.', $refs[3]['description']);

        $faqs = $payload['posts']['TB-500']['columns']['faqs'];
        $this->assertCount(3, $faqs['old_values'][0]);
        $this->assertSame($faqs['old_values'][0], array_slice($faqs['target_value'], 0, 3));
        $this->assertCount(4, $faqs['target_value']);
        $added = $faqs['target_value'][3];
        $this->assertSame('What is Frag 17-23, and is it the same as HGH fragment 176-191?', $added['question']);
        $this->assertStringContainsString('labelled “Frag 17-23”', $added['answer']);
        $this->assertStringContainsString('https://www.fda.gov/media/193349/download', $added['answer']);
        $this->assertStringContainsString('This page cannot confirm whether a given Frag 17-23 listing is the acetylated form', $added['answer']);
        foreach (['503A', 'WADA', '21 CFR', 'dosing', ' mg', 'mcg', 'sold as', 'international'] as $banned) {
            $this->assertStringNotContainsStringIgnoringCase($banned, $added['question']."\n".$added['answer'], $banned);
        }
        $this->assertStringContainsString('503A', $faqs['old_values'][0][1]['answer']);

        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaThymagenTb500December7Seeder.php'));
        $migration = (string) file_get_contents(database_path('migrations/2026_12_07_110000_encyclopedia_thymagen_tb500_december_7.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf)\b/', $seeder);
        $this->assertDoesNotMatchRegularExpression('/\b(echo|print|fwrite|printf)\b/', $migration);
        $this->assertStringContainsString('timestamps = false', $seeder);
        $this->assertStringContainsString('Previous field values are not restored.', $migration);
    }

    #[DataProvider('pages')]
    public function test_page_lands_other_posts_stay_put_and_a_second_run_writes_nothing(string $slug, string $stamp): void
    {
        $ids = $this->seedLive();
        $seeder = new Dec7;
        $seeder->run();

        $thymagen = EducationPost::findOrFail($ids['thymagen']);
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('thymagen', 'background')),
            GuardedFieldWriter::comparable($thymagen->background)
        );
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('thymagen', 'references')),
            GuardedFieldWriter::comparable($thymagen->references)
        );
        $this->assertSame('L-Glutamyl-L-Tryptophan (EW Dipeptide; also spelled Thymogen)', $thymagen->peptide_full_name);
        $this->assertSame('C₁₆H₁₉N₃O₅', $thymagen->molecular_formula);
        $this->assertSame('2026-10-21 00:00:00', $thymagen->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame('KEEP-thymagen', $thymagen->seo_page_title);

        $tb = EducationPost::findOrFail($ids['TB-500']);
        $this->assertCount(4, $tb->faqs);
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target('TB-500', 'faqs')),
            GuardedFieldWriter::comparable($tb->faqs)
        );
        $this->assertSame($this->old('TB-500', 'faqs'), array_slice($tb->faqs, 0, 3));
        $this->assertSame('2026-11-19 00:00:00', $tb->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame('KEEP-TB-500', $tb->seo_page_title);
        $this->assertSame('KEEP-formula', $tb->molecular_formula);

        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$slug.'.'.Dec7::COLUMNS[$slug][0]], $slug);
        $this->assertSame(['thymagen', 'TB-500'], $seeder->transactions);
        $this->assertSame('KEEP-CONTROL', EducationPost::findOrFail($ids['control'])->overview);
        $this->assertSame('LEGACY', EducationPost::findOrFail($ids['legacy'])->overview);
        $this->assertSame($stamp, EducationPost::findOrFail($ids[$slug])->updated_at->format('Y-m-d H:i:s'), $slug);

        $snapshot = $this->rawSnapshot();
        $this->logged = [];
        $again = new Dec7;
        $again->run();
        foreach (Dec7::SLUGS as $each) {
            foreach (Dec7::COLUMNS[$each] as $field) {
                $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$each.'.'.$field], $each.'.'.$field);
            }
        }
        $this->assertSame($snapshot, $this->rawSnapshot());
        $this->assertCount(4, EducationPost::findOrFail($ids['TB-500'])->faqs);
        $this->assertSame([], $this->warnings());
    }

    #[DataProvider('pages')]
    public function test_column_drift_skips_that_page_and_still_updates_the_other(string $slug, string $stamp): void
    {
        $ids = $this->seedLive();
        $field = Dec7::COLUMNS[$slug][0];
        $post = EducationPost::findOrFail($ids[$slug]);
        $current = $post->getAttribute($field);
        $post->{$field} = is_array($current) ? array_merge($current, [['question' => 'ADMIN', 'answer' => 'DRIFT']]) : $current.' ADMIN-DRIFT';
        $post->timestamps = false;
        $post->saveQuietly();
        $before = EducationPost::findOrFail($ids[$slug])->getAttributes();

        $seeder = new Dec7;
        $seeder->run();

        $this->assertSame($before, EducationPost::findOrFail($ids[$slug])->getAttributes(), $slug);
        $this->assertSame(Dec7::GUARD_MISMATCH, $seeder->results[$slug.'.'.$field], $slug);
        foreach (Dec7::COLUMNS[$slug] as $other) {
            $expected = $other === $field ? Dec7::GUARD_MISMATCH : Dec7::HELD;
            $this->assertSame($expected, $seeder->results[$slug.'.'.$other], $slug.'.'.$other);
        }
        $this->assertNotContains($slug, $seeder->transactions, $slug);
        $otherSlug = $slug === 'thymagen' ? 'TB-500' : 'thymagen';
        $this->assertContains($otherSlug, $seeder->transactions);
        $this->assertSame(
            GuardedFieldWriter::comparable($this->target($otherSlug, Dec7::COLUMNS[$otherSlug][0])),
            GuardedFieldWriter::comparable(EducationPost::findOrFail($ids[$otherSlug])->getAttribute(Dec7::COLUMNS[$otherSlug][0]))
        );
        $otherStamp = $otherSlug === 'thymagen' ? '2026-10-21 00:00:00' : '2026-11-19 00:00:00';
        $this->assertSame($otherStamp, EducationPost::findOrFail($ids[$otherSlug])->updated_at->format('Y-m-d H:i:s'));
        $this->assertNotSame($otherStamp, $stamp);
    }

    #[DataProvider('pages')]
    public function test_updated_at_drift_skips_that_page(string $slug, string $stamp): void
    {
        $ids = $this->seedLive();
        $post = EducationPost::findOrFail($ids[$slug]);
        $post->timestamps = false;
        $post->updated_at = '2020-01-01 00:00:00';
        $post->saveQuietly();
        $before = EducationPost::findOrFail($ids[$slug])->getAttributes();

        $seeder = new Dec7;
        $seeder->run();

        $this->assertSame($before, EducationPost::findOrFail($ids[$slug])->getAttributes(), $slug);
        foreach (Dec7::COLUMNS[$slug] as $field) {
            $this->assertSame(Dec7::DRIFT_PREFIX.'updated_at', $seeder->results[$slug.'.'.$field], $slug.'.'.$field);
        }
        $this->assertNotContains($slug, $seeder->transactions, $slug);
        $this->assertNotSame($stamp, EducationPost::findOrFail($ids[$slug])->updated_at->format('Y-m-d H:i:s'));
    }

    public function test_batch3_seeder_on_a_fresh_install_stores_the_thymagen_correction(): void
    {
        ProductCategory::create([
            'name' => 'Thymagen',
            'slug' => 'thymagen',
            'is_active' => true,
        ]);

        (new EncyclopediaArticlesBatch3Seeder)->run();

        $post = EducationPost::query()->where('slug', 'thymagen')->firstOrFail();
        foreach (Dec7::COLUMNS['thymagen'] as $field) {
            $this->assertSame(
                GuardedFieldWriter::comparable($this->target('thymagen', $field)),
                GuardedFieldWriter::comparable($post->getAttribute($field)),
                $field
            );
        }
        $this->assertSame('C₁₆H₁₉N₃O₅', $post->molecular_formula);
        $this->assertStringContainsString('registered as a pharmaceutical preparation in Russia', $post->background);

        $seeder = new Dec7;
        $seeder->run();
        foreach (Dec7::COLUMNS['thymagen'] as $field) {
            $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results['thymagen.'.$field], $field);
        }
        $this->assertSame('post lookup missing', $seeder->results['TB-500.faqs']);
    }

    /** @return array<string, int> */
    private function seedLive(): array
    {
        $payload = (new Dec7)->payload()['posts'];
        $ids = [];
        $stamps = [
            'thymagen' => '2026-10-21 00:00:00',
            'TB-500' => '2026-11-19 00:00:00',
        ];
        foreach (Dec7::SLUGS as $slug) {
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
                'molecular_formula' => $slug === 'thymagen' ? 'C₁₆H₁₉N₃O₅' : 'KEEP-formula',
                'overview' => 'KEEP-overview-'.$slug,
            ];
            foreach ($payload[$slug]['columns'] as $field => $col) {
                $attrs[$field] = self::mysqlKeyOrder($col['old_values'][0]);
            }
            $post = EducationPost::create($attrs);
            $post->timestamps = false;
            $post->updated_at = $stamps[$slug];
            $post->saveQuietly();
            $ids[$slug] = $post->id;
        }

        $legacy = EducationPost::create([
            'title' => 'Legacy thymagen',
            'slug' => 'thymagen',
            'product_category_id' => null,
            'status' => 'published',
            'overview' => 'LEGACY',
            'background' => 'LEGACY-background',
        ]);
        $legacy->timestamps = false;
        $legacy->updated_at = '2026-01-01 00:00:00';
        $legacy->saveQuietly();
        $ids['legacy'] = $legacy->id;

        $controlCategory = ProductCategory::create([
            'name' => 'Pinealon',
            'slug' => 'pinealon',
            'is_active' => true,
        ]);
        $control = EducationPost::create([
            'title' => 'Pinealon',
            'slug' => 'pinealon-linked',
            'product_category_id' => $controlCategory->id,
            'status' => 'published',
            'overview' => 'KEEP-CONTROL',
            'faqs' => [['question' => 'Q', 'answer' => 'A']],
        ]);
        $control->timestamps = false;
        $control->updated_at = '2026-10-21 00:00:00';
        $control->saveQuietly();
        $ids['control'] = $control->id;

        return $ids;
    }

    private function aliasParagraph(): string
    {
        return 'The same Glu-Trp dipeptide is widely published under the spelling Thymogen (Deigin et al., Int J Mol Sci 2024, PMID 38732260, which discusses Thymogen as L-Glu-L-Trp; Avolio et al., Int J Mol Sci 2022, PMID 35408963, which lists Thymogen as the dipeptide Glu-Trp). A 1991 paper uses the spelling Thymagen (PMID 1659006). This page uses the catalog name Thymagen and does not treat the two spellings as different sequences. A PubChem record titled Thymogen (CID 100094) matches the EW formula already shown on this page; no CAS is stated here.';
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
        return (new Dec7)->payload()['posts'][$slug]['columns'][$field]['target_value'];
    }

    private function old(string $slug, string $field): mixed
    {
        return (new Dec7)->payload()['posts'][$slug]['columns'][$field]['old_values'][0];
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

    /** @return list<string> */
    private function warnings(): array
    {
        return array_values(array_map(
            fn ($l) => $l['message'],
            array_filter($this->logged, fn ($l) => $l['level'] === 'warning')
        ));
    }
}
