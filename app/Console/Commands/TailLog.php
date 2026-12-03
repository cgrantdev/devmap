<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class TailLog extends Command
{
    protected $signature = 'tail-log {--lines=100} {--file=laravel : laravel or vendor-syncs}';
    protected $description = 'Dump the last N lines of laravel.log or vendor-syncs.log.';

    // The logs this command may read. The name comes from the admin
    // console, so only these names ever become a path. vendor-syncs.log
    // holds the output of the daily vendor sync commands (routes/console.php).
    private const FILES = ['laravel', 'vendor-syncs'];

    public function handle(): int
    {
        $name = (string) $this->option('file');
        if (!in_array($name, self::FILES, true)) {
            $this->error('Unknown log. Use one of: ' . implode(', ', self::FILES) . '.');
            return self::FAILURE;
        }

        $path = storage_path("logs/{$name}.log");
        if (!is_file($path)) {
            $this->warn("No {$name}.log found.");
            return self::SUCCESS;
        }
        $lines = (int) $this->option('lines') ?: 100;
        $cmd = sprintf('tail -n %d %s', $lines, escapeshellarg($path));
        $output = @shell_exec($cmd) ?: '';
        $this->line($output);
        return self::SUCCESS;
    }
}
