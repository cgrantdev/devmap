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
 * Eloralintide encyclopedia expansion, 14 December 2026 (2026_12_14_110000).
 *
 * One post: category slug Eloralintide (mixed case). Lookup is
 * EncyclopediaPostMatch (one category by LOWER(TRIM(slug)), one linked
 * post). Any other status is a WARNING and the post is skipped. No
 * slug-only fallback. human_use_* is not written and not guarded.
 *
 * Guard, all-or-nothing (pattern of EncyclopediaDec9RefreshSeeder /
 * EncyclopediaSemaglutideNaionNovember30Seeder):
 *   1. Each listed column is classified with GuardedFieldWriter::comparable.
 *      "target" is already current, any old_values entry is a write, anything
 *      else is drift.
 *   2. Any drift column: every listed column is skipped ("guard mismatch" /
 *      "entry held"). Nothing is written.
 *   3. If at least one column would be written, the sibling columns in
 *      payload "drift" must still equal a live 14 Dec 2026 value. They are
 *      not written. An empty expected list or string also accepts SQL NULL:
 *      migration 2026_11_14_100000 archives a non-allowlisted FAQ by setting
 *      education_posts.faqs to NULL, and EncyclopediaController renders that
 *      null as []. The payload's faqs expected value is the rendered [].
 *   4. Otherwise GuardedFieldWriter::apply() per column inside one
 *      DB::transaction, then saveQuietly() if anything was updated.
 *      Timestamps stay off so lastUpdated (updated_at, 19 November 2026)
 *      is not bumped.
 * A second run logs "already current" and writes nothing. down() restores
 * nothing. Stream writes go through GuardedFieldWriter and
 * EncyclopediaPostMatch, which emit only when STDOUT/STDERR are defined.
 */
class EncyclopediaEloralintideDecember14Seeder extends Seeder
{
    public const MIGRATION = '2026_12_14_110000';

    public const LABEL = '2026_12_14_110000 eloralintide expansion';

    public const SLUG = 'Eloralintide';

    public const PAYLOAD_PATH = 'seeders/data/encyclopedia-field-updates/2026-12-14/eloralintide.json';

    public const PAYLOAD_SHA256 = '024bde4c791f2a40218cce2553f5e353225d49d15112ddec00e9f97f7ff97d50';

    public const GUARD_MISMATCH = 'guard mismatch';

    public const DRIFT_PREFIX = 'column drift: ';

    public const HELD = 'entry held: another column failed its guard';

    /** @var list<string> */
    public const COLUMNS = [
        'overview',
        'background',
        'mechanism_of_action_intro',
        'mechanism_subsections',
        'preclinical_intro',
        'preclinical_subsections',
        'regulatory_subsections',
        'conclusion',
        'key_points',
        'references',
    ];

    /** @var list<string> */
    public const DRIFT = [
        'preclinical_disclaimer',
        'regulatory_important_note',
        'potential_applications_intro',
        'potential_applications',
        'areas_of_research',
        'faqs',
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
        if (! is_array($posts) || array_keys($posts) !== [self::SLUG]) {
            throw new RuntimeException(self::LABEL.': payload posts do not match the seeder slug list.');
        }

        $writer = new GuardedFieldWriter(self::MIGRATION, $this->command);
        $slug = self::SLUG;
        $fields = self::COLUMNS;
        $columns = $posts[$slug]['columns'] ?? null;
        $drift = $posts[$slug]['drift'] ?? null;
        if (! is_array($columns) || array_keys($columns) !== $fields || ! is_array($drift) || array_keys($drift) !== self::DRIFT) {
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
            $this->results = $writer->results;
            $this->lines = $writer->lines;

            return;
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
            $this->results = $writer->results;
            $this->lines = $writer->lines;

            return;
        }

        if (in_array('old', $states, true)) {
            $drifted = $this->siblingDrift($post, $drift);
            if ($drifted !== null) {
                foreach ($fields as $field) {
                    $writer->skip($slug, $field, self::DRIFT_PREFIX.$drifted);
                }
                $this->results = $writer->results;
                $this->lines = $writer->lines;

                return;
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
     * live values, or null. An empty expected list or string also accepts
     * SQL NULL (faqs after 2026_11_14_100000; the page renders that as []).
     *
     * @param  array<string, array{expected: list<mixed>}>  $drift
     */
    private function siblingDrift(EducationPost $post, array $drift): ?string
    {
        foreach ($drift as $column => $spec) {
            $now = GuardedFieldWriter::comparable($post->getAttribute($column));
            $ok = false;
            foreach ($spec['expected'] ?? [] as $expected) {
                $want = GuardedFieldWriter::comparable($expected);
                if ($now === $want || ($now === null && ($want === '' || $want === []))) {
                    $ok = true;
                    break;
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
