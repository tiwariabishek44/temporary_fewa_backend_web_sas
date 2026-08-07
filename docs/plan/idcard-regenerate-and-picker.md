# ID-Card: Regenerate + Generated tab + Superadmin picker/demo — implementation contract

Bundled onto branch `feature/idcard-cross-tenant-engine` (tasks 005 + 006) on top of the merged 004 engine.
Manager-authored SSOT. Read the finder reports first:
- task-005 finder (regenerate/tab/mobile): see board `task-005.findings`.
- task-006 finder (superadmin picker/demo): see board `task-006.findings`.
Every agent reads `prompt.md`, `web/CLAUDE.md`, `web/AGENTS.md`, then this file. Report evidence; leave changes
UNCOMMITTED (Manager integrates). DB-backed tests run on **MySQL 8.0 `127.0.0.1:3307`** (`fewawms-localdev-mysql`)
via `phpunit.idc3307.xml` — NOT MariaDB :3306.

## File ownership — NO two agents touch the same file
- **Track A (task-006 — superadmin picker + demo render):**
  `app/Services/IdCards/Renderer.php` (add ONE public method `renderPreviewSvg`), `app/Livewire/Superadmin/Tenants/TenantIdCard.php`,
  `resources/views/livewire/superadmin/tenants/tenant-id-card.blade.php`, new `app/Services/IdCards/DemoPayloadBuilder.php`,
  `config/id-cards.php` (only if flipping `selectable`/adding gallery metadata), + a preview unit test.
- **Track B (task-005 — regenerate service + schema + API + validity):**
  `app/Services/IdCards/IssueService.php`, new migration `..._add_supersede_revoke_to_id_card_issues.php`,
  `app/Models/IdCardIssue.php`, `app/Http/Controllers/Api/V1/IdCards/IdCardController.php`, `routes/tenant-api.php` (only if needed),
  `database/seeders/ApiEndpointDescriptionsSeeder.php` (MANDATORY if any /api/v1 change), + service/API tests.
- **Track C (task-005 — Generated tab + bulk):**
  `app/Livewire/Admin/IdCards/IdCardsPage.php`, `resources/views/livewire/admin/id-cards/id-cards-page.blade.php`,
  new `app/Livewire/Admin/IdCards/IdCardIssues.php` + `resources/views/livewire/admin/id-cards/id-card-issues.blade.php`,
  `routes/tenant-web.php` (extend the `{tab}` where-clause + allowlist), + a component test.
- **Track D (task-005 — member-details Regenerate + sync):**
  `app/Livewire/Admin/Membership/MemberForm.php`, `resources/views/livewire/admin/membership/member-form.blade.php`, + a test.

## Contract: the regenerate service (Track B defines; C + D consume — DO NOT reimplement)
```php
// IssueService
public function regenerateForMember(\App\Models\Member $member, ?\App\Models\AdminUser $actor = null): \App\Models\IdCardIssue;
// resolves the member's current default IdCardTemplate (orderByDesc('is_default')->orderBy('id')) — or the template of
// their latest non-superseded issue if you prefer template stability; marks prior STATUS_GENERATED issues for this
// recipient (recipient_type='member', recipient_id=$member->id) as superseded (superseded_at=now); builds payload via
// buildPayloadForRecipient('member', $member->id) (inherits the 004 slot-map); createDraft(...) with render_status=pending;
// RenderIdCardJob::dispatch($issue->id); returns the new draft. Never throws on a member without a current term.

public function regenerateForIssue(\App\Models\IdCardIssue $issue, ?\App\Models\AdminUser $actor = null): \App\Models\IdCardIssue;
// bulk entry: re-derives recipient/membership from the existing row, then same as above.

public function revokeIssue(\App\Models\IdCardIssue $issue, ?\App\Models\AdminUser $actor = null): void;
// sets revoked_at=now (+ optional revoked_by). A revoked card is invalid for verification.
```
Schema (Track B migration, reversible): add nullable `superseded_at TIMESTAMP NULL`, `revoked_at TIMESTAMP NULL`,
`superseded_by`/`revoked_by` (nullable FK to admin_users) to `id_card_issues`. Add model scopes:
`IdCardIssue::scopeCurrent()` = `whereNull('superseded_at')->whereNull('revoked_at')`, plus helpers `isSuperseded()/isRevoked()`.
Do NOT change the existing `status` enum (draft/generated) — supersede/revoke are orthogonal timestamps.

## Mobile reflection (Track B, API)
`IdCardController::me()` currently returns `latest('id')` — change to return the member's **current** card
(`->current()->latest('id')`) so a revoked/superseded card is not served; a regenerate's newest generated row wins.
Keep the envelope shape identical (mobile forks parse the existing shape). If you touch any `/api/v1/*` route/response,
update `ApiEndpointDescriptionsSeeder` in the SAME change (non-negotiable per CLAUDE.md). Mobile app pull-to-refresh
wiring is a SEPARATE later track (held until task-001 frees the NCDA build) — do not touch mobile repos here.

## Validity / fiscal-year (Track B — investigate, implement conservatively, FLAG for owner Verify)
Owner intent: card validity generated from fiscal-year/renewal config (issue→FY/renewal start, expiry→**Ashadh month-end
= असार मसान्त = Nepali FY end**), based on the current year. FIRST read the existing term/renewal/fiscal logic
(`memberships.term_start/term_end`, `MembershipType` renewal config, the renewal queue, `app/Support/Calendar`,
`config/nepali-date.php`). Most likely the membership `term_end` is ALREADY fiscal-year-based — if so, the card's
`valid_until` (from `currentMembershipTerm`) already carries it; the remaining work is (a) on regenerate, use the CURRENT
term, and (b) render an Ashadh-month-end `valid_until` as `‹year› असार मसान्त` (a formatting rule in the v2 date path)
instead of `असार ३१ गते`. If a genuinely separate fiscal-year computation is required (term not FY-aligned), implement a
small `FiscalYearValidity` helper and DOCUMENT the exact rule you chose. Either way, write down your interpretation +
assumptions in your report so the owner can confirm the rule at the Verify gate. Do not silently invent a rule.

## Track A demo-render contract
Add `Renderer::renderPreviewSvg(IdCardTemplate $template, IdCardIssue $issue, array $payload, string $side='front'): ?string`
= same `loadLayout()` + `substitute()` path as `render()` but RETURN the substituted SVG string (no rasterization).
Build synthetic UNSAVED `IdCardTemplate` + `IdCardIssue` + demo payload (no Member) via `DemoPayloadBuilder`; for slot-map
presets inject one demo string per declared `token` (do NOT call `applyFieldSlotMap`). Gallery: show ALL intended designs
(the owner wants to SEE all available, not just 2) as cards with the inline demo SVG + name + select; also render the
tenant's CURRENTLY-ASSIGNED design in the "Current Design" panel. Precedent: `App\View\Components\Superadmin\MenuVariantPreview`.
Font `@font-face` base64 is heavy per SVG — build previews once on load, not per Livewire round-trip.

## Gates
Branch-verify every (future) commit; explicit paths only. No deploy without owner (owner authorized deploy-on-green:
announced + serialized + snapshot/smoke/rollback). Adversarial review + tester (:3307) + render-verify must pass before deploy.
