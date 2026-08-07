# Sub-Organizations SP1 — Content Scoping, Sharing Gate & Live Subdomains — Design Spec

- **Date:** 2026-07-05
- **Status:** Approved design (pre-implementation)
- **Builds on:** P0 skeleton (SHIPPED, PR #254, merge `e03d2d87`). See `2026-07-03-sub-organizations-design.md` (design) + `2026-07-03-sub-organizations-p0.md` (plan).
- **Repo:** `fewaoms_web_saas` (`web/`). Worktree `web/.worktrees/feature-suborgs-sp1`, branch `feature/suborgs-sp1`.
- **Feeds:** an implementation plan (writing-plans) → phased subagent-driven build → staging demo → user merge/deploy gate.

---

## 1. Problem & goal

P0 shipped the suborg *skeleton* — the module (off by default), `sub_orgs`/`SubOrgScope`/`SubOrgContext`/`IdentifySubOrg`/`max_suborgs`/admin management UI — but **no production content is suborg-scoped** (`SubOrgScope` is attached to no real model). SP1 makes the **CMS content layer suborg-aware** and stands up a **real, HTTPS subdomain** so a suborg renders its own content independently, with the master able to broadcast/override.

Concretely, after SP1: on a throwaway `sotest` tenant, `uae.sotest.fewaoms.com` and `japan.sotest.fewaoms.com` each render **their own** news/notices/events/pages/media/etc., **plus** whatever the master broadcasts down, governed by a **single directional sharing gate** the master admin controls. This is the reusable machinery SP2 (registration/members) and SP3 (payments/reports) then apply to their own models.

### Non-goals (SP1)
- Registration/members scoping (SP2), payments/invoices/reports (SP3), mobile (SP-mobile), the live Rolpali pilot (final).
- Per-suborg theming/colors (later) — suborgs inherit the master theme in SP1.
- Custom domains for suborgs (later) — SP1 does nested platform subdomains only.
- Suborg-scoped operational modules (loans/accounting/etc.).

---

## 2. Confirmed decisions (from the SP1 brainstorm)

| # | Decision | Choice |
|---|---|---|
| D1 | First-build breadth | **All public CMS content models at once** (news, notices, events, custom pages, activities, media, downloads, banners, press releases, board members, home sections). |
| D2 | Verification | **Stand up a real staging subdomain now** — nested-host routing + wildcard TLS pulled forward into SP1. |
| D3 | Staging environment | **A dedicated throwaway `sotest` tenant on the VPS** (`*.sotest.fewaoms.com` cert; `uae.`/`japan.sotest.fewaoms.com`), isolated from live Rolpali, torn down after. |
| D4 | Sharing gate | **Policy matrix + per-item override** (from P0 spec §6): `(module, direction, mode)` defaults + per-item `share_scope`. |
| D5 | Control model | Master governs the sharing policy + can override/broadcast; each suborg authors only its own content (auto-scoped). |
| D6 | Zero-impact | Still holds when the module is off — additive/nullable/un-backfilled; gate + scope no-op with no active suborg. |

---

## 3. Content scoping — `sub_org_id` on the CMS models

Add nullable, indexed **`sub_org_id`** + the P0 **`App\Support\SubOrgs\BelongsToSubOrg`** trait to each public content model. `NULL` = master-owned. Writers stamp `sub_org_id` from `current_sub_org()` (the trait's `creating` hook, already built in P0). One additive tenant migration per table (nullable column + index; no backfill).

**Models in scope (SP1)** — grouped by module (verify exact table/model names against the code during planning):

| Module | Models / tables |
|---|---|
| `cms_pages` | `News` (+ `NewsCategory`, `NewsAttachment`), `Notice` (+ `NoticeAttachment`), `TenantCustomPage`, `HomePage`/section overlays, `PressRelease` |
| `events` | `Event` (+ categories) — the event *records*; event *registrations* are SP2 (member-bound) |
| `activities` | `Activity` (+ category) |
| `media_gallery` | `MediaAlbum` (+ `MediaItem` follows its album) |
| `downloads` | `Download` |
| `ad_banner` / `announcement_banner` / `app_slider` | `Banner`, `AnnouncementBanner` |
| `board_members` | `BoardMember` |

Rules:
- **Category/child tables** (NewsCategory, MediaItem, attachments) inherit scoping from their parent where a child-of-parent relationship exists — decide per table in the plan (either add `sub_org_id` too, or scope via the parent). Default: scope the top-level authored entity; children resolve through it.
- **Global scope via the trait**, never ad-hoc `where`s, so every read inherits scoping.
- **Attachments/media files**: file ownership already goes through the private-file/collection resolver; suborg scoping is enforced at the owning-record level (a suborg can't read another suborg's News, so its attachments are unreachable).

---

## 4. The `ContentSharingGate` — the single directional gate

### 4.1 Policy matrix — `sub_org_sharing_policies` (tenant DB)
Rows `(module_key, direction, mode)`:
- `direction ∈ { master_to_suborg, suborg_to_suborg, suborg_to_master }`
- `mode ∈ { allow, deny, on_approval }`
- Seeded per module with the P0 spec §7 defaults (e.g. News: M→S `allow`, S→S `deny`, S→M `on_approval`). Editable by the master admin (§6).

### 4.2 Per-item override — `share_scope`
Suborg-capable content rows carry `share_scope` (json/enum) constrained by the policy:
- Master-owned (`sub_org_id` NULL): `master_all` (broadcast to every suborg — default) | `master_selected:[suborg ids]` | `master_only`.
- Suborg-owned: `suborg_private` (default) | `suborg_shared:[sibling ids]` (only if S→S policy allows) | `submitted_up` (if S→M `on_approval`/`allow`).

### 4.3 Resolver — `App\Support\SubOrgs\ContentSharingGate`
`visibleOwnerScope(string $module, ?SubOrg $viewer): OwnerScope` returns the exact set of owner-suborg-ids (+ master flag + master-selected filtering) visible to `$viewer` for `$module`, by combining the matrix and per-item `share_scope`. `SubOrgScope` calls it to build the `WHERE`. **One resolver; every read surface uses it:**
- `SubOrgScope::apply()` (replaces the P0 placeholder "own + master" with the gate),
- `HomeFeedService` + `SduiComposer` (mobile/home; suborg dimension in cache keys),
- public web controllers (`NoticeBoard`, `Newsroom`, `PublicHomeController`, activities, media, downloads, events, …),
- `/api/v1/*` list/detail controllers.

### 4.4 Approval flow (`on_approval`)
`submitted_up` items enter a `pending_master_approval` state (extends the existing `draft→published→archived` pattern); a master admin approves before the item becomes **broadcastable to sibling suborgs** — approval flips it to master-owned (`sub_org_id → null`, `share_scope → master_all`). A master approval queue screen (§6).

**Master visibility (design decision, 2026-07-06):** the **master / parent-org admin always sees all its suborgs' content** — including `suborg_private` and unapproved `submitted_up` items — *by design*. The master host runs **unscoped** (`current_sub_org()` is null there), a deliberate "parent-oversees-children" model. Approval therefore governs **sibling-to-sibling** visibility and master-broadcast *ownership*, **not** whether the master can see the item (it already can). The `ZeroImpactWhenDisabledTest` / `PublicContentScopingTest` "no-active-suborg returns all rows" assertions encode this intentionally.

### 4.5 Zero-impact preservation
With no active suborg (`current_sub_org()` null) the gate/scope is a **no-op** (P0-proven). With the module off, no `sub_orgs` rows / no policies exist → `sub_org_id` stays NULL everywhere → identical to today. A regression test (extending P0's `ZeroImpactWhenDisabledTest`) asserts unchanged output across the newly-scoped models.

---

## 5. Nested-host routing + wildcard TLS + reserved-label guard

### 5.1 Nested-host tenant identification (the risky bit)
`uae.sotest.fewaoms.com` must boot tenant `sotest` **and** set the UAE suborg context. stancl's `InitializeTenancyBySubdomain` matches only the leftmost label (`uae`), which won't find the tenant. Approach:
- Register the **full host** (`uae.sotest.fewaoms.com`) in the central `domains` table with `tenant_id = sotest` + `sub_org_id = <uae>` (P0 added `domains.sub_org_id`).
- A **custom domain-identification middleware/resolver** (replacing/augmenting stancl's subdomain matcher for these hosts) matches the full host → boots the tenant → `IdentifySubOrg` (P0) then reads `domains.sub_org_id` and sets the suborg context. Keep the existing central + apex + tenant-subdomain resolution intact; only add the nested case.
- `CanonicalHost` extended so a suborg advertises its own nested host; `RedirectToCanonicalDomain` keeps it there.

### 5.2 Reserved-label collision guard
A new tenant slug must never equal an existing suborg's first label (and vice-versa) — else `uae.sotest.fewaoms.com` could route ambiguously. Enforce at **both** suborg-create (already partly in P0's `SubOrgForm`) **and** tenant-create (`TenantForm`): reject a tenant slug that collides with any suborg first-label, and a suborg slug that collides with any tenant slug. Central lookup.

### 5.3 Wildcard TLS + nginx
Per-parent-tenant `*.<tenant>.fewaoms.com` cert via the **existing acme.sh Cloudflare DNS-01** flow (proven in prod), issued when a tenant enables suborgs / gets its first suborg host. An nginx server block binds that cert and proxies to the app (host preserved). Automate as a provisioning step (a script + a job hook), reusing `scripts/custom-domain/` patterns. For SP1 the target is `*.sotest.fewaoms.com`.

### 5.4 API group
Wire `IdentifySubOrg` into the tenant-API path (P0 deferred it): the tenant-API routes init tenancy per-route-group, so add the suborg resolution right after that init, not the global api group.

---

## 6. Admin UI

- **Sharing-policy matrix editor** (master admin, `suborgs.manage`): a grid of module × direction with mode selectors; writes `sub_org_sharing_policies`. Bilingual, admin design tokens.
- **Per-item share-scope control**: add a "Visibility / sharing" control to each content form (News/Notice/Event/… forms) — master authors pick `master_all|selected|only`; suborg authors pick `private|shared|submit-up` (options gated by policy). Reuse a shared Blade/Livewire partial across forms (DRY).
- **Suborg content authoring**: suborg admins (P0 `admin_users.sub_org_id` set) see and author only their own content — enforced by `SubOrgScope` on reads + the `creating` stamp on writes; the admin content tables/forms need no per-form changes beyond the share-scope control (the global scope does the filtering).
- **Master approval queue**: a screen listing `submitted_up` items for master approve/reject.

---

## 7. Rendering (public + API + home feed)

- **Suborg subdomain** → resolver boots tenant + sets suborg context → every content read is gate-scoped → renders the suborg's own + master-broadcast (+ policy-permitted sibling) content, using the master theme.
- **Master host** → master context → renders master content; an optional master "view all suborgs" toggle (admin/report context) shows everything (feeds SP3 reporting later).
- **HomeFeedService / SDUI**: add the suborg dimension to the feed assembly + the `TenantCache` keys + `versionHash()` (so a suborg never serves the master's cached feed). Master-content changes bust suborg caches that broadcast them.
- **API**: `/api/v1/*` content lists resolve the suborg from the host (or `X-Sub-Org` header for testing) and gate-scope. **API-tester sync**: any new/changed `/api/v1/*` route updates `ApiEndpointDescriptionsSeeder` in the same commit (repo rule).

---

## 8. Staging verification (`sotest`) + teardown

1. Provision a throwaway `sotest` tenant on the VPS (superadmin provisioning), sector any.
2. Enable the `suborgs` module for it; create suborgs **UAE** (`uae`) and **Japan** (`japan`).
3. Issue `*.sotest.fewaoms.com` via acme.sh Cloudflare DNS-01; add the nginx block; register `uae.sotest.fewaoms.com` / `japan.sotest.fewaoms.com` in central `domains` with the suborg ids.
4. Seed content: master news/notice (broadcast) + a UAE-only item + a Japan-only item.
5. **Verify (browser + curl):** `uae.sotest.…` shows UAE + master items, not Japan's; `japan.sotest.…` shows Japan + master, not UAE's; master host shows master items; toggling a policy (e.g. M→S deny) hides the broadcast — live.
6. **Rollback drill:** disable the module for `sotest`, confirm everything reverts (no suborg content leaks, tenant behaves as a plain tenant), then **tear down** `sotest` (deprovision tenant + revoke cert + remove nginx block + delete `domains` rows).

---

## 9. Risks & mitigations

| Risk | Mitigation |
|---|---|
| **Cross-tenant/suborg leak** via a missed scope | Global scope via the trait on every model (never ad-hoc `where`); per-model leak tests (suborg A cannot read suborg B). |
| **Nested-host resolution breaking existing routing** | Add the nested case as a narrow addition; comprehensive host-resolution tests (central, apex, tenant subdomain, custom domain, nested suborg, reserved-label). Central-safety: never redirect/blackout central/superadmin. |
| **Reserved-label collision** (P0-flagged) | Guard at both tenant-create and suborg-create; test the collision both directions. |
| **Cache bleed** (suborg sees master's cached feed) | Suborg dimension in all cache keys + versionHash; test suborg feed ≠ master feed. |
| **Zero-impact regression** on the now-scoped models | Extend `ZeroImpactWhenDisabledTest` to snapshot each scoped model's output with the module off; CI gate. |
| **Test-isolation leak** (P0 known) | The `RefreshTwoDatabases` tenant-connection wrap fix should land early in SP1 so the suite is order-independent, retiring the per-test `DB::delete` workarounds. |
| **Migration fan-out** (~10 additive columns × tenant DBs) | Additive nullable only; regenerate the schema dump once at the end; batch by content group. |
| **Staging cert/DNS** | Reuse the proven acme.sh Cloudflare DNS-01 flow; issue for `*.sotest` only; fail-closed (no host activation until cert valid). |

---

## 10. Phased implementation outline (for the plan)

Ordered so a provable slice lands first, then fan-out, then infra + demo:

- **Phase A — Gate core + first content type.** `sub_org_sharing_policies` table + seeder; `ContentSharingGate`; rewrite `SubOrgScope::apply()` to use it; per-item `share_scope`; apply `BelongsToSubOrg` + `sub_org_id` to **News + Notices**; wire their public + API reads through the gate; the share-scope form control; the sharing-policy matrix admin UI; the approval queue. Full TDD incl. all-directions + zero-impact. **(This is the reusable proof.)**
- **Phase B — Fan-out to the rest of the CMS models.** Events, Custom Pages, Activities, Media, Downloads, Banners, Press Releases, Board Members — same pattern, one group per task; HomeFeed/SDUI suborg dimension + cache keys.
- **Phase C — Test-isolation trait fix** (retire the per-test workarounds) — ideally first so B/D suites stay clean.
- **Phase D — Nested-host routing + reserved-label guard + API-group wiring.** The custom resolver, `CanonicalHost`/redirect updates, reserved-label guard at tenant+suborg create, `IdentifySubOrg` in the API path. TDD host-resolution matrix.
- **Phase E — Wildcard TLS + nginx automation** (`*.<tenant>.fewaoms.com` via acme.sh DNS-01; provisioning hook).
- **Phase F — Staging demo on `sotest`** (provision, enable, create UAE/Japan, issue cert, seed, browser-verify, rollback drill, teardown).
- **Wrap:** regenerate schema dump; clean-diff check; final whole-branch review; PR; merge/deploy gate.

Each phase = its own subagent tasks (implementer + adversarial review), TDD, stopping at the merge/deploy gate.

---

## 11. Extension-point map

| Concern | Files |
|---|---|
| Content scoping | each content model (add `sub_org_id` + `use BelongsToSubOrg`), one tenant migration per table |
| Gate | new `app/Support/SubOrgs/ContentSharingGate.php`; rewrite `app/Support/SubOrgs/SubOrgScope.php`; new `sub_org_sharing_policies` migration + seeder + model |
| Reads | `HomeFeedService`, `SduiComposer`, `app/Services/PublicSite/*` (Newsroom, NoticeBoard, …), `app/Http/Controllers/Web/*`, `app/Http/Controllers/Api/V1/*` |
| Routing | new nested-host resolver middleware, `app/Http/Middleware/IdentifySubOrg.php` (API wiring), `app/Support/Domains/CanonicalHost.php`, `RedirectToCanonicalDomain`, central `domains` |
| Reserved-label guard | `app/Livewire/Admin/SubOrgs/SubOrgForm.php` (has partial), `app/Livewire/Superadmin/Tenants/TenantForm.php` |
| Admin UI | new `app/Livewire/Admin/SubOrgs/SharingPolicyPage.php` + a shared share-scope form partial + approval-queue Livewire |
| Infra | acme.sh Cloudflare DNS-01 wrapper for `*.<tenant>.fewaoms.com`, nginx block, `ProvisionTenantJob`/enable-suborgs hook, `scripts/custom-domain/*` patterns |
| API-tester sync | `database/seeders/ApiEndpointDescriptionsSeeder.php` |

---

## 12. Open / deferred (resolve during planning)
1. Child-table scoping (categories/attachments): own `sub_org_id` vs scope-through-parent — decide per table.
2. Master "view all suborgs" toggle: read-only aggregate now, or defer the UI to SP3 reporting.
3. `share_scope` storage: dedicated column vs a small JSON — recommend a typed column + optional `share_targets` JSON for selected-ids.
4. Home sections (`theme.sections.*` overlay) per suborg: inherit master in SP1; per-suborg overlay later.
5. Whether Events' registrations get a `sub_org_id` now (thin, for the SP2 handoff) or entirely in SP2.
