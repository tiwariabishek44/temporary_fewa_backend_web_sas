#!/usr/bin/env bash
#
# testdb-up.sh — spin up an isolated, throwaway MySQL 8 container for THIS
# worktree and write that worktree's .env.testdb.
#
# WHY: phpunit.xml fails CLOSED (its DB_* point at disabled.invalid) so a run
# that supplies no DB config errors instead of wiping the developer's real
# MySQL on 127.0.0.1:3306. This script gives the run a safe, private database
# to point at. The tenant test suite needs MySQL 8 (local MariaDB rejects the
# CAST('null' AS JSON) generated columns), which is why we run a container.
#
# WORKTREE SCOPING (2026-07-21): the config file is resolved from the git
# worktree this invocation belongs to — NOT from `pwd`. Agent shells reset cwd
# to the shared main checkout between commands, so the old `$(pwd)/.env.testdb`
# routinely clobbered the main checkout's file while other sessions depended on
# it. See scripts/testdb-common.sh for the resolution rules.
#
# Usage:
#   scripts/testdb-up.sh [name] [port]
#
#   [name]   short slug. Defaults to this worktree's directory name, so two
#            worktrees can never collide by both taking the default. Container
#            becomes "<name>-testdb"; databases "<name>_100" (central) and
#            "<name>_101" (tenant).
#   [port]   optional host port. Auto-picks a free port in 3400-3499 if omitted
#            — "free" now also excludes ports published by STOPPED containers
#            and ports claimed by another worktree's .env.testdb.
#
# Env overrides:
#   TESTDB_ROOT  force the worktree root to operate on (bypasses detection)
#   TESTDB_MEM   container memory cap (default 1536m — be a good fleet citizen)
#   TESTDB_IMAGE mysql image (default mysql:8.0)
#   TESTDB_FORCE =1 to overwrite this worktree's .env.testdb even when it still
#                points at a different, existing container
#
# Refuses to touch a container claimed by another worktree's .env.testdb.
#
# Idempotent: re-running reuses an existing container of the same name and just
# re-ensures the databases + rewrites this worktree's .env.testdb.
#
# Tear down with: scripts/testdb-down.sh [name]
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/testdb-common.sh
source "$SCRIPT_DIR/testdb-common.sh"

ROOT="$(testdb_resolve_root "$SCRIPT_DIR")"
ENV_FILE="$ROOT/.env.testdb"

NAME="${1:-}"
[[ -n "$NAME" ]] || NAME="$(testdb_slug "$ROOT")"
if [[ ! "$NAME" =~ ^[A-Za-z0-9_-]+$ ]]; then
  echo "Usage: scripts/testdb-up.sh [name] [port]   (name: [A-Za-z0-9_-])" >&2
  exit 2
fi

CONTAINER="${NAME}-testdb"
CENTRAL_DB="${NAME//-/_}_100"
TENANT_DB="${NAME//-/_}_101"
MEM="${TESTDB_MEM:-1536m}"
IMAGE="${TESTDB_IMAGE:-mysql:8.0}"
ROOT_PW="root"

command -v docker >/dev/null || { echo "docker not found on PATH" >&2; exit 1; }

# --- ownership guards -----------------------------------------------------
# 1. Never adopt/restart a container another worktree has claimed.
OWNER="$(testdb_owner_of "$CONTAINER" "$ROOT")"
if [[ -n "$OWNER" ]]; then
  testdb_die "Container '$CONTAINER' is claimed by another worktree:
         $OWNER/.env.testdb
       Refusing — that session's tests are pointed at it. Pick another name,
       or just run 'scripts/testdb-up.sh' with no name to get this worktree's
       default ('$(testdb_slug "$ROOT")')."
fi

# 2. Never silently replace a live config in OUR OWN worktree either.
PREV="$(testdb_claimed_container "$ROOT")"
if [[ -n "$PREV" && "$PREV" != "$CONTAINER" ]] && docker ps -a --format '{{.Names}}' | grep -qx "$PREV"; then
  if [[ "${TESTDB_FORCE:-}" != "1" ]]; then
    testdb_die "$ENV_FILE already points at container '$PREV', which still exists.
       Tear that one down first (scripts/testdb-down.sh ${PREV%-testdb})
       or re-run with TESTDB_FORCE=1 to overwrite."
  fi
  testdb_warn "TESTDB_FORCE=1 — overwriting a config that pointed at '$PREV'."
fi

# --- start / reuse container ---------------------------------------------
EXPLICIT_PORT="${2:-}"
PORT=""

refresh_taken() { mapfile -t TAKEN < <(testdb_ports_in_use "$ROOT" "$CONTAINER" | sort -un); }
port_taken() {
  local p="$1" t
  for t in ${TAKEN+"${TAKEN[@]}"}; do [[ "$t" == "$p" ]] && return 0; done
  testdb_port_listening "$p"
}

create_container() {  # $1 = host port; 0 = created, 2 = port raced, 1 = other failure
  local p="$1" out rc=0
  out="$(docker run -d --name "$CONTAINER" \
      -p "127.0.0.1:${p}:3306" \
      --memory="$MEM" \
      --label "fewaoms.testdb.worktree=$ROOT" \
      -e MYSQL_ROOT_PASSWORD="$ROOT_PW" \
      -e MYSQL_DATABASE="$TENANT_DB" \
      "$IMAGE" \
      --innodb-flush-log-at-trx-commit=0 --innodb-doublewrite=0 --skip-log-bin 2>&1)" || rc=$?
  (( rc == 0 )) && return 0
  # Docker leaves the named-but-unstarted container behind on a bind failure.
  docker rm -f "$CONTAINER" >/dev/null 2>&1 || true
  if grep -qi 'port is already allocated\|address already in use' <<<"$out"; then
    return 2
  fi
  echo "$out" >&2
  return 1
}

if docker ps -a --format '{{.Names}}' | grep -qx "$CONTAINER"; then
  # Existing container: keep whatever port it already publishes.
  PORT="$(docker port "$CONTAINER" 3306/tcp 2>/dev/null | head -1 | sed 's/.*://')"
  [[ -n "$PORT" ]] || testdb_die "Container $CONTAINER exists but publishes no 3306 mapping. Remove it first."
  if docker ps --format '{{.Names}}' | grep -qx "$CONTAINER"; then
    echo "Reusing running container $CONTAINER (host port $PORT)."
  else
    echo "Starting existing (stopped) container $CONTAINER (host port $PORT)."
    docker start "$CONTAINER" >/dev/null
  fi
elif [[ -n "$EXPLICIT_PORT" ]]; then
  refresh_taken
  port_taken "$EXPLICIT_PORT" && testdb_die "Port $EXPLICIT_PORT is in use, published by an existing container, or claimed by another worktree."
  echo "Creating container $CONTAINER on 127.0.0.1:$EXPLICIT_PORT (mem $MEM, image $IMAGE)."
  create_container "$EXPLICIT_PORT" || testdb_die "Could not bind 127.0.0.1:$EXPLICIT_PORT."
  PORT="$EXPLICIT_PORT"
else
  # Auto-pick. `docker run` is the only atomic claim on a port, so a lost race
  # against a concurrent testdb-up just means: re-scan and try the next one.
  for attempt in $(seq 1 25); do
    refresh_taken
    PORT=""
    for p in $(seq 3400 3499); do
      if ! port_taken "$p"; then PORT="$p"; break; fi
    done
    [[ -n "$PORT" ]] || testdb_die "No free port found in 3400-3499."
    echo "Creating container $CONTAINER on 127.0.0.1:$PORT (mem $MEM, image $IMAGE)."
    rc=0; create_container "$PORT" || rc=$?
    (( rc == 0 )) && break
    (( rc == 2 )) || testdb_die "docker run failed for $CONTAINER."
    testdb_warn "Port $PORT was taken by a concurrent run — retrying (attempt $attempt)."
    PORT=""
    sleep 1
  done
  [[ -n "$PORT" ]] || testdb_die "Gave up finding a free port after 25 attempts."
fi

# --- wait for TCP + auth --------------------------------------------------
echo -n "Waiting for MySQL to accept connections"
for i in $(seq 1 90); do
  if docker exec "$CONTAINER" mysql -uroot -p"$ROOT_PW" -e "SELECT 1" >/dev/null 2>&1; then
    echo " — ready (${i}s)."; break
  fi
  echo -n "."; sleep 1
  [[ "$i" == 90 ]] && { echo; echo "Timed out waiting for $CONTAINER." >&2; exit 1; }
done

# --- ensure databases + a privileged user (parallel workers CREATE per-token DBs) ---
docker exec "$CONTAINER" mysql -uroot -p"$ROOT_PW" -e "
  CREATE DATABASE IF NOT EXISTS \`$CENTRAL_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE DATABASE IF NOT EXISTS \`$TENANT_DB\`  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER IF NOT EXISTS 'database_user'@'%' IDENTIFIED WITH mysql_native_password BY 'Suxen++';
  GRANT ALL PRIVILEGES ON *.* TO 'database_user'@'%' WITH GRANT OPTION;
  FLUSH PRIVILEGES;"

# --- write <worktree>/.env.testdb (gitignored) ----------------------------
cat > "$ENV_FILE" <<EOF
# Auto-generated by scripts/testdb-up.sh — DO NOT COMMIT (.gitignore'd).
# Points this worktree's tests at the throwaway container "$CONTAINER".
# worktree: $ROOT
#
# TESTDB_CONTAINER below is this worktree's CLAIM on that container: testdb-up
# refuses to reuse it from another worktree and testdb-down refuses to remove
# it from another worktree. Don't hand-edit it.
#
# phpunit.xml fails closed, so you must get these into the shell env BEFORE
# phpunit (a plain \`APP_ENV=testing phpunit\` will NOT read them). Source it:
#     set -a; source .env.testdb; set +a
TESTDB_CONTAINER=$CONTAINER
APP_ENV=testing
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=$PORT
DB_DATABASE=$TENANT_DB
DB_CENTRAL_DATABASE=$CENTRAL_DB
DB_USERNAME=root
DB_PASSWORD=root
EOF

cat <<EOF

Test DB ready.
  worktree  : $ROOT
  container : $CONTAINER  (127.0.0.1:$PORT, mem $MEM)
  central   : $CENTRAL_DB
  tenant    : $TENANT_DB
  wrote     : $ENV_FILE  (gitignored)

Run tests (source first — required, phpunit fails closed):
  cd $ROOT
  set -a; source .env.testdb; set +a
  vendor/bin/phpunit                          # serial
  # parallel needs the paratest follow-up (PHP 8.4) — see tests/README-testing.md

Tear down when done:
  scripts/testdb-down.sh $NAME
EOF
