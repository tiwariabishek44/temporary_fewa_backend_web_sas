# Tenant schema dump

This directory holds `tenant-schema.sql` — a collapsed snapshot of every
tenant migration in `database/migrations/tenant/`. New tenants load this
dump (~1-2 s) instead of running 170+ sequential migrations (~5-10 min).

Loaded by `App\Jobs\ProvisionTenantJob::stepMigrate` for any tenant DB
whose `migrations` table is empty. After loading, `tenants:migrate`
still runs to apply any migrations newer than the dump (self-healing
for drift).

## When to regenerate

Whenever you add or modify a file under `database/migrations/tenant/`.

```bash
php artisan tenants:dump-schema
git add database/schema/tenant-schema.sql
git commit -m "chore(schema): refresh tenant schema dump"
```

CI fails the PR if a migration is added without regenerating the dump
(see `.github/workflows/schema-dump-check.yml`).

## How drift is detected

The dump's first 5 lines include:

```
-- Cutoff migration: 2026_04_30_120300_create_business_directory_audit_logs_table
-- Generated at: 2026-05-09T12:00:00+00:00
```

- **CI:** `tenants:dump-schema --check` compares the cutoff line against
  the latest filename in `database/migrations/tenant/`. Mismatch → exit 1.
- **Runtime:** `stepMigrate` parses the cutoff and warns to the log if
  any migrations have landed since (the gap is then applied via
  `tenants:migrate`, so deploys never break — only the speed regresses).

## Why mysqldump (not `php artisan schema:dump`)

stancl/tenancy creates the tenant connection dynamically at runtime, so
Laravel's built-in `schema:dump --database=tenant` doesn't have a stable
target connection at command time. The custom command spins up a
single-purpose temp DB, runs migrations against it, dumps schema +
migrations table, then drops the DB — fully reproducible across local,
CI, and production.

## Composer shortcuts

```bash
composer schema:dump   # regenerate
composer schema:check  # verify freshness without writing (CI mode)
```
