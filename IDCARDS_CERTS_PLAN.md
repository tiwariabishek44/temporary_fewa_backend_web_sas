# ID Cards & Certificates — Revamp Plan

**Branch:** `feature/idcards-certs-revamp`
**Base:** `origin/main` @ `b7894c9` (feat(settings): admin-self-serve SMTP mail settings — T13-001)
**Worktree:** `web/.claude/worktrees/feature-idcards-certs-revamp/`
**Started:** 2026-05-26

This is a living document. The user feeds specs incrementally — each new ask becomes a numbered section under **Spec Queue**, gets implemented, and moves to **Implementation Log** with a commit SHA and verification note.

---

## 1. Scope

Updates to the ID card and certificate system:

- Themes / colour systems / layout redesigns
- New layouts and field bindings
- UI/UX changes to the admin generator and member-facing download flows
- Any pipeline correctness fixes that surface during the work

What's **not** in scope unless explicitly added: rewriting the queue/job infrastructure, swapping rendering engines (Imagick/wkhtmltopdf stay), or auto-generation triggers (admin-initiated only unless asked).

---

## 2. System Map (loaded into agent context)

### Pipeline (admin-initiated only)

1. Livewire `IdCardGenerator` / `CertificateGenerator` dispatches `RenderIdCardJob` / `RenderCertificateJob` on queue `renders`.
2. Job calls `IdCards\Renderer::render()` (SVG → Imagick PNG) or `Certificates\Renderer::renderWithPdf()` (Blade → wkhtmltopdf PDF + Imagick PNG).
3. Output stored on `private` disk: `id-cards/issues/{id}/{serial}-front.png` / `-back.png` and `certificates/issues/{id}/{serial}.png` / `.pdf`. File rows track each artefact by `collection`.
4. Download via admin controllers (web admin) or `/api/v1/id-cards/{id}/download[-back]` & `/api/v1/certificates/{id}/download` (mobile, Sanctum + ownership check).

### Layouts

- **ID cards (6):** `horizontal-photo-left`, `vertical-badge`, `premium-gradient`, `minimalist`, `modern-dark`, `photo-top-stack` — SVG in [resources/idcards/layouts/](web/resources/idcards/layouts/), registered in [config/id-cards.php](web/config/id-cards.php).
- **Certificates (5):** `membership-certificate`, `training-completion`, `appreciation`, `award-of-excellence`, `renewal-confirmation` — Blade in [resources/views/certificates/layouts/](web/resources/views/certificates/layouts/), template config in `CertificateTemplate` rows.

### Models

| Model | Key fields |
|---|---|
| `IdCardIssue` | `status`, `render_status`, `file_id`, `back_file_id`, `serial`, `payload_json`, `cache_hash`, `template_id`, polymorphic recipient |
| `CertificateIssue` | `status`, `render_status`, `file_id`, `pdf_file_id` (relation missing), `serial`, `payload_json`, `cache_hash`, `template_id`, `member_id` |
| `IdCardTemplate` | `layout_key`, `width`, `height`, `has_back`, `logo_file_id`, `primary/secondary/accent_color` |
| `CertificateTemplate` | `layout_key`, `width`, `height`, `header/title/body/footer_config`, file refs (logo, seal, signatures, background) |
| `CertificateTemplateField` | `key`, `label_en`, `label_ne`, `placeholder_en`, `placeholder_ne`, `type`, `order_index` |

### Variable binding

- **ID cards:** `Renderer::substitute()` does `strtr()` on `{{name}}`, `{{member_code}}`, `{{phone}}`, `{{address}}`, `{{validity}}`, `{{photo}}`, `{{logo}}`, `{{qr}}`, `{{verification_url}}`, `{{fonts_style}}`.
- **Certificates:** `Renderer::buildContext()` produces a Blade context with config dicts + asset data URIs + signature/seal images.

### Queue worker

- `queue-renders` in [docker/php/supervisord.conf:62](web/docker/php/supervisord.conf#L62), 2 procs, `--tries=1`, `--max-time=3600`. Job classes handle retries in-app.

### Known weak points (informational — pull in only if a spec touches them)

1. `cache_hash` is computed but never read — dedup mechanism not wired.
2. `CertificateIssue` is missing a `pdfFile()` belongsTo relation despite `pdf_file_id` being fillable.
3. `status` vs `render_status` dual-state on both Issue models — fragile.
4. `/files/private/{path}` has no handler for `id-cards/` or `certificates/` prefixes (works today via dedicated controllers).
5. Cert render PNG→PDF order is safeguarded via in-app rollback, not a DB transaction.

---

## 3. Conventions for this feature branch

- **Commits:** small, focused; explicit paths in `git add` (no `-A` / `.`); branch verified inline per CLAUDE.md rule.
- **Stage flow:** code → test (unit + relevant feature) → commit → merge to main → push → prod deploy via push to `production` → browser-verify on the target tenant.
- **Tests:** new layouts get a render smoke test; new fields get a binding test; UI changes get at least a Livewire feature test where applicable.
- **Themes:** any new theme tokens land in [config/id-cards.php](web/config/id-cards.php) / `CertificateTemplate` config, not hardcoded into Blade/SVG.
- **Multi-tenant:** all DB changes must be tenant-DB migrations (under `database/migrations/tenant/`); never central.

---

## 4. Spec Queue

> New specs from the user land here. Each gets a numbered subsection with: ask, design notes, file list, tests, deploy note. Once shipped + verified it moves to Section 5.

_(empty — waiting for next spec)_

---

## 5. Implementation Log

### 5.1 Repair NCDA prod ID-card generation (2026-05-26)

**Ask:** ncda.fewaoms.com/admin/id-cards?tab=generate not generating cards.

**Root cause:** Two independent bugs.
- NCDA's only `id_card_template` had `layout_key=''`, `preset_key='corporate-blue'` — a key removed from `config/id-cards.php` at some prior point. Renderer threw `RuntimeException`.
- `Membership::autoIssueIdCard()` called `IssueService::autoIssueForMembership()` which was never implemented. Every active-membership creation since 2026-05-25 silently logged `id_cards.auto_issue.failed` and skipped ID card creation.

**Shipped (PR #102, squashed into `ee4db87`):**
- `app/Services/IdCards/IssueService.php` — implemented `autoIssueForMembership(Membership)`; relaxed `createDraft` to accept `?AdminUser`.
- `database/migrations/tenant/2026_05_26_150854_repair_idcard_template_layout_keys.php` — backfill stale `layout_key` to first valid config preset.
- `tests/Unit/Services/IdCards/AutoIssueForMembershipTest.php` — 4 cases.

**Verified on prod:** `IDC-20260526-P3VTF Krishna Bikram G.C` retried via UI → `render_status=ready file_id=32`, real 2.2 MB PNG with valid magic bytes. NCDA template now `layout_key=horizontal-photo-left`.

### 5.2 Defense-in-depth against orphan `layout_key` (2026-05-26, follow-up)

**Ask:** "Fix permanently — don't just patch the symptom."

**Shipped (PR #103):**
- `app/Services/IdCards/Renderer.php` — `resolveLayoutKey()` falls back to `horizontal-photo-left` when key invalid; logs `idcards.layout_key.invalid_falling_back`.
- `app/Models/IdCardTemplate.php` — `saving()` hook coerces invalid `layout_key` at write time; logs `idcards.template.invalid_layout_key_coerced`.
- `tests/Feature/IdCards/RendererFallsBackOnInvalidLayoutKeyTest.php` — bypasses model hook via raw `DB::update` to simulate legacy drift; asserts PNG output + warning logged.
- `tests/Unit/Models/IdCardTemplateCoercesInvalidLayoutKeyTest.php` — create-coercion, update-coercion, valid-untouched, null-untouched.
- `tests/Feature/IdCards/RenderIdCardJobTest.php` — updated existing test to mock Renderer (previous "real Renderer throws on unknown key" path no longer exists by design).

---

## 6. Deployment Log

| When (local) | Production SHA | Trigger | Outcome |
|---|---|---|---|
| 2026-05-26 15:12 | `ee4db87` (PR #102) | Bug fix | Deploy ~4m, container started 09:18 UTC, `tenants:migrate` ran on entrypoint and applied repair migration to all 7 tenants. NCDA browser-verified — issue id=3 retried → `ready` with 2.2 MB PNG. |
| 2026-05-26 15:26 | `f698a86` (PR #103) | Defense layers | Deploy queued behind concurrent deploys from theme-layout-revamp branch. Verification pending. |

## 7. Quick reference — NCDA tenant

- Admin URL: https://ncda.fewaoms.com/admin/login
- Username: `ncda-admin`
- Password (shared across all 4 test accounts): see `~/.claude/projects/.../memory/reference_test_credentials.md`
- VPS: `vps_main` (`fewa@fewa-c1`)
- Compose project: `/home/fewa/projects/fewaoms-saas/`
- App container: `fewaoms-app` (image `ghcr.io/fewatechnologies/fewaoms-saas-web:prod-<sha>`)
- Tenant DB: `tenant_ncda` on `fewaoms-mysql`
- Live laravel.log: `docker exec fewaoms-app tail -n 200 storage/logs/laravel.log`
- Render queue: `redis://fewaoms-redis db=0 queue=renders` (2 workers, see `docker/php/supervisord.conf`)

## 8. Open Questions / Deferred

- **Tenant schema dump freshness CI check failed** for PR #102 — non-blocking on private repo. Needs a regen of `database/schema/tenant-schema.sql` whenever a tenant migration is added. Defer until next tenant migration or batch all together. Workflow at `.github/workflows/schema-dump-check.yml`.
- **Two zombie "Pending" ID-card issues on NCDA** (IDs 1, 2 — created 2026-05-14, queue cleared since). Only Delete is exposed in UI; no Retry path because Retry is gated on `render_status=failed`. Admin can clean manually. Optional UX: also show Retry on stale Pending older than N minutes.
- **`auto_issue_failed` warnings prior to today's deploy** still in `laravel.log` — historical, not actionable. Will roll off via log rotation.
