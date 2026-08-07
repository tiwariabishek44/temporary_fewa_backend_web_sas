# Internal API Tester

Path: `/superadmin/system/apis` · Target tenant: `test.fewaoms.com`

## What it does

- Lists every tenant API endpoint discovered from `routes/tenant-api.php`.
- Shows authored description, request/response schema, and pinned examples.
- Sends live requests against `test.fewaoms.com` using stored test credentials.
- Persists run history (last 50 unpinned + all pinned) and lets you pin canonical
  fixtures for the Docs tab.

## Common operations

### A new endpoint shows up as "Undocumented"

The `apis:sync` command runs automatically on deploy (see `deploy/deploy.sh`).
To author a description, click **Edit** in the Docs tab and write markdown. Or
add an entry to `database/seeders/ApiEndpointDescriptionsSeeder.php` and run:

```bash
php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

The seeder respects the auto-marker `<!-- auto-seeded -->` — manual edits are
never overwritten on re-run.

### Tokens stopped working

Run:

```bash
php artisan apis:rotate-test-credentials
```

This revokes existing Sanctum tokens for `tester-superadmin@`, `tester-staff@`,
and `tester-member@` inside `test.fewaoms.com` and mints fresh ones.

### A test is creating real data on each run

Toggle the **Dry run** switch in the Try It tab. The runner adds an
HMAC-signed `X-Tester-Dry-Run` header that the `DryRunTransaction` middleware
honors only when the signature is valid — so dry-run mode is inert in
production for non-tester traffic.

### I want to retarget the tester to a different tenant

Edit the platform setting `api_tester.target_tenant_domain` (e.g. to
`staging.fewaoms.com`) on `/superadmin/settings`. Make sure that tenant has
rows in `tenant_test_credentials`.

## Why `test.fewaoms.com` cannot be deleted

The `tenants.is_system` flag is set to `true` on this tenant; the admin panel
hides destructive actions for system tenants. Tinker / programmatic delete is
still possible by design.

## Manual sync

If you ever need to force a registry refresh outside a deploy:

```bash
docker compose exec -T app php artisan apis:sync
```

The command is idempotent — running it again only updates `last_synced_at` and
flips orphaned routes to `is_orphaned = true`.
