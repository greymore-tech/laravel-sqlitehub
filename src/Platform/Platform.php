<?php

namespace SQLiteHub\Laravel\Platform;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * The SQLiteHub platform API (https://sqlitehub.in/docs/api) with an API key: create and delete databases, issue
 * connection tokens, export, restore a copy. Use it from app code, e.g. a database per tenant at sign-up:
 *
 *     $db = app(Platform::class)->createDatabase("tenant-{$team->id}");
 *     $token = app(Platform::class)->createToken($db['name'], 'app')['token'];
 *
 * Every method throws PlatformException on an API error, a missing key or a network failure.
 */
class Platform
{
    public function __construct(private readonly Factory $http, private readonly string $url, #[\SensitiveParameter] private readonly ?string $key) {}

    /** @return list<array<string, mixed>> */
    public function databases(): array
    {
        return $this->send('get', 'databases')['data'];
    }

    /** @return array<string, mixed> */
    public function database(string $name): array
    {
        return $this->send('get', 'databases/'.rawurlencode($name));
    }

    /** @return array<string, mixed> The new database, with its url */
    public function createDatabase(string $name, ?string $region = null): array
    {
        return $this->send('post', 'databases', array_filter(['name' => $name, 'region' => $region]));
    }

    /** @return array<string, mixed> The deleted database, with purge_after (restorable until then) */
    public function deleteDatabase(string $name): array
    {
        return $this->send('delete', 'databases/'.rawurlencode($name));
    }

    /** @return array<string, mixed> The token (shown once), its id and the database url */
    public function createToken(string $database, string $name, bool $readOnly = false, ?int $days = null): array
    {
        return $this->send('post', 'databases/'.rawurlencode($database).'/tokens', array_filter([
            'name' => $name, 'access' => $readOnly ? 'read-only' : 'read-write', 'expires_in_days' => $days,
        ]));
    }

    /** @return array<string, mixed> The new database restored from $database as it was at $at (ISO 8601; null = now) */
    public function restoreCopy(string $database, string $copy, ?string $at = null): array
    {
        return $this->send('post', 'databases/'.rawurlencode($database).'/copies', array_filter(['name' => $copy, 'at' => $at]));
    }

    /** Streams the database as an SQL dump into $path; returns its size in bytes. Writes nothing if the API refuses. */
    public function export(string $database, string $path): int
    {
        $response = $this->call(fn (PendingRequest $r) => $r->withOptions(['stream' => true])->get('databases/'.rawurlencode($database).'/export'));
        $body = $response->toPsrResponse()->getBody();
        $out = fopen($path, 'wb');
        chmod($path, 0600); // a whole database: its owner only (SEC-16)
        $bytes = 0;
        while (! $body->eof()) {
            $bytes += (int) fwrite($out, $body->read(1 << 20));
        }
        fclose($out);

        return $bytes;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data = []): array
    {
        return (array) $this->call(fn (PendingRequest $r) => $method === 'get' ? $r->get($path) : $r->{$method}($path, $data))->json();
    }

    /** @param  callable(PendingRequest): Response  $request */
    private function call(callable $request): Response
    {
        if (! $this->key) {
            throw new PlatformException('missing_api_key', 'Set SQLITEHUB_API_KEY in .env: an API key from the SQLiteHub console (Settings -> API keys).');
        }
        try {
            $response = $request($this->http->baseUrl($this->url)->withToken($this->key)->acceptJson()->timeout(120));
        } catch (ConnectionException $e) {
            throw new PlatformException('connection_failed', "Could not reach SQLiteHub at {$this->url}: {$e->getMessage()}");
        }
        if ($response->failed()) {
            $error = $response->json('error');
            throw is_array($error)
                ? new PlatformException((string) $error['code'], (string) $error['message'], $response->status(), $error['docs'] ?? null)
                : new PlatformException('http_'.$response->status(), "SQLiteHub answered HTTP {$response->status()}.", $response->status());
        }

        return $response;
    }
}
