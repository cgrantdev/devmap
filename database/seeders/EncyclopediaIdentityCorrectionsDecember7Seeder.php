<?php

namespace Database\Seeders;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\EncyclopediaPostMatch;
use App\Support\GuardedFieldWriter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Identity corrections, 7 December 2026 (2026_12_07_100000).
 *
 * Bronchogen, Chonluten, Livagen, PTD-DBM, Vesugen, and Cartalax.
 * Lookup is EncyclopediaPostMatch (one category by LOWER(TRIM(slug)),
 * one linked post). Any other status is a WARNING and that slug is skipped.
 *
 * Guard, all-or-nothing per slug (pattern of
 * EncyclopediaSemaglutideNaionNovember30Seeder):
 *   1. Each listed column is classified with GuardedFieldWriter::comparable.
 *      "target" is already current, any old_values entry is a write, anything
 *      else is drift. A null target is a real blank (PTD-DBM formula and weight).
 *   2. Any drift column: every listed column on that slug is skipped
 *      ("guard mismatch" / "entry held"). Nothing is written.
 *   3. If at least one column would be written, updated_at must still be
 *      the live UTC date re-read on 7 December 2026 (2026-10-21, the
 *      lastUpdated.iso the page shows). updated_at is not written.
 *   4. Otherwise GuardedFieldWriter::apply() per column inside one
 *      DB::transaction, then saveQuietly() if anything was updated.
 *      Timestamps stay off so lastUpdated is not bumped.
 * A second run logs "already current" and writes nothing. down() restores nothing.
 */
class EncyclopediaIdentityCorrectionsDecember7Seeder extends Seeder
{
    public const MIGRATION = '2026_12_07_100000';

    public const LABEL = '2026_12_07_100000 identity corrections';

    public const PAYLOAD_PATH = 'seeders/data/encyclopedia-field-updates/2026-12-07/identity-corrections.json';

    public const PAYLOAD_SHA256 = '6e0c918a8f72deb232a3196e380ef31ef3b6f44a100744e5b5646e480219f368';

    public const GUARD_MISMATCH = 'guard mismatch';

    public const DRIFT_PREFIX = 'column drift: ';

    public const HELD = 'entry held: another column failed its guard';

    /** @var list<string> */
    public const SLUGS = [
        'bronchogen',
        'chonluten',
        'livagen',
        'ptd-dbm',
        'vesugen',
        'cartalax',
    ];

    /** @var array<string, list<string>> */
    public const COLUMNS = [
        'bronchogen' => [
            'peptide_full_name',
            'research_title',
            'research_outline',
            'description',
            'molecular_formula',
            'molecular_weight',
            'background',
            'mechanism_of_action_intro',
            'mechanism_subsections',
            'preclinical_intro',
            'preclinical_subsections',
            'preclinical_disclaimer',
            'potential_applications_intro',
            'potential_applications',
            'potential_applications_important_context',
            'conclusion',
            'references',
            'key_points',
            'overview',
            'areas_of_research_intro',
            'areas_of_research',
            'key_effects',
            'common_use_cases',
            'how_it_works',
        ],
        'chonluten' => [
            'peptide_full_name',
            'research_title',
            'research_outline',
            'description',
            'molecular_formula',
            'molecular_weight',
            'background',
            'mechanism_of_action_intro',
            'mechanism_subsections',
            'preclinical_intro',
            'preclinical_subsections',
            'preclinical_disclaimer',
            'potential_applications_intro',
            'potential_applications',
            'potential_applications_important_context',
            'conclusion',
            'references',
            'key_points',
            'overview',
            'areas_of_research_intro',
            'areas_of_research',
            'key_effects',
            'common_use_cases',
            'how_it_works',
        ],
        'livagen' => [
            'molecular_formula',
            'molecular_weight',
            'background',
            'mechanism_of_action_intro',
            'mechanism_subsections',
            'preclinical_subsections',
            'potential_applications',
            'conclusion',
            'references',
            'key_points',
            'overview',
            'key_effects',
            'how_it_works',
        ],
        'ptd-dbm' => [
            'peptide_full_name',
            'research_title',
            'research_outline',
            'education_tag',
            'description',
            'molecular_formula',
            'molecular_weight',
            'half_life',
            'bioavailability',
            'background',
            'mechanism_of_action_intro',
            'mechanism_subsections',
            'preclinical_intro',
            'preclinical_subsections',
            'preclinical_disclaimer',
            'human_use_intro',
            'human_use_subsections',
            'regulatory_subsections',
            'regulatory_important_note',
            'potential_applications_intro',
            'potential_applications',
            'potential_applications_important_context',
            'conclusion',
            'references',
            'key_points',
            'overview',
            'areas_of_research_intro',
            'areas_of_research',
            'key_effects',
            'common_use_cases',
            'how_it_works',
        ],
        'vesugen' => [
            'description',
            'background',
            'key_points',
            'conclusion',
            'preclinical_disclaimer',
        ],
        'cartalax' => [
            'peptide_full_name',
            'description',
            'molecular_formula',
            'molecular_weight',
            'overview',
            'background',
            'mechanism_subsections',
            'preclinical_disclaimer',
            'key_points',
            'conclusion',
        ],
    ];

    /** @var array<string, string> "<slug>.<field>" => status */
    public array $results = [];

    /** @var list<string> */
    public array $lines = [];

    /** @var list<string> slugs that reached a DB transaction */
    public array $transactions = [];

    public function run(): void
    {
        $this->results = [];
        $this->lines = [];
        $this->transactions = [];

        $posts = $this->payload()['posts'] ?? null;
        if (! is_array($posts) || array_keys($posts) !== self::SLUGS || array_keys($posts) !== array_keys(self::COLUMNS)) {
            throw new RuntimeException(self::LABEL.': payload posts do not match the seeder slug list.');
        }

        $writer = new GuardedFieldWriter(self::MIGRATION, $this->command);

        foreach (self::SLUGS as $slug) {
            $fields = self::COLUMNS[$slug];
            $columns = $posts[$slug]['columns'] ?? null;
            $drift = $posts[$slug]['drift'] ?? null;
            if (! is_array($columns) || array_keys($columns) !== $fields || ! is_array($drift)) {
                throw new RuntimeException(self::LABEL.': payload spec for '.$slug.' does not match.');
            }
            foreach ($columns as $field => $spec) {
                if (! is_array($spec) || ! array_key_exists('target_value', $spec) || ! is_array($spec['old_values'] ?? null)) {
                    throw new RuntimeException(self::LABEL.': payload spec for '.$slug.'.'.$field.' is incomplete.');
                }
            }

            $match = EncyclopediaPostMatch::find($slug, $this->command, self::LABEL);
            if ($match->status !== 'ok' || ! $match->post instanceof EducationPost || ! $match->category instanceof ProductCategory) {
                foreach ($fields as $field) {
                    $writer->skip($slug, $field, 'post lookup '.$match->status);
                }

                continue;
            }

            $post = $match->post;
            $states = [];
            foreach ($columns as $field => $spec) {
                $states[$field] = $this->classify($post->getAttribute($field), $spec['target_value'], $spec['old_values']);
            }

            if (in_array('drift', $states, true)) {
                foreach ($states as $field => $state) {
                    $writer->skip($slug, $field, $state === 'drift' ? self::GUARD_MISMATCH : self::HELD);
                }

                continue;
            }

            if (in_array('old', $states, true)) {
                $drifted = $this->siblingDrift($post, $drift);
                if ($drifted !== null) {
                    foreach ($fields as $field) {
                        $writer->skip($slug, $field, self::DRIFT_PREFIX.$drifted);
                    }

                    continue;
                }
            }

            $this->transactions[] = $slug;
            DB::transaction(function () use ($writer, $slug, $columns, $post): void {
                $changed = false;
                foreach ($columns as $field => $spec) {
                    $status = $writer->apply($post, $slug, $field, $spec['target_value'], array_values($spec['old_values']));
                    $changed = $changed || $status === GuardedFieldWriter::UPDATED;
                }
                if ($changed) {
                    $post->timestamps = false;
                    $post->saveQuietly();
                }
            });
        }

        $this->results = $writer->results;
        $this->lines = $writer->lines;
    }

    /**
     * @param  list<mixed>  $oldValues
     */
    private function classify(mixed $current, mixed $target, array $oldValues): string
    {
        $now = GuardedFieldWriter::comparable($current);
        if ($now === GuardedFieldWriter::comparable($target)) {
            return 'target';
        }
        foreach ($oldValues as $old) {
            if ($now === GuardedFieldWriter::comparable($old)) {
                return 'old';
            }
        }

        return 'drift';
    }

    /**
     * First sibling column whose value is no longer one of its expected
     * live values, or null. updated_at is compared as a UTC date
     * (EducationPost lastUpdated.iso), not as a full timestamp.
     *
     * @param  array<string, array{expected: list<mixed>}>  $drift
     */
    private function siblingDrift(EducationPost $post, array $drift): ?string
    {
        foreach ($drift as $column => $spec) {
            $ok = false;
            if ($column === 'updated_at') {
                $now = $post->updated_at?->toDateString();
                foreach ($spec['expected'] ?? [] as $expected) {
                    if ($now === $expected) {
                        $ok = true;
                        break;
                    }
                }
            } else {
                $now = GuardedFieldWriter::comparable($post->getAttribute($column));
                foreach ($spec['expected'] ?? [] as $expected) {
                    if ($now === GuardedFieldWriter::comparable($expected)) {
                        $ok = true;
                        break;
                    }
                }
            }
            if (! $ok) {
                return $column;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $raw = (string) file_get_contents(database_path(self::PAYLOAD_PATH));
        if (hash('sha256', $raw) !== self::PAYLOAD_SHA256) {
            throw new RuntimeException(self::LABEL.': payload sha256 does not match the pinned value.');
        }

        return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    }
}
