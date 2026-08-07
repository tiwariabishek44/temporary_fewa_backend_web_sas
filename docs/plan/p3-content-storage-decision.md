# P3 — Content-Data Storage Decision (multilingual)

Branch: `feature/dynamic-i18n` · Worktree: `wt-i18n` · Date: 2026-07-07
Scope: **tenant-entered CONTENT data only** (news titles, event names, page copy, …).
NOT in scope: the UI-terminology / translation-string layer (that is Layer A — the
`translations` DB overlay + custom loader, already built separately).

This document quantifies the real cost of three storage strategies for the
`_en` / `_ne` suffix-column content model, so the orchestrator can fan out one
subagent per content model with an eyes-open plan.

---

## 0. TL;DR

- **Inventory:** 89 tenant tables carry suffix columns; **188 `_en` + 189 `_ne` = 377 translatable content columns** (~188 translatable field-bases like `title`, `body`, `summary`).
- **Read/serialize touchpoints:** 378 app PHP files + 229 Blade views reference `_en`/`_ne`; **54 hand-rolled `localizedX()` model methods**, 21 API resources, 3 content repositories. All hardcode exactly 2 languages.
- **Write touchpoints:** **36 Livewire `*Form` components** + 4 API form requests write `_en`/`_ne` pairs.
- **Test touchpoints:** **347 test files** assert `_en`/`_ne`; 27 use `?lang=`.
- **Query touchpoints:** 73 `orderBy(...name_en/title_en)` + 79 `where/LIKE` on suffix columns (admin search, category sorting).
- **DB:** MySQL **9.6.0** — supports STORED generated columns and indexing them, including extraction from JSON. Good.
- **Recommendation: (C) Hybrid** — JSON canonical + `_en`/`_ne`/`_ko` kept as **STORED generated columns** derived from JSON. It is the only option that keeps the 378-file read surface, 21 API resources, and 347 test files working untouched while the Flutter apps and REST API stay live. Pure (A) breaks all reads/tests; (B) is an ALTER-per-language treadmill across 89 tables that still can't index a 4th/5th language cheaply.
- **Pilot: `news`** (3 field-bases: `title, summary, body`; tiny data volume; already has clean `localizedTitle/Summary/Body` accessors and a single `NewsForm`).

---

## 1. Inventory of translatable content

Source of truth: live tenant schema (`information_schema.columns` on a fully-migrated
tenant DB `tenantt1`), not migration greps (migrations double-count create+update files).

- **Tables with `_en` or `_ne`:** 89
- **Total `_en` columns:** 188  · **Total `_ne` columns:** 189
- **Total suffix columns:** **377** (the one extra `_ne` is `accounting_transactions` which has a stray `_ne` with no `_en` pair — flag during migration).
- **Distinct translatable field-bases:** ~188 (a base = column name minus the `_en`/`_ne` suffix).

### 1a. Per-table breakdown (field-base count = # of `_en` columns)

| Bucket | Tables | Notes |
|---|---|---|
| **Heavy (5+ bases)** | `home_pages` (21), `seo_meta` (8), `contact_pages` (7), `about_pages` (5) | CMS singletons — the bulk of the column count lives here. `home_pages` alone = 21 bases (banner_*, who_*, president_*, mobile_app_*, associates_*, intro_*, latest_news_*). |
| **Medium (3–4 bases)** | `board_members`(4), `press_releases`(4), `payment_method_accounts`(4), `events`(4), `trainings`(3), `saving_schemes`(3), `registration_fields`(3), `recall_notices`(3), `news`(3), `fr_campaigns`(3), `forms`(3), `availability_network_fields`(3), `form_fields`(3) | Core repeating content models. |
| **Light (2 bases)** | ~35 tables: `membership_types`, `banners`, `document_types`, `downloads`, `media_albums`, `media_items`, `notices`, `alerts`, `notifications`, `vision_pages`, `terms_pages`/`terms_sections`, `privacy_policy_pages`/`_sections`, `about_page_faqs`/`_mottoes`, `certificate_template_fields`, `associates`/`associate_types`, `activities`/`activity_categories`, categories tables, etc. | Usually `title/body`, `name/description`, or `label/description`. |
| **Single (1 base)** | ~37 tables: mostly lookup/taxonomy (`provinces`, `districts`, `areas`, `local_levels`, `*_categories`, `*_field_definitions`), plus `users`(`full_name`), `membership_requests`, `news_attachments`(`caption`), `home_page_stats`, `sub_orgs`, `emergency_contacts`. | Reference data + attachment captions. |

### 1b. Core content models (pilot / fan-out candidates) with exact bases

| Model / table | Translatable bases | # cols (×2) |
|---|---|---|
| `news` | title, summary, body | 6 |
| `events` | title, summary, body, venue | 8 |
| `notices` | title, body | 4 |
| `alerts` | title, body | 4 |
| `downloads` | title, description | 4 |
| `media_albums` | title, description | 4 |
| `press_releases` | title, summary, body, source_organization | 8 |

### 1c. Not-really-tenant-content (handle specially, do NOT auto-JSONify)

These follow the suffix pattern but are structural/SEO/label data, not free tenant prose:
- `seo_meta` / page `og_*`, `meta_*`, `twitter_*`, `og_locale` — `og_locale_en` holds a constant like `en_US`; migrating it to `{"en":"en_US","ne":"ne_NP"}` is semantically fine but low value.
- `document_types.pan_number_*`, `payment_method_accounts.{account_name,bank_name,branch}_*` — labels, still translatable, keep in scope but low churn.
- Geo lookups (`provinces`, `districts`, `areas`, `local_levels`) — large row counts, rarely edited; good "batch backfill, no admin form change" candidates.

---

## 2. Read / serialization touchpoints (how `_en`/`_ne` resolve to request locale today)

There is **no shared trait/helper**. Resolution is duplicated three ways, each hardcoding two languages:

1. **Per-model `localizedX()` methods — 54 defs** across ~40 models. Canonical shape (`News`):
   ```php
   public function localizedTitle(string $locale): string {
       return $locale === 'ne' && $this->title_ne ? $this->title_ne : $this->title_en;
   }
   ```
   The `$locale === 'ne' ? _ne : _en` ternary is the exact place a 3rd/4th/5th language cannot be expressed.
2. **Repository `translate()` helpers — 3 files** (`app/Support/Content/StaticPageRepository.php`, `HomePageRepository.php`, and the inline home logic):
   ```php
   private static function translate(?string $en, ?string $ne, string $locale): string {
       return $locale === 'ne' && filled($ne) ? $ne : ($en ?? '');
   }
   ```
3. **API Resources — 21 files** in `app/Http/Resources/*`. They resolve locale via
   `$request->query('lang', app()->getLocale())` (or `->input('lang', …)`) and then emit
   **BOTH** the resolved value **AND** the raw suffix keys, e.g. `PriceItemResource`:
   ```php
   'name'    => $this->localizedName($locale),
   'name_en' => $this->name_en,   // <-- Flutter reads these explicit keys
   'name_ne' => $this->name_ne,
   ```

**Locale source:** API = `?lang=en|ne` query/body param → falls back to `app()->getLocale()`;
Web = `app()->getLocale()` (set by middleware / user `preferred_locale`).

**Magnitude of the read surface:** 378 app PHP files and 229 Blade views reference a suffix
column (~2,877 app lines + ~1,360 view lines).

**Churn per strategy:**
- **(A) pure JSON:** every one of these must change — 54 methods rewritten, 3 repos, 21 resources, and any Blade doing `$x->title_en` directly (229 files). `$model->title_en` becomes `$model->title['en']` / a JSON accessor. **Very large.**
- **(B) extend suffix:** reads unchanged (columns still exist). But the `localizedX()` ternaries still only pick en/ne — you must **rewrite all 54 methods + 3 repos** to map `$locale → title_{locale}` anyway to actually serve `ko`. So B's "no read churn" is illusory the moment you serve language #3.
- **(C) hybrid:** `title_en`/`title_ne` remain as generated columns → **reads and the 21 resources' `_en`/`_ne` keys keep working with zero edits**. To *serve* `ko` you add a `title_ko` generated column and upgrade the resolver once (ideally via a new shared trait) — but nothing breaks in the meantime.

---

## 3. Write / form touchpoints (read+write `_en`/`_ne` pairs)

- **36 Livewire `*Form` components** (`app/Livewire/Admin/**/*Form.php`) bind pairs of
  wire-properties and persist them. Canonical (`NewsForm`):
  ```php
  // hydrate
  $this->titleEn = $news->title_en; $this->titleNe = $news->title_ne;
  // persist
  $news->fill(['title_en' => $v['titleEn'], 'title_ne' => $v['titleNe'], ...])->save();
  ```
- **4 API form requests** validate suffix fields:
  `RegisterMemberRequest`, `Me/UpdateProfileRequest`,
  `BusinessDirectory/StoreMyBusinessListingRequest`,
  `NcdaBusinessDirectory/StoreMyNcdaBusinessListingRequest`.
- Nested repeaters also write pairs (e.g. `news_attachments.caption_{en,ne}`).

**Critical fact for (A)/(C):** STORED generated columns are **read-only**. So under **both**
A and C, every write path must switch from `fill(['title_en'=>…,'title_ne'=>…])` to writing the
JSON column `title => ['en'=>…, 'ne'=>…]`. **Write churn is identical for A and C** (≈36 forms +
4 requests). Under **(B)** writes are nearly unchanged, but each new language adds a new
wire-property + input per field to every form anyway.

---

## 4. Test touchpoints

- **347 test files** reference `_en`/`_ne` (~2,807 assertion lines).
- **27 test files** exercise `?lang=` (API locale tests per `AGENTS.md` convention "test both `?lang=en` and `?lang=ne`").

**Churn per strategy:**
- **(A):** tests asserting `$model->title_en`, DB `assertDatabaseHas('news',['title_en'=>…])`, and JSON responses keyed `name_en` all break → **347-file blast radius.**
- **(B):** existing assertions pass; new-language assertions added incrementally.
- **(C):** existing assertions pass unchanged (generated columns + resource keys preserved); add JSON-write assertions for the new path. **Minimal churn.**

---

## 5. DB / index considerations (MySQL 9.6.0)

- **Generated columns:** MySQL 9.6 fully supports `STORED` generated columns and **secondary
  indexes on them, including extraction from JSON**. Syntax (the hybrid backfill target):
  ```sql
  ALTER TABLE news
    ADD COLUMN title JSON NULL AFTER slug,
    ADD COLUMN title_en VARCHAR(255)
      GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(title,'$.en'))) STORED,
    ADD COLUMN title_ne VARCHAR(255)
      GENERATED ALWAYS AS (title->>'$.ne') STORED,          -- ->> == unquoted extract
    ADD INDEX news_title_en_idx (title_en);
  ```
  (In the real migration you drop the *existing plain* `title_en/_ne` first, then re-add them
  as generated — see §6.) `LONGTEXT`/`body` columns can be generated too but are typically not
  indexed; only index the columns you actually sort/search (`name_en`, `title_en`).
- **Collation:** Nepali (`ne`) and Korean (`ko`) both require `utf8mb4`. Keep the whole JSON
  column and generated columns at `utf8mb4_unicode_ci` (or `utf8mb4_0900_ai_ci`, the 9.x
  default) so `LIKE '%…%'` search and `ORDER BY` behave consistently across scripts. JSON in
  MySQL is stored as `utf8mb4` internally — no data-loss risk for Devanagari/Hangul.
- **Query patterns that must keep working:** 73 `orderBy` and 79 `where/LIKE` on suffix
  columns. Examples: category tables `orderBy('order_index')->orderBy('name_en')`; admin search
  `where('name_en','like',…)->orWhere('name_ne','like',…)` (`PaymentMethodTable`,
  `AlertsListPage`, `FormsTable`, `TrainingTable`, `WithLocationCascade`, `IdCardGenerator`,
  etc.).
  - **(A) pure JSON:** every such query must become `orderBy(DB::raw("title->>'$.en'"))` /
    `where(DB::raw("title->>'\$.ne'"),'like',…)` — 152 call-sites rewritten, and without a
    generated column the sort/search is unindexed (functional index needed anyway).
  - **(B):** unchanged for en/ne; a 3rd-language sort/search needs new columns + new call-sites.
  - **(C):** **unchanged** — the generated `name_en`/`title_ne` columns are real, indexed
    columns; all 152 sort/search sites keep working as-is and stay indexed.

---

## 6. Migration mechanics

### (A)/(C) backfill — per table, reversible
1. Add nullable `title` JSON column.
2. Backfill: `UPDATE news SET title = JSON_OBJECT('en', title_en, 'ne', title_ne)` (NULL-safe:
   use `JSON_OBJECT` and let NULLs pass through; skip rows already migrated for re-runnability).
3. **(A)** drop `title_en`/`title_ne`. **(C)** drop the plain `title_en`/`title_ne`, then re-add
   them as `STORED GENERATED … AS (title->>'$.en'|'$.ne')` + re-create their indexes.
4. Switch write path to JSON; (A) also switches all read/query paths.
- **Zero-downtime path (C):** it is expand→migrate→contract, but reads never break because the
  suffix columns exist as generated columns the entire time. Deploy order: (i) add JSON +
  backfill while old code still writes suffix cols → need a temporary DB trigger *or* dual-write
  in the form during the window; simplest safe path = ship the JSON column + generated columns in
  one migration where generated columns are derived from JSON, cut all writes to JSON in the same
  release. Because it's one release per model, coordinate migration + form change atomically per
  model (feasible — pilot proves the recipe).
- **Rollback:** (C) rollback = drop JSON + generated columns, restore plain suffix columns from
  the last generated values (they hold live data). (A) rollback is harder — suffix columns are
  gone; must re-derive from JSON.

### (B) ALTER cost — the treadmill
Adding **one** language = `ALTER TABLE … ADD COLUMN <base>_ko …` for **every translatable
column on every table** = **188 ADD COLUMNs across 89 tables** per language. Two reserved
languages (l4, l5) = **~376 more ALTERs**. Each is an online DDL on production tenant DBs,
multiplied by **every tenant database** (multi-tenant: this runs N times). Plus 36 forms and
54 resolver methods must still learn the new suffix. This is the disqualifier for B.

---

## 7. Side-by-side cost comparison

| Dimension | (A) Pure JSON | (B) Extend suffix | (C) Hybrid (JSON + generated `_xx`) |
|---|---|---|---|
| **Add language #4/#5 — DB** | 0 ALTER on content tables (add generated col only if you want it indexed) | **188 ALTERs/language × every tenant DB** | Add 1 generated col per indexed field you want searchable in the new lang; JSON needs no ALTER |
| **Add language #4/#5 — code** | Resolver already JSON-driven → trivial | Rewrite 54 methods + 3 repos + 36 forms to know new suffix | Upgrade shared resolver once; forms loop active languages |
| **Read/serialize churn (now)** | **~378 files + 54 methods + 21 resources** | 0 now (but blocks lang #3) | **0** (generated cols + resource keys intact) |
| **Write/form churn (now)** | 36 forms + 4 requests | ~0 now | 36 forms + 4 requests (same as A) |
| **Query/index churn (now)** | 152 sort/search sites → raw JSON, needs functional indexes | 0 | **0** (real indexed columns) |
| **Test churn (now)** | **~347 files** | 0 now | **~0** (assertions + `?lang=` keep passing) |
| **API back-compat (Flutter)** | **Breaks** `_en`/`_ne` keys unless resource layer re-adds them | Safe | **Safe** — `$this->title_en` still resolves |
| **DB storage** | Lean (1 JSON/field) | Wide, many NULLs (5 cols/field) | JSON + duplicated generated cols (more disk, negligible) |
| **Net risk** | High (big-bang across 3 layers) | Medium now / High recurring | **Low, incremental** |

---

## 8. The "old + new both" constraint

During rollout the **live REST API + shipped Flutter apps** must keep working, and per
`DYNAMIC_I18N_PLAN.md` apps run **old (bundled ARB) + new (API) simultaneously** behind the
`dynamic_i18n` flag. Two hard requirements:

1. **API responses must keep emitting `_en`/`_ne` keys** — 21 resources return them explicitly
   and old app builds parse them. Only **(C)** guarantees this for free (`$this->title_en`
   resolves to a generated column). (A) only preserves them if you carefully re-map every
   resource; (B) preserves them but can't add `ko` without the ALTER treadmill.
2. **Reads must never break mid-migration** — with 378 files touching suffix columns, a big-bang
   (A) cutover is high-risk on a live multi-tenant fleet. (C) lets you migrate **one model per
   release** with reads continuously served by generated columns.

**(C) serves the constraint best** — and it is exactly what `DYNAMIC_I18N_PLAN.md` already
locked ("JSON-per-field + STORED generated columns for indexing active locales"): the active-locale
generated columns *are* the `_en`/`_ne`/`_ko` back-compat surface.

---

## 9. Recommendation

**Adopt (C) Hybrid: JSON canonical + `_en`/`_ne` (and future `_ko`) as STORED generated columns.**

Rationale (top 3):
1. **Back-compat for free** — the 378-file read surface, 152 sort/search sites, 21 API
   resources, and 347 test files keep working untouched; the Flutter fleet's `_en`/`_ne` keys
   survive.
2. **Cheap language growth** — adding en/ne/ko as generated columns is 3 columns; JSON absorbs
   the 4th/5th with zero content-table ALTERs and zero big-bang.
3. **Incremental & reversible** — migrate one model per release; rollback restores suffix columns
   from live generated values. Avoids the (B) ALTER-per-language-per-tenant treadmill and the (A)
   three-layer big-bang.

Cost owned honestly: **write paths still move to JSON** (36 forms + 4 requests) — unavoidable in
any option that makes JSON canonical, and the generated columns being read-only is the reason.
Introduce a **`HasTranslatableJson` trait** (already named in `DYNAMIC_I18N_PLAN.md` P3) to
centralize the 54 duplicated resolvers into one locale-aware accessor so language #3+ is a
one-line registry change, not a 54-method edit.

---

## 10. Phased migration outline (recommended option C)

**Pilot on `news`** — 3 field-bases (`title, summary, body`), one `NewsForm`, clean existing
`localizedTitle/Summary/Body` accessors, tiny data volume, and it drives the public homepage +
API so it exercises web + Flutter + tests in one shot.

- **Phase 0 — Trait + recipe.** Build `App\Support\I18n\HasTranslatableJson` (declares
  `$translatable = ['title','summary','body']`; JSON cast; `localized(base, locale)` resolving
  active-language → default fallback via the `languages` registry). Write the reusable migration
  helper `addJsonTranslatable(Blueprint, table, bases, indexed[])`.
- **Phase 1 — Pilot `news`.** Migration: add `title/summary/body` JSON → backfill from suffix →
  drop plain suffix cols → re-add `_en/_ne` as STORED generated + reindex `title_en`. Refactor
  `News` to the trait (keep `localizedTitle` as a thin shim). Point `NewsForm` write path at JSON.
  Add `_ko` generated column to prove the growth path. Run full suite: existing `?lang=` + `_en`
  assertions must stay green; add JSON-write + `?lang=ko` tests.
- **Phase 2 — Fan-out (1 subagent per model).** Apply the proven recipe to the medium/core models,
  then light, then lookups. Each PR: migration + model trait + form + resource-verify + tests.
- **Phase 3 — Heavy singletons.** `home_pages` (21 bases), `contact_pages`, `about_pages`,
  `seo_meta` — larger but low-row-count; batch several bases per migration.
- **Phase 4 — Cleanup.** Once all models on the trait, retire per-model `localizedX` shims;
  optionally drop generated columns for bases never sorted/searched (keep only indexed ones).

Keep the `dynamic_i18n` flag OFF as default until parity is verified per model.

---

## 11. Breakage list, sized (S/M/L) — one work item per lever

Sizing: **S** ≤ ~1 model or a single localized helper edit; **M** = a subsystem or 5–15 files;
**L** = cross-cutting (many files or every tenant DB).

| # | Work item | What breaks / must change | Size |
|---|---|---|---|
| 1 | `HasTranslatableJson` trait + migration helper | New shared infra; central resolver + fallback via `languages` registry | **M** |
| 2 | Per-content-model migration (×~50 real content tables) | Add JSON, backfill, drop+regenerate suffix cols, reindex — **one S item per model** for fan-out | **S each** |
| 3 | Model refactor to trait (54 `localizedX` methods across ~40 models) | Replace hand-rolled ternaries; keep shims for callers | **S each / M total** |
| 4 | Livewire write paths (**36 `*Form` components** + repeaters) | Switch `fill(['title_en'=>…])` → JSON write; generated cols are read-only | **M** |
| 5 | API form requests (4) | Validate/accept JSON or per-locale keys | **S** |
| 6 | API resources (21) | Verify `_en`/`_ne` keys still emit from generated cols (should be no-op); add `ko` key where wanted | **S** |
| 7 | Content repositories (3: `StaticPageRepository`, `HomePageRepository`, home logic) | Replace `translate($en,$ne,$locale)` with registry-driven resolver | **M** |
| 8 | Sort/search query sites (73 `orderBy` + 79 `where/LIKE`) | No-op under C (generated cols stay), but audit for hardcoded en/ne to enable `ko` search | **M** |
| 9 | Blade views (229 files) referencing suffix cols | No-op under C; only touch when a view must show `ko` | **S–M, deferred** |
| 10 | Tests (347 files, 27 `?lang=`) | Existing pass; add JSON-write + `?lang=ko` coverage per model | **S each** |
| 11 | Zero-downtime deploy coordination (multi-tenant, N DBs) | Migration + form change must ship atomically per model; run per tenant DB | **L (ops)** |
| 12 | Special-case non-prose suffix cols (`seo_meta`/`og_locale`, `pan_number`, geo lookups, stray `accounting_transactions.*_ne`) | Decide keep-as-is vs JSONify; fix the orphaned `_ne` | **S** |

---

### Appendix — headline counts

| Metric | Count |
|---|---|
| Tables with `_en`/`_ne` | 89 |
| `_en` columns / `_ne` columns / total | 188 / 189 / **377** |
| Translatable field-bases | ~188 |
| App PHP files referencing suffix cols | 378 |
| Blade views referencing suffix cols | 229 |
| `localizedX()` model methods | 54 |
| API resources emitting `_en`/`_ne` | 21 |
| Content repositories with `translate()` | 3 |
| Livewire `*Form` write components | 36 |
| API form requests | 4 |
| `orderBy` on suffix cols / `where`·`LIKE` on suffix cols | 73 / 79 |
| Test files asserting suffix cols | 347 |
| Test files using `?lang=` | 27 |
| MySQL version | 9.6.0 (STORED generated cols + JSON indexing supported) |
