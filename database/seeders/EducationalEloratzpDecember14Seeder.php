<?php

namespace Database\Seeders;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use App\Support\SimpleMarkdown;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;
use ReflectionMethod;

/**
 * 14 Dec 2026 publish of the new blog
 * eloratzp-eloralintide-plus-tirzepatide-what-is-published (Gap Hunter
 * brief A; Page Author slot 220000, after the 210000 refresh).
 *
 * Guarded publish: the slug is matched by LOWER(TRIM(slug)). No row: the
 * page is published through syncOnly for this one slug and logged
 * "updated". One row whose slug matches exactly and whose content already
 * equals the current render: logged "already current" and not written.
 * Anything else (an existing row with other content, a slug form that
 * differs, duplicate slugs) logs a guard-mismatch WARNING and nothing is
 * written. A second run writes nothing. No other row is read or written.
 */
class EducationalEloratzpDecember14Seeder extends Seeder
{
    public const MIGRATION = '2026_12_14_220000';

    public const SLUG = 'eloratzp-eloralintide-plus-tirzepatide-what-is-published';

    /** @var array<string, string> */
    public array $results = [];

    /** @var list<string> */
    public array $lines = [];

    public function run(): void
    {
        $this->results = [];
        $this->lines = [];
        $key = 'blog:'.self::SLUG.'.content';
        $rows = Blog::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])
            ->orderBy('id')
            ->get();

        if ($rows->count() === 0) {
            EducationalContentPublisher::syncOnly([self::SLUG]);
            $this->info($key, GuardedFieldWriter::UPDATED);

            return;
        }
        if ($rows->count() > 1) {
            $this->warn($key, 'duplicate slugs');

            return;
        }
        $row = $rows->first();
        if ((string) $row->getAttribute('slug') !== self::SLUG) {
            $this->warn($key, 'slug form');

            return;
        }
        if ((string) $row->getAttribute('content') === $this->render()) {
            $this->info($key, GuardedFieldWriter::ALREADY);

            return;
        }
        $this->warn($key, 'existing row with other content');
    }

    public function render(): string
    {
        $catalog = (new ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        foreach (is_array($catalog) ? $catalog : [] as $page) {
            if (($page['slug'] ?? null) === self::SLUG) {
                $markdown = (string) file_get_contents(resource_path('content/educational/'.$page['file']));

                return SimpleMarkdown::toHtml(EducationalContentPublisher::prepare($markdown));
            }
        }

        throw new \RuntimeException(self::MIGRATION.': catalog has no page for '.self::SLUG);
    }

    private function info(string $key, string $status): void
    {
        $line = self::MIGRATION.' '.$key.': '.$status;
        $this->results[$key] = $status;
        $this->lines[] = $line;
        Log::info($line);
        $this->command?->info($line);
    }

    private function warn(string $key, string $reason): void
    {
        $line = self::MIGRATION.' '.$key.': '.GuardedFieldWriter::MISMATCH.' ('.$reason.')';
        $this->results[$key] = GuardedFieldWriter::MISMATCH;
        $this->lines[] = $line;
        Log::warning($line, ['reason' => $reason]);
        $this->command?->error($line);
    }
}
