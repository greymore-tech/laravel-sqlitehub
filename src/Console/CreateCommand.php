<?php

namespace SQLiteHub\Laravel\Console;

use SQLiteHub\Laravel\Platform\Platform;

class CreateCommand extends PlatformCommand
{
    protected $signature = 'sqlitehub:create {name : Lowercase letters, digits and hyphens} {--region= : mumbai or iowa (default: your organization\'s)}';

    protected $description = 'Create a SQLiteHub database';

    protected function run_(Platform $platform): int
    {
        $db = $platform->createDatabase((string) $this->argument('name'), $this->option('region') ?: null);
        $this->info("Created {$db['name']} in {$db['region']}: {$db['url']}");
        $this->line("Next: php artisan sqlitehub:token {$db['name']}");

        return self::SUCCESS;
    }
}
