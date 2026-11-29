<?php

namespace SQLiteHub\Laravel\Console;

use SQLiteHub\Laravel\Platform\Platform;

class DatabasesCommand extends PlatformCommand
{
    protected $signature = 'sqlitehub:databases';

    protected $description = 'List your SQLiteHub databases';

    protected function run_(Platform $platform): int
    {
        $databases = $platform->databases();
        if ($databases === []) {
            $this->info('No databases yet: php artisan sqlitehub:create <name>');

            return self::SUCCESS;
        }
        $this->table(['Name', 'Region', 'Status', 'Size', 'URL'], array_map(fn (array $d) => [
            $d['name'], $d['region'], $d['status'], self::size((int) $d['size_bytes']), $d['url'],
        ], $databases));

        return self::SUCCESS;
    }

    /** 8192 -> "8 KB" (plain PHP: Laravel's Number helpers need the intl extension). */
    private static function size(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        for ($n = $bytes; $n >= 1024 && $i < count($units) - 1; $i++) {
            $n /= 1024;
        }

        return round($n).' '.$units[$i];
    }
}
