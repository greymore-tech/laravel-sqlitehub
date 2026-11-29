<?php

namespace SQLiteHub\Laravel\Console;

use SQLiteHub\Laravel\Platform\Platform;

class TokenCommand extends PlatformCommand
{
    protected $signature = 'sqlitehub:token {database}
        {--name=laravel : A name to recognise the token by, e.g. the app or device}
        {--read-only : Reads only}
        {--days= : Expire after this many days (default: never)}
        {--write-env : Write SQLITEHUB_URL and SQLITEHUB_TOKEN into .env instead of printing them}';

    protected $description = 'Issue a connection token for a SQLiteHub database (shown once)';

    protected function run_(Platform $platform): int
    {
        $days = $this->option('days');
        if ($days !== null && (! ctype_digit((string) $days) || (int) $days < 1)) {
            $this->error('--days must be a whole number of days (1 or more).');

            return self::FAILURE;
        }
        $env = $this->laravel->environmentFilePath();
        if ($this->option('write-env') && ! is_file($env)) {
            $this->error("No .env file at {$env}.");

            return self::FAILURE;
        }

        $database = (string) $this->argument('database');
        $token = $platform->createToken($database, (string) $this->option('name'), (bool) $this->option('read-only'), $days === null ? null : (int) $days);

        if ($this->option('write-env')) {
            $values = ['SQLITEHUB_URL' => (string) $token['url'], 'SQLITEHUB_TOKEN' => (string) $token['token']];
            if (preg_match('/[\r\n]/', implode('', $values))) {
                $this->error("SQLiteHub returned a value with a line break; .env wasn't changed.");

                return self::FAILURE;
            }
            $this->writeEnv($env, $values);
            $this->info('Wrote SQLITEHUB_URL and SQLITEHUB_TOKEN to .env.');

            return self::SUCCESS;
        }
        $this->info("{$token['access']} token \"{$token['name']}\" for {$database} (shown once; store it now):");
        $this->line("SQLITEHUB_URL={$token['url']}");
        $this->line("SQLITEHUB_TOKEN={$token['token']}");

        return self::SUCCESS;
    }

    /** @param  array<string, string>  $values  Replaces each key's line, or appends it. */
    private function writeEnv(string $path, array $values): void
    {
        $content = rtrim((string) file_get_contents($path), "\n")."\n";
        foreach ($values as $key => $value) {
            $line = "{$key}={$value}";
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            // A callback, so '$1' or '\\' in a value is written as is, not read as a backreference (SEC-16)
            $content = preg_match($pattern, $content) ? (string) preg_replace_callback($pattern, fn () => $line, $content) : $content.$line."\n";
        }
        file_put_contents($path, $content);
    }
}
