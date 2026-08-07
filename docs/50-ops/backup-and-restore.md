# Backup & Restore (fewaoms-saas, vps_main)

Last reviewed: 2026-06-02.

This runbook covers what is backed up, where it goes, and exactly how to
restore — so that **no data is lost in any failure mode**, from a failed build
to total loss of the VPS.

## What counts as data

All persistent state lives in three Docker **named volumes** (everything else is
rebuildable from the image):

| Volume | Mount | Contents | ~Size |
|---|---|---|---|
| `fewaoms_mysql_data` | `/var/lib/mysql` | central DB + **every tenant DB** | ~700 MB |
| `fewaoms_storage` | `/var/www/html/storage` | private docs, **tenant** uploads (`storage/tenant<id>/app/...`), generated files | ~575 MB |
| `fewaoms_central_uploads` | `/var/www/html/storage/app/public` | central `public` disk (per `config/filesystems.php`) | varies (may be empty) |

`fewaoms_central_uploads` is a **separate** named volume nested at
`storage/app/public` (the central `public` disk root). Because it is mounted
*inside* the `fewaoms_storage` mount path, a plain `docker run -v fewaoms_storage:/src`
**does not see it** — it needs its own tar. The nightly backup now captures it
(`backups/central/`). It may legitimately be empty (so its tar gets integrity
checks but no size floor), but it is real data when populated and is backed up
either way.

`fewaoms_public` is reseeded from the image on every deploy (build artifacts,
not data). `fewaoms_redis_data` is cache/queues (regenerable). Any
`*_tenant_uploads` / `*_shared` volumes referenced elsewhere are not mounted by
this stack's `docker-compose.yml`.

## Safety guarantees by failure mode

| Failure | What protects the data |
|---|---|
| **Build fails** | Image is built *before* `deploy.sh` runs. On failure `set -e` aborts; the live container and all volumes are untouched. |
| **Deploy / migration fails** | Smoke test fails → rollback to the previous image. `mysql`/`redis` are never recreated (`up -d --no-deps app web`), so their volumes are never dropped. |
| **Destructive migration** (dropped column/table) then rollback | Schema is *not* auto-reverted. Recover the affected data from the **pre-deploy snapshot** (taken right before every deploy) or the nightly backup. |
| **Disk corruption / accidental `docker volume rm`** | Nightly local backup in `backups/{mysql,storage,central}/` — all three data volumes (kept 14 days). |
| **Total VPS / disk loss** | Nightly **offsite** copy on `fewatech` of all three (kept 14 days). |
| **Docker image cleanup** | `docker-housekeeping.sh` only prunes images/cache — it can never touch a volume (documented invariant in the script). |

## What runs, and when (cron, user `fewa`)

| Time | Job | Output |
|---|---|---|
| on every deploy | `deploy/pre-deploy-snapshot.sh` | `snapshots/<ts>_<tag>/` (all-DB dump + central uploads), keep 10 |
| **01:30** | `/home/fewa/scripts/fewaoms-backup.sh` | `backups/{mysql,storage,central}/`, keep 14, self-verified |
| **01:45** | `/home/fewa/scripts/fewaoms-offsite.sh` | `fewatech:~/backups/fewaoms/{mysql,storage,central}/`, keep 14 |
| 03:30 | `/home/fewa/scripts/docker-housekeeping.sh` | image retention + 15 GB cache cap |

Exact local artifacts written each night:
- `backups/mysql/all-databases_<ts>.sql.gz` — central + every tenant DB.
- `backups/storage/storage_<ts>.tar.gz` — `fewaoms_storage` (private docs, tenant uploads).
- `backups/central/central-uploads_<ts>.tar.gz` — `fewaoms_central_uploads` (central `public` disk; may be empty).

Repo source of truth for the scripts: `web/deploy/{fewaoms-backup,fewaoms-offsite,docker-housekeeping,docker-image-retention,pre-deploy-snapshot}.sh`.

### Install (one-time / after editing the scripts)
The scripts are versioned in the repo but **cron runs copies in `/home/fewa/scripts/`**
— never point cron at a git worktree. After any change, redeploy the copies:
```bash
# As user `fewa`, from the repo checkout on the VPS:
cp web/deploy/fewaoms-backup.sh  /home/fewa/scripts/
cp web/deploy/fewaoms-offsite.sh /home/fewa/scripts/
chmod +x /home/fewa/scripts/fewaoms-backup.sh /home/fewa/scripts/fewaoms-offsite.sh
```
Crontab lines (`crontab -e` as user `fewa`; logs land beside the scripts):
```cron
30 1 * * * /home/fewa/scripts/fewaoms-backup.sh  >> /home/fewa/scripts/fewaoms-backup.log  2>&1
45 1 * * * /home/fewa/scripts/fewaoms-offsite.sh >> /home/fewa/scripts/fewaoms-offsite.log 2>&1
```

### Backup verifies itself
`fewaoms-backup.sh` fails loud (`exit 1`) on any of:
- **DB dump** — missing, not valid gzip, under 100 KB, or zero `CREATE TABLE` statements.
- **storage tar** — tar command failed, not valid gzip, unreadable/truncated
  (`tar tzf`), or smaller than a 1 MB floor (storage is ~575 MB, so a tiny tar
  means an empty/failed capture). This floor is what catches the silent
  empty-tar case: an empty `tar.gz` is a *valid* ~20-byte gzip that passes
  `gzip -t`, so integrity checks alone are not enough.
- **central uploads tar** — tar command failed, not valid gzip, or
  unreadable/truncated. **Integrity only, no size floor** — this volume can be
  legitimately empty, and a floor would make the backup abort every night when
  it is.

`fewaoms-offsite.sh` re-checks size **and** runs `gzip -t` on each copy
(mysql + storage + central) that landed on `fewatech` — a copy that didn't
arrive intact is treated as a failure.

### Offsite connection
- `vps_main` → `fewatech` over SSH alias **`fewatech-offsite`**
  (`HostName 103.233.58.13`, user `fewatech`, key `~/.ssh/fewatech_offsite`).
- The key is authorized on `fewatech` **restricted to vps_main's IP**
  (`from="37.60.244.220"`, no forwarding). `rsync` is absent on the cPanel host,
  so transfer is `scp`.

## Restore procedures

Set the compose dir once:
```bash
cd /home/fewa/projects/fewaoms-saas
DC="docker compose -f docker-compose.yml"
```

### A. Pull a backup from offsite (if the VPS copy is gone)
```bash
mkdir -p backups/mysql backups/storage backups/central
scp fewatech-offsite:backups/fewaoms/mysql/all-databases_<ts>.sql.gz       backups/mysql/
scp fewatech-offsite:backups/fewaoms/storage/storage_<ts>.tar.gz           backups/storage/
scp fewatech-offsite:backups/fewaoms/central/central-uploads_<ts>.tar.gz   backups/central/
```
(From your laptop the alias is `fewatech`; from vps_main it is `fewatech-offsite`.)
(The `central` tar may be a near-empty archive if the central `public` disk was
empty at backup time — that is expected, restore it anyway.)

### B. Restore ALL databases (central + every tenant)
```bash
# Sanity first.
gzip -t backups/mysql/all-databases_<ts>.sql.gz

# Restore. The dump contains CREATE DATABASE + USE per schema, so this
# recreates every database in one shot.
zcat backups/mysql/all-databases_<ts>.sql.gz \
  | $DC exec -T mysql sh -c 'mysql -uroot -p"${MYSQL_ROOT_PASSWORD}"'

$DC exec -T app php artisan cache:clear
```

> **Caution — system schema & grants.** `--all-databases` includes the `mysql`
> system DB (users, grants, passwords). After this restore, the accounts and the
> **root password are whatever they were at backup time**, not the current
> container's. Right after restoring:
> ```bash
> $DC exec -T mysql sh -c 'mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" -e "FLUSH PRIVILEGES;"'
> $DC exec -T mysql mysqladmin -uroot -p"${MYSQL_ROOT_PASSWORD}" ping   # expect: mysqld is alive
> ```
> If `ping`/login now fails with *Access denied*, the restored `mysql` DB has a
> **different root password than `MYSQL_ROOT_PASSWORD`** in `env/.env.production`.
> The working password is the one from the **backup era** — either set
> `MYSQL_ROOT_PASSWORD` in `env/.env.production` to that value (and
> `up -d --force-recreate --no-deps mysql`), or reset root via
> `--skip-grant-tables`. Do not assume the env password still applies after a
> full-DB restore.

### C. Restore a SINGLE tenant database
```bash
# Extract just that tenant's section (between its `Current Database` marker
# and the next one), then load it.
DB=tenantncda
zcat backups/mysql/all-databases_<ts>.sql.gz \
  | awk "/^-- Current Database: \`${DB}\`/{f=1} /^-- Current Database:/ && \$0 !~ /\`${DB}\`/{if(f)exit} f" \
  | $DC exec -T mysql sh -c 'mysql -uroot -p"${MYSQL_ROOT_PASSWORD}"'
```

### D. Restore the storage volume (private docs / tenant uploads)
```bash
# Restoring over the live volume — stop the app first to avoid half-written files.
$DC stop app web
docker run --rm -v fewaoms_storage:/dst -v "$PWD/backups/storage":/src alpine:3 \
  sh -c 'cd /dst && tar xzf /src/storage_<ts>.tar.gz'
$DC up -d app web
$DC exec -T app php artisan storage:link
```

### D2. Restore the central_uploads volume (central `public` disk)
`fewaoms_central_uploads` is a **separate** volume (nested at
`storage/app/public`), so it restores from its own tar — restoring D alone does
NOT bring it back. Mirror the storage restore:
```bash
$DC stop app web
docker run --rm -v fewaoms_central_uploads:/dst -v "$PWD/backups/central":/src alpine:3 \
  sh -c 'cd /dst && tar xzf /src/central-uploads_<ts>.tar.gz'
$DC up -d app web
```
(If the tar is empty — the volume had no central uploads at backup time — this
is a no-op and leaves the volume empty, which is correct. Do D and D2 together
in one stop/start window if restoring both.)

### E. Full disaster recovery (fresh VPS)
1. Provision Docker + clone the compose project; restore `env/.env.production`.
2. `docker compose up -d mysql redis` (empty volumes created).
3. Pull latest offsite backup (step A) → restore DB (B) **+ run the post-restore
   grants check from B's caution** → restore storage (D) **and central_uploads (D2)**.
4. Deploy the app image (`scripts/build-and-deploy.sh` or pull the tag).
5. Smoke `https://fewaoms.com/up` and spot-check a tenant.

> **Grants caution applies here too.** Step 3 loads `--all-databases`, which
> includes the `mysql` system DB. Set `MYSQL_ROOT_PASSWORD` in
> `env/.env.production` to match the **backup-era** root password (or you will be
> locked out after the restore), then `FLUSH PRIVILEGES` and `mysqladmin ping`
> as in step B before proceeding to the app deploy.

## Monitoring
```bash
ssh vps_main 'tail -3 /home/fewa/scripts/fewaoms-backup.log /home/fewa/scripts/fewaoms-offsite.log'
ssh fewatech 'ls -lt ~/backups/fewaoms/mysql   | head -3'   # newest offsite DB copy fresh?
ssh fewatech 'ls -lt ~/backups/fewaoms/central | head -3'   # central uploads copy present?
```
A healthy night ends with a backup summary line reporting all three artifacts —
`[backup] <ts> OK — db=<size>, storage=<size>, central=<size>` — and
`[offsite] OK — off-box copy verified`.

## Known gaps / follow-ups
- **No automated restore drill yet** for fewaoms (damaru has a monthly one).
  Recommend a monthly job that restores the newest dump into a throwaway DB and
  asserts row counts.
- **Per-DB schema-presence is not asserted.** The DB-dump verification counts
  `CREATE TABLE` statements **globally** across the whole `--all-databases`
  stream, not per database. A tenant DB that exists but whose provisioning
  half-failed (created empty) would be captured empty, and the global count
  still passes. Acceptable for a nightly (a real restore-drill, above, would
  catch it), but documented so it is a known limitation, not a surprise.
- **`central_uploads` has no size floor by design.** Its tar is integrity-checked
  but not size-floored, because the volume can be legitimately empty. If it
  *should* contain data and is silently emptied upstream, the backup will not
  flag it — only the DB/storage floors guard against silent emptiness.
- **Damaru's own offsite is broken** (`Could not resolve hostname dc2-fewa`) —
  unrelated to fewaoms but means damaru data is currently on-box only. Worth
  repointing damaru offsite to `fewatech` the same way.
