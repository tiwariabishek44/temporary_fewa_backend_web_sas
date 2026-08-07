<?php

namespace Tests\Feature\I18n;

/**
 * Safety net for the i18n test suite.
 *
 * The tracked `phpunit.xml` (intentionally left at origin) points DB env at the
 * shared dev databases `lak_100` / `lak_101`. These tests use migrate:fresh and
 * MUST NOT run against those. Run them with the isolated DBs via an env prefix:
 *
 *   DB_DATABASE=fewaoms_test_i18n_tenant DB_CENTRAL_DATABASE=fewaoms_test_i18n \
 *     php artisan test tests/Feature/I18n/
 *
 * Why an env prefix and not `.env.testing`: (1) phpunit.xml `<env>` overrides
 * `.env.testing` for these keys (phpunit sets them before the framework loads),
 * so `.env.testing` would be ignored; (2) a `.env.testing` file is loaded by
 * Laravel INSTEAD of `.env`, so it would also have to duplicate APP_KEY and
 * every other secret or the broader suite breaks. An env prefix set before
 * phpunit runs wins over `<env>` (force=false) and leaves `.env` intact.
 *
 * This trait aborts BEFORE parent::setUp() (i.e. before RefreshDatabase's
 * migrate:fresh) if the configured DBs are not the isolated ones, so a stray
 * `php artisan test` can never wipe shared data.
 */
trait RequiresIsolatedI18nDatabase
{
    /** @var array<int, string> */
    private array $allowedI18nTestDatabases = [
        'fewaoms_test_i18n',
        'fewaoms_test_i18n_tenant',
    ];

    protected function guardIsolatedI18nDatabase(): void
    {
        // Read straight from the process environment: this runs before the
        // Laravel app (and config()) exist.
        $central = getenv('DB_CENTRAL_DATABASE') ?: ($_ENV['DB_CENTRAL_DATABASE'] ?? '');
        $tenant = getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? '');

        foreach (['DB_CENTRAL_DATABASE' => $central, 'DB_DATABASE' => $tenant] as $name => $db) {
            if (! in_array($db, $this->allowedI18nTestDatabases, true)) {
                $this->fail(sprintf(
                    "Refusing to run i18n tests: %s='%s' is not an isolated test DB. ".
                    'Run with: DB_DATABASE=fewaoms_test_i18n_tenant '.
                    'DB_CENTRAL_DATABASE=fewaoms_test_i18n php artisan test tests/Feature/I18n/',
                    $name,
                    $db,
                ));
            }
        }
    }
}
