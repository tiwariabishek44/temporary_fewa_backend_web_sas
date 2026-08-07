# Implementation — 2025-10-17 21:05 — deploy-production

Changes
- Files touched:
  - .github/workflows/deploy-production.yml
- New routes:
  - n/a
- New settings/keys:
  - n/a

Migrations Applied
- n/a

Tests
- PHPUnit:
  - Passed: not run (workflow change only)
- Newman:
  - Collection: n/a
  - Summary: n/a

Screenshots / Evidence
- n/a

Post-Deploy Checks
- Verify GitHub Action secrets exist: `PROD_HOST`, `PROD_USER`, `PROD_APP_PATH`, `PROD_PHP_BIN`, `PROD_PHP_FPM_SERVICE`, `PROD_HEALTHCHECK_URL`, `PROD_SSH_KEY`, optional `PROD_DB_DUMP_CMD`.
- Confirm production symlink structure (`current`, `previous`, `releases/`) before first run.

Follow-ups
- Consider hardening individual seeders for future automated runs if ops want deterministic RBAC or settings refreshes.
