<?php

namespace SQLiteHub\Laravel;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;
use SQLiteHub\Laravel\Platform\Platform;
use SQLiteHub\Laravel\Query\NearestVectors;

/**
 * Registers the "sqlitehub" database driver (and "libsql", the driver
 * Laravel derives from a 'url' => 'libsql://…' config), the platform API
 * client, the sqlitehub:* artisan commands and whereVectorNearest().
 */
class SQLiteHubServiceProvider extends ServiceProvider
{
    public const DRIVERS = ['sqlitehub', 'libsql'];

    /**
     * The HTTP client queries go through: the driver's own, built without the app's event dispatcher, so an app's
     * Http::fake() or preventStrayRequests() can't swallow its database traffic and tools that record the app's
     * outgoing requests (Telescope, Pulse) don't log every query. The platform API (Platform) uses the app's client.
     */
    public const HTTP = 'sqlitehub.http';

    public const COMMANDS = [
        Console\DatabasesCommand::class, Console\CreateCommand::class, Console\TokenCommand::class,
        Console\ExportCommand::class, Console\RestoreCommand::class, Console\DeleteCommand::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/sqlitehub.php', 'sqlitehub');
        $this->app->singletonIf(self::HTTP, fn () => new Factory);
        $this->app->bind(Platform::class, fn ($app) => new Platform(
            $app->make(Factory::class), rtrim((string) config('sqlitehub.api_url'), '/'), config('sqlitehub.api_key'),
        ));

        Builder::macro('whereVectorNearest', NearestVectors::macro());

        $this->callAfterResolving('db', function (DatabaseManager $db) {
            foreach (self::DRIVERS as $driver) {
                $db->extend($driver, fn (array $config, string $name) => SQLiteHubConnection::fromConfig(
                    $config, $name, fn () => $this->app->make(self::HTTP),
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
