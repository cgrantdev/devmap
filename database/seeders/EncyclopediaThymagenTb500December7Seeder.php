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
 * Thymagen alias note and one TB-500 FAQ, 7 December 2026 (2026_12_07_110000).
 *
 * Thymagen: peptide_full_name, background (alias paragraph appended),
 * and references (two existing items kept, two verified items appended).
 * TB-500 (mixed-case category slug): faqs only. The live three FAQs are
 * kept and one Frag 17-23 item is appended. No 503A, WADA, or other
 * international regulatory line is added.
 *
 * Lookup is EncyclopediaPostMatch (LOWER(TRIM(slug))). Guard is
 * all-or-nothing per slug, same as EncyclopediaIdentityCorrectionsDecember7Seeder.
 * updated_at must still be 2026-10-21 for Thymagen and 2026-11-19 for
 * TB-500 (UTC dates, the lastUpdated.iso the page shows). It is not written.
 * Timestamps stay off. A second run logs "already current" and writes nothing.
 */
class EncyclopediaThymagenTb500December7Seeder extends Seeder
{
    public const MIGRATION = '2026_12_07_110000';

    public const LABEL = '2026_12_07_110000 thymagen tb-500';

    public const PAYLOAD_PATH = 'seeders/data/encyclopedia-field-updates/2026-12-07/thymagen-tb500.json';

    public const PAYLOAD_SHA256 = '3d110db838174acd9d1d497d80dc08a273b8d7bcd9f9c96dbd90485854d4350a';

    public const GUARD_MISMATCH = 'guard mismatch';

    public const DRIFT_PREFIX = 'column drift: ';

    public const HELD = 'entry held: another column failed its guard';

    /** @var list<string> */
    public const SLUGS = [
        'thymagen',
        'TB-500',
    ];

    /** @var array<string, list<string>> */
    public const COLUMNS = [
        'thymagen' => [
            'peptide_full_name',
            'background',
            'references',
        ],
        'TB-500' => [
            'faqs',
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
     * updated_at is compared as a UTC date (lastUpdated.iso).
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
