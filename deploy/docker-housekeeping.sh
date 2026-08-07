#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────
# docker-housekeeping.sh — nightly disk hygiene for the shared VPS.
#
# Bounds Docker disk growth WITHOUT touching the daemon (no restart, no
# downtime). Run by cron. Three layers:
#
#   1. Image retention — keep the newest N `prod-*` builds per app image and
#      drop older ones (live + rollback images are always protected). Repos
#      are auto-discovered, so new ghcr.io/fewatechnologies/* apps are covered
#      with no edit here.
#   2. Dangling images — remove untagged leftovers.
#   3. BuildKit cache cap — LRU-evict the build cache down to a hard size
#      ceiling (`buildx prune --max-used-space`). Unlike `prune -af` this keeps
#      recent layers warm, so incremental builds stay fast.
#
# Companion to the per-deploy retention hook in build-and-deploy.sh: that keeps
# the just-deployed app tidy; this sweeps every app (incl. ones that deploy
# from their own repos) on a schedule and enforces the cache ceiling.
#
# Install:  cp to /home/fewa/scripts/  &&  chmod +x
# Cron:     30 3 * * *  /home/fewa/scripts/docker-housekeeping.sh
# ─────────────────────────────────────────────────────────────────
set -uo pipefail

# ─── DATA-SAFETY INVARIANT ───────────────────────────────────────
# This script touches IMAGES and BUILD CACHE only — never volumes. Do NOT
# add `docker volume prune`, `docker system prune`, or any `--volumes`
# prune here: those delete live DB / uploads data. Image & cache pruning
# can never affect a volume, and it must stay that way.
# ─────────────────────────────────────────────────────────────────

KEEP_IMAGES="${KEEP_IMAGES:-3}"        # newest builds to keep per app
CACHE_MAX="${CACHE_MAX:-15GB}"         # BuildKit cache size ceiling
REPO_PREFIX="${REPO_PREFIX:-ghcr.io/fewatechnologies/}"
RETENTION="$(dirname "$0")/docker-image-retention.sh"
[ -x "$RETENTION" ] || RETENTION="/home/fewa/scripts/docker-image-retention.sh"

echo "===== docker-housekeeping $(date -Is) ====="

# 1) Per-app image retention across every fewatechnologies repo present.
mapfile -t REPOS < <(
    docker images --format '{{.Repository}}' \
        | grep -F "$REPO_PREFIX" | sort -u
)
if [ "${#REPOS[@]}" -eq 0 ]; then
    echo "[housekeep] no $REPO_PREFIX images found"
else
    for repo in "${REPOS[@]}"; do
        "$RETENTION" "$repo" "$KEEP_IMAGES" || echo "[housekeep] WARN retention failed for $repo"
    done
fi

# 2) Dangling images.
echo "[housekeep] pruning dangling images"
docker image prune -f >/dev/null 2>&1 || true

# 3) Cap the BuildKit cache (keeps recent layers; evicts oldest beyond cap).
echo "[housekeep] capping build cache at $CACHE_MAX"
docker buildx prune -f --max-used-space="$CACHE_MAX" >/dev/null 2>&1 \
    || docker builder prune -f >/dev/null 2>&1 || true

# 4) Report.
echo "[housekeep] post-sweep usage:"
docker system df
echo "[housekeep] disk: $(df -h / | awk 'NR==2{print $3" used / "$2" ("$5")"}')"
echo "===== done $(date -Is) ====="
