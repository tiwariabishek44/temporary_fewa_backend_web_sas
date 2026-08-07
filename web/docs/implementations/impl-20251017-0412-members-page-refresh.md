# Implementation — 2025-10-17 04:12 — members-page-refresh

Changes
- Files touched:
  - app/Services/PublicSite/MembersDirectory.php
  - app/Http/Controllers/Web/PublicMembersController.php
  - resources/views/public/members.blade.php
  - resources/views/components/public/member-avatar.blade.php
  - lang/en/members.php, lang/ne/members.php
  - tests/Feature/Public/MembersDirectoryPageTest.php
  - tests/Unit/Services/PublicSite/MembersDirectoryTest.php
- New routes:
  - None
- New settings/keys:
  - None

Migrations Applied
- n/a

Tests
- PHPUnit:
  - `php artisan test tests/Unit/Services/PublicSite/MembersDirectoryTest.php`
  - `php artisan test tests/Feature/Public/MembersDirectoryPageTest.php`
- Newman:
  - Not run (unchanged)

Screenshots / Evidence
- Not captured (render verified via automated assertions)

Post-Deploy Checks
- Clear `public_members_board_*` and `public_members_directory_v3_*` cache entries if stale data persists.
- Warm `/members` page to ensure signed URLs regenerated.

Follow-ups
- Consider aligning numeric pagination with design system guidance or documenting the exception explicitly.
