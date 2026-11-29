<?php

namespace SQLiteHub\Laravel;

use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;
use SQLiteHub\Laravel\Platform\Platform;

/**
 * Registers the "sqlitehub" database driver (and "libsql", the driver
 * Laravel derives from a 'url' => 'libsql://…' config), the platform API
 * client and the sqlitehub:* artisan commands.
 */
class SQLiteHubServiceProvider extends ServiceProvider
{
    public const DRIVERS = ['sqlitehub', 'libsql'];

    public const COMMANDS = [
        Console\DatabasesCommand::class, Console\CreateCommand::class, Console\TokenCommand::class,
        Console\ExportCommand::class, Console\RestoreCommand::class, Console\DeleteCommand::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/sqlitehub.php', 'sqlitehub');
        $this->app->bind(Platform::class, fn ($app) => new Platform(
            $app->make(Factory::class), rtrim((string) config('sqlitehub.api_url'), '/'), config('sqlitehub.api_key'),
        ));

        $this->callAfterResolving('db', function (DatabaseManager $db) {
            foreach (self::DRIVERS as $driver) {
                $db->extend($driver, fn (array $config, string $name) => SQLiteHubConnection::fromConfig(
                    $config, $name, fn () => $this->app->make(Factory::class),
                ));
            }
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands(self::COMMANDS);
            $this->publishes([__DIR__.'/../config/sqlitehub.php' => config_path('sqlitehub.php')], 'sqlitehub-config');
        }
    }
}
