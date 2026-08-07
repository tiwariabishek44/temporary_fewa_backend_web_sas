#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────
# fewaoms-saas production deploy from a pre-built GHCR image.
# Runs ON vps_main (invoked by CI via SSH).
#
# Usage:  IMAGE_TAG=prod-<sha> ./deploy.sh
# ─────────────────────────────────────────────────────────────────
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
cd "$SCRIPT_DIR/.."   # → /home/fewa/projects/fewaoms-saas (compose project root)

if [ -z "${IMAGE_TAG:-}" ]; then
    echo "ERROR: IMAGE_TAG must be set (e.g. prod-abc1234)"
    exit 1
fi
export IMAGE_TAG

PREVIOUS_TAG=$(docker inspect fewaoms-app --format '{{.Config.Image}}' 2>/dev/null | sed 's/.*://' || true)
echo "[deploy] previous tag: ${PREVIOUS_TAG:-none}"
echo "[deploy] new tag:      $IMAGE_TAG"

# 1) Pre-deploy snapshot (DB dump + central uploads tar)
"$SCRIPT_DIR/pre-deploy-snapshot.sh" "$IMAGE_TAG" || {
    echo "[deploy] snapshot failed — aborting"
    exit 1
}

# 2) Obtain the new image.
#    LOCAL_BUILD=1 → image was just built on this host (self-hosted runner /
#    build-and-deploy.sh); skip the registry pull. Otherwise pull from GHCR.
if [ "${LOCAL_BUILD:-0}" = "1" ]; then
    echo "[deploy] LOCAL_BUILD=1 — using locally-built image ${IMAGE_TAG}, skipping registry pull"
    if ! docker image inspect "ghcr.io/fewatechnologies/fewaoms-saas-web:${IMAGE_TAG}" >/dev/null 2>&1; then
        echo "[deploy] ERROR: LOCAL_BUILD=1 but image ghcr.io/fewatechnologies/fewaoms-saas-web:${IMAGE_TAG} is not present locally"
        exit 1
    fi
else
    echo "[deploy] pulling ghcr.io/fewatechnologies/fewaoms-saas-web:${IMAGE_TAG}"
    docker compose pull app web
fi

# 3) Pin :prod local tag → IMAGE_TAG so any future `compose up` (without
#    IMAGE_TAG) stays on the just-deployed code.
docker tag "ghcr.io/fewatechnologies/fewaoms-saas-web:${IMAGE_TAG}" \
           "ghcr.io/fewatechnologies/fewaoms-saas-web:prod"

# 3a) Re-seed the fewaoms_public named volume from the new image. Docker
#     auto-seeds named volumes only on FIRST creation; subsequent deploys
#     would keep stale public/ assets (Vite build, favicon, etc.) without
#     this step. We stop nginx first to release any read-only file handles.
echo "[deploy] reseeding fewaoms_public volume from new image"
docker compose stop web 2>/dev/null || true
docker run --rm \
    -v fewaoms_public:/target \
    --entrypoint sh \
    "ghcr.io/fewatechnologies/fewaoms-saas-web:${IMAGE_TAG}" \
    -c "rm -rf /target/* /target/.[!.]* 2>/dev/null; cp -a /var/www/html/public/. /target/"

# 4) Recreate app + web (no recreate of mysql/redis)
docker compose up -d --no-deps --remove-orphans app web

# 5) Wait for app healthcheck (php-fpm-healthcheck via FPM ping path)
echo "[deploy] waiting for fewaoms-app health…"
state=""
for i in $(seq 1 30); do
    state=$(docker inspect -f '{{.State.Health.Status}}' fewaoms-app 2>/dev/null || echo "starting")
    [ "$state" = "healthy" ] && break
    sleep 2
done
if [ "$state" != "healthy" ]; then
    echo "[deploy] app not healthy: $state"
    docker logs --tail 80 fewaoms-app
    exit 2
fi

# 6) Migrations + cache warm + tenant migrations
#
# The new image is already live (step 4), but its code expects the POST-migration
# schema. Until every tenant is migrated, un-migrated tenants would be serving new
# code against an old schema. Gate traffic for the migration window rather than
# serve errors, and make sure we always lift the gate again.
MAINTENANCE_ON=0

# Never leave production wedged in maintenance because some later step tripped
# `set -e`. This fires on ANY exit path while the gate is still down.
lift_maintenance_on_exit() {
    if [ "$MAINTENANCE_ON" = "1" ]; then
        echo "[deploy] lifting maintenance mode (unexpected exit)"
        docker compose exec -T app php artisan up || true
        MAINTENANCE_ON=0
    fi
}
trap lift_maintenance_on_exit EXIT

migration_failed() {
    echo "[deploy] MIGRATION FAILED — tenant DBs may be PARTIALLY migrated."
    echo "[deploy] restore from the pre-deploy snapshot (all-databases.sql.gz) printed above"
    if [ -n "$PREVIOUS_TAG" ] && [ "$PREVIOUS_TAG" != "$IMAGE_TAG" ]; then
        echo "[deploy] rolling image back to $PREVIOUS_TAG (schema is NOT rolled back)"
        IMAGE_TAG="$PREVIOUS_TAG" docker compose up -d --no-deps app web || true
    fi
    exit 4   # the EXIT trap lifts maintenance
}

echo "[deploy] entering maintenance mode for the migration window"
docker compose exec -T app php artisan down --retry=60 || true
MAINTENANCE_ON=1

echo "[deploy] central migrations"
docker compose exec -T app php artisan migrate --force || migration_failed

# Seed module↔sector availability on the CENTRAL DB so newly-added modules (and
# new sectors for existing modules) become installable. Existing prod tenants
# already have populated module_sector rows, so ModuleStateService's ['*']
# config fallback never fires — without this seed, enabling e.g. form_generator
# throws SectorDoesNotAllowException. ModuleSectorSeeder is idempotent
# (updateOrCreate) and expands each module's default_sectors (['*'] → all
# sectors); runs ONCE centrally, NOT per-tenant.
echo "[deploy] seeding module_sector availability (central)"
docker compose exec -T app php artisan db:seed --class="Database\\Seeders\\ModuleSectorSeeder" --force || {
    echo "[deploy] WARN: ModuleSectorSeeder failed; continuing"
}

# Assert the central module_sector pivot is populated. The seed above is
# non-fatal (|| WARN), so a silent failure would otherwise ship a GREEN deploy on
# which EVERY module is uninstallable fleet-wide (enabling any module throws
# SectorDoesNotAllowException). Fail loudly on a genuinely-empty result; stay
# quiet on a transient inability to run the probe — an unset sentinel is treated
# as "unknown", not "empty", so we do NOT fail on it.
echo "[deploy] verifying module_sector availability was seeded (central)"
MS_OUT=$(docker compose exec -T app php artisan tinker --execute='echo "MSCHECK:".\DB::table("module_sector")->count().":END";' 2>/dev/null || true)
MS_ROWS=$(printf '%s' "$MS_OUT" | sed -n 's/.*MSCHECK:\([0-9]\{1,\}\):END.*/\1/p')
if [ -n "$MS_ROWS" ] && [ "$MS_ROWS" -eq 0 ]; then
    echo "[deploy] module_sector is EMPTY after ModuleSectorSeeder — modules uninstallable fleet-wide"
    migration_failed
fi

echo "[deploy] tenant migrations"
# NOT `|| true`. stancl's runForMultiple has no per-tenant try/catch, so the first
# failing tenant aborts the loop and every LATER tenant is silently skipped. Masking
# the exit code turns that into a green deploy with a half-migrated fleet.
docker compose exec -T app php artisan tenants:migrate --force || migration_failed

# tenants:migrate exiting 0 only proves it did not throw. Assert that no tenant is
# left with pending migrations before we declare the schema good.
echo "[deploy] verifying every tenant reached the target schema"
PENDING=$(docker compose exec -T app php artisan tenants:run migrate:status \
    --option='pending=1' 2>/dev/null | grep -ciE '^\s*(Pending|[YN]\s)' || true)
if [ "${PENDING:-0}" -gt 0 ]; then
    echo "[deploy] $PENDING tenant(s) still report pending migrations"
    migration_failed
fi

# Re-seed loan permissions across all tenants so newly-added permission rows
# (e.g. loans.settings.manage) reach existing tenant DBs. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding loan permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\LoanPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: LoanPermissionsSeeder failed; continuing"
}

# Re-seed form_generator permissions across all tenants so the seven
# form_generator.* permission rows reach existing tenant DBs (the deploy
# creates the forms/form_fields/form_submissions tables but RolesAndPermissions
# only runs for new tenants). Idempotent (updateOrCreate on permission name);
# safe to re-run on every deploy.
echo "[deploy] re-seeding form_generator permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\FormGeneratorPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: FormGeneratorPermissionsSeeder failed; continuing"
}

# Re-seed voting (polls) permissions across all tenants so the voting.* rows
# reach existing tenant DBs and attach to the superadmin role. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding voting permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\VotingPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: VotingPermissionsSeeder failed; continuing"
}

# Re-seed member_types permissions across all tenants so the member_types.* rows
# reach existing tenant DBs and attach to the superadmin role. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding member_types permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\MemberTypePermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: MemberTypePermissionsSeeder failed; continuing"
}

# Re-seed saving_schemes permissions across all tenants so the saving_schemes.*
# rows reach existing tenant DBs and attach to the superadmin role. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding saving_schemes permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\SavingSchemesPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: SavingSchemesPermissionsSeeder failed; continuing"
}

# Re-seed product listings permissions across all tenants so the product_listings.*
# rows reach existing tenant DBs and attach to the superadmin role. Idempotent.
echo "[deploy] re-seeding product listings permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\ProductListingsPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: ProductListingsPermissionsSeeder failed; continuing"
}

# Re-seed services permissions across all tenants so the services.* rows
# reach existing tenant DBs and attach to the superadmin role. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding services permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\ServicesPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: ServicesPermissionsSeeder failed; continuing"
}

# Re-seed price_list permissions across all tenants so the price_list.* rows
# reach existing tenant DBs and attach to the superadmin role. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding price_list permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\PriceListPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: PriceListPermissionsSeeder failed; continuing"
}

# Re-seed availability permissions across all tenants so the availability.*
# rows reach existing tenant DBs and attach to the superadmin role. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding availability permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\AvailabilityPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: AvailabilityPermissionsSeeder failed; continuing"
}

# Re-seed accounting permissions across all tenants so the seven accounting.*
# rows reach existing tenant DBs and attach to the superadmin role. These were
# NEVER seeded on deploy before (the seeder was referenced only from tests), so
# every tenant that enabled accounting pre-listener had dark gates. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding accounting permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\AccountingPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: AccountingPermissionsSeeder failed; continuing"
}

# Re-seed ADR reporting permissions across all tenants so the four
# adr.reports.* rows (plus the adr_reviewer role) reach existing tenant DBs.
# Also never seeded on deploy before. Idempotent (updateOrCreate + sync); safe
# to re-run on every deploy.
echo "[deploy] re-seeding adr reporting permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\AdrPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: AdrPermissionsSeeder failed; continuing"
}

# Re-seed medicine permissions across all tenants so the medicines.* rows reach
# existing tenant DBs and attach to the superadmin role. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding medicine permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\MedicinePermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: MedicinePermissionsSeeder failed; continuing"
}

# Re-seed remittance permissions across all tenants so the remittance.* rows
# reach existing tenant DBs and attach to the superadmin role. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding remittance permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\RemittancePermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: RemittancePermissionsSeeder failed; continuing"
}

# Re-seed sub-orgs permissions across all tenants so the suborgs.* rows reach
# existing tenant DBs and attach to the superadmin role. Idempotent
# (updateOrCreate on permission name); safe to re-run on every deploy.
echo "[deploy] re-seeding sub-orgs permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\SubOrgsPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: SubOrgsPermissionsSeeder failed; continuing"
}

# Re-seed Nepal administrative divisions (provinces/districts/local levels) per
# tenant. In practice this backfills the districts.code SVG map codes fleet-wide
# via DistrictCodeSeeder, which the seeder calls — closing the recurring
# "districts.code NULL ⇒ blank choropleth" drift class where reference data
# never ran on existing tenants. The seeder is now idempotency-guarded: when the
# divisions already exist it ONLY runs DistrictCodeSeeder (a pure UPDATE-by-name)
# and never re-inserts, so re-running it every deploy cannot duplicate rows.
echo "[deploy] re-seeding Nepal administrative divisions / district codes per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\NepalAdministrativeDivisionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: NepalAdministrativeDivisionsSeeder failed; continuing"
}

# Assert the per-tenant permission re-seed actually reached every tenant.
# member_types.* is re-seeded UNCONDITIONALLY for every tenant above
# (MemberTypePermissionsSeeder does not gate on module install), so its absence
# on any tenant means that tenant's db:seed silently seeded nothing — the exact
# "green deploy, dark gates" failure mode this step exists to catch. Count the
# tenants missing it and fail only on a definite positive count; a transient
# inability to run the probe leaves the sentinel unset and does NOT fail.
echo "[deploy] verifying representative permissions reached every tenant"
PERM_PROBE='$bad=0;foreach(\App\Models\Tenant::all() as $t){if(!$t->run(fn()=>\App\Models\Permission::query()->where("name","like","member_types.%")->exists()))$bad++;}echo "PERMCHECK:".$bad.":END";'
PERM_OUT=$(docker compose exec -T app php artisan tinker --execute="$PERM_PROBE" 2>/dev/null || true)
PERM_BAD=$(printf '%s' "$PERM_OUT" | sed -n 's/.*PERMCHECK:\([0-9]\{1,\}\):END.*/\1/p')
if [ -n "$PERM_BAD" ] && [ "$PERM_BAD" -gt 0 ]; then
    echo "[deploy] $PERM_BAD tenant(s) missing member_types.* permissions after per-tenant re-seed"
    migration_failed
fi

echo "[deploy] syncing API endpoint registry"
docker compose exec -T app php artisan apis:sync || {
    echo "[deploy] WARN: apis:sync failed; continuing"
}

echo "[deploy] seeding API endpoint descriptions (preserves human-edited entries)"
docker compose exec -T app php artisan db:seed --class=ApiEndpointDescriptionsSeeder --force || {
    echo "[deploy] WARN: ApiEndpointDescriptionsSeeder failed; continuing"
}

# Schema is confirmed good on every tenant — lift the gate. This must happen
# before the smoke test, otherwise /up returns 503 and trips the rollback.
echo "[deploy] leaving maintenance mode"
docker compose exec -T app php artisan up
MAINTENANCE_ON=0

# Cache-warm as the runtime user (www-data), NOT root. `storage` is a
# persisted named volume, so compiled views written here survive across
# deploys. If they are written as root:root, php-fpm (www-data) can never
# rewrite a stale compiled blade → it 500s with "Permission denied" and the
# old (possibly broken) compiled view sticks forever. Running these as
# www-data keeps every artifact owned by the user that serves them.
echo "[deploy] cache warm"
docker compose exec -T -u www-data app php artisan config:cache
docker compose exec -T -u www-data app php artisan route:cache  || echo "  route:cache skipped"
docker compose exec -T -u www-data app php artisan event:cache  || true
docker compose exec -T -u www-data app php artisan view:cache   || true
docker compose exec -T -u www-data app php artisan storage:link || true

# Safety net: reclaim ownership of the persisted caches for www-data in case
# any earlier step (migrations, seeders, a prior root-run deploy) left
# root-owned files behind. Without this, a single stale root-owned compiled
# view is enough to wedge a page on a permanent 500.
docker compose exec -T -u root app chown -R www-data:www-data storage/framework bootstrap/cache || true

# 7) Restart queue workers so they pick up new code
docker compose exec -T app php artisan queue:restart || true

# 8) Smoke test through host nginx
SMOKE_URL="${SMOKE_URL:-https://fewaoms.com/up}"
sleep 2
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" --max-time 15 "$SMOKE_URL" || echo "000")
echo "[deploy] smoke $SMOKE_URL → HTTP $HTTP_CODE"

if [ "$HTTP_CODE" -lt 200 ] || [ "$HTTP_CODE" -ge 400 ]; then
    echo "[deploy] SMOKE FAIL — rolling back"
    if [ -n "$PREVIOUS_TAG" ] && [ "$PREVIOUS_TAG" != "$IMAGE_TAG" ]; then
        echo "[deploy] rolling back to $PREVIOUS_TAG"
        IMAGE_TAG="$PREVIOUS_TAG" docker compose up -d --no-deps app web
        docker tag "ghcr.io/fewatechnologies/fewaoms-saas-web:${PREVIOUS_TAG}" \
                   "ghcr.io/fewatechnologies/fewaoms-saas-web:prod" || true
    else
        echo "[deploy] no previous tag to roll back to"
    fi
    exit 3
fi

date -Is > DEPLOYED_AT.txt
echo "[deploy] OK — $IMAGE_TAG live at $(cat DEPLOYED_AT.txt)"
