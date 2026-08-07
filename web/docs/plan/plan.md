# Plan — 2025-10-17 21:00 — deploy-production

Routes to add/modify
- n/a

Controllers/Livewire components
- n/a

Blade/Livewire views
- n/a

DB migrations
- n/a

Seed updates
- Remove `php artisan db:seed --force` from the production workflow to prevent overwriting admin-managed content and configuration.
- Document that any seeders must be triggered manually (e.g., `RolesAndPermissionsSeeder`) after reviewing their safety.

API contracts
- n/a

Tests to write/run
- n/a (GitHub Actions workflow does not have a native test harness; rely on existing staging pipeline for validation).

Acceptance criteria mapping → test cases
- Deployment should not reset live settings/content → Ensure workflow no longer calls global seeder or key regeneration.

Rollback plan
- Preserve existing `previous` symlink logic so ops can relink to the prior release if deploy fails post-switch.

Time-boxed out-of-scope
- Refactoring seeders to become idempotent-safe for automated runs (future task if desired).
