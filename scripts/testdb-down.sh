#!/usr/bin/env bash
#
# testdb-down.sh — tear down the throwaway MySQL container created by
# scripts/testdb-up.sh FOR THIS WORKTREE, and remove this worktree's
# .env.testdb.
#
# Usage:
#   scripts/testdb-down.sh [name]
#
#   [name]   defaults to whatever this worktree's .env.testdb claims, else to
#            the worktree's directory slug. "<name>" maps to container
#            "<name>-testdb".
#
# Env overrides:
#   TESTDB_ROOT  force the worktree root to operate on (bypasses detection)
#
# WORKTREE SCOPING (2026-07-21). This script previously did:
#     ENV_FILE="$(pwd)/.env.testdb"
# `pwd` is not the worktree — agent shells reset cwd to the SHARED main
# checkout between commands, so one agent finishing tore the config file out
# from under every other session. Two hard rules now hold:
#
#   * the ONLY file this script may delete is <this worktree>/.env.testdb, and
#     only when that file claims the container being removed;
#   * a container claimed by ANOTHER worktree's .env.testdb is never touched.
#
# A container that no worktree claims (e.g. one whose config file was already
# destroyed by the old script) can still be reaped, but only if you name it
# explicitly — never as a side effect of a bare `testdb-down.sh`.
#
# Safe to run repeatedly.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/testdb-common.sh
source "$SCRIPT_DIR/testdb-common.sh"

ROOT="$(testdb_resolve_root "$SCRIPT_DIR")"
ENV_FILE="$ROOT/.env.testdb"
CLAIMED="$(testdb_claimed_container "$ROOT")"

NAME="${1:-}"
if [[ -n "$NAME" ]]; then
  if [[ ! "$NAME" =~ ^[A-Za-z0-9_-]+$ ]]; then
    echo "Usage: scripts/testdb-down.sh [name]   (name: [A-Za-z0-9_-])" >&2
    exit 2
  fi
  CONTAINER="${NAME%-testdb}-testdb"
  EXPLICIT=1
else
  EXPLICIT=0
  if [[ -n "$CLAIMED" ]]; then
    CONTAINER="$CLAIMED"
  else
    CONTAINER="$(testdb_slug "$ROOT")-testdb"
  fi
fi

command -v docker >/dev/null || { echo "docker not found on PATH" >&2; exit 1; }

echo "worktree  : $ROOT"
echo "target    : $CONTAINER"

# --- guard 1: never kill a container another worktree has claimed ---------
OWNER="$(testdb_owner_of "$CONTAINER" "$ROOT")"
if [[ -n "$OWNER" ]]; then
  testdb_die "Container '$CONTAINER' is claimed by another worktree:
         $OWNER/.env.testdb
       Refusing to touch it. Run testdb-down from THAT worktree if you really
       mean to tear it down."
fi

# --- guard 2: only remove what we own, or what nobody owns (named only) ---
if [[ -n "$CLAIMED" && "$CLAIMED" == "$CONTAINER" ]]; then
  :   # ours — proceed
elif (( EXPLICIT )); then
  testdb_note "'$CONTAINER' is not claimed by any worktree — reaping it as an orphan."
else
  testdb_die "This worktree's .env.testdb claims '${CLAIMED:-<none>}', not '$CONTAINER'.
       Nothing to do. Name the container explicitly if you meant something else."
fi

if docker ps -a --format '{{.Names}}' | grep -qx "$CONTAINER"; then
  docker rm -f "$CONTAINER" >/dev/null
  echo "Removed container $CONTAINER."
else
  echo "No container named $CONTAINER."
fi

# --- remove ONLY this worktree's config, and only if it claims this container ---
if [[ -f "$ENV_FILE" && "$CLAIMED" == "$CONTAINER" ]]; then
  rm -f "$ENV_FILE"
  echo "Removed $ENV_FILE."
elif [[ -f "$ENV_FILE" ]]; then
  echo "Left $ENV_FILE untouched (it claims '${CLAIMED:-<none>}', not '$CONTAINER')."
else
  echo "No $ENV_FILE to remove."
fi
