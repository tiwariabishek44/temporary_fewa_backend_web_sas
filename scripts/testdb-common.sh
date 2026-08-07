#!/usr/bin/env bash
#
# testdb-common.sh — shared worktree-scoping helpers for scripts/testdb-up.sh
# and scripts/testdb-down.sh. SOURCED, never executed directly.
#
# WHY THIS EXISTS
# ---------------
# Both scripts used to resolve their config file as "$(pwd)/.env.testdb".
# `pwd` is not the worktree — agent shells reset their cwd to the SHARED main
# checkout between commands, so `scripts/testdb-up.sh foo` typed from a
# worktree session routinely wrote (and `testdb-down.sh` DELETED) the main
# checkout's .env.testdb while other sessions were relying on it. With ~30
# live worktrees that is a routine collision, not an edge case.
#
# Everything here exists to make one rule enforceable:
#   a testdb invocation may only ever touch ITS OWN worktree's .env.testdb
#   and a container that no other worktree has claimed.
#
# The claim registry is not a new state file: each worktree's own
# <root>/.env.testdb IS the claim. It records TESTDB_CONTAINER=<name> (new) or
# the legacy `container "<name>"` comment (files written by the old script).

testdb_die()  { echo "ERROR: $*" >&2; exit 1; }
testdb_warn() { echo "WARN:  $*" >&2; }
testdb_note() { echo "note:  $*" >&2; }

# --- worktree identification ---------------------------------------------

# testdb_is_linked_worktree <root> -> 0 if <root> is a LINKED worktree
# (i.e. not the main checkout). A linked worktree's git dir is
# <common>/worktrees/<name>, so it differs from the common dir.
testdb_is_linked_worktree() {
  local root="$1" gitdir commondir
  gitdir="$(git -C "$root" rev-parse --absolute-git-dir 2>/dev/null)" || return 1
  commondir="$(git -C "$root" rev-parse --git-common-dir 2>/dev/null)" || return 1
  # --git-common-dir is relative when it is simply ".git"; normalise it.
  if [[ "$commondir" != /* ]]; then
    commondir="$(cd "$root/$commondir" 2>/dev/null && pwd)" || return 1
  fi
  [[ "$gitdir" != "$commondir" ]]
}

# testdb_resolve_root <script_dir>
#
# Prints the git worktree root this invocation belongs to.
#
# Precedence:
#   1. $TESTDB_ROOT              — explicit override, wins outright.
#   2. cwd root == script root   — unambiguous, use it.
#   3. they differ               — prefer whichever is a LINKED worktree; the
#                                  main checkout is the shared resource and is
#                                  never chosen over a specific worktree.
#      both linked and different — genuinely ambiguous: refuse, ask for
#                                  TESTDB_ROOT. Refusing is the safe direction.
#   4. only one resolves         — use it.
testdb_resolve_root() {
  local script_dir="$1" script_root cwd_root

  if [[ -n "${TESTDB_ROOT:-}" ]]; then
    local forced
    forced="$(git -C "$TESTDB_ROOT" rev-parse --show-toplevel 2>/dev/null)" \
      || testdb_die "TESTDB_ROOT=$TESTDB_ROOT is not inside a git worktree."
    printf '%s\n' "$forced"
    return 0
  fi

  script_root="$(git -C "$script_dir" rev-parse --show-toplevel 2>/dev/null || true)"
  cwd_root="$(git rev-parse --show-toplevel 2>/dev/null || true)"

  if [[ -n "$script_root" && -n "$cwd_root" ]]; then
    if [[ "$script_root" == "$cwd_root" ]]; then
      printf '%s\n' "$script_root"
      return 0
    fi
    local script_linked=1 cwd_linked=1
    testdb_is_linked_worktree "$script_root" || script_linked=0
    testdb_is_linked_worktree "$cwd_root"    || cwd_linked=0
    if (( script_linked && cwd_linked )); then
      testdb_die "Ambiguous worktree: cwd is $cwd_root but the script lives in $script_root.
       Both are linked worktrees. Re-run with TESTDB_ROOT=<the one you mean>."
    fi
    if (( script_linked )); then
      testdb_note "cwd is $cwd_root (main checkout) — using the script's worktree $script_root."
      printf '%s\n' "$script_root"
      return 0
    fi
    testdb_note "script lives in $script_root (main checkout) — using cwd's worktree $cwd_root."
    printf '%s\n' "$cwd_root"
    return 0
  fi

  if [[ -n "$script_root" ]]; then printf '%s\n' "$script_root"; return 0; fi
  if [[ -n "$cwd_root"    ]]; then printf '%s\n' "$cwd_root";    return 0; fi
  testdb_die "Not inside a git worktree (cwd=$PWD, script=$script_dir). Set TESTDB_ROOT."
}

# testdb_slug <root> — default container/db name derived from the worktree
# directory, so two worktrees cannot collide by both defaulting.
# Non-alphanumerics collapse to "_" (MySQL schema names are built from this).
testdb_slug() {
  local base
  base="$(basename "$1")"
  base="$(printf '%s' "$base" | tr -c 'A-Za-z0-9' '_' | sed 's/_\{2,\}/_/g; s/^_//; s/_$//')"
  printf '%s' "${base:0:24}"
}

# --- claim registry (every worktree's own .env.testdb) --------------------

# testdb_all_roots <root> — every worktree of this repo, one per line.
testdb_all_roots() {
  git -C "$1" worktree list --porcelain 2>/dev/null \
    | awk '/^worktree /{ print substr($0, 10) }'
}

# testdb_claimed_container <root> — container named by <root>/.env.testdb, if any.
# Understands both the new TESTDB_CONTAINER= key and the legacy comment line
# written by the pre-fix script, so files already on disk keep working.
testdb_claimed_container() {
  local f="$1/.env.testdb" c=''
  [[ -f "$f" ]] || return 0
  c="$(sed -n 's/^TESTDB_CONTAINER=//p' "$f" | head -1)"
  [[ -n "$c" ]] || c="$(sed -n 's/.*container "\([^"]*\)".*/\1/p' "$f" | head -1)"
  printf '%s' "$c"
}

# testdb_claimed_port <root> — DB_PORT recorded by <root>/.env.testdb, if any.
testdb_claimed_port() {
  local f="$1/.env.testdb"
  [[ -f "$f" ]] || return 0
  sed -n 's/^DB_PORT=\([0-9]\{1,\}\).*/\1/p' "$f" | head -1
}

# testdb_owner_of <container> <self_root> — prints the OTHER worktree root that
# claims <container>, or nothing. This is the guard that makes it impossible to
# clobber / kill another session's test DB.
testdb_owner_of() {
  local container="$1" self="$2" root
  while IFS= read -r root; do
    [[ -n "$root" && "$root" != "$self" ]] || continue
    if [[ "$(testdb_claimed_container "$root")" == "$container" ]]; then
      printf '%s' "$root"
      return 0
    fi
  done < <(testdb_all_roots "$self")
}

# --- port accounting ------------------------------------------------------

# testdb_ports_in_use <self_root> <self_container>
# Every host port we must not take, from three sources:
#   a) live TCP listeners,
#   b) host ports PUBLISHED BY ANY CONTAINER — including stopped ones, which
#      still own their mapping and will fail to `docker start` if we squat it,
#   c) DB_PORT recorded by any other worktree's .env.testdb.
# (b) is why three worktrees ended up all pointing at 127.0.0.1:3400: the old
# script only probed live listeners, so a stopped container's port looked free.
testdb_ports_in_use() {
  local self_root="$1" self_container="$2" root p
  # `|| true`: an empty grep result must not abort this subshell under `set -e`,
  # or the worktree claims below would be silently dropped from the result.
  # NB: strip with `sed 's/[^0-9]//g'`, NOT `tr -d ':->'` — tr reads ":->" as the
  # RANGE :;<=> (which excludes "-"), so ":3400->" came out as "3400-" and never
  # compared equal to a port number. That silently disabled this whole leg.
  { docker ps -a --format '{{.Names}}|{{.Ports}}' 2>/dev/null \
      | grep -v "^${self_container}|" \
      | sed 's/^[^|]*|//' \
      | grep -oE ':[0-9]+->' | sed 's/[^0-9]//g'; } || true
  while IFS= read -r root; do
    [[ -n "$root" && "$root" != "$self_root" ]] || continue
    p="$(testdb_claimed_port "$root")"
    [[ -n "$p" ]] && printf '%s\n' "$p"
  done < <(testdb_all_roots "$self_root")
}

testdb_port_listening() {
  { exec 3<>"/dev/tcp/127.0.0.1/$1"; } 2>/dev/null && { exec 3>&-; return 0; } || return 1
}
