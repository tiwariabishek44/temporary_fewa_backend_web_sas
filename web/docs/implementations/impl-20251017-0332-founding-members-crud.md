# Implementation — 2025-10-17 03:32 — founding-members-crud

Changes
- Files touched:
  - app/Http/Controllers/Api/V1/Founding/MemberController.php
  - app/Livewire/Admin/Founding/MemberForm.php
  - app/Livewire/Admin/Founding/MemberTable.php
  - app/Models/FoundingMember.php
  - database/factories/FoundingMemberFactory.php
  - database/migrations/2025_10_17_031700_create_founding_members_table.php
  - database/seeders/RolesAndPermissionsSeeder.php
  - lang/en/founders.php, lang/ne/founders.php, lang/en/nav.php, lang/ne/nav.php
  - resources/views/components/icon.blade.php
  - resources/views/layouts/dashboard.blade.php
  - resources/views/livewire/admin/founding/member-form.blade.php
  - resources/views/livewire/admin/founding/member-table.blade.php
  - routes/api.php, routes/web.php
  - tests/Feature/Api/V1/FoundingMembersApiTest.php
  - tests/Feature/Admin/Founding/FoundingMemberFormTest.php
  - tests/Feature/Admin/Founding/FoundingMemberTableTest.php
- New routes:
  - GET /admin/founding-members (admin.founding.members.index)
  - GET /admin/founding-members/create (admin.founding.members.create)
  - GET /admin/founding-members/{foundingMember}/edit (admin.founding.members.edit)
  - GET /api/v1/founding-members
- New settings/keys:
  - Permissions seeded: founders.manage, founders.publish

Migrations Applied
- 2025_10_17_031700_create_founding_members_table.php

Tests
- PHPUnit:
  - `php artisan test tests/Feature/Api/V1/FoundingMembersApiTest.php --stop-on-failure`
  - `php artisan test tests/Feature/Admin/Founding/FoundingMemberFormTest.php tests/Feature/Admin/Founding/FoundingMemberTableTest.php`
- Newman:
  - Not run (unchanged collections)

Screenshots / Evidence
- n/a

Post-Deploy Checks
- Run `php artisan migrate`
- Re-run `php artisan db:seed --class=RolesAndPermissionsSeeder` (or assign founders.* permissions manually)
- Clear config cache if needed (`php artisan config:clear`)

Follow-ups
- Confirm if public web/app surfaces founding members and design necessary components when specs arrive.
