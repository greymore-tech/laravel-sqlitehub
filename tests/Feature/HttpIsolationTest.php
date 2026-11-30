<?php

namespace SQLiteHub\Laravel\Tests\Feature;

use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use SQLiteHub\Laravel\Tests\TestCase;

/**
 * Queries go through the driver's own HTTP client, not the app's: an app's Http::fake() or preventStrayRequests()
 * in its tests must not swallow its database traffic, and tools that record the app's outgoing requests (Telescope,
 * Pulse, Http::globalMiddleware) must not see every query, or its connection token.
 * The platform API client (Platform, artisan commands) stays on the app's client, so apps can fake it.
 */
class HttpIsolationTest extends TestCase
{
    public function test_an_apps_http_fakes_do_not_reach_its_database(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);   // as an app's own tests often do
        Http::preventStrayRequests();

        DB::statement('create table notes (id integer primary key, body text)');
        DB::table('notes')->insert(['body' => 'hello']);

        $this->assertSame('hello', DB::table('notes')->value('body'));
        Http::assertNothingSent();
    }

    public function test_queries_do_not_fire_the_apps_http_client_events(): void
    {
        Event::fake([RequestSending::class, ResponseReceived::class]);

        DB::select('select 1');

        Event::assertNotDispatched(RequestSending::class);
        Event::assertNotDispatched(ResponseReceived::class);
    }
}
