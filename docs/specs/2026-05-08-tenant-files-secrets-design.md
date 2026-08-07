# Tenant Files & Secrets — Design Spec

> **Date:** 2026-05-08
> **Status:** Approved (brainstorming complete)
> **Phase:** 3 (Tenant isolation)
> **Companion doc:** [phase-3-data-flow.md](../phase-3-data-flow.md)

---

## 1. Summary

This spec defines how per-tenant **secrets** (Firebase service accounts, payment keys, per-tenant SMTP) and **files** (branding, user uploads — public and private) are stored, served, audited, and migrated to S3 later.

It covers all three asset tiers under one unified design:

- **Tier A — Secrets:** sensitive credentials, one bag per tenant, low churn
- **Tier B — Branding:** logos, favicons, PWA icons, theme tokens; public, low churn
- **Tier C — User uploads:** member photos, news images, certificates, attachments; public + private mix, runtime-generated

The design optimizes for: **strong tenant isolation**, **trivial future migration to S3** (no code changes — env-flag flip), **secrets never on disk**, and **zero new CI/CD complexity**.

---

## 2. Current state

| Concern | Today | Gap |
|---|---|---|
| Tenant DB isolation | ✅ Done — stancl/tenancy v3, database-per-tenant | — |
| `FilesystemTenancyBootstrapper` | ✅ Wired for `local`/`private`/`public` disks at [config/tenancy.php:39](../../config/tenancy.php#L39) — auto-prefixes disk roots with `tenant<id>/` | S3 disk not in bootstrapper list |
| Firebase SA | Single global file path: `FCM_SERVICE_ACCOUNT_PATH=firebase/service-account.json` at [config/notifications.php:5](../../config/notifications.php#L5) | Not tenant-scoped |
| Tenant branding | Pre-auth branding lives in central DB at `tenants.data->branding` (logo_url, primary_color, etc.) — see [Tenant.php:107](../../app/Models/Tenant.php#L107). In-app theming lives in tenant DB (`ThemeSetting`). | No bytes home — `logo_url` points nowhere |
| User uploads | Existing controllers use `Storage::disk(...)` — already tenant-scoped via stancl | No path conventions, no quota tracking, no public-URL strategy |
| VPS storage volumes | `fewaoms_central_uploads` → `storage/app/public`, `fewaoms_storage` → `storage/`, plus orphaned `fewaoms_tenant_uploads` | Orphan volume must be removed |
| nginx public file serving | `location /storage/` already aliased to `storage/app/public/` (read-only mount) | Works as-is — no changes needed |
| Audit logging on secret changes | None | Will add `tenant_secret_audits` table |

---

## 3. Decisions

All decisions confirmed during brainstorming on 2026-05-08:

| # | Decision | Rationale |
|---|---|---|
| **D1** | Cover all three tiers (A + B + C) in one unified design | Aligns with existing Phase 3 plan; avoids duplicate plumbing decisions |
| **D2** | **Tier A secrets stored encrypted in central DB** (`tenants.data->secrets` via stancl virtual columns + Laravel `Crypt`) | Aligns with DB-per-tenant isolation; mysqldump covers backup; no S3-migration impact; encrypted at rest with `APP_KEY` |
| **D3** | **Tier B + C use 2 disks: `public` + `private`** (existing) — semantic split via subdirectories, not new disks | 2 disks → 2 S3 buckets at migration time; cheapest IAM/CDN footprint; existing stancl bootstrapper already handles them |
| **D4** | **Fully gated provisioning** — tenant stays in `status=provisioning` until superadmin checklist green: SA uploaded + logo + brand colors + admin user. Tenant goes `active` only when all green | Hard requirement matches your operational reality (NAMF must be fully configured before mobile app ships) |
| **D5** | **Public URLs use central-host alias**: `https://fewaoms.com/storage/tenant<id>/branding/logo.png` (nginx already serves this). **Private URLs**: `GET /files/signed/<token>` Laravel controller validates HMAC → streams via `Storage::disk('private')->response()` (or `temporaryUrl()` on S3 later) | Pre-auth org-lookup compatibility is the killer feature: URL works before tenancy initialization. One nginx alias, no Lua, no rewrite maps. |
| **D6** | **Audit logging via `tenant_secret_audits` table** (tenant_id, key, action, actor_id, sha256_before, sha256_after, ip, ua, ts) | Compliance + debuggability; ~30 LOC migration + observer |
| **D7** | **Storage quota tracked on `tenants.storage_used_bytes`** (column exists) — incremented in observer on every put/delete; soft-warn at 90%, hard-block uploads at 100%. Per-plan limit from `plans.storage_limit_bytes` | Column already present; observer is ~20 LOC |
| **D8** | **Tenant deletion** — on `Tenant::deleting` (after `deletion_scheduled_at` grace period elapses), queue `PurgeTenantFiles` job: recursive delete `storage/app/public/tenant<id>/` + `storage/app/private/tenant<id>/` + null out `tenants.data->secrets`. Audit row written. | Hooks into existing soft-delete flow; respects grace period; auditable |
| **D9** | **Orphaned `fewaoms_tenant_uploads` volume removed** from [docker-compose.yml](../../docker-compose.yml) | Nothing writes there; design uses stancl's `tenant<id>/` prefix under `public`/`private` |
| **D10** | **CI/CD untouched.** Tenant files/secrets are runtime state, not deploy artifacts. No `secrets/*` paths in repo, no GH Actions changes, no SSH bootstrap beyond existing `php artisan storage:link`. | Structural rule: *if a per-tenant resource needs to live in a workflow file, the boundary is wrong* |
| **D11** | **S3 migration story documented but not built.** Migration is a one-shot operation when scale demands it: `aws s3 sync storage/app/public s3://fewaoms-public-prod` per disk + `php artisan tenants:storage:verify` checksum command + flip `FILESYSTEM_DISK_PUBLIC=s3` env. Backup tooling deferred to a separate spec. | YAGNI — premature dual-write tooling for a single-event op |

---

## 4. Architecture

### 4.1 Layout overview

```mermaid
flowchart TB
    subgraph Central[central DB: fewaoms_central]
        Tenants[tenants table<br/>data->secrets encrypted<br/>data->branding<br/>storage_used_bytes]
        Audits[tenant_secret_audits]
        Plans[plans.storage_limit_bytes]
    end

    subgraph VolumePublic[Docker volume: fewaoms_central_uploads<br/>mounted at storage/app/public]
        PubT1[tenant&lt;id1&gt;/branding/<br/>tenant&lt;id1&gt;/members/<br/>tenant&lt;id1&gt;/news/]
        PubT2[tenant&lt;id2&gt;/...]
    end

    subgraph VolumeStorage[Docker volume: fewaoms_storage<br/>mounted at storage/]
        PrivT1[app/private/tenant&lt;id1&gt;/certificates/<br/>app/private/tenant&lt;id1&gt;/documents/<br/>app/private/tenant&lt;id1&gt;/imports/]
        PrivT2[app/private/tenant&lt;id2&gt;/...]
        Runtime[app/tenant_runtime/&lt;tid&gt;/firebase.json<br/>materialized on demand, ephemeral]
    end

    subgraph Nginx[nginx sidecar]
        StoragePath["location /storage/<br/>alias storage/app/public/<br/>read-only"]
        SignedRoute["/files/signed/&lt;token&gt;<br/>passes through to PHP-FPM"]
    end

    Tenants -.encrypted secrets.-> Runtime
    PubT1 --> StoragePath
    PrivT1 --> SignedRoute
```

### 4.2 Tier A — Secrets storage

**Storage substrate:** `tenants.data->secrets` (stancl virtual column, JSON, Laravel `Crypt::encryptString` per-key).

**Key set (initial):**
```
fcm.service_account_json  (~2 KB JSON)
fcm.project_id
esewa.merchant_code
esewa.secret_key
mail.smtp.host  (optional, falls back to global SMTP)
mail.smtp.user
mail.smtp.password
```

**Schema:**
```php
// Virtual column via stancl — no migration needed for the column itself.
// We add helpers on the Tenant model:
$tenant->setSecret('fcm.service_account_json', $rawJson);  // calls Crypt::encryptString
$tenant->getSecret('fcm.service_account_json');             // calls Crypt::decryptString
$tenant->hasSecret('fcm.service_account_json');             // null-check
$tenant->forgetSecret('fcm.service_account_json');          // null + audit row
```

**Reading it back when an SDK wants a file path** (the Firebase SDK problem):

```php
class TenantSecretFile
{
    public static function materialize(string $key): string
    {
        $tenant = tenant();
        $cached = storage_path("app/tenant_runtime/{$tenant->id}/" . md5($key) . '.json');

        if (! file_exists($cached) || filemtime($cached) < $tenant->updated_at->timestamp) {
            $dir = dirname($cached);
            if (! is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            file_put_contents($cached, $tenant->getSecret($key));
            chmod($cached, 0600);
        }

        return $cached;
    }
}
```

`storage/app/tenant_runtime/` is **deliberately not in the FilesystemTenancyBootstrapper disks list** — it's an ephemeral cache, not tenant data. A daily cron clears stale entries (`find storage/app/tenant_runtime -mmin +1440 -delete`).

**Wired into config:** `config/notifications.php` becomes:
```php
'fcm' => [
    'service_account_path' => fn () => TenantSecretFile::materialize('fcm.service_account_json'),
    'project_id'           => fn () => tenant()?->getSecret('fcm.project_id') ?? env('FCM_PROJECT_ID'),
],
```

The closures defer evaluation until tenancy is initialized.

### 4.3 Tier B + C — File storage

**Disks (no Laravel config changes — already wired):**
- `public` → `storage/app/public/` → at runtime under tenancy, becomes `storage/app/public/tenant<id>/`
- `private` → `storage/app/private/` → at runtime under tenancy, becomes `storage/app/private/tenant<id>/`

**Path conventions (the contract):**

```
public/
  branding/
    logo.png
    favicon.ico
    pwa-192.png
    pwa-512.png
  members/{member_id}/photo.jpg
  news/{news_id}/cover.jpg

private/
  certificates/{cert_id}.pdf
  documents/{model}/{id}/{filename}
  imports/{batch_id}.csv
  exports/{export_id}.zip
```

These are **conventions enforced by helper methods**, not by Laravel disk config. Helpers:

```php
TenantPaths::brandingLogo()       // 'branding/logo.png'
TenantPaths::memberPhoto($id)     // "members/{$id}/photo.jpg"
TenantPaths::certificate($id)     // "certificates/{$id}.pdf"
```

Calling code uses `Storage::disk('public')->put(TenantPaths::brandingLogo(), $bytes)` — **never raw paths**. Lints/PHPStan can enforce this.

### 4.4 Public URL serving

nginx config (already in place — see [docker/nginx/site.conf](../../docker/nginx/site.conf)):

```nginx
location ^~ /storage/ {
    expires 7d;
    access_log off;
    try_files $uri =404;
}
```

URL shape: `https://fewaoms.com/storage/tenant<id>/branding/logo.png`

**Pre-auth helper for central context** (where tenancy is *not* initialized but we need a tenant's logo URL — e.g., mobile org-lookup endpoint):

```php
function tenant_public_url(Tenant $tenant, string $path): string
{
    return url("/storage/tenant{$tenant->id}/{$path}");
}
```

**Tenant-context helper** (regular usage from inside the tenant request lifecycle):

```php
Storage::disk('public')->url(TenantPaths::brandingLogo())
// returns: /storage/tenant<id>/branding/logo.png  (stancl rewrites root)
```

### 4.5 Private URL serving

Existing rule: "Private files via signed URL controller" — kept and formalized.

```
GET /files/signed/{token}
```

`token` = base64url-encoded payload signed with HMAC-SHA256 over `APP_KEY`:
```json
{
  "tenant_id": "uuid",
  "disk": "private",
  "path": "certificates/123.pdf",
  "exp": 1746729600,
  "actor_id": 42
}
```

Controller:
1. Verifies HMAC + expiry
2. Initializes tenancy by `tenant_id` from the payload (`Tenancy::initialize($tenantId)`)
3. Authorizes: `actor_id` must have permission to read `path`
4. On local disk: `return Storage::disk('private')->response($path)`
5. On S3 disk (future): `return redirect(Storage::disk('private')->temporaryUrl($path, now()->addMinutes(5)))`

**Same controller, both backends.** No code change at S3 migration time.

### 4.6 Provisioning gate

`tenants.status` enum already includes `provisioning`. Provisioning checklist (read-only computed in superadmin panel):

```php
class TenantSetupStatus
{
    public function checklist(Tenant $tenant): array
    {
        return [
            'admin_user'    => $tenant->admin_email !== null,
            'fcm_secret'    => $tenant->hasSecret('fcm.service_account_json'),
            'branding_logo' => Storage::disk('public')
                                ->exists("tenant{$tenant->id}/" . TenantPaths::brandingLogo()),
            'brand_colors'  => isset($tenant->getBranding()['primary_color']),
        ];
    }

    public function isComplete(Tenant $tenant): bool
    {
        return ! in_array(false, $this->checklist($tenant), true);
    }
}
```

**Lifecycle:**
- New tenant created → `status = 'provisioning'`
- Superadmin uploads SA / logo / sets colors → on each save, `TenantSetupStatus::isComplete()` is checked
- When checklist hits 100% → tenant transitions to `status = 'trial'` or `'active'` (per plan)
- If a required item is later removed (e.g., SA file deleted), tenant stays `active` (no auto-revert) but health-check warns

### 4.7 Storage quota enforcement

`tenants.storage_used_bytes` (column exists) maintained by an observer:

```php
// On every Storage::disk(public|private)->put / delete inside tenant context:
class TenantStorageObserver
{
    public function recordPut(string $disk, string $path, int $bytes): void
    {
        $tenant = tenant();
        $tenant->increment('storage_used_bytes', $bytes);

        $limit = $tenant->plan?->storage_limit_bytes;
        if ($limit && $tenant->storage_used_bytes >= $limit) {
            throw new StorageQuotaExceeded();   // hard block
        }
        if ($limit && $tenant->storage_used_bytes >= $limit * 0.9) {
            event(new TenantStorageNearingQuota($tenant));   // soft warn
        }
    }
}
```

Hooked via a custom filesystem driver that wraps `local` and `s3` and emits put/delete events.

### 4.8 Tenant deletion

On `Tenant::deleting` (called after `deletion_scheduled_at` grace period — existing flow), dispatch `PurgeTenantFiles` job:

```php
class PurgeTenantFiles implements ShouldQueue
{
    public function handle(): void
    {
        $tid = $this->tenant->id;

        Storage::disk('public')->deleteDirectory("tenant{$tid}");
        Storage::disk('private')->deleteDirectory("tenant{$tid}");

        File::deleteDirectory(storage_path("app/tenant_runtime/{$tid}"));

        $this->tenant->forceFill(['data' => array_merge($this->tenant->data ?? [], ['secrets' => null])])->save();

        TenantSecretAudit::log($this->tenant, 'purge', 'all', actor: 'system');
    }
}
```

### 4.9 Audit logging

```sql
CREATE TABLE tenant_secret_audits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id CHAR(36) NOT NULL,
    secret_key VARCHAR(128) NOT NULL,
    action ENUM('create','update','delete','purge','read') NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    actor_type VARCHAR(64) NULL,
    sha256_before CHAR(64) NULL,
    sha256_after CHAR(64) NULL,
    ip VARCHAR(45) NULL,
    user_agent TEXT NULL,
    created_at TIMESTAMP NOT NULL,
    INDEX idx_tenant_created (tenant_id, created_at),
    INDEX idx_actor (actor_id, actor_type)
);
```

Lives in **central DB** (audits cross-tenant operations like superadmin actions). Hashes (not values) recorded for change detection without exposing secrets in audit logs.

### 4.10 Migration to S3 (future, documented only)

When VPS disk pressure becomes real (~20 tenants or ~100 GB):

1. Provision two S3 buckets: `fewaoms-public-prod`, `fewaoms-private-prod` + IAM user with restricted access
2. Bulk transfer:
   ```bash
   aws s3 sync /var/lib/docker/volumes/fewaoms_central_uploads/_data \
              s3://fewaoms-public-prod/ --acl private
   aws s3 sync /var/lib/docker/volumes/fewaoms_storage/_data/app/private \
              s3://fewaoms-private-prod/ --acl private
   ```
3. `php artisan tenants:storage:verify` — sample-checksum file count + sha256 of 1% of files per tenant
4. Add `'public'` and `'private'` to `tenancy.filesystem.disks` array S3 entries; flip `.env`:
   ```
   FILESYSTEM_DISK_PUBLIC=s3-public
   FILESYSTEM_DISK_PRIVATE=s3-private
   ```
5. Deploy. Code is **identical**.
6. Add CloudFront/Cloudflare in front of `fewaoms-public-prod` → `cdn.fewaoms.com` (optional). Update `tenant_public_url()` helper to return `https://cdn.fewaoms.com/tenant<id>/branding/logo.png` if `CDN_DOMAIN` env is set.

**Estimated migration effort when triggered:** 1 day work, 1 weekend maintenance window for the cutover.

---

## 5. Files / changes inventory

### 5.1 New files

| Path | Purpose |
|---|---|
| `app/Support/Tenancy/TenantSecretFile.php` | Materializer for SDK file-path consumers |
| `app/Support/Tenancy/TenantPaths.php` | Path-convention helpers (branding, members, certificates, etc.) |
| `app/Services/Tenancy/TenantSetupStatus.php` | Provisioning checklist computation |
| `app/Models/TenantSecretAudit.php` | Audit log model |
| `app/Observers/TenantStorageObserver.php` | Quota tracking |
| `app/Jobs/Tenants/PurgeTenantFiles.php` | Deletion cleanup |
| `app/Http/Controllers/SignedFileController.php` | Private-file signed-URL controller |
| `app/Livewire/Superadmin/Tenants/SecretsTab.php` | Superadmin UI for editing tenant secrets |
| `app/Livewire/Superadmin/Tenants/SetupChecklist.php` | Provisioning health UI |
| `database/migrations/<ts>_create_tenant_secret_audits_table.php` | Audit table (central DB) |
| `routes/web.php` (additions) | `/files/signed/{token}` route registration |

### 5.2 Modified files

| Path | Change |
|---|---|
| [config/notifications.php](../../config/notifications.php) | Replace static `service_account_path`/`project_id` with closures resolving via `TenantSecretFile` and `tenant()->getSecret()` |
| [app/Services/Notifications/PushNotifier.php](../../app/Services/Notifications/PushNotifier.php) | Read FCM creds from tenant context, not env |
| [app/Models/Tenant.php](../../app/Models/Tenant.php) | Add `setSecret/getSecret/hasSecret/forgetSecret` helpers |
| [docker-compose.yml](../../docker-compose.yml) | Remove `fewaoms_tenant_uploads` volume (orphaned) |
| `app/Http/Controllers/Superadmin/TenantController.php` | Add SA-upload endpoint that calls `setSecret` + writes audit |

### 5.3 Untouched (intentionally)

- [.github/workflows/deploy.yml](../../.github/workflows/deploy.yml) — runtime state, not deploy state
- [docker/nginx/site.conf](../../docker/nginx/site.conf) — `/storage/` block already serves correctly
- [config/filesystems.php](../../config/filesystems.php) — disks already correct
- [config/tenancy.php](../../config/tenancy.php) — bootstrapper config already correct
- VPS provisioning scripts — no new infra required

---

## 6. Operational notes

### 6.1 Backup deferred

Backup strategy (restic to B2 / equivalent) is deferred to a separate spec. Today, ad-hoc `mysqldump` covers central DB; tenant DBs and volumes are unprotected. **This is a known gap** that should be filled before the first paying tenant.

### 6.2 SSH `vps_main` usage in this design

None required for routine ops. The only post-deploy step is the existing `php artisan storage:link` invoked from `deploy.sh`, which is already in place.

A new cron entry will be added on `vps_main` to clean stale `tenant_runtime/` materialized secret files:
```cron
# /etc/cron.d/fewaoms-runtime-cleanup
0 4 * * * fewa find /var/lib/docker/volumes/fewaoms_storage/_data/app/tenant_runtime -mmin +1440 -delete 2>/dev/null
```

### 6.3 Encryption key management

`APP_KEY` is the single decryption key for all tenant secrets. Rotating it requires:
1. Read all secrets with old key
2. Re-encrypt with new key
3. Write back

A `php artisan tenants:rotate-secret-key` command will be provided (separate from APP_KEY rotation, which Laravel handles for sessions/cookies). This is operational, not part of the initial implementation.

---

## 7. Out of scope

- Per-secret rotation policies (manual rotation only)
- HSM / external secret manager integration
- File versioning / soft-delete for tenant uploads (delete = gone)
- Anti-virus scanning on user uploads
- Image transformation pipeline (resize, watermark) — separate concern
- Backup tooling (separate spec)
- S3 migration tooling implementation (documented path only; built when needed)
- Custom-domain-per-tenant URL routing (stays on subdomain pattern)
- Cross-tenant file copy/move (deliberately impossible — isolation guarantee)

---

## 8. Acceptance criteria

The implementation is complete when:

1. ✅ A new tenant created in the superadmin panel cannot transition to `active` without all checklist items green
2. ✅ Superadmin can upload, view metadata of, and rotate tenant Firebase SA via a Livewire form; UI never displays decrypted JSON
3. ✅ `Storage::disk('public')->put('branding/logo.png', $bytes)` inside tenant context writes to `storage/app/public/tenant<id>/branding/logo.png`
4. ✅ `https://fewaoms.com/storage/tenant<id>/branding/logo.png` serves the file via nginx (no PHP touch)
5. ✅ A private file can only be accessed via `/files/signed/<token>` and the token expires
6. ✅ `tenants.storage_used_bytes` increases on put, decreases on delete, and `StorageQuotaExceeded` throws at 100% of plan limit
7. ✅ Deleting a tenant (after grace period) leaves no bytes under `storage/app/{public,private}/tenant<id>/` and `tenants.data->secrets` is null
8. ✅ Every secret create/update/delete writes a row to `tenant_secret_audits` with hashed before/after
9. ✅ The orphaned `fewaoms_tenant_uploads` volume is removed from `docker-compose.yml`
10. ✅ FCM notifications work for a tenant that has uploaded a SA, and gracefully no-op (with a logged warning) for one that hasn't
11. ✅ No changes to `.github/workflows/deploy.yml` are required

---

## 9. Next step

Invoke `writing-plans` skill to produce the implementation plan from this spec.
