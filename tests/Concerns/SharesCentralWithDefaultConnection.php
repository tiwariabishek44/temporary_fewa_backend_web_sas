<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * In tests, both `mysql` and `central` connections point at the same physical
 * database (lak_100). They are separate PDO instances by default, so an
 * uncommitted write on one is invisible to the other — RefreshDatabase wraps
 * each connection in its own transaction, breaking cross-connection reads.
 *
 * This trait points the `central` config at the `mysql` connection, then
 * forces both names to resolve to the same Connection instance. Any setup
 * that reads `central` afterwards (model queries, controller queries during
 * HTTP tests) hits the same PDO + transaction as the default connection.
 *
 * Call from setUp() AFTER parent::setUp() so RefreshDatabase's transaction
 * setup has already run; we then collapse the two transactions into one.
 */
trait SharesCentralWithDefaultConnection
{
    protected function shareCentralWithDefaultConnection(): void
    {
        // Force config('database.connections.central') to be the same array
        // as 'mysql', so any reconnect() resolves to identical settings.
        $defaultConfig = config('database.connections.mysql');
        config(['database.connections.central' => $defaultConfig]);

        $manager = app('db');

        // Roll back and disconnect the existing central connection so its
        // separate PDO isn't holding an orphan transaction.
        try {
            $existingCentral = $manager->connection('central');
            while ($existingCentral->transactionLevel() > 0) {
                $existingCentral->rollBack();
            }
            $manager->purge('central');
        } catch (\Throwable $e) {
            // ignore
        }

        // Alias the in-memory connection map so 'central' resolves to the
        // same Connection instance as 'mysql' (same PDO, same transaction).
        $default = $manager->connection('mysql');
        $reflection = new \ReflectionClass($manager);
        $connections = $reflection->getProperty('connections');
        $connections->setAccessible(true);
        $current = $connections->getValue($manager);
        $current['central'] = $default;
        $connections->setValue($manager, $current);
    }
}
