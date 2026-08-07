#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────
# fewaoms-saas: build the production image ON this host, then deploy.
#
# Pricing-immune path — no GitHub-hosted runner minutes, no GHCR pull.
# Used by:
#   • the self-hosted GitHub runner (.github/workflows/deploy.yml), and
#   • manual operator runs when CI is unavailable.
#
# Usage:
#   SRC_DIR=/path/to/checked-out/source ./build-and-deploy.sh
#   # optional overrides:
#   IMAGE_TAG=prod-<sha>   # default: prod-<git short sha of SRC_DIR>, else prod-<unixtime>
#
# Layout assumption: this script lives in the compose project's scripts/
# dir (synced from repo deploy/), so deploy.sh sits beside it and the
# compose project root is one level up.
# ─────────────────────────────────────────────────────────────────
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
IMAGE_NAME="ghcr.io/fewatechnologies/fewaoms-saas-web"

# Source tree that contains the Dockerfile + app code to build.
SRC_DIR="${SRC_DIR:-$SCRIPT_DIR/../src}"
if [ ! -f "$SRC_DIR/Dockerfile" ]; then
    echo "ERROR: no Dockerfile at SRC_DIR=$SRC_DIR — set SRC_DIR to the checked-out source"
    exit 1
fi

# Derive a tag: explicit > git short sha > timestamp.
if [ -z "${IMAGE_TAG:-}" ]; then
    if git -C "$SRC_DIR" rev-parse --short=12 HEAD >/dev/null 2>&1; then
        IMAGE_TAG="prod-$(git -C "$SRC_DIR" rev-parse --short=12 HEAD)"
    else
        IMAGE_TAG="prod-$(date +%s)"
    fi
fi
export IMAGE_TAG

echo "[build] building ${IMAGE_NAME}:${IMAGE_TAG} from ${SRC_DIR}"
DOCKER_BUILDKIT=1 docker build \
    -t "${IMAGE_NAME}:${IMAGE_TAG}" \
    -t "${IMAGE_NAME}:prod" \
    "$SRC_DIR"

echo "[build] image built locally; handing off to deploy.sh (LOCAL_BUILD=1)"
LOCAL_BUILD=1 IMAGE_TAG="$IMAGE_TAG" "$SCRIPT_DIR/deploy.sh"

# Retention: a fresh prod-<sha> image is minted every deploy. Keep only the
# newest few and drop older builds so the VPS disk doesn't fill with stale
# images (the rollback target and any in-use image are always preserved).
# Non-fatal — a failed sweep must never fail an otherwise-good deploy.
RETENTION="$SCRIPT_DIR/docker-image-retention.sh"
if [ -x "$RETENTION" ]; then
    echo "[build] pruning old images (keep ${KEEP_IMAGES:-3})"
    "$RETENTION" "$IMAGE_NAME" "${KEEP_IMAGES:-3}" || echo "[build] WARN: image retention failed (non-fatal)"
fi
