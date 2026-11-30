<?php

namespace SQLiteHub\Laravel\Tests;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;
use SQLiteHub\Laravel\Hrana\HranaPdo;
use SQLiteHub\Laravel\SQLiteHubConnection;
use SQLiteHub\Laravel\SQLiteHubServiceProvider;
use SQLiteHub\Laravel\Tests\Support\FakeHranaServer;

/** Runs Laravel with the default connection on a fake SQLiteHub (the driver's HTTP client faked with FakeHranaServer). */
abstract class TestCase extends Orchestra
{
    protected FakeHranaServer $server;

    protected function getPackageProviders($app)
    {
        return [SQLiteHubServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.default', 'sqlitehub');
        $app['config']->set('database.connections.sqlitehub', $this->connectionConfig());

        // Before migrations run (they run during setUp), and never to a real host. Queries use the driver's own
        // HTTP client (SQLiteHubServiceProvider::HTTP), so that is the one faked; the app's Http facade stays strict.
        $this->server = new FakeHranaServer;
        $app->instance(SQLiteHubServiceProvider::HTTP, $http = new Factory);
        $http->preventStrayRequests();
        $http->fake(['*' => fn ($request) => ($this->server)($request)]);
        Http::preventStrayRequests();
    }

    protected function connectionConfig(): array
    {
        return [
            'driver' => 'sqlitehub',
            'endpoint' => 'libsql://orders--acme.mumbai.db.sqlitehub.test',
            'token' => 'test-token',
            'prefix' => '',
            'foreign_key_constraints' => true,
            'timeout' => 5,
        ];
    }

    protected function connection(): SQLiteHubConnection
    {
        return DB::connection();
    }

    protected function pdo(): HranaPdo
    {
        return $this->connection()->getPdo();
    }
}
