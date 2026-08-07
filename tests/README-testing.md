# Running the test suite (isolation, speed & safety)

The suite runs against **two MySQL databases** (a `central` DB and a tenant
`mysql` DB) via the `Tests\Concerns\RefreshTwoDatabases` trait. This guide
explains how to run it safely and fast.

## TL;DR

```bash
# 1. Spin up a private throwaway MySQL 8 container + write .env.testdb.
#    The name is optional and defaults to this worktree's directory slug.
scripts/testdb-up.sh myfix

# 2. Load its DB creds into your shell (REQUIRED — see "Fail closed" below)
cd "$(git rev-parse --show-toplevel)"
set -a; source .env.testdb; set +a

# 3. Run
vendor/bin/phpunit                                  # serial
#   parallel execution needs the paratest follow-up (PHP 8.4) — see "Parallel runs"

# 4. Tear down when done (name optional — defaults to what this worktree claims)
scripts/testdb-down.sh myfix
```

Both scripts operate on **the git worktree they were invoked from**, never on
`pwd`. Always call them by their path inside your worktree
(`<your-worktree>/scripts/testdb-up.sh`) — that path is what identifies the
worktree when your shell's cwd is somewhere else, which for agent shells it
usually is. `TESTDB_ROOT=<worktree>` forces the choice if you need to.

## Fail closed — why you MUST supply DB creds

`phpunit.xml` intentionally sets its `DB_*` to an **unreachable** target
(`DB_HOST=disabled.invalid`, `DB_PORT=1`, sentinel DB names). This is a safety
fuse: `RefreshTwoDatabases` runs `migrate:fresh`, which **drops every table** on
the target DB. If the defaults pointed at a real server (they used to hardcode
`127.0.0.1:3306` / `lak_100` / `lak_101` — the developer's real host MySQL with
hundreds of live databases), a run that forgot to set env vars would silently
wipe real data.

With the fail-closed defaults, a run that supplies **no** DB config errors
immediately instead:

```
SQLSTATE[HY000] [2002] php_network_getaddresses: getaddrinfo for disabled.invalid failed
```

You get a safe crash, never a wiped database.

### How your creds override the fail-closed defaults

PHPUnit only applies a `<php><env>` value when that variable is **not already
present** in the process environment. So anything you put in the shell env
**before** launching phpunit wins:

| Method | Wins over phpunit.xml? |
|--------|------------------------|
| `export DB_HOST=… vendor/bin/phpunit` (inline) | ✅ yes |
| `set -a; source .env.testdb; set +a` then run | ✅ yes |

**Why `.env.testdb` and not `.env.testing`?** Because `phpunit.xml` sets
`APP_ENV=testing`, Laravel's `LoadEnvironmentVariables` loads a file named
`.env.testing` **instead of** `.env` whenever it exists on disk. Our generated
file holds only `DB_*`, so a `.env.testing` would make `APP_KEY` (and every other
`.env`-only var) vanish — breaking any encryption-touching test with
`MissingAppKeyException`. Naming the file `.env.testdb` (which Laravel does *not*
auto-load) keeps `.env` in play (APP_KEY intact) while the **sourced** `DB_*`
still override phpunit.xml's fail-closed defaults.

**The one gotcha:** you must get `DB_*` into the shell env *before* phpunit —
`source .env.testdb` (or export inline). A plain `APP_ENV=testing
vendor/bin/phpunit` will **not** pick them up: phpunit.xml's `<env>` shadows
Laravel's dotenv load for `DB_*` (dotenv is immutable — it won't overwrite an
already-set var). `scripts/testdb-up.sh` prints the exact command.

## Isolation — one throwaway container per worktree

Multiple Claude/dev sessions run in parallel git worktrees against this repo.
They must **not** share a test database (concurrent `migrate:fresh` on a shared
server deadlocks, and one session wiping a DB destroys another's run). Rules:

- **Never** run tests against `127.0.0.1:3306` (the shared host MySQL). Never run
  `migrate:fresh` / `db:wipe` there.
- Each worktree gets its **own** container via `scripts/testdb-up.sh [name]`,
  which picks a free host port (3400–3499), starts a memory-capped MySQL 8
  container named `<name>-testdb`, creates `<name>_100` (central) + `<name>_101`
  (tenant), and writes a gitignored `.env.testdb` **in that worktree**. Omit
  `[name]` to get the worktree's own slug, which cannot collide with another
  worktree's default.
- **MySQL 8 is required** (not local MariaDB 10.x): tenant migrations from the
  `2026_07_07+` i18n wave emit `CAST('null' AS JSON)` generated columns that
  MariaDB rejects. The container guarantees MySQL 8.

Tear down with `scripts/testdb-down.sh [name]` (removes the container and the
generated `.env.testdb`).

### Worktree scoping — what the scripts will refuse to do

Until 2026-07-21 both scripts resolved their config as `$(pwd)/.env.testdb`.
`pwd` is not the worktree: agent shells reset cwd to the **shared main
checkout** between commands, so `scripts/testdb-up.sh <name>` run from a
worktree session overwrote `web/.env.testdb`, and `testdb-down.sh` **deleted**
it — tearing the config out from under every other session. With ~30 live
worktrees that happened routinely.

Each worktree's own `.env.testdb` is now its **claim** on a container
(`TESTDB_CONTAINER=`; files written by the old script are still understood).
From that:

- `testdb-up.sh` refuses a container claimed by another worktree, and refuses
  to overwrite its own live config (`TESTDB_FORCE=1` overrides).
- `testdb-down.sh` deletes **only** `<its own worktree>/.env.testdb`, and only
  when that file claims the container being removed. A container claimed by
  another worktree is never touched. A container no worktree claims (e.g. one
  orphaned by the old script) can be reaped, but only if you name it
  explicitly — never as a side effect of a bare `testdb-down.sh`.
- Port selection excludes live listeners, ports published by **stopped**
  containers (which still own their mapping), and ports claimed by other
  worktrees. If two `testdb-up.sh` runs race for the same port, the loser
  re-scans and takes the next one instead of dying.

## Speed — the committed schema dumps

The dominant cost used to be replaying **all** migrations on the first test of
every process: `migrate:fresh` for the tenant DB replayed 404 migrations
(~minutes). Now `RefreshTwoDatabases` passes an explicit `--schema-path` to each
`migrate:fresh`, so Laravel **imports a pre-built schema dump in one shot** and
then runs only migrations newer than the dump's cutoff (usually zero):

| Connection | Dump | Migrations collapsed |
|-----------|------|----------------------|
| tenant (`mysql`) | `database/schema/tenant-schema.sql` | 404 |
| central | `database/schema/central-schema.sql` | 56 |

Measured on a conservative (mem-capped, no-tmpfs) MySQL 8 container, one test
process: **~300s → ~27s** for the migrate step (the win is larger on a
tmpfs-backed container). The schema-loaded DB is byte-identical to a full
replay (same tables, same recorded migrations).

Each dump ships the `migrations` table pre-populated, so `migrate:fresh` marks
those as run and only applies anything newer — deploys/tests never break on
drift, they just lose a little speed until the dump is refreshed.

### Regenerating the dumps (do this when you add a migration)

**Tenant** dump — canonical command (needs a **MySQL 8** client on `PATH`):

```bash
php artisan tenants:dump-schema          # or: composer schema:dump
git add database/schema/tenant-schema.sql
```

> On a box whose `mysqldump`/`mysql` are **MariaDB** (this dev machine is), the
> artisan command fails (`unknown variable 'set-gtid-purged=OFF'`). Regenerate
> from the container's MySQL 8 client instead: migrate a scratch DB fully, then
> `docker exec <name>-testdb mysqldump --no-tablespaces --skip-comments
> --skip-add-drop-table --skip-set-charset --default-character-set=utf8mb4
> --single-transaction --set-gtid-purged=OFF -uroot -proot <name>_101`, prefixed
> with the 6-line header the existing file uses (cutoff = latest tenant migration
> filename).

**Central** dump — canonical command (needs a MySQL 8 client):

```bash
# central DB must be freshly migrated first
php artisan schema:dump --database=central   # writes database/schema/central-schema.sql
git add database/schema/central-schema.sql
```

> Same MariaDB caveat. Container fallback: `docker exec <name>-testdb mysqldump
> … <name>_100` with the header + `SET FOREIGN_KEY_CHECKS=0;` preamble.

> ⚠️ **Staleness-check hole:** `tenants:dump-schema --check` compares the dump's
> `Cutoff migration:` header against the *latest migration filename only*. A
> migration added with an **earlier** timestamp than the current cutoff (e.g. a
> back-dated `2026_07_13_*` landing after a `2026_07_14_*`) does **not** change
> "latest filename", so `--check` passes while the dump is silently missing it.
> This actually happened here — the committed tenant dump was missing
> `2026_07_13_100001_add_ward_count_to_local_levels` and
> `2026_07_13_100002_create_addresses_table`. When in doubt, regenerate and diff
> the table count against a full replay.

## Parallel runs (paratest — follow-up)

`RefreshTwoDatabases` is already **parallel-safe and package-free**. Under any
runner that sets a per-process `TEST_TOKEN` (paratest, or `php artisan test
--parallel`), `applyParallelTestingDatabases()` gives every worker its own
database pair (`<db>_<token>`, e.g. `myfix_101_1`, `myfix_101_2`, …), created on
demand inside the throwaway container, so concurrent processes never migrate or
transact against the same schema. With no `TEST_TOKEN` the run is serial and
behaviour is unchanged. This was validated by running two concurrent
`TEST_TOKEN` processes against isolated DB pairs — both green simultaneously.

**Parallel is not yet wired end-to-end.** `brianium/paratest` is intentionally
**not** in `composer.json`: on this **PHP 8.3** box composer 2.7 can't resolve it
(it pulls `symfony/css-selector` v8, which requires PHP 8.4), and declaring it
without a resolvable lock would break `composer validate` / `composer install`
across every worktree. A **follow-up on a PHP 8.4 toolchain** (or with symfony
pinned to v7) should `composer require --dev brianium/paratest`, regenerate the
lock, and add a `test:parallel` script. No trait change is needed — the DB
isolation above already works. Once installed:

```bash
set -a; source .env.testdb; set +a
vendor/bin/paratest -p4 --runner=WrapperRunner
```

Per-worker DBs vanish when you `scripts/testdb-down.sh`.

## Proving a run hit YOUR container (not a shared server)

```bash
docker exec <name>-testdb mysql -uroot -proot -e \
  "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema IN ('<name>_100','<name>_101');"
# must be > 0
```
