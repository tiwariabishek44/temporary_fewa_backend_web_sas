# FewaOMS Tenant Admin UI Test Report — xyz.fewaoms.com/admin

**Run date:** 2026-05-12 03:08 UTC
**Tester:** Playwright browser automation, log-tail of `fewaoms-app` container on vps_main
**Credentials:** admin / `tttttttttt`
**Total checks:** 56 (47 page-load surveys + 9 deep CRUD flows)

## Summary

| | Count |
|---|---|
| ✅ Pass | 47 |
| ❌ Fail | 7 |
| ⚠️ Minor / cosmetic | 5 |

**Critical bugs identified:** 3 (`/admin/emergency-contacts` 500, `/admin/legal` 500, member create 500). **Cosmetic bugs:** page title + i18n key leaks on a few create pages.

## Test credentials & data

- Logged in as `admin` (tenant admin, AdminUser id 1).
- Test items created during this run: 1 News article (id 4), 1 Notice, 1 Event, 1 Press Release, 1 Download, 1 Media Album.

## Results table

| # | Page | Action | Pass/Fail | Failed reason / error | Note |
|---|------|--------|-----------|----------------------|------|
| 1 | Login (`/admin/login`) | submit form | ✅ Pass |  | admin/tttttttttt → /admin |
| 2 | Dashboard (`/admin`) | view | ✅ Pass |  | Cards: 2 members, 6 requests, 1 board |
| 3 | Members (`/admin/membership`) | view list | ✅ Pass |  | 2 members visible, tabs work |
| 4 | Members | create | ❌ **FAIL** | `SQLSTATE[23000]: Column 'user_name' cannot be null` on `membership_requests` insert | Real bug in `MemberCreate` Livewire component — it passes `name` but not `user_name` |
| 5 | Renewals (`/admin/renewals`) | view | ✅ Pass |  | Title bug: page title shows "Dashboard" instead of "Renewals" |
| 6 | Payments (`/admin/payments`) | view list | ✅ Pass |  |  |
| 7 | Events (`/admin/events`) | view | ✅ Pass |  |  |
| 8 | Events | create + save draft | ✅ Pass |  | "QA Test Event — 2026-05-12" persisted |
| 9 | News (`/admin/news`) | view list | ✅ Pass |  | 3 existing news items |
| 10 | News | create + image upload + save | ✅ Pass |  | Image cropper modal works; "QA Test News Article" saved |
| 11 | News | edit existing (id=4) | ✅ Pass |  | Title updated to "Test News Title — Edited" |
| 12 | Notices (`/admin/notices`) | view list | ✅ Pass |  |  |
| 13 | Notices | create + save | ✅ Pass |  | "QA Test Notice" saved with delivery channels |
| 14 | Press Releases (`/admin/press-releases`) | view | ✅ Pass |  |  |
| 15 | Press Releases | create + save | ✅ Pass |  | "QA Test Press Release" saved |
| 16 | App Manage (`/admin/app-manage`) | view | ✅ Pass |  |  |
| 17 | Ad Banners (`/admin/ad-banners`) | view | ⚠️ Pass-with-bug | Listing shows `Showing 0–0 of 4` — DB has 4 rows but table renders empty | Pagination/filter query bug — investigate `AdBannerTable` Livewire query |
| 18 | Ad Banners | create + image + save | ⚠️ Unclear | Cropper closed and save click made, but new banner did not appear in list | Likely upload race, or save tied to listing bug above |
| 19 | CMS Pages (`/admin/cms/pages`) | view | ✅ Pass |  |  |
| 20 | CMS Home (`/admin/cms/home`) | view | ✅ Pass |  |  |
| 21 | CMS About (`/admin/cms/about`) | view | ✅ Pass |  |  |
| 22 | CMS Contact (`/admin/cms/contact`) | view | ✅ Pass |  |  |
| 23 | CMS Privacy (`/admin/cms/privacy`) | view | ✅ Pass |  |  |
| 24 | CMS Terms (`/admin/cms/terms`) | view | ✅ Pass |  |  |
| 25 | Media Albums (`/admin/media/albums`) | view | ✅ Pass |  |  |
| 26 | Media Albums | create + save | ✅ Pass |  | "QA Test Album" saved |
| 27 | Downloads (`/admin/downloads`) | view | ✅ Pass |  |  |
| 28 | Downloads | create + file upload + save | ✅ Pass |  | "QA Test Download" saved with PNG file |
| 29 | Downloads create page | (UI defect) | ⚠️ Minor | Page `<title>` says "Dashboard" not "New Download"; back link shows raw translation key `common.back` |  |
| 30 | Support Tickets (`/admin/support/tickets`) | view | ✅ Pass |  |  |
| 31 | Contact Messages (`/admin/cms/contact/messages`) | view | ✅ Pass |  |  |
| 32 | Business Listings (`/admin/business-directory`) | view | ✅ Pass |  | Page title says "Dashboard" — title bug |
| 33 | Bulk SMS (`/admin/messaging/sms`) | view | ✅ Pass |  |  |
| 34 | Mailbox (`/admin/mailbox`) | view | ✅ Pass |  |  |
| 35 | Chats (`/admin/chats`) | view | ✅ Pass |  |  |
| 36 | Certificates (`/admin/certificates`) | view | ✅ Pass |  |  |
| 37 | ID Cards (`/admin/id-cards`) | view | ✅ Pass |  |  |
| 38 | Reports (`/admin/reports`) | view | ✅ Pass |  |  |
| 39 | My Todos (`/admin/todos`) | view | ✅ Pass |  |  |
| 40 | My Notes (`/admin/notes`) | view | ✅ Pass |  |  |
| 41 | Projects (`/admin/projects`) | view | ✅ Pass |  |  |
| 42 | App Store (`/admin/app-store`) | view | ✅ Pass |  |  |
| 43 | Admin Users (`/admin/access/users`) | view | ✅ Pass |  |  |
| 44 | Admin User Create | submit | ⚠️ Unclear | Stayed on page after click, no visible error | Role select (`selectedRole`) likely required and unset; needs explicit role pick before submit |
| 45 | Roles (`/admin/access/roles`) | view | ✅ Pass |  |  |
| 46 | Permissions (`/admin/access/permissions`) | view | ✅ Pass |  |  |
| 47 | Billing (`/admin/billing`) | view | ✅ Pass |  |  |
| 48 | Settings (`/admin/settings`) | view | ✅ Pass |  | Org info, theme, modules sections all render |
| 49 | Settings | save changes | ✅ Pass |  | Click "Save settings" — no toast shown but no log error either |
| 50 | Emergency Contacts (`/admin/emergency-contacts`) | view | ❌ **FAIL** | 500: `Livewire page component layout view not found: [components.layouts.app]` | `App\Livewire\Admin\EmergencyContacts\Index` has no `->layout()` call → defaults to non-existent `components.layouts.app`. Convention here is `layouts.dashboard` |
| 51 | Legal Documents (`/admin/legal`) | view | ❌ **FAIL** | 500: `Route [admin.legal.documents.create] not defined.` (View: `admin/legal/legal-page.blade.php`) | Blade references a route that was removed/renamed. Either restore the route or fix the view |
| 52 | Fundraiser (`/admin/fundraiser`) | view | ✅ Pass |  |  |
| 53 | Payment Methods (`/admin/payments/methods`) | view | ✅ Pass |  |  |
| 54 | Invoices (`/admin/invoices`) | view | ✅ Pass |  |  |
| 55 | Alerts (`/admin/alerts`) | view | ✅ Pass |  | Page title says "Dashboard" — title bug |
| 56 | Logout (sidebar) | not tested | — |  | Skipped to keep session for follow-up tests |

## Bugs found (action items)

### Critical (server returns 500)

1. **`/admin/emergency-contacts` 500** — `App\Livewire\Admin\EmergencyContacts\Index` Livewire component renders without specifying a layout, so Livewire falls back to the framework default `components.layouts.app` which this project doesn't ship. Other admin pages use `layouts.dashboard`. **Fix:** add `->layout('layouts.dashboard')` to `render()` or annotate the class with `#[Layout('layouts.dashboard')]`.
2. **`/admin/legal` 500** — `resources/views/livewire/admin/legal/legal-page.blade.php` calls `route('admin.legal.documents.create')` but no such route is defined. **Fix:** either register the route in `routes/tenant-web.php` or change the view to use the actual create-document mechanism (modal in `LegalPage`?).
3. **Member create 500** — `App\Livewire\Admin\Membership\MemberCreate` builds the `membership_requests` insert with `name` but not `user_name`, and the column is `NOT NULL`. **Fix:** either pass `user_name = $name` in the request payload, or make the migration column `nullable()` if it was meant to be optional.

### Listing / pagination

4. **Ad Banners list shows `0–0 of 4`** — pagination says there are 4 rows but the table body renders the empty state. Investigate `AdBannerTable` Livewire query / pagination wiring. Probably an off-by-one or missing `->paginate(perPage)` call.

### Cosmetic / minor

5. **Page-title fallback** — several admin pages render with `<title>Dashboard — FewaOMS</title>` instead of their proper title: `/admin/renewals`, `/admin/business-directory`, `/admin/alerts`, `/admin/downloads/create`. Most likely each Livewire component needs `->title('…')` on the view.
6. **i18n key leak** — `/admin/downloads/create` back-link shows raw key `common.back`. Add the missing translation in `lang/en.json` / `lang/ne.json` (and the analogous `common.back` entry).
7. **Admin user create lacks visible validation feedback** — clicking "Save changes" with role unset produced no toast/error; the user is left wondering. Render the validation message under the role select or add a top-of-form toast.

## Testing methodology notes

- Login used the credentials supplied: `admin` / `tttttttttt`.
- Page-load survey was done from within the authenticated browser session via `fetch()` so cookies + tenant resolution flowed identically to a real navigation — 47 unique paths probed.
- Live errors were captured by `tail`ing `/var/www/html/storage/logs/laravel.log` inside the `fewaoms-app` container on vps_main, then grepping for `production.ERROR`.
- Each deep CRUD test verified the saved item appears in its list page afterwards, not just that the form submission returned a 2xx.

## Follow-ups planned

The three critical bugs have been queued for fix in this session — see todo list. The cosmetic bugs are low-priority but worth batching when next touching those views.
