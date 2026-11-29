<?php

namespace SQLiteHub\Laravel\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;
use SQLiteHub\Laravel\Platform\Platform;
use SQLiteHub\Laravel\Platform\PlatformException;
use SQLiteHub\Laravel\SQLiteHubServiceProvider;

/**
 * The artisan commands (and the Platform client behind them) that manage SQLiteHub databases and tokens from a
 * Laravel app, through the platform API with an API key. Every request is faked.
 */
class PlatformCommandsTest extends Orchestra
{
    private const API = 'https://app.sqlitehub.test/api/v1';

    private string $dir;

    protected function getPackageProviders($app)
    {
        return [SQLiteHubServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('sqlitehub.api_url', self::API.'/');
        $app['config']->set('sqlitehub.api_key', 'sqh_test');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->dir = sys_get_temp_dir().'/sqlitehub-commands-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        Carbon::setTestNow('2026-11-29 10:15:00');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/{,.}*', GLOB_BRACE) ?: [] as $file) {
            is_file($file) && unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function database(string $name = 'orders', string $region = 'mumbai'): array
    {
        return ['name' => $name, 'region' => $region, 'url' => "libsql://{$name}--acme.{$region}.db.sqlitehub.in", 'status' => 'active', 'size_bytes' => 8192];
    }

    public function test_the_default_api_url_and_key_come_from_the_environment(): void
    {
        $config = require __DIR__.'/../../config/sqlitehub.php';

        $this->assertSame('https://app.sqlitehub.in/api/v1', $config['api_url']);
        $this->assertArrayHasKey('api_key', $config);
    }

    public function test_create_makes_a_database_and_prints_its_url(): void
    {
        Http::fake([self::API.'/databases' => Http::response($this->database('tenant-acme'), 201)]);

        $this->artisan('sqlitehub:create', ['name' => 'tenant-acme', '--region' => 'mumbai'])
            ->expectsOutput('Created tenant-acme in mumbai: libsql://tenant-acme--acme.mumbai.db.sqlitehub.in')
            ->expectsOutput('Next: php artisan sqlitehub:token tenant-acme')
            ->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API.'/databases'
            && $r->header('Authorization') === ['Bearer sqh_test'] && $r->data() === ['name' => 'tenant-acme', 'region' => 'mumbai']);
    }

    public function test_without_region_the_organizations_default_is_used(): void
    {
        Http::fake([self::API.'/databases' => Http::response($this->database(), 201)]);

        $this->artisan('sqlitehub:create', ['name' => 'orders'])->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->data() === ['name' => 'orders']);
    }

    public function test_without_an_api_key_nothing_is_sent(): void
    {
        config()->set('sqlitehub.api_key', null);

        $this->artisan('sqlitehub:databases')
            ->expectsOutput('Set SQLITEHUB_API_KEY in .env: an API key from the SQLiteHub console (Settings -> API keys).')
            ->assertFailed();
        Http::assertNothingSent();
    }

    public function test_api_errors_show_the_message_and_its_docs_link(): void
    {
        Http::fake([self::API.'/databases' => Http::response(['error' => [
            'code' => 'database_name_taken', 'message' => "A database named 'orders' already exists.", 'docs' => 'https://sqlitehub.in/docs/errors#database_name_taken',
        ]], 409)]);

        $this->artisan('sqlitehub:create', ['name' => 'orders'])
            ->expectsOutput("A database named 'orders' already exists. (database_name_taken)")
            ->expectsOutput('https://sqlitehub.in/docs/errors#database_name_taken')
            ->assertFailed();
    }

    public function test_an_error_without_a_json_body_or_a_network_failure_is_still_explained(): void
    {
        Http::fake([self::API.'/databases' => Http::response('<html>Bad gateway</html>', 502)]);
        $this->artisan('sqlitehub:databases')->expectsOutput('SQLiteHub answered HTTP 502. (http_502)')->assertFailed();

        Http::fake([self::API.'/*' => fn () => throw new ConnectionException('cURL error 6: Could not resolve host')]);
        $this->artisan('sqlitehub:databases')
            ->expectsOutput('Could not reach SQLiteHub at '.self::API.': cURL error 6: Could not resolve host (connection_failed)')
            ->assertFailed();
    }

    public function test_databases_lists_them(): void
    {
        Http::fake([self::API.'/databases' => Http::response(['data' => [
            ['size_bytes' => 512] + $this->database('tiny'), $this->database(), ['size_bytes' => 3 * 1024 ** 3] + $this->database('stock', 'iowa'),
        ]])]);

        $this->artisan('sqlitehub:databases')
            ->expectsTable(['Name', 'Region', 'Status', 'Size', 'URL'], [
                ['tiny', 'mumbai', 'active', '512 B', 'libsql://tiny--acme.mumbai.db.sqlitehub.in'],
                ['orders', 'mumbai', 'active', '8 KB', 'libsql://orders--acme.mumbai.db.sqlitehub.in'],
                ['stock', 'iowa', 'active', '3 GB', 'libsql://stock--acme.iowa.db.sqlitehub.in'],
            ])
            ->assertSuccessful();
    }

    public function test_databases_says_when_there_are_none(): void
    {
        Http::fake([self::API.'/databases' => Http::response(['data' => []])]);

        $this->artisan('sqlitehub:databases')->expectsOutput('No databases yet: php artisan sqlitehub:create <name>')->assertSuccessful();
    }

    public function test_token_issues_one_and_shows_it_once(): void
    {
        Http::fake([self::API.'/databases/orders/tokens' => Http::response(['id' => 7, 'name' => 'pos-12', 'access' => 'read-only', 'token' => 'eyJ.token', 'url' => 'libsql://orders--acme.mumbai.db.sqlitehub.in'], 201)]);

        $this->artisan('sqlitehub:token', ['database' => 'orders', '--name' => 'pos-12', '--read-only' => true, '--days' => '90'])
            ->expectsOutput('read-only token "pos-12" for orders (shown once; store it now):')
            ->expectsOutput('SQLITEHUB_URL=libsql://orders--acme.mumbai.db.sqlitehub.in')
            ->expectsOutput('SQLITEHUB_TOKEN=eyJ.token')
            ->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->data() === ['name' => 'pos-12', 'access' => 'read-only', 'expires_in_days' => 90]);
    }

    public function test_token_with_env_writes_the_url_and_token_into_dot_env(): void
    {
        $this->app->useEnvironmentPath($this->dir);
        file_put_contents($this->dir.'/.env', "APP_NAME=Shop\nSQLITEHUB_TOKEN=old\n");
        Http::fake([self::API.'/databases/orders/tokens' => Http::response(['id' => 8, 'name' => 'laravel', 'access' => 'read-write', 'token' => 'eyJ.new', 'url' => 'libsql://orders--acme.mumbai.db.sqlitehub.in'], 201)]);

        $this->artisan('sqlitehub:token', ['database' => 'orders', '--write-env' => true])
            ->expectsOutput('Wrote SQLITEHUB_URL and SQLITEHUB_TOKEN to .env.')
            ->doesntExpectOutput('SQLITEHUB_TOKEN=eyJ.new')
            ->assertSuccessful();

        $this->assertSame("APP_NAME=Shop\nSQLITEHUB_TOKEN=eyJ.new\nSQLITEHUB_URL=libsql://orders--acme.mumbai.db.sqlitehub.in\n", file_get_contents($this->dir.'/.env'));
        Http::assertSent(fn (Request $r) => $r->data() === ['name' => 'laravel', 'access' => 'read-write']);
    }

    /** SEC-16 (29 Nov 2026): values are written literally; one that could add or change a line is refused. */
    public function test_write_env_writes_values_literally_and_refuses_line_breaks(): void
    {
        $this->app->useEnvironmentPath($this->dir);
        file_put_contents($this->dir.'/.env', "SQLITEHUB_TOKEN=old\n");
        Http::fake([self::API.'/databases/orders/tokens' => Http::response(['id' => 8, 'name' => 'laravel', 'access' => 'read-write', 'token' => 'a$1b\\2', 'url' => 'libsql://orders--acme.mumbai.db.sqlitehub.in'], 201)]);

        $this->artisan('sqlitehub:token', ['database' => 'orders', '--write-env' => true])->assertSuccessful();
        $this->assertSame("SQLITEHUB_TOKEN=a\$1b\\2\nSQLITEHUB_URL=libsql://orders--acme.mumbai.db.sqlitehub.in\n", file_get_contents($this->dir.'/.env'));

        Http::fake([self::API.'/databases/stock/tokens' => Http::response(['id' => 9, 'name' => 'laravel', 'access' => 'read-write', 'token' => "x\nAPP_DEBUG=true", 'url' => 'libsql://stock--acme.mumbai.db.sqlitehub.in'], 201)]);
        $this->artisan('sqlitehub:token', ['database' => 'stock', '--write-env' => true])
            ->expectsOutput("SQLiteHub returned a value with a line break; .env wasn't changed.")
            ->assertFailed();
        $this->assertStringNotContainsString('APP_DEBUG', (string) file_get_contents($this->dir.'/.env'));
    }

    public function test_token_with_env_needs_a_dot_env_file(): void
    {
        $this->app->useEnvironmentPath($this->dir);
        Http::fake();

        $this->artisan('sqlitehub:token', ['database' => 'orders', '--write-env' => true])
            ->expectsOutput("No .env file at {$this->dir}/.env.")
            ->assertFailed();
        Http::assertNothingSent();
    }

    public function test_token_days_must_be_a_positive_number(): void
    {
        Http::fake();

        $this->artisan('sqlitehub:token', ['database' => 'orders', '--days' => 'soon'])
            ->expectsOutput('--days must be a whole number of days (1 or more).')
            ->assertFailed();
        Http::assertNothingSent();
    }

    public function test_export_downloads_the_sql_dump(): void
    {
        Http::fake([self::API.'/databases/orders/export' => Http::response("CREATE TABLE orders(id);\nINSERT INTO orders VALUES(1);\n", 200, ['Content-Type' => 'application/sql'])]);

        $this->artisan('sqlitehub:export', ['database' => 'orders', '--path' => $this->dir.'/orders.sql'])
            ->expectsOutput("Saved orders to {$this->dir}/orders.sql (55 bytes).")
            ->assertSuccessful();

        $this->assertSame("CREATE TABLE orders(id);\nINSERT INTO orders VALUES(1);\n", file_get_contents($this->dir.'/orders.sql'));
        // A whole database: readable by its owner only (SEC-16)
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->dir.'/orders.sql')), -4));
    }

    public function test_export_defaults_to_storage_and_leaves_no_file_on_failure(): void
    {
        $this->app->useStoragePath($this->dir);
        Http::fake([self::API.'/databases/orders/export' => Http::response('BEGIN;', 200)]);

        $this->artisan('sqlitehub:export', ['database' => 'orders'])
            ->expectsOutput("Saved orders to {$this->dir}/app/sqlitehub/orders-20261129-1015.sql (6 bytes).")
            ->assertSuccessful();

        Http::fake([self::API.'/databases/stock/export' => Http::response(['error' => ['code' => 'database_not_readable', 'message' => 'The database is blocked.']], 409)]);
        $this->artisan('sqlitehub:export', ['database' => 'stock', '--path' => $this->dir.'/stock.sql'])
            ->expectsOutput('The database is blocked. (database_not_readable)')
            ->assertFailed();
        $this->assertFileDoesNotExist($this->dir.'/stock.sql');
        @unlink($this->dir.'/app/sqlitehub/orders-20261129-1015.sql');
        @rmdir($this->dir.'/app/sqlitehub');
        @rmdir($this->dir.'/app');
    }

    public function test_restore_makes_a_copy_as_it_was_at_a_moment(): void
    {
        Http::fake([self::API.'/databases/orders/copies' => Http::response($this->database('orders-before-import'), 201)]);

        $this->artisan('sqlitehub:restore', ['database' => 'orders', 'copy' => 'orders-before-import', '--at' => '2026-11-29T09:00:00Z'])
            ->expectsOutput('Restored orders as it was at 2026-11-29T09:00:00Z into orders-before-import: libsql://orders-before-import--acme.mumbai.db.sqlitehub.in')
            ->assertSuccessful();
        Http::assertSent(fn (Request $r) => $r->data() === ['name' => 'orders-before-import', 'at' => '2026-11-29T09:00:00Z']);

        $this->artisan('sqlitehub:restore', ['database' => 'orders', 'copy' => 'orders-before-import'])
            ->expectsOutput('Restored orders as it is now into orders-before-import: libsql://orders-before-import--acme.mumbai.db.sqlitehub.in')
            ->assertSuccessful();
        Http::assertSent(fn (Request $r) => $r->data() === ['name' => 'orders-before-import']);
    }

    public function test_delete_asks_for_the_name_unless_forced(): void
    {
        Http::fake([self::API.'/databases/orders' => Http::response($this->database() + ['deleted_at' => '2026-11-29T10:15:00Z', 'purge_after' => '2026-12-06T10:15:00Z'])]);

        $this->artisan('sqlitehub:delete', ['name' => 'orders'])
            ->expectsQuestion('Reads and writes stop at once and its tokens are revoked. Type orders to delete it', 'order')
            ->expectsOutput('Not deleted.')
            ->assertFailed();
        Http::assertNothingSent();

        $this->artisan('sqlitehub:delete', ['name' => 'orders'])
            ->expectsQuestion('Reads and writes stop at once and its tokens are revoked. Type orders to delete it', 'orders')
            ->expectsOutput('Deleted orders. It can be restored from the console until 2026-12-06T10:15:00Z.')
            ->assertSuccessful();

        $this->artisan('sqlitehub:delete', ['name' => 'orders', '--force' => true])->assertSuccessful();
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::API.'/databases/orders');
    }

    public function test_the_platform_client_can_be_used_from_app_code(): void
    {
        Http::fake([
            self::API.'/databases/tenant-acme' => Http::response($this->database('tenant-acme')),
            self::API.'/databases' => Http::response($this->database('tenant-acme'), 201),
        ]);
        $platform = $this->app->make(Platform::class);

        $this->assertSame('libsql://tenant-acme--acme.mumbai.db.sqlitehub.in', $platform->createDatabase('tenant-acme')['url']);
        $this->assertSame('active', $platform->database('tenant-acme')['status']);
    }

    public function test_platform_errors_carry_the_code_status_and_docs_link(): void
    {
        Http::fake([self::API.'/databases/missing' => Http::response(['error' => ['code' => 'database_not_found', 'message' => 'No such database.', 'docs' => 'https://sqlitehub.in/docs/errors#database_not_found']], 404)]);

        try {
            $this->app->make(Platform::class)->database('missing');
            $this->fail('expected a PlatformException');
        } catch (PlatformException $e) {
            $this->assertSame(['database_not_found', 404, 'No such database.', 'https://sqlitehub.in/docs/errors#database_not_found'], [$e->errorCode, $e->status, $e->getMessage(), $e->docs]);
        }
    }
}
