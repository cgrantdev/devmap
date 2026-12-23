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
 * Dec 23 encyclopedia updates (2026_12_23_110000).
 *
 * BPC-157: replaces faqs only. key_points, regulatory_subsections,
 * regulatory_important_note and references are sibling drift guards and
 * are not written.
 *
 * orforglipron: replaces regulatory_subsections and references.
 * overview, key_points and regulatory_important_note are sibling drift
 * guards and are not written.
 *
 * tb-500, kpv, mots-c, epitalon, semax, slu-pp-332, Glemway and
 * CagriSema are not in this payload.
 *
 * Lookup: EncyclopediaPostMatch (one category by LOWER(TRIM(slug)), one
 * linked post). Mixed-case slugs match. Any other status is a WARNING and
 * the entry is skipped. No slug-only fallback.
 *
 * Guard, all-or-nothing per slug (pattern of
 * EncyclopediaGlemwayApprovalDecember18Seeder):
 *   1. Every listed column is classified with GuardedFieldWriter::comparable.
 *      "target" is already current, "old" equals a live value re-read on
 *      23 Dec 2026, anything else is "drift".
 *   2. Any "drift" column: every listed column on that slug is skipped.
 *      Nothing is written.
 *   3. If at least one column would be written, the sibling columns in
 *      payload "drift" must still equal a live 23 Dec 2026 value. They
 *      are not written. An empty expected list or string also accepts
 *      SQL NULL: the controller renders null faqs as [].
 *   4. Otherwise GuardedFieldWriter::apply() per column inside one
 *      DB::transaction, then saveQuietly() if anything was updated.
 *      Timestamps stay off so lastUpdated (updated_at) is not bumped.
 * A second run logs "already current" and writes nothing.
 *
 * Stream writes go through GuardedFieldWriter and EncyclopediaPostMatch,
 * which emit only when STDOUT/STDERR are defined.
 */
class EncyclopediaDecember23UpdatesSeeder extends Seeder
{
    public const MIGRATION = '2026_12_23_110000';

    public const LABEL = '2026_12_23_110000 encyclopedia december 23 updates';

    public const PAYLOAD_PATH = 'seeders/data/encyclopedia-field-updates/2026-12-23/dec23-updates.json';

    public const PAYLOAD_SHA256 = '4183be315b176116feb5d8685f9c8acf7e17fee80c50f9259f20206492ce2fa6';

    public const GUARD_MISMATCH = 'guard mismatch';

    public const DRIFT_PREFIX = 'column drift: ';

    public const HELD = 'entry held: another column failed its guard';

    /** @var array<string, list<string>> */
    public const COLUMNS = [
        'BPC-157' => [
            'faqs',
        ],
        'orforglipron' => [
            'regulatory_subsections',
            'references',
        ],
    ];

    /** @var array<string, list<string>> */
    public const DRIFT = [
        'BPC-157' => [
            'key_points',
            'regulatory_subsections',
            'regulatory_important_note',
            'references',
        ],
        'orforglipron' => [
            'overview',
            'key_points',
            'regulatory_important_note',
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
        if (! is_array($posts) || array_keys($posts) !== array_keys(self::COLUMNS)) {
            throw new RuntimeException(self::LABEL.': payload posts do not match the seeder column list.');
        }

        $writer = new GuardedFieldWriter(self::MIGRATION, $this->command);

        foreach (self::COLUMNS as $slug => $fields) {
            $columns = $posts[$slug]['columns'] ?? null;
            $drift = $posts[$slug]['drift'] ?? null;
            if (! is_array($columns) || array_keys($columns) !== $fields || ! is_array($drift) || array_keys($drift) !== self::DRIFT[$slug]) {
                throw new RuntimeException(self::LABEL.': payload spec for '.$slug.' does not match.');
            }
            foreach ($columns as $field => $spec) {
                if (! array_key_exists('target_value', $spec) || ! is_array($spec['old_values'] ?? null)) {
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
     * live values, or null. An empty expected list or string also accepts
     * SQL NULL (the page renders null faqs as []).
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
