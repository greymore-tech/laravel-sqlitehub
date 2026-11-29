<?php

namespace SQLiteHub\Laravel\Console;

use SQLiteHub\Laravel\Platform\Platform;

class RestoreCommand extends PlatformCommand
{
    protected $signature = 'sqlitehub:restore {database} {copy : Name of the new database} {--at= : The moment to restore, ISO 8601 (default: now), within your plan\'s restore window}';

    protected $description = 'Restore a copy of a SQLiteHub database as it was at a point in time (the original is untouched)';

    protected function run_(Platform $platform): int
    {
        $at = $this->option('at') ?: null;
        $copy = $platform->restoreCopy((string) $this->argument('database'), (string) $this->argument('copy'), $at);
        $when = $at ? "as it was at {$at}" : 'as it is now';
        $this->info("Restored {$this->argument('database')} {$when} into {$copy['name']}: {$copy['url']}");

        return self::SUCCESS;
    }
}
