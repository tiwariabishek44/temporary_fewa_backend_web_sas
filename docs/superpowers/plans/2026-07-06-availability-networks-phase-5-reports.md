# Availability Networks — Phase 5 (Reports + Export) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development. Steps use `- [ ]` checkboxes.

**Goal:** A per-network admin **Reports** page — district coverage (% of active districts with ≥1 available provider + a gap list of zero-coverage districts), a submission funnel (pending/approved/rejected counts + avg time-to-approval) — plus a **CSV export** of approved providers (district + Available? + custom fields).

**Architecture:** Extend `AvailabilityMapService` with `coverageStats()` + `submissionFunnel()` (cached, mirroring `districtCounts`). A read-only `AvailabilityReportsPage` Livewire component renders stat cards + a coverage/gap table (clone `LocationAnalytics` markup). A streamed CSV via `AvailabilityExport` service + an invokable `AvailabilityExportController` (mirror `AdrExportService::csvStream` frame + `FormSubmissionExport`'s dynamic `label_en`/`key` headers + UTF-8 BOM + formula-injection `csvSanitize`). All gated `availability.view`.

**Tech Stack:** Laravel 12, Livewire 3, PHPUnit. Builds on Phases 0-3 (in prod).

**Spec:** `docs/superpowers/specs/2026-07-05-availability-networks-design.md` §11 (reports).

## Global Constraints
- **Test harness:** extends `Tests\TestCase`; `use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;`; `setUp()` `parent::setUp();` + `Event::fake([\Stancl\Tenancy\Events\TenantCreated::class, \Stancl\Tenancy\Events\TenantDeleted::class])`. Admin auth: `AdminUser::factory()->create()` + grant a `Permission` via `->permissions()->syncWithoutDetaching([$id])` + `session()->start(); $this->actingAs($admin,'admin')`. Module-gated HTTP tests (the export controller route) MUST enable the module via `AppSetting::updateOrCreate(['key'=>'modules.availability_networks'],['value_bool'=>true,...])` + `\App\Support\Settings\Settings::flushCache()` + `$this->withoutMiddleware([\Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains::class, \Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain::class])` in setUp (Phase 2/3 lesson). Livewire component tests use `Livewire::test(...)` (no route, no module gate needed).
- **Run tests:** `php artisan test --configuration=phpunit.availability.xml --filter=<Class>` from the worktree (isolated `:3307`). FLOW: implementers WRITE test+code+COMMIT (don't run the 110s suite — it stalls); ORCHESTRATOR verifies + dispatches read-only review subagents.
- **Permission:** gate the reports page + export with `availability.view` (read-only analytics; consistent with the networks index route). No new permission.
- **CSV safety:** UTF-8 BOM (`\xEF\xBB\xBF`) for Nepali labels; `csvSanitize` prefixes a TAB to any cell starting with `= + - @ \t \r |` (business_name/custom_fields are public-submitted). `safeFilename` strips to `[A-Za-z0-9._-]`. Stream via `Symfony\Component\HttpFoundation\StreamedResponse` + `fputcsv('php://output')` + a `->cursor()`/`->chunk()` query (constant memory). Livewire can't stream → the export is a plain controller route the browser navigates to.
- **Cache:** `coverageStats`/`submissionFunnel` follow the `TenantCache::remember("availability:{$network->id}:...", 300, ...)` scheme; add their keys to `AvailabilityMapService::bust()` so moderation invalidates them too.
- **Gap analysis:** LEFT JOIN `districts` (active) → `availability_submissions` (network_id + is_published + is_available), so zero-coverage districts appear with count 0. Coverage% = coveredDistricts / totalActiveDistricts × 100.
- **Design tokens:** `text-text`/`text-text-muted`/`text-status-success`/`text-status-warning`/`border-border`/`bg-white`/`bg-brand-primary`, stat-card eyebrow `text-[10px] font-bold uppercase tracking-wider text-text-muted`, value `text-2xl font-bold`, sharp edges, no `dark:`. Server-rendered; NO JS charts (a zero-JS `<div style="width:{pct}%">` bar on a `bg-brand-primary` track is fine).
- **Bilingual:** en/ne lang parity. Commit hygiene: branch-guarded on `feature/availability-networks-p5`, explicit staged paths.

## File Structure
- Modify `app/Services/Availability/AvailabilityMapService.php` (coverageStats + submissionFunnel + bust)
- Create `app/Services/Availability/AvailabilityExport.php`, `app/Http/Controllers/Admin/Availability/AvailabilityExportController.php`
- Create `app/Livewire/Admin/Availability/AvailabilityReportsPage.php` + view `resources/views/livewire/admin/availability/availability-reports-page.blade.php`
- Modify `routes/tenant-web.php` (2 routes), `resources/views/livewire/admin/availability/availability-networks-page.blade.php` (Reports link), `lang/en/availability.php` + `lang/ne/availability.php`

---

## Task 1: `AvailabilityMapService` report methods (coverage + funnel)
**Files:** Modify `app/Services/Availability/AvailabilityMapService.php`; Test `tests/Feature/Availability/AvailabilityReportsServiceTest.php`
**Interfaces:**
- `coverageStats(AvailabilityNetwork $network): array` → `{ total_districts:int, covered_districts:int, coverage_pct:float, gap_districts:[{code,name_en,name_ne}] }` where covered = active districts with ≥1 `is_published=true AND is_available=true` submission; gap = active districts with 0. Query: LEFT JOIN `districts` (is_active=true) with the network's available submissions, GROUP BY district, count. Cached `TenantCache::remember("availability:{$network->id}:coverage", 300, ...)`.
- `submissionFunnel(AvailabilityNetwork $network): array` → `{ pending:int, approved:int, rejected:int, total:int, avg_approval_hours:?float }` (counts by `status`; avg = `AVG(TIMESTAMPDIFF(HOUR, submitted_at, approved_at))` over approved rows with both timestamps). Cached `availability:{id}:funnel`.
- `bust(int $networkId): void` → also forget `:coverage` and `:funnel` (in addition to `:district_counts`).

- [ ] Write `AvailabilityReportsServiceTest`: seed a network + districts (2 active with codes, e.g. KATHMANDU + LALITPUR) + submissions (1 published+available in KTM, 1 pending in KTM, 0 in Lalitpur) + more active districts with none. Assert `coverageStats`: covered=1, total = active district count, coverage_pct correct, gap_districts includes Lalitpur (+ others), excludes KTM. Assert `submissionFunnel`: pending/approved/rejected counts correct; avg_approval_hours computed for an approved row with submitted_at/approved_at. Assert bust clears the coverage/funnel caches. Run RED.
- [ ] Implement the two methods + extend `bust()`. Keep queries indexed (use `availability_sub_map_idx`/`queue_idx`).
- [ ] Run → GREEN.
- [ ] Commit: `feat(availability): reports service — coverage stats + submission funnel`.

## Task 2: CSV export (service + controller + route)
**Files:** Create `app/Services/Availability/AvailabilityExport.php`, `app/Http/Controllers/Admin/Availability/AvailabilityExportController.php`; Modify `routes/tenant-web.php`; Test `tests/Feature/Availability/AvailabilityExportTest.php`
**Interfaces:**
- `AvailabilityExport::csvResponse(AvailabilityNetwork $network, string $filename): StreamedResponse` — headers `Content-Type: text/csv; charset=UTF-8`, `Content-Disposition: attachment; filename="<safe>"`, `Cache-Control: no-cache...`. Body: BOM, then a header row `[District, Available?, <each $network->fields->label_en>...]`, then one row per APPROVED submission (`status='approved'`) — `district_name` (join districts, or the denormalized district via `district()` relation), `is_available ? Yes : No`, then `custom_fields[$field->key]` per field (stringified). Use `->cursor()`; apply `csvSanitize` to every cell.
- `AvailabilityExportController::__invoke(AvailabilityNetwork $network): StreamedResponse` — `abort_unless(PermissionHelper::adminCan(auth('admin')->user(),'availability.view'),403)`; `$base = 'availability-'.($network->slug ?: $network->id).'-providers-'.now()->format('Ymd-His').'.csv'`; return `$export->csvResponse($network, $base)`.
- Route in the `admin.availability.` group: `Route::get('/networks/{network:id}/reports/export', AvailabilityExportController::class)->middleware('admin.permission:availability.view')->name('networks.reports.export')`.

- [ ] Write `AvailabilityExportTest`: HTTP test (module-enable + flushCache + skip tenancy mw in setUp; admin with `availability.view`). Seed a network with a field (`batch_no`) + 2 approved submissions (KTM available=true, Lalitpur available=false with custom_fields) + a pending one (must be EXCLUDED). GET the export route → 200, `Content-Type` text/csv, body contains the field label header + `Kathmandu`/`Yes`/the custom value, and does NOT contain the pending submission's business_name. Also: an admin WITHOUT `availability.view` → 403. Also a unit-ish assertion that `csvSanitize` neutralizes a `=cmd` business_name (prefix TAB).
- [ ] Implement service + controller + route.
- [ ] Run → GREEN.
- [ ] Commit: `feat(availability): CSV export of approved providers (per network)`.

## Task 3: Reports page (Livewire) + link + lang
**Files:** Create `app/Livewire/Admin/Availability/AvailabilityReportsPage.php` + view; Modify `routes/tenant-web.php`, `resources/views/livewire/admin/availability/availability-networks-page.blade.php`, `lang/en/availability.php` + `lang/ne/availability.php`; Test `tests/Feature/Admin/Availability/AvailabilityReportsPageTest.php`
**Interfaces:**
- `AvailabilityReportsPage`: `mount(AvailabilityNetwork $network)` guards `availability.view` (else 403); `render()` computes `app(AvailabilityMapService::class)->coverageStats($network)` + `submissionFunnel($network)`, passes them + the network + the export URL to `livewire.admin.availability.availability-reports-page`, `->layout('layouts.dashboard')`.
- Route: `Route::get('/networks/{network:id}/reports', AvailabilityReportsPage::class)->middleware('admin.permission:availability.view')->name('networks.reports')`.
- View: header (network title + a "Download CSV" button linking to `route('admin.availability.networks.reports.export', $network->id)`); a stat-card row (Coverage %, Covered/Total districts, Pending/Approved/Rejected, Avg approval hrs) using the LocationAnalytics card markup; a coverage bar (`<div style="width:{{ coverage_pct }}%">` on a `bg-brand-primary` track); a **gap-districts** list section (districts with zero coverage, name in locale) with an empty state ("full coverage"); tokens per constraints.
- Networks list: add a "Reports" link per network row (mirror the existing submissions/fields links) → `route('admin.availability.networks.reports', $network->id)`.
- Lang: `reports_title`, `reports_coverage`, `reports_covered_of_total`, `reports_gap_districts`, `reports_no_gaps`, `reports_funnel`, `reports_pending`, `reports_approved`, `reports_rejected`, `reports_avg_approval`, `reports_download_csv`, `reports` (link label). ne translated.

- [ ] Write `AvailabilityReportsPageTest`: (a) mount without `availability.view` → 403; (b) with a network + seeded submissions, `Livewire::test(AvailabilityReportsPage::class, ['network'=>$network])->assertOk()->assertSee(<coverage %>)->assertSee(<a gap district name>)`; (c) funnel counts appear. Run RED.
- [ ] Implement component + view + route + link + lang.
- [ ] Run → GREEN.
- [ ] Commit: `feat(availability): admin per-network reports page (coverage + funnel + gap list + CSV link)`.

## Final verification
- [ ] `php artisan test --configuration=phpunit.availability.xml tests/Feature/Availability tests/Feature/Admin/Availability` — all green (incl. Phases 0-3).
- [ ] Adversarial whole-branch review (opus).

## Self-Review vs spec
- §11 district coverage + gap list → Tasks 1,3. ✓
- §11 submission funnel → Tasks 1,3. ✓
- §11 CSV export (approved providers + district + Available? + custom fields) → Task 2. ✓
- Deferred: time-series charts / per-province rollups (server-rendered stat cards suffice); this is the last WEB phase (P6 = cutover ops).
