# ID-Card Cross-Tenant Field-Slot Engine + Pixel-Exact Portrait Preset

**Task:** task-004 · branch `feature/idcard-cross-tenant-engine` · repo `web`
**Manager-authored contract (SSOT).** Every subagent reads: `prompt.md` (orchestration manual),
`web/CLAUDE.md`, `web/AGENTS.md`, then this file. Report evidence, never guess.

## Goal (what & why)
Make the ID-card engine render a **portrait member card** that:
1. **Auto-fills fixed fields** (name, code, photo, dates, org, signatures) for **any** tenant — already works.
2. **Fills tenant-specific fields** (पद/position, ना.प्र.नं/citizenship, dual address, सदस्यता मिति/join date,
   सम्पर्क/contact) from a **configurable per-tenant field-slot map** driven by the existing custom-field system.
3. Renders **pixel-exact to the approved mockup** (curved full-blue header, full-width **pointed** gold band,
   guilloché security background, straight gold+navy footer, centered emblem watermark, two-signature
   attestation, verification-QR back). Reusable by Rolpali AND other tenants (colors/logo/fields swap in).

Design SSOT (pixel source of truth): `../../idcard-mockups/rolpali-final/rolpali-id-card.FINAL.html`
(+ `emblem-200x200.png`, `logo-lockup-800x200.png`, `sample-qr.png`, `sample-face.jpg`).

## Live pipeline (confirmed by code-explorer)
`IssueService::buildMemberPayload()` → `Renderer::render()` loads `resources/idcards/layouts/<key>/{front,back}.svg`
→ `Renderer::substitute()` `strtr()`-swaps `{{tokens}}` → `ImagickIdCardDriver` rasterizes SVG→PNG.
The Blade presets under `resources/views/id-cards/presets/*` are **DEAD CODE** — do not touch them.

## THE CONTRACT (all agents align to this)

### Layout key & canvas
- New preset key: **`institutional-portrait-v2`** (fork of `institutional-portrait`, which is the only preset
  with the 2-signature block). `selectable => true`.
- Canvas = **match `institutional-portrait` front.svg dimensions exactly** (portrait CR80). Read that file for
  the viewBox/width/height and template width/height; reproduce the FINAL mockup's layout **proportionally**
  onto that canvas (mockup is 360×573 → scale to canvas).
- **Themeable colors come from tokens** `{{primary}}` (navy), `{{secondary}}` (gold), `{{accent}}` (red).
  Shapes/geometry are fixed; colors are NOT hardcoded (so other tenants restyle via template colors).

### Token set
Reuse existing tokens (see `Renderer::substitute` list): `primary, secondary, accent, name, name_ne,
member_code, membership_type, membership_type_ne, phone, email, address, province, validity, issue_bs,
issue_ad, valid_bs, valid_ad, org_name, org_name_ne, org_tagline, president_name, secretary_name, photo,
logo, president_signature, secretary_signature, qr, verification_url`.

**NEW tokens to add** (front): `{{position}}`, `{{permanent_address}}`, `{{temporary_address}}`,
`{{citizenship_no}}`, `{{contact_no}}`, `{{joined_bs}}`, `{{joined_ad}}`, `{{estd}}`,
`{{reg_no_primary}}`, `{{reg_no_secondary}}`. Every token renders **blank if absent** (mirror the
existing `validity`/lifetime graceful pattern).

### Field-slot map (dynamic binding — the missing piece)
`IdCardTemplate.options_json.fields` = ordered array; each entry:
```json
{ "token": "citizenship_no", "source": "custom:citizenship_no", "label_ne": "ना.प्र.नं", "label_en": "Citizenship No" }
```
`source` grammar:
- `column:<memberAttr>` — a fixed column / derived member attribute (e.g. `column:phone`).
- `custom:<registration_field_code>` — a per-tenant custom field value.
- optional `|bs` suffix → format a date value as **BS with Devanagari numerals** (e.g. `custom:join_date|bs`).

`Renderer::substitute()` must build its replacement map **dynamically from `$payload` keys** (every scalar
payload key → `{{key}}`) in addition to the fixed color/font/date/image tokens — so new tokens need no
Renderer edit. `IssueService` resolves each `options_json.fields` entry → `payload[token]`.

### Rolpali default slot map (v1)
```json
"fields": [
  {"token":"position","source":"custom:position","label_ne":"पद"},
  {"token":"permanent_address","source":"custom:permanent_address","label_ne":"स्था.ठेगाना"},
  {"token":"temporary_address","source":"custom:temporary_address","label_ne":"अ.ठेगाना"},
  {"token":"citizenship_no","source":"custom:citizenship_no","label_ne":"ना.प्र.नं"},
  {"token":"joined_bs","source":"custom:join_date|bs","label_ne":"सदस्यता मिति"},
  {"token":"contact_no","source":"column:phone","label_ne":"सम्पर्क नं"}
]
```
**finder-2 must confirm the real Rolpali sources** (where position/citizenship/addresses/join-date actually
live for existing Rolpali members — registration_fields codes vs member columns vs import rows). Adjust the
map to match reality; do NOT invent codes that don't exist.

## File ownership (NO two agents edit the same file)
- **Agent A — backend engine:** `app/Services/IdCards/Renderer.php` (dynamic token map, `|bs` Devanagari
  numerals, blank-if-absent), `app/Services/IdCards/IssueService.php` (resolve `options_json.fields`:
  `column:*` from member/relations, `custom:*` from the member's custom-field values — read via
  `Member::latestMembershipRequest->custom_field_values` and the normalized
  `membership_request_field_values`; add a helper), `config/id-cards.php` (register
  `institutional-portrait-v2`, dims, `selectable=>true`), plus unit tests. Devanagari numeral helper in
  `app/Support/`.
- **Agent C — pixel-exact SVG:** `resources/idcards/layouts/institutional-portrait-v2/front.svg` +
  `back.svg` ONLY. Reproduce the FINAL mockup exactly on the engine canvas; use color tokens; embed the
  same fonts as `institutional-portrait` (read how it does base64 @font-face). Include all NEW tokens.
- **Agent D — tenant config/seed:** Rolpali `registration_fields` (ensure position/citizenship/
  permanent_address/temporary_address/join_date exist; seeder, idempotent), assign
  `institutional-portrait-v2` + the slot map to the Rolpali tenant template,
  `app/Livewire/Superadmin/Tenants/TenantIdCard.php` (surface the new selectable preset + slot-map config).
  Does NOT edit config/id-cards.php (Agent A owns it) — coordinate the key name via this doc.

## Gates (manual §4)
- Branch-verify every commit: `[ "$(git branch --show-current)" = "feature/idcard-cross-tenant-engine" ]`;
  stage explicit paths only, never `git add -A`/`.`.
- Adversarial **review** agent must pass on the diff before In Review.
- **Render-verify**: rasterize the new preset with a sample payload and screenshot-compare to the FINAL
  mockup before claiming pixel-exact.
- **No deploy** without the owner's explicit approval.

## Definition of done
- A member render of `institutional-portrait-v2` for Rolpali shows all fields populated (fixed + custom),
  visually matching the FINAL mockup; other tenants can select the preset and get their own colors/logo/fields.
- Tests green (Renderer slot-map resolution, Devanagari BS numerals, payload custom-field resolution,
  layout-key coercion still safe). Evidence (test output + render screenshot) attached.
- API-tester sync if any `/api/v1/*` changes (none expected). Reversible migration if a snapshot column is added.
