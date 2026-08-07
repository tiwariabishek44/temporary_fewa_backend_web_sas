#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────
# fewaoms-backup.sh — nightly full backup (independent of deploys).
#
# Captures everything needed to rebuild the app's state from scratch:
#   • ALL databases  (central + every tenant) — one consistent mysqldump
#   • the storage volume (private docs, tenant uploads, generated files)
#   • the central_uploads volume (central `public` disk, nested at
#     storage/app/public — a SEPARATE named volume, not visible to a plain
#     mount of fewaoms_storage, so it needs its own tar)
#
# Unlike pre-deploy-snapshot.sh (which only runs when you deploy and lives
# on the same disk), this runs on a schedule and is the input to the offsite
# push. Backups that aren't verified are worthless, so this FAILS LOUD if the
# dump is missing, corrupt, or implausibly small.
#
# Local output: $COMPOSE_DIR/backups/{mysql,storage,central}/  (retention: KEEP)
# Offsite:      handled by fewaoms-offsite.sh (run after this in cron).
# ─────────────────────────────────────────────────────────────────
set -euo pipefail

COMPOSE_DIR="${COMPOSE_DIR:-/home/fewa/projects/fewaoms-saas}"
KEEP="${KEEP_BACKUPS:-14}"
STORAGE_VOLUME="${STORAGE_VOLUME:-fewaoms_storage}"
CENTRAL_VOLUME="${CENTRAL_VOLUME:-fewaoms_central_uploads}"
# Storage is known to be ~575 MB; a tar smaller than this floor means the
# capture silently failed (an empty tar.gz is a valid ~20-byte gzip).
STORAGE_MIN_BYTES="${STORAGE_MIN_BYTES:-1000000}"   # 1 MB low-water mark
cd "$COMPOSE_DIR"

TS="$(date -u +%Y%m%dT%H%M%SZ)"
BK="$COMPOSE_DIR/backups"
DB_OUT="$BK/mysql/all-databases_${TS}.sql.gz"
ST_OUT="$BK/storage/storage_${TS}.tar.gz"
CU_OUT="$BK/central/central-uploads_${TS}.tar.gz"
mkdir -p "$BK/mysql" "$BK/storage" "$BK/central"

echo "[backup] $TS — starting"

# 1) All databases — central + every tenant, transactionally consistent.
docker compose exec -T mysql sh -c '
  mysqldump -uroot -p"${MYSQL_ROOT_PASSWORD}" \
    --all-databases --single-transaction --quick \
    --triggers --routines --events --skip-lock-tables --hex-blob 2>/dev/null
' | gzip -c > "$DB_OUT"

# 2) Storage volume (private files, tenant uploads, everything under storage/).
#    NO `2>/dev/null || true`: a swallowed tar failure still writes a valid
#    ~20-byte gzip and would report OK while capturing nothing. Let tar's
#    non-zero exit abort (stderr → this script's stderr, captured by cron log).
docker run --rm -v "${STORAGE_VOLUME}":/src:ro -v "$BK/storage":/dst alpine:3 \
    sh -c "tar czf /dst/storage_${TS}.tar.gz -C /src ." \
    || { echo "[backup] FATAL: storage tar failed (${STORAGE_VOLUME})"; exit 1; }

# 3) Central uploads volume (central `public` disk — a SEPARATE named volume
#    nested at storage/app/public, invisible to the fewaoms_storage mount).
#    May LEGITIMATELY be empty, so it gets integrity checks but NO size floor.
docker run --rm -v "${CENTRAL_VOLUME}":/src:ro -v "$BK/central":/dst alpine:3 \
    sh -c "tar czf /dst/central-uploads_${TS}.tar.gz -C /src ." \
    || { echo "[backup] FATAL: central uploads tar failed (${CENTRAL_VOLUME})"; exit 1; }

# 4) Verify the DB dump — a silently-empty backup is the worst outcome.
gzip -t "$DB_OUT" || { echo "[backup] FATAL: $DB_OUT is not valid gzip"; exit 1; }
SZ=$(stat -c%s "$DB_OUT")
[ "$SZ" -gt 100000 ] || { echo "[backup] FATAL: DB dump only ${SZ}B — refusing"; exit 1; }
# Confirm it actually contains schemas. grep -c reads the whole stream, so
# zcat finishes cleanly (no SIGPIPE false-negative under `set -o pipefail`).
NCREATE="$(zcat "$DB_OUT" | grep -ciE 'CREATE TABLE' || true)"
[ "${NCREATE:-0}" -gt 0 ] || { echo "[backup] FATAL: no CREATE TABLE statements in dump"; exit 1; }
echo "[backup] verified: ${NCREATE} CREATE TABLE stmts"

# 5) Verify the storage tar — gzip header + full read (catches truncation) +
#    size floor (catches the empty/failed-capture case the DB dump verifies for).
gzip -t "$ST_OUT" || { echo "[backup] FATAL: $ST_OUT is not valid gzip"; exit 1; }
tar tzf "$ST_OUT" >/dev/null || { echo "[backup] FATAL: storage tar unreadable/truncated"; exit 1; }
ST_SZ=$(stat -c%s "$ST_OUT")
[ "$ST_SZ" -gt "$STORAGE_MIN_BYTES" ] \
    || { echo "[backup] FATAL: storage tar only ${ST_SZ}B (< ${STORAGE_MIN_BYTES}B floor) — likely empty/failed capture"; exit 1; }
echo "[backup] verified: storage tar ${ST_SZ}B"

# 6) Verify the central uploads tar — integrity ONLY. This volume can be
#    legitimately empty (an empty tar is valid), so NO size floor here.
gzip -t "$CU_OUT" || { echo "[backup] FATAL: $CU_OUT is not valid gzip"; exit 1; }
tar tzf "$CU_OUT" >/dev/null || { echo "[backup] FATAL: central uploads tar unreadable/truncated"; exit 1; }
CU_SZ=$(stat -c%s "$CU_OUT")
echo "[backup] verified: central uploads tar ${CU_SZ}B (integrity-only, empty is OK)"

# 7) Retention — keep newest KEEP of each (oldest pruned).
ls -1dt "$BK"/mysql/*.sql.gz          2>/dev/null | tail -n +"$((KEEP + 1))" | xargs -r rm -f
ls -1dt "$BK"/storage/*.tar.gz        2>/dev/null | tail -n +"$((KEEP + 1))" | xargs -r rm -f
ls -1dt "$BK"/central/*.tar.gz        2>/dev/null | tail -n +"$((KEEP + 1))" | xargs -r rm -f

iec() { numfmt --to=iec "$1" 2>/dev/null || echo "${1}B"; }
echo "[backup] $TS OK — db=$(iec "$SZ"), storage=$(iec "$ST_SZ"), central=$(iec "$CU_SZ")"
