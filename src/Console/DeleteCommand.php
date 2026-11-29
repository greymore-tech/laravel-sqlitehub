<?php

namespace SQLiteHub\Laravel\Console;

use SQLiteHub\Laravel\Platform\Platform;

class DeleteCommand extends PlatformCommand
{
    protected $signature = 'sqlitehub:delete {name} {--force : Don\'t ask (for scripts)}';

    protected $description = 'Delete a SQLiteHub database (restorable from the console for 7 days)';

    protected function run_(Platform $platform): int
    {
        $name = (string) $this->argument('name');
        if (! $this->option('force')
            && $this->ask("Reads and writes stop at once and its tokens are revoked. Type {$name} to delete it") !== $name) {
            $this->warn('Not deleted.');

            return self::FAILURE;
        }
        $db = $platform->deleteDatabase($name);
        $this->info("Deleted {$name}. It can be restored from the console until {$db['purge_after']}.");

        return self::SUCCESS;
    }
}
