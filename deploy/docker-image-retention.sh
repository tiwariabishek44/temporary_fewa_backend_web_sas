#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────
# docker-image-retention.sh — keep only the newest N builds of a repo.
#
# Our deploy pipeline tags every build `ghcr.io/.../<name>:prod-<sha>` and
# moves `:prod`. Nothing ever removed the old per-sha images, so the VPS
# accumulated hundreds of GB of stale builds. This script bounds that:
# for the given repo it keeps the newest <keep> `prod-*` images plus the
# moving `:prod`/`:latest` tags, and removes the rest.
#
# SAFETY: any image currently referenced by a container (running OR stopped)
# is ALWAYS kept, even if it falls outside the newest-N window — this is the
# rollback target, where the live container runs an older sha.
#
# Usage:
#   docker-image-retention.sh <repo> [keep=3]
#   docker-image-retention.sh ghcr.io/fewatechnologies/fewaoms-saas-web 3
#
# Idempotent and safe to run from a deploy pipeline or a cron sweep.
# ─────────────────────────────────────────────────────────────────
set -euo pipefail

REPO="${1:?usage: docker-image-retention.sh <repo> [keep]}"
KEEP="${2:-3}"

# Image IDs referenced by ANY container (protects live + rollback targets).
mapfile -t INUSE < <(docker ps -aq | xargs -r docker inspect -f '{{.Image}}' 2>/dev/null | sort -u)
is_inuse() {
    local id="$1" u
    for u in "${INUSE[@]:-}"; do [ "$u" = "$id" ] && return 0; done
    return 1
}

# All tags for this repo, newest first. CreatedAt is an RFC-3339-ish string
# (`2026-06-02 09:12:34 +0000 UTC`) so a reverse lexical sort = newest first.
mapfile -t ROWS < <(
    docker images "$REPO" --format '{{.CreatedAt}}\t{{.ID}}\t{{.Repository}}:{{.Tag}}' | sort -r
)

kept=0
removed=0
for row in "${ROWS[@]:-}"; do
    [ -z "$row" ] && continue
    id="$(awk -F'\t' '{print $2}' <<<"$row")"
    ref="$(awk -F'\t' '{print $3}' <<<"$row")"
    tag="${ref##*:}"

    # Never touch the moving pointers or dangling-for-this-repo entries.
    case "$tag" in
        prod|latest|"<none>") echo "[keep] $ref (moving/untagged)"; continue ;;
    esac

    if [ "$kept" -lt "$KEEP" ]; then
        kept=$((kept + 1)); echo "[keep] $ref (#$kept/$KEEP newest)"; continue
    fi

    if is_inuse "$id"; then
        echo "[keep] $ref (in use by a container)"; continue
    fi

    if [ "${DRY_RUN:-0}" = "1" ]; then
        echo "[DRY ] would remove $ref"; removed=$((removed + 1)); continue
    fi

    if docker rmi "$ref" >/dev/null 2>&1; then
        echo "[rmi ] $ref"; removed=$((removed + 1))
    else
        echo "[warn] could not remove $ref (in use elsewhere?)"
    fi
done

echo "[done] $REPO — kept $kept newest, removed $removed old build(s)"
