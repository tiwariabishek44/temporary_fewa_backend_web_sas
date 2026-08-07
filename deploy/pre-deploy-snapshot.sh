#!/usr/bin/env bash
# Pre-deploy safety snapshot: dump central DB + tar central uploads.
# Cheap insurance — runs in <30s for typical-size SaaS.
#
# Output: ./snapshots/<UTC-timestamp>_<tag>/{central.sql.gz, central_uploads.tar.gz}
# Retention: keeps last 10 snapshots.

set -euo pipefail
cd "$(dirname "$0")/.."

TAG="${1:-untagged}"
TS=$(date -u +%Y%m%dT%H%M%SZ)
DIR="./snapshots/${TS}_${TAG}"
mkdir -p "$DIR"

echo "[snapshot] $DIR"

# 1) MySQL dump (central + ALL tenant DBs in one shot)
docker compose exec -T mysql sh -c '
  mysqldump -uroot -p"${MYSQL_ROOT_PASSWORD}" \
    --all-databases \
    --single-transaction \
    --quick \
    --triggers --routines --events \
    --skip-lock-tables \
    --hex-blob 2>/dev/null
' | gzip -c > "$DIR/all-databases.sql.gz"

ls -lh "$DIR/all-databases.sql.gz"

# 2) Central uploads tar (small)
docker run --rm \
    -v fewaoms_central_uploads:/src:ro \
    -v "$(realpath "$DIR")":/dst \
    alpine:3 \
    sh -c "tar czf /dst/central_uploads.tar.gz -C /src . 2>/dev/null || true"

# Tenant uploads can be huge — we skip in pre-deploy snapshot.
# Nightly offsite backup handles them separately.

# 3) Retain only last 10 snapshots
cd ./snapshots
ls -1dt */ 2>/dev/null | tail -n +11 | xargs -r rm -rf

echo "[snapshot] OK"
