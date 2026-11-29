<?php

namespace SQLiteHub\Laravel\Console;

use Illuminate\Console\Command;
use SQLiteHub\Laravel\Platform\Platform;
use SQLiteHub\Laravel\Platform\PlatformException;

/** Base for the sqlitehub:* commands: runs against the platform API and turns its errors into a message + docs link. */
abstract class PlatformCommand extends Command
{
    abstract protected function run_(Platform $platform): int;

    public function handle(Platform $platform): int
    {
        try {
            return $this->run_($platform);
        } catch (PlatformException $e) {
            $this->error($e->errorCode === 'missing_api_key' ? $e->getMessage() : "{$e->getMessage()} ({$e->errorCode})");
            if ($e->docs) {
                $this->line($e->docs);
            }

            return self::FAILURE;
        }
    }
}
