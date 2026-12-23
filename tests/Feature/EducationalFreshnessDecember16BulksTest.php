<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use App\Support\SimpleMarkdown;
use Database\Seeders\EducationalFreshnessDecember16BulksSeeder as Dec16;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 2026_12_16_200000 freshness update of the legality guide: a dated section
 * on FDA's 15 Dec 2026 proposed rule on the 503A Bulks List (91 FR 82916),
 * with a two-group status table.
 *
 * tests/fixtures/dec16-legality-ndaa-render.json holds the publisher render
 * of the guide after 2026_12_14_200000 (main 10cb61a3 or later, here 3c10f0e8, plus the Dec 14 NDAA
 * update with the QA fixes, sha 8537ff05..452f). It is the only accepted old state for the row.
 */
class EducationalFreshnessDecember16BulksTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_16_200000_guides_fda_503a_bulks_proposed_rule_december_16.php';

    private const LEGALITY = 'peptide-legality-fda-ruo-compounding';

    private const OLD_SHA = '8537ff058a4022bdf4d994eb967a36fb4f491ed37f54997e94bd1d9a0142452f';

    /** Rendered words and read time after this update. */
    private const WORDS = 11027;

    private const READ_TIME = '48 Min Read';

    private const SECTION = <<<'MD'
## Update, 15 December 2026: FDA proposed rule on the 503A Bulks List (comments open)

**As of 16 December 2026.** On 15 December 2026 FDA published a **proposed rule** to amend the 503A Bulks List at 21 CFR 216.23: 91 FR 82916, Docket No. FDA-2018-N-4845, FR Doc. 2026-25439 [12a]. It is **not a final rule**, and the codified list does not change unless FDA publishes one. The notice states: “Either electronic or written comments on the proposed rule must be submitted by February 16, 2027” [12a] [12b].

- **What FDA proposes.** The notice says the rule “would add two substances to the 503A Bulks List, remove two substances, not include seventeen others, and make a technical amendment” [12a]. The two proposed additions are melatonin and oxitriptan (5-HTP). The two proposed removals are Brilliant Blue G and cantharidin.
- **The seventeen.** FDA writes: “FDA proposes that 17 other substances that we have evaluated not be included on the list” [12a]. They are listed in the table below. Thymosin alpha-1 is a different peptide from TB-500, which is a thymosin β4 fragment.
- **Separate from the HHS policy.** The proposed rule is an FDA rulemaking, separate from HHS’s 503A enforcement-discretion policy (October draft FR Doc. 2026-22192 [12c]; final policy notice FR Doc. 2026-26219, scheduled for publication 23 December 2026 [14a]), and it names none of the six peptides from the October draft’s Appendix A.
- **What it is not.** A proposal is not a final decision, not permission to compound, and not FDA approval of any product.

### Status at a glance (updated 23 December 2026; not usage guidance)

Six peptides listed in the October 2026 HHS draft (Appendix A; final policy notice FR Doc. 2026-26219 scheduled for publication 23 December 2026—check HHS’s policy PDF for the final covered list [14a]):

| Substance | Status |
| --- | --- |
| BPC-157 | Listed in October draft; check final HHS list; not on Bulks List. |
| Epitalon | Listed in October draft; check final HHS list; not on Bulks List. |
| KPV | Listed in October draft; check final HHS list; not on Bulks List. |
| MOTS-c | Listed in October draft; check final HHS list; not on Bulks List. |
| Semax | Listed in October draft; check final HHS list; not on Bulks List. |
| TB-500 | Listed in October draft; check final HHS list; not on Bulks List. |

Substances FDA proposes not to include on the 503A Bulks List, as printed in the Federal Register (comments open until 16 February 2027) [12a]:

| Substance | Status |
| --- | --- |
| Ammonium tetrathiomolybdate (ATTM) | Proposed: not to be included |
| AOD-9604-related bulk drug substances (AOD-9604 (free base) and AOD-9604 acetate) | Proposed: not to be included |
| Choline chloride | Proposed: not to be included |
| CJC-1295-related bulk drug substances (CJC-1295 (free base), CJC-1295 acetate, CJC-1295 with drug affinity complex (DAC) (free base), CJC-1295 DAC acetate, and CJC-1295 DAC trifluoroacetate (TFA)) | Proposed: not to be included |
| Enclomiphene citrate | Proposed: not to be included |
| Ibutamoren mesylate | Proposed: not to be included |
| Ipamorelin-related bulk drug substances (ipamorelin (free base) and ipamorelin acetate) | Proposed: not to be included |
| Kisspeptin-10 | Proposed: not to be included |
| L-theanine | Proposed: not to be included |
| Thymosin alpha-1 (Ta1)-related bulk drug substances (thymosin alpha-1 (free base) and thymosin alpha-1 acetate) | Proposed: not to be included |

No substance appears in both tables. FDA counts each listed form as a separate substance.
MD;

    private const OLD_SENTENCE = 'The codified 503A Bulks List does not name them, and no proposed rule to add them has appeared in the Federal Register.';

    private const NEW_SENTENCE = 'The codified 503A Bulks List does not name BPC-157 or TB-500, and as of **16 December 2026** no proposed rule to add BPC-157 or TB-500 has appeared in the Federal Register. FDA’s 15 December 2026 proposed rule on the Bulks List does not name either (see the dated update below).';

    private const OLD_ROW = '| July 2026 PCAC recommendations | **Advisory only.** No proposed rule has been published. |';

    private const NEW_ROW = '| July 2026 PCAC recommendations | **Advisory only.** No proposed rule to add BPC-157 or TB-500 has been published. |';

    private const ADDED_ROW = '| FDA proposed rule on the 503A Bulks List (FR Doc. 2026-25439) | **Proposed; not final.** Published 15 December 2026. Comments due 16 February 2027. Names none of the six HHS-policy peptides. | Federal Register, 91 FR 82916 |';

    private const PENDING_HEADING = '### Pending vs in force (updated 23 December 2026)';

    private const SOURCES = [
        '12a. Food and Drug Administration, HHS, “Amendments to the Final Rule Regarding the List of Bulk Drug Substances That Can Be Used To Compound Drug Products in Accordance With Section 503A of the Federal Food, Drug, and Cosmetic Act,” proposed rule, 91 FR 82916–82955 (15 December 2026), FR Doc. 2026-25439, Docket No. FDA-2018-N-4845, RIN 0910-AI70: [federalregister.gov](https://www.federalregister.gov/documents/2026/12/15/2026-25439/amendments-to-the-final-rule-regarding-the-list-of-bulk-drug-substances-that-can-be-used-to-compound) ; PDF: [govinfo.gov](https://www.govinfo.gov/content/pkg/FR-2026-12-15/pdf/2026-25439.pdf)',
        '12b. Regulations.gov, comment page for the proposed rule (FDA-2018-N-4845-1375): [regulations.gov](https://www.regulations.gov/commenton/FDA-2018-N-4845-1375)',
        '12c. Federal Register, documents on Docket No. HHS-OASH-2026-0496 (one document as of 16 December 2026): [federalregister.gov](https://www.federalregister.gov/dockets/HHS-OASH-2026-0496)',
    ];

    /** The Federal Register's own list (91 FR 82916, summary of major provisions), verbatim. */
    private const FR_LIST = 'FDA proposes that 17 other substances that we have evaluated not be included on the list: ammonium tetrathiomolybdate (ATTM), AOD-9604-related bulk drug substances (AOD-9604 (free base) and AOD-9604 acetate), choline chloride, CJC-1295-related bulk drug substances (CJC-1295 (free base), CJC-1295 acetate, CJC-1295 with drug affinity complex (DAC) (free base), CJC-1295 DAC acetate, and CJC-1295 DAC trifluoroacetate (TFA)), enclomiphene citrate, ibutamoren mesylate, ipamorelin-related bulk drug substances (ipamorelin (free base) and ipamorelin acetate), kisspeptin-10, L-theanine, and thymosin alpha-1 (Ta1)-related bulk drug substances (thymosin alpha-1 (free base) and thymosin alpha-1 acetate).';

    /** Table rows for the seventeen, with the number of forms FDA counts in each. */
    private const NOT_INCLUDED = [
        'Ammonium tetrathiomolybdate (ATTM)' => 1,
        'AOD-9604-related bulk drug substances (AOD-9604 (free base) and AOD-9604 acetate)' => 2,
        'Choline chloride' => 1,
        'CJC-1295-related bulk drug substances (CJC-1295 (free base), CJC-1295 acetate, CJC-1295 with drug affinity complex (DAC) (free base), CJC-1295 DAC acetate, and CJC-1295 DAC trifluoroacetate (TFA))' => 5,
        'Enclomiphene citrate' => 1,
        'Ibutamoren mesylate' => 1,
        'Ipamorelin-related bulk drug substances (ipamorelin (free base) and ipamorelin acetate)' => 2,
        'Kisspeptin-10' => 1,
        'L-theanine' => 1,
        'Thymosin alpha-1 (Ta1)-related bulk drug substances (thymosin alpha-1 (free base) and thymosin alpha-1 acetate)' => 2,
    ];

    /** The six peptides in Appendix A of the HHS draft policy, as the guide names them. */
    private const HHS_SIX = ['BPC-157', 'Epitalon', 'KPV', 'MOTS-c', 'Semax', 'TB-500'];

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

    public function test_migration_slot_and_old_render_hash_are_pinned(): void
    {
        // 200000 is Page Author's slot for 16 Dec; the glob is narrowed to this exact slot.
        $files = glob(database_path('migrations/2026_12_16_200000*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalFreshnessDecember16BulksSeeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_16_200000', Dec16::MIGRATION);
        $this->assertSame([self::LEGALITY], array_keys(Dec16::PAGES));
        $this->assertSame([self::OLD_SHA => '44 Min Read'], Dec16::PAGES[self::LEGALITY]['old']);

        $entry = $this->fixture();
        $sha = hash('sha256', $entry['html']);
        $this->assertSame(self::OLD_SHA, $sha);
        $this->assertSame($entry['sha256'], $sha);
        $this->assertSame('44 Min Read', $entry['read_time']);
        $this->assertNotSame($sha, hash('sha256', (new Dec16)->render(self::LEGALITY)));
    }

    public function test_live_state_row_is_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant();
        $id = $this->row(self::LEGALITY)->id;

        $seeder = new Dec16;
        $seeder->run();

        $key = $this->key();
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec16::MIGRATION.' '.$key.': updated'));
        $row = $this->row(self::LEGALITY);
        $this->assertSame($id, $row->id);
        $this->assertSame((new Dec16)->render(self::LEGALITY), $row->content);
        $this->assertSame(self::READ_TIME, $row->reading_time);
        $this->assertSame(collect($this->catalog())->firstWhere('slug', self::LEGALITY)['faq'], $row->seo_schema[0] ?? null);

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec16;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec16::MIGRATION.' '.$key.': already current'));
    }

    public function test_a_tampered_row_is_skipped_and_nothing_is_written(): void
    {
        $this->plant();
        $row = $this->row(self::LEGALITY);
        $row->forceFill(['content' => $row->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row(self::LEGALITY)->getAttributes();
        $this->logged = [];

        $seeder = new Dec16;
        $seeder->run();

        $after = $this->row(self::LEGALITY)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('44 Min Read', $after['reading_time']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key()]);
        $this->assertTrue($this->hasLog('warning', Dec16::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
    }

    public function test_an_admin_edit_outside_content_skips_the_row(): void
    {
        $this->plant();
        $this->row(self::LEGALITY)->forceFill(['seo_page_title' => 'ADMIN-SEO'])->saveQuietly();
        $before = $this->row(self::LEGALITY)->getAttributes();

        $seeder = new Dec16;
        $seeder->run();

        $after = $this->row(self::LEGALITY)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec16::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_page_title)'));
    }

    public function test_column_comparison_ignores_key_order_but_not_values_or_list_order(): void
    {
        $normalize = new ReflectionMethod(Dec16::class, 'normalize');
        $seeder = new Dec16;
        $a = $normalize->invoke($seeder, ['b' => 1, 'a' => ['y' => 2, 'x' => [3, 1]]]);
        $b = $normalize->invoke($seeder, ['a' => ['x' => [3, 1], 'y' => 2], 'b' => 1]);
        $c = $normalize->invoke($seeder, ['a' => ['x' => [1, 3], 'y' => 2], 'b' => 1]);
        $this->assertSame(json_encode($a), json_encode($b));
        $this->assertNotSame(json_encode($a), json_encode($c));
        $this->assertSame('x', $normalize->invoke($seeder, 'x'));
        $this->assertNull($normalize->invoke($seeder, null));
    }

    public function test_a_reordered_seo_schema_does_not_trip_the_guard(): void
    {
        $this->plant();
        $row = $this->row(self::LEGALITY);
        $schema = $row->seo_schema;
        $schema[0] = array_reverse($schema[0], true);
        $row->forceFill(['seo_schema' => $schema])->saveQuietly();

        $seeder = new Dec16;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key()]);
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant();
        $this->duplicate('educational_guides', self::LEGALITY);
        $before = DB::table('educational_guides')->where('slug', self::LEGALITY)->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray();

        $seeder = new Dec16;
        $seeder->run();

        $this->assertEquals($before, DB::table('educational_guides')->where('slug', self::LEGALITY)->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', Dec16::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));

        DB::table('educational_guides')->where('slug', self::LEGALITY.' ')->delete();
        EducationalGuide::where('slug', self::LEGALITY)->delete();
        $this->logged = [];
        (new Dec16)->run();
        $this->assertTrue($this->hasLog('warning', Dec16::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (missing row)'));
        $this->assertSame(0, EducationalGuide::where('slug', self::LEGALITY)->count());
    }

    public function test_unlisted_guides_blogs_and_encyclopedia_entries_are_untouched(): void
    {
        $this->plant();
        $guides = DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec16::PAGES))->orderBy('id')->get()->toArray();
        $blogs = DB::table('blogs')->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec16)->run();

        $this->assertEquals($guides, DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec16::PAGES))->orderBy('id')->get()->toArray());
        $this->assertEquals($blogs, DB::table('blogs')->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/EducationalFreshnessDecember16BulksSeeder.php')));
    }

    public function test_title_and_seo_columns_are_not_part_of_this_update(): void
    {
        $this->plant();
        $cols = ['title', 'description', 'seo_page_title', 'seo_description', 'seo_og_title', 'seo_og_description', 'seo_og_image', 'tag', 'status', 'published_at'];
        $before = $this->row(self::LEGALITY)->only($cols);

        (new Dec16)->run();

        $this->assertEquals($before, $this->row(self::LEGALITY)->only($cols));
        $entry = collect($this->catalog())->firstWhere('slug', self::LEGALITY);
        $this->assertSame('Are Research Peptides Legal? FDA, RUO & Compounding Explained', $entry['h1']);
        $this->assertSame('Are Research Peptides Legal? FDA & RUO Basics', $entry['seo_title']);
        $this->assertSame('Educational explainer: FDA approval vs 503A compounding vs RUO, plus the draft HHS interim peptide enforcement-discretion policy of October 2026.', $entry['seo_description']);
        $this->assertSame(self::READ_TIME, $entry['read_time']);
    }

    public function test_word_count_and_read_time_match_the_16_dec_pin(): void
    {
        $markdown = $this->markdown();
        $count = $this->renderedWordCount($markdown);
        $this->assertSame(self::WORDS, $count);
        $this->assertSame(self::READ_TIME, ((int) ceil($count / 230)).' Min Read');
        // The guide is 174 words under the 48 Min Read line (10810 words); a longer edit must re-pin the catalog.
        $this->assertLessThanOrEqual(11040, $count);
    }

    public function test_faq_is_unchanged_and_matches_the_publisher_and_json_ld(): void
    {
        $markdown = $this->markdown();
        $entry = collect($this->catalog())->firstWhere('slug', self::LEGALITY);
        $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
        $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
        preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
        $pairs = array_map(fn ($x) => [$x[1], $x[2]], $m);
        $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
        $this->assertSame($schema, $pairs);
        $this->assertCount(7, $entry['faq']['mainEntity']);
        // The FAQ does not mention the proposed rule, and its "still pending" line stays true: the rule is proposed, not final.
        foreach (['proposed rule', '82916', '2026-25439', 'FDA-2018-N-4845', 'melatonin', 'kisspeptin', 'seventeen'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $faq, $needle);
        }
        $this->assertSame(1, substr_count($faq, 'FDA rulemaking on the Bulks List is still pending.'));
    }

    public function test_the_section_sentence_rows_and_sources_are_in_place_and_nothing_else_moved(): void
    {
        $markdown = $this->markdown();
        $this->assertSame(1, substr_count($markdown, "\n".self::SECTION."\n\n## Update, October–November 2026: draft interim enforcement-discretion policy (comment period closed)\n"));
        $short = strpos($markdown, "\n## The short version\n");
        $at = strpos($markdown, self::SECTION);
        $october = strpos($markdown, "\n## Update, October–November 2026:");
        $this->assertTrue($short < $at && $at < $october);

        // Short-version item 6 now speaks only for BPC-157 and TB-500.
        $this->assertSame(0, substr_count($markdown, self::OLD_SENTENCE));
        $this->assertSame(1, substr_count($markdown, "\n6. As of **29 October 2026**, peptides reviewed at the **July 2026 PCAC** meeting (including BPC-157 and TB-500) **had not been added to the 503A Bulks List by FDA rulemaking**. ".self::NEW_SENTENCE.' Treat any “now legal to compound” claim'));

        // Pending vs in force: one row narrowed, one row added after the HHS notice row.
        $this->assertSame(1, substr_count($markdown, "\n".self::PENDING_HEADING."\n"));
        $this->assertSame(0, substr_count($markdown, self::OLD_ROW));
        $this->assertSame(1, substr_count($markdown, "\n".self::NEW_ROW.' FDA PCAC meeting page; HHS policy, Appendix B; Federal Register |'."\n"));
        $this->assertSame(1, substr_count($markdown, "\n".self::ADDED_ROW."\n| PSM citizen petition (Docket No. FDA-2026-P-13366) |"));
        $this->assertTrue(strpos($markdown, '| HHS enforcement-discretion policy (FR Doc. 2026-22192; 2026-26219) |') < strpos($markdown, self::ADDED_ROW));

        // Sources: a dated group after the 14 Dec group and before the disclaimer.
        $group = "\nAdded 16 December 2026 (checked 16 December 2026):\n\n".implode("\n\n", self::SOURCES)."\n\nAdded 18 December 2026 (checked 18 December 2026):\n";
        $this->assertSame(1, substr_count($markdown, $group));
        $this->assertTrue(strpos($markdown, "\nAdded 14 December 2026 (checked 14 December 2026):\n") < strpos($markdown, $group));
        $this->assertSame(['12a', '12b', '12c'], array_map(fn ($s) => explode('. ', $s, 2)[0], self::SOURCES));
        foreach (self::SOURCES as $source) {
            $this->assertSame(1, preg_match('/\[(federalregister\.gov|regulations\.gov)\]\(https:\/\//', $source), $source);
        }
        preg_match_all('/\[(12[a-c])\]/', self::SECTION, $refs);
        $this->assertSame(['12a', '12b', '12c'], array_values(array_unique($refs[1])));

        // The Dec 14 NDAA bullet and the held China lines are untouched.
        $this->assertSame(1, substr_count($markdown, '- **Update, 14 December 2026: H.R. 11244, a second House NDAA bill (not law).**'));
        $this->assertSame(1, substr_count($markdown, '## Outside the U.S.: China import and export rules (1 December 2026)'));
    }

    public function test_the_status_table_matches_the_federal_register_and_hhs_lists(): void
    {
        $markdown = $this->markdown();
        // The seventeen: every row is printed in the Federal Register list, and the forms add up to 17.
        $this->assertSame(17, array_sum(self::NOT_INCLUDED));
        foreach (array_keys(self::NOT_INCLUDED) as $name) {
            $this->assertSame(1, substr_count(self::SECTION, "\n| ".$name.' | Proposed: not to be included |'), $name);
            $this->assertStringContainsString(lcfirst($name) === $name ? $name : (str_starts_with($name, 'AOD') || str_starts_with($name, 'CJC') || str_starts_with($name, 'L-') ? $name : lcfirst($name)), self::FR_LIST, $name);
        }
        $this->assertSame(10, substr_count(self::SECTION, '| Proposed: not to be included |'));
        $this->assertStringContainsString('comments open until 16 February 2027', self::SECTION);
        $this->assertStringContainsString('“Either electronic or written comments on the proposed rule must be submitted by February 16, 2027”', self::SECTION);

        // The six: named as in the guide's Appendix A line, and none of them is in the Federal Register list.
        $this->assertSame(1, substr_count($markdown, 'Appendix A lists six: BPC-157, epitalon, KPV, MOTS-c, semax, and TB-500.'));
        foreach (self::HHS_SIX as $name) {
            $this->assertSame(1, substr_count(self::SECTION, "\n| ".$name.' | Listed in October draft; check final HHS list; not on Bulks List. |'), $name);
            $this->assertStringNotContainsStringIgnoringCase($name, self::FR_LIST, $name);
        }
        $this->assertSame(6, substr_count(self::SECTION, '| Listed in October draft; check final HHS list; not on Bulks List. |'));
        $this->assertStringContainsString('No substance appears in both tables.', self::SECTION);
    }

    public function test_the_new_text_passes_the_content_gates(): void
    {
        // The NEW_ROW label "July 2026 PCAC recommendations" is existing text; only its changed cell is gated.
        $new = self::SECTION."\n".self::NEW_SENTENCE."\n".substr(self::NEW_ROW, (int) strpos(self::NEW_ROW, '**Advisory only.**'))."\n".self::ADDED_ROW."\n".implode("\n", self::SOURCES);
        $forbidden = [
            'grey market', 'gray market', 'grey-market', 'gray-market', 'verified', 'best ', 'better', 'superior', 'winner', 'safe to', 'recommend',
            'price', 'coupon', 'discount', ' buy', 'order now', 'checkout',
            'reconstitut', 'inject yourself', 'you should', 'dose of', 'dosage of', 'dosing',
            'china', 'chinese', 'enforcement action', 'warning letter',
            '/workspace/',
        ];
        foreach ($forbidden as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $new, $needle);
        }
        $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $new);
        $this->assertDoesNotMatchRegularExpression('/%|percent/i', $new);
        // No routes or dosage forms in the section or table.
        $this->assertDoesNotMatchRegularExpression('/\b(oral|subcutaneous|intramuscular|injectable|injection|topical|intranasal)\b/i', $new);
        // No seller, clinic, compounder or lab is named.
        $this->assertDoesNotMatchRegularExpression('/\b(Inc|LLC|Ltd|Pharmacy|Clinic|Labs?)\b/', $new);
        // Roles: FDA proposes the rule; the HHS Office of the Secretary issued the draft policy.
        $this->assertStringContainsString('FDA published a **proposed rule**', self::SECTION);
        $this->assertStringContainsString('HHS’s 503A enforcement-discretion policy', self::SECTION);
        // The whole guide keeps the existing no-percent rule (URL-encoded %20 inside links excluded, as in the 7 Dec and 30 Nov gates).
        $this->assertDoesNotMatchRegularExpression('/%|percent/i', (string) preg_replace('~https?://\S+~', '', $this->markdown()));
    }

    public function test_rendered_guide_passes_the_content_gates(): void
    {
        $this->plant();
        (new Dec16)->run();
        $this->get('/guides/'.self::LEGALITY)->assertOk()->assertSee(self::READ_TIME);
        $html = html_entity_decode((string) $this->row(self::LEGALITY)->content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('Update, 15 December 2026: FDA proposed rule on the 503A Bulks List (comments open)', $html);
        $this->assertStringContainsString('Proposed: not to be included', $html);
        $this->assertStringContainsString('https://www.federalregister.gov/documents/2026/12/15/2026-25439/', $html);
        $this->assertStringContainsString('https://www.regulations.gov/commenton/FDA-2018-N-4845-1375', $html);
        $this->assertStringContainsString('<table', $html);
        // The warning-letter recipients stay out of the page this update writes.
        foreach (['U2lhdm9zaA==', 'RHJCcmFpblJY', 'ZHJicmFpbnJ4'] as $b) {
            $this->assertStringNotContainsStringIgnoringCase(base64_decode($b), $html);
        }
    }

    private function markdown(): string
    {
        return (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
    }

    /** @return array{html: string, read_time: string, sha256: string} */
    private function fixture(): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/dec16-legality-ndaa-render.json')), true);
        $this->assertIsArray($decoded);
        $this->assertSame([self::LEGALITY], array_keys($decoded));

        return $decoded[self::LEGALITY];
    }

    private function plant(): void
    {
        $entry = $this->fixture();
        $this->row(self::LEGALITY)->forceFill([
            'content' => $entry['html'],
            'reading_time' => $entry['read_time'],
        ])->saveQuietly();
    }

    /** @return list<array<string, mixed>> */
    private function catalog(): array
    {
        return (new ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
    }

    private function row(string $slug): EducationalGuide
    {
        return EducationalGuide::query()->where('slug', $slug)->firstOrFail();
    }

    private function key(): string
    {
        return 'guide:'.self::LEGALITY.'.content';
    }

    private function snapshot(): string
    {
        $row = $this->row(self::LEGALITY);

        return $row->content.'|'.$row->reading_time.'|'.json_encode($row->seo_schema);
    }

    private function duplicate(string $table, string $slug): void
    {
        $row = (array) DB::table($table)->where('slug', $slug)->first();
        unset($row['id']);
        $row['slug'] = $slug.' ';
        DB::table($table)->insert($row);
    }

    private function renderedWordCount(string $markdown): int
    {
        $html = SimpleMarkdown::toHtml($markdown);
        $text = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $html) ?? $html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match_all('/\S+/', $text);
    }

    private function hasLog(string $level, string $message): bool
    {
        foreach ($this->logged as $entry) {
            if ($entry['level'] === $level && $entry['message'] === $message) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function warnings(): array
    {
        return array_values(array_map(
            fn ($entry) => $entry['message'],
            array_filter($this->logged, fn ($entry) => $entry['level'] === 'warning')
        ));
    }
}
