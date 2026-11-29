<?php

namespace SQLiteHub\Laravel\Console;

use SQLiteHub\Laravel\Platform\Platform;

class ExportCommand extends PlatformCommand
{
    protected $signature = 'sqlitehub:export {database} {--path= : Where to save it (default: storage/app/sqlitehub/<database>-<date>.sql)}';

    protected $description = 'Download a SQLiteHub database as an .sql file (your own copy; SQLiteHub backs up every 10 seconds anyway)';

    protected function run_(Platform $platform): int
    {
        $database = (string) $this->argument('database');
        $path = $this->option('path') ?: storage_path('app/sqlitehub/'.$database.'-'.now()->format('Ymd-Hi').'.sql');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        $bytes = $platform->export($database, $path);
        $this->info("Saved {$database} to {$path} ({$bytes} bytes).");

        return self::SUCCESS;
    }
}
