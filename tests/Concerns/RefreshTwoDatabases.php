<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Drop-in replacement for Illuminate\Foundation\Testing\RefreshDatabase that
 * runs migrations against TWO connections:
 *
 *   - 'central' (DB_CENTRAL_DATABASE)  → database/migrations/
 *   - 'mysql'   (DB_DATABASE)          → database/migrations/tenant/
 *
 * Both connections are wrapped in transactions so each test gets a clean slate
 * without re-migrating between tests. Fresh migrations only run once per
 * process (gated by RefreshDatabaseState::$migrated).
 *
 * Tests should `use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;` so
 * existing `use RefreshDatabase;` class-body usage keeps working unchanged.
 *
 * Speed: both migrate:fresh calls are handed an explicit --schema-path so
 * Laravel loads the committed schema dump (database/schema/*-schema.sql) in a
 * single import instead of replaying every migration one-by-one. The dump ships
 * the migrations table pre-populated, so only migrations newer than the dump's
 * cutoff run afterwards (0 when the dump is current). Regenerate the dumps
 * whenever you add a migration — see tests/README-testing.md.
 *
 * Parallelism: under paratest (or `php artisan test --parallel`) each worker
 * exposes a unique TEST_TOKEN. applyParallelTestingDatabases() gives every
 * worker its own pair of databases (…_<token>) so concurrent processes never
 * migrate or transact against the same schema. With no token the run is serial
 * and behaviour is identical to before.
 */
trait RefreshTwoDatabases
{
    use RefreshDatabase {
        refreshTestDatabase as protected baseRefreshTestDatabase;
    }

    /**
     * Per-token databases we have already ensured exist, keyed by name, so we
     * only pay the CREATE DATABASE round-trip once per worker process.
     *
     * @var array<int, string>
     */
    protected static array $parallelDatabasesEnsured = [];

    protected function refreshTestDatabase()
    {
        // Must run on EVERY test: the application (and its config) is rebuilt
        // for each test, so the per-token database selection has to be
        // re-applied even after the one-time migration has happened.
        $this->applyParallelTestingDatabases();

        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', [
                '--database' => 'central',
                '--schema-path' => database_path('schema/central-schema.sql'),
                '--drop-views' => false,
                '--drop-types' => false,
                '--force' => true,
            ]);

            $this->artisan('migrate:fresh', [
                '--database' => 'mysql',
                '--path' => 'database/migrations/tenant',
                '--realpath' => false,
                '--schema-path' => database_path('schema/tenant-schema.sql'),
                '--drop-views' => false,
                '--drop-types' => false,
                '--force' => true,
            ]);

            RefreshDatabaseState::$migrated = true;
        }

        $this->beginDatabaseTransaction();
    }

    protected function connectionsToTransact(): array
    {
        return [null, 'central'];
    }

    /**
     * Point the tenant ('mysql') and 'central' connections at a per-worker
     * database when running in parallel. No-op for serial runs (no TEST_TOKEN),
     * so the single-process path is byte-for-byte the previous behaviour.
     */
    protected function applyParallelTestingDatabases(): void
    {
        $token = getenv('TEST_TOKEN');
        if ($token === false || $token === '') {
            $token = $_SERVER['TEST_TOKEN'] ?? $_ENV['TEST_TOKEN'] ?? '';
        }
        if ($token === '' || $token === false) {
            return;
        }

        foreach (['mysql' => 'DB_DATABASE', 'central' => 'DB_CENTRAL_DATABASE'] as $connection => $envKey) {
            // Derive the per-token name from the ORIGINAL env value (never the
            // live config) so the mapping is stable even after we mutate config
            // on the first test and the app is rebuilt on later tests.
            $base = getenv($envKey) ?: Config::get("database.connections.{$connection}.database");
            $perToken = $base.'_'.$token;

            if (! in_array($perToken, static::$parallelDatabasesEnsured, true)) {
                // The connection still points at the (existing) base database
                // here, so this CREATE DATABASE runs against a live server.
                DB::connection($connection)->statement(
                    "CREATE DATABASE IF NOT EXISTS `{$perToken}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
                );
                static::$parallelDatabasesEnsured[] = $perToken;
            }

            Config::set("database.connections.{$connection}.database", $perToken);
            DB::purge($connection);
        }
    }
}
