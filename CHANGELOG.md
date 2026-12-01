# Changelog

## 0.3.3 (1 Dec 2026)

- Works with Guzzle 8 as well as 7 (`guzzlehttp/guzzle: ^7.8|^8.0`). Laravel 13 apps that had moved to Guzzle 8 couldn't install the driver. No code changes; the full suite and the real-sqld tests pass on Guzzle 8. Found installing it in the StakCMS deployer.

## 0.3.2 (30 Nov 2026)

- Queries go through the driver's own HTTP client (`SQLiteHubServiceProvider::HTTP`) instead of the app's. An app's `Http::fake()` or `Http::preventStrayRequests()` in its tests no longer intercepts its database traffic, and tools that record the app's outgoing requests (Telescope, Pulse, `Http::globalMiddleware`) no longer log every query. The platform API client (`Platform`, artisan commands) still uses the app's client, so apps can keep faking it. Found running StakCMS's test suite on libSQL server.

## 0.3.1 (30 Nov 2026)

- Package description and keywords mention vector search, so it shows up in Packagist searches for it. No code changes.

## 0.3.0 (30 Nov 2026)

- Vector search on libSQL's native vectors. Laravel's `$table->vector('embedding', 1536)`, `$table->vectorIndex()`, `dropVectorIndex()`, `whereVectorSimilarTo()`, `whereVectorDistanceLessThan()`, `selectVectorDistance()` and `orderByVectorDistance()` now work on SQLiteHub connections (cosine distance).
- `whereVectorNearest($column, $vector, $limit)`: the nearest rows from the vector index, fast on large tables.
- `SQLiteHub\Laravel\Casts\AsVector` Eloquent cast and `SQLiteHub\Laravel\Vector`: vectors are stored as 32-bit floats.
- composer.json requires `illuminate/contracts`, which the cast uses.

## 0.2.4 (29 Nov 2026)

- `sqlitehub:token --write-env` writes values exactly as returned (a `$1` or `\` in a value is no longer treated as a pattern reference) and refuses a value containing a line break instead of adding a line to `.env`.
- `sqlitehub:export` creates the `.sql` file readable by its owner only (0600): it holds the whole database.
- The API key is marked as a sensitive parameter, so it's hidden in stack traces.

## 0.2.3 (29 Nov 2026)

- CI only: the test matrix pins every `illuminate/*` package the driver requires (and keeps them in `require`). 0.2.1 and 0.2.2 showed failing checks on GitHub because CI moved them to `require-dev`, which the new dependency test rightly flagged; the published code was not affected. No code changes.

## 0.2.2 (29 Nov 2026)

- Docs only: how versions, updates, support and security reports work (README, "Releases and support"). No code changes.

## 0.2.1 (29 Nov 2026)

- composer.json requires `illuminate/console` and `illuminate/filesystem`, which the package uses (Laravel apps already had them through `laravel/framework`; a bare `composer require` didn't). A test now checks every Illuminate component used in `src/` is required.

## 0.2.0 (29 Nov 2026)

- Artisan commands for the SQLiteHub platform API (`SQLITEHUB_API_KEY`): `sqlitehub:databases`, `sqlitehub:create`, `sqlitehub:token` (`--write-env` writes `SQLITEHUB_URL`/`SQLITEHUB_TOKEN` into `.env`), `sqlitehub:export`, `sqlitehub:restore` (a copy at a point in time) and `sqlitehub:delete`.
- `SQLiteHub\Laravel\Platform\Platform`: the same calls from app code (e.g. a database per tenant at sign-up); errors as `PlatformException` with the API's code and docs link.
- Published on Packagist: `composer require greymore/laravel-sqlitehub`.

## 0.1.2 (27 Nov 2026)

- Docs: install from the GitHub repository (the driver isn't published on Packagist).

## 0.1.1 (25 Nov 2026)

- `transaction_mode` (DEFERRED / IMMEDIATE / EXCLUSIVE) is honoured on every PHP version; Laravel itself sends a plain BEGIN before PHP 8.4.
- Tests pass on PHP 8.2 and 8.3 and on Laravel 12 (verified against sqld); 0.1.0's suite assumed PHP 8.4 and Laravel 13.

## 0.1.0 (25 Nov 2026)

First release. Laravel database driver for SQLiteHub over HTTPS (Hrana 3 over HTTP), pure PHP: query builder, Eloquent, migrations and Schema builder, transactions with savepoints, unique-constraint exceptions, read-only tokens. Tested against sqld v0.24.33.
