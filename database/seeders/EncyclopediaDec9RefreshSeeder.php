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
 * Encyclopedia regulatory refresh, 9 December 2026 (2026_12_09_110000).
 *
 * Appends regulatory subsections and references on six category posts:
 * retatrutide, survodutide, mazdutide, semaglutide, tirzepatide, and
 * BPC-157. Existing subsection and reference entries are not edited.
 * regulatory_important_note is a sibling drift guard and is not written.
 *
 * Lookup: EncyclopediaPostMatch (one category by LOWER(TRIM(slug)), one
 * linked post). Mixed-case slugs (Survodutide, Mazdutide, BPC-157) match.
 * Any other status is a WARNING and the entry is skipped. No slug-only
 * fallback.
 *
 * Guard, all-or-nothing per slug (pattern of
 * EncyclopediaSemaglutideNaionNovember30Seeder):
 *   1. regulatory_subsections and references are classified together with
 *      GuardedFieldWriter::comparable. "target" is already current, "old"
 *      equals the live value re-read on 9 Dec 2026, anything else is
 *      "drift".
 *   2. Any "drift" column: both columns are skipped. Nothing is written.
 *   3. If at least one column would be written, regulatory_important_note
 *      must still equal the live 9 Dec 2026 value. It is not written.
 *   4. Otherwise GuardedFieldWriter::apply() per column inside one
 *      DB::transaction, then saveQuietly() if anything was updated.
 *      Timestamps stay off so lastUpdated (updated_at) is not bumped.
 * A second run logs "already current" and writes nothing.
 */
class EncyclopediaDec9RefreshSeeder extends Seeder
{
    public const MIGRATION = '2026_12_09_110000';

    public const LABEL = '2026_12_09_110000 encyclopedia dec9 refresh';

    public const PAYLOAD_PATH = 'seeders/data/encyclopedia-field-updates/2026-12-09/dec9-refresh.json';

    public const PAYLOAD_SHA256 = '3a2ad13251a56cbb0d7d7f4b9c5d0c5c901fc4de587a179090bc9c99f2a9b764';

    public const GUARD_MISMATCH = 'guard mismatch';

    public const DRIFT_PREFIX = 'column drift: ';

    public const HELD = 'entry held: another column failed its guard';

    /** @var array<string, list<string>> */
    public const COLUMNS = [
        'retatrutide' => ['regulatory_subsections', 'references'],
        'survodutide' => ['regulatory_subsections', 'references'],
        'mazdutide' => ['regulatory_subsections', 'references'],
        'semaglutide' => ['regulatory_subsections', 'references'],
        'tirzepatide' => ['regulatory_subsections', 'references'],
        'BPC-157' => ['regulatory_subsections', 'references'],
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
            if (! is_array($columns) || array_keys($columns) !== $fields || ! is_array($drift)) {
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
     * live values, or null.
     *
     * @param  array<string, array{expected: list<mixed>}>  $drift
     */
    private function siblingDrift(EducationPost $post, array $drift): ?string
    {
        foreach ($drift as $column => $spec) {
            $now = GuardedFieldWriter::comparable($post->getAttribute($column));
            $ok = false;
            foreach ($spec['expected'] ?? [] as $expected) {
                if ($now === GuardedFieldWriter::comparable($expected)) {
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
