#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────
# fewaoms-offsite.sh — copy the newest local backup OFF the VPS.
#
# Destination: the fewatech cPanel host (SSH alias `fewatech-offsite`,
# key ~/.ssh/fewatech_offsite, restricted to this VPS's IP on the remote).
# rsync isn't installed there, so we scp whole files — backups are fresh
# files each night, so there is no delta to gain anyway.
#
# Runs AFTER fewaoms-backup.sh in cron. Fails loud: a backup that didn't
# actually land off-box, intact, is not a backup.
#
#   local  : $COMPOSE_DIR/backups/{mysql,storage,central}/
#   remote : ~/backups/fewaoms/{mysql,storage,central}/  (retention: OFFSITE_KEEP)
# ─────────────────────────────────────────────────────────────────
set -uo pipefail

COMPOSE_DIR="${COMPOSE_DIR:-/home/fewa/projects/fewaoms-saas}"
BK="$COMPOSE_DIR/backups"
REMOTE="${OFFSITE_REMOTE:-fewatech-offsite}"
REMOTE_DIR="${OFFSITE_DIR:-backups/fewaoms}"     # relative to remote $HOME
KEEP="${OFFSITE_KEEP:-14}"
SSH_OPTS=(-o BatchMode=yes -o ConnectTimeout=20)

newest_db="$(ls -1t "$BK"/mysql/*.sql.gz       2>/dev/null | head -1 || true)"
newest_st="$(ls -1t "$BK"/storage/*.tar.gz     2>/dev/null | head -1 || true)"
newest_cu="$(ls -1t "$BK"/central/*.tar.gz     2>/dev/null | head -1 || true)"
[ -n "$newest_db" ] || { echo "[offsite] FATAL: no local DB backup to push"; exit 1; }

echo "[offsite] $(date -Is) → $REMOTE:$REMOTE_DIR"
ssh "${SSH_OPTS[@]}" "$REMOTE" "mkdir -p '$REMOTE_DIR/mysql' '$REMOTE_DIR/storage' '$REMOTE_DIR/central'" \
    || { echo "[offsite] FATAL: cannot reach $REMOTE"; exit 1; }

push() {  # <local-file> <remote-subdir>
    local f="$1" sub="$2" base; base="$(basename "$f")"
    scp "${SSH_OPTS[@]}" -p "$f" "$REMOTE:$REMOTE_DIR/$sub/$base" \
        || { echo "[offsite] FATAL: scp $base failed"; return 1; }
    # Verify the bytes that landed: size match + gzip integrity on the remote.
    local lsz rsz
    lsz="$(stat -c%s "$f")"
    rsz="$(ssh "${SSH_OPTS[@]}" "$REMOTE" "stat -c%s '$REMOTE_DIR/$sub/$base' 2>/dev/null" || echo 0)"
    [ "$lsz" = "$rsz" ] || { echo "[offsite] FATAL: size mismatch $base (local $lsz != remote $rsz)"; return 1; }
    ssh "${SSH_OPTS[@]}" "$REMOTE" "gzip -t '$REMOTE_DIR/$sub/$base'" \
        || { echo "[offsite] FATAL: $base corrupt after transfer"; return 1; }
    echo "[offsite] pushed $sub/$base (${lsz}B, gzip-verified)"
}

push "$newest_db" mysql || exit 1
[ -n "$newest_st" ] && { push "$newest_st" storage || exit 1; }
[ -n "$newest_cu" ] && { push "$newest_cu" central || exit 1; }

# Remote retention — keep newest KEEP of each.
ssh "${SSH_OPTS[@]}" "$REMOTE" "
    ls -1t '$REMOTE_DIR'/mysql/*.sql.gz   2>/dev/null | tail -n +$((KEEP + 1)) | xargs -r rm -f
    ls -1t '$REMOTE_DIR'/storage/*.tar.gz 2>/dev/null | tail -n +$((KEEP + 1)) | xargs -r rm -f
    ls -1t '$REMOTE_DIR'/central/*.tar.gz 2>/dev/null | tail -n +$((KEEP + 1)) | xargs -r rm -f
" || echo "[offsite] WARN: remote retention step had an issue (non-fatal)"

echo "[offsite] OK — off-box copy verified on $REMOTE"
