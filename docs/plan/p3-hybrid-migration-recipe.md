# P3 — Hybrid JSON i18n: canonical per-table migration recipe (fan-out playbook)

Branch: `feature/dynamic-i18n` · Pilot: `news` (PROVEN) · Date: 2026-07-07
Reference impl: `HasTranslatableJson` trait + `2026_07_07_000001_convert_news_to_hybrid_json_i18n.php`

This is the **exact, copy-pasteable** recipe each fan-out subagent applies to one
content model. It was proven end-to-end on `news` (3 bases: `title, summary, body`),
including EXPLAIN before/after and a reversible up/down on the isolated tenant DB.

> ⚠️ **NEVER `git stash` in a shared worktree.** The user runs multiple parallel
> Claude sessions against this repo; `git stash` is a **single global stack shared
> across every worktree of the same clone**, so a stash pushed in one session can be
> popped (or buried) by another and silently corrupt an unrelated effort. Use
> explicit commits on your own branch, a scratch copy under the scratchpad dir, or
> `git worktree`-isolated branches instead — never `git stash`.

> ✅ **Canonical null-safe generated expression (LOCKED — BUG-1 retrofit).** Every
> generated suffix column across ALL 46 `*_to_hybrid_json_i18n.php` migrations now
> uses ONE expression (see §2.4). Do not reintroduce the naked
> `JSON_UNQUOTE(JSON_EXTRACT(...))` form — it materialises the literal string
> `'null'` for a present-but-null JSON key.

Storage model (LOCKED, decision C — see `p3-content-storage-decision.md`):
- Each translatable field-base (`title`) is stored ONCE as a canonical **JSON**
  column: `title = {"en":"…","ne":"…","ko":"…"}`.
- The `{base}_en` / `{base}_ne` suffix columns (+ a new `{base}_ko`) become
  **STORED generated columns** derived from the JSON. They stay real, indexed,
  read-only columns → the entire existing read surface, 21 API resources, 152
  sort/search sites and 347 tests keep working untouched.
- Only the **write path** moves to JSON (generated columns are read-only at the DB).

MySQL 9.6 confirmed: STORED generated columns + secondary indexes on them
(including `JSON_EXTRACT`) are fully supported.

---

## 1. The trait — `App\Support\I18n\HasTranslatableJson`

Add to the model:

```php
use App\Support\I18n\HasTranslatableJson;

class News extends Model
{
    use HasTranslatableJson;

    /** field-bases stored as canonical JSON, exposed as _en/_ne/_ko generated cols */
    protected array $translatable = ['title', 'summary', 'body'];

    /** bases whose required-locale (en) generated column is NOT NULL at the DB */
    protected array $translatableNotNull = ['title'];

    // optional opt-out: expose the JSON bases in toArray()/toJson()
    // protected bool $exposeTranslatableJson = true;
}
```

### `$guarded` vs `$fillable` models (BUG-2 — handled by the trait; no per-model edit)

The trait makes the JSON bases mass-assignable **without changing the model's
mass-assignment mode**:
- **`$fillable` model** (non-empty allow-list) → the bases are merged into
  `$fillable`.
- **`$guarded` model** (allow-list OFF — the Laravel default `$guarded = []`, or
  `$guarded = ['id']`) → `$fillable` is left **empty** and untouched; the bases are
  already mass-assignable under guarded mode. The trait only strips a base out of
  `$guarded` if one was explicitly listed there (`$guarded = ['*']` full-locks are
  respected).

Why this matters: `mergeFillable($bases)` on a `$guarded` model would append to an
empty `$fillable`, **flipping the model into allow-list mode** and SILENTLY dropping
mass-assignment of every non-translatable column (`network_id`, `slug`, `key`, …) —
`create()` would then persist only the JSON bases. This is now fixed in
`HasTranslatableJson::mergeTranslatableBasesIntoMassAssignment()`, so **new models
may keep `$guarded` — no need to convert to explicit `$fillable`.** (The 4
forms-batch models that were converted to `$fillable` as a workaround are harmless
and kept.) Regression coverage:
`tests/Feature/I18n/GuardedModelMassAssignmentTest.php`.

The trait then, per instance boot:
- casts each base to `array` (JSON ⇄ PHP array) and makes each base mass-assignable
  in a mode-preserving way (see BUG-2 note above);
- **hides the JSON bases from serialization** (`$hidden`) by default (FIX 2) so
  `toArray()`/`JsonResource` spreads never leak the internal `{"en":…}` shape;
- **routes suffix writes** (`$m->title_en = 'x'`, factory `['title_en'=>…]`,
  `$m->fill(['title_ne'=>…])`) into the canonical JSON base — so legacy write
  paths keep working and never hit the read-only generated column;
- **strips generated suffix columns from every INSERT** so `replicate()` /
  hydrate-then-create can't send the read-only column to the DB;
- **serves suffix reads from the (dirty) JSON** while the base is unsaved-dirty or
  unhydrated — WITHOUT shadowing the real generated column on hydrated clean
  models (no `getTitleEnAttribute` accessor);
- registers a **save-time NOT NULL guard** (FIX 5) for `$translatableNotNull` bases.

Public API:
- `localized(string $base, ?string $locale = null): ?string` — current app locale
  (or explicit), fallback chain `requested → registry default → en → first non-empty`.
- `translations(string $base): array` — the decoded `['en'=>…,'ne'=>…]` map.
- `setTranslations(string $base, array $map): static` — merge a partial locale map
  (preserves untouched locales), e.g. `->setTranslations('title', ['ko'=>'서울'])`.
- `refreshTranslatableSuffixes(): static` — after mutate+save on an existing
  instance, sync `$m->title_en` in-memory from the JSON without a DB round-trip
  (alternative to `->fresh()`; never marks the read-only columns dirty).
- `assertTranslatableNotNull(): void` — run automatically on save; throws a clear
  exception if a NOT NULL base is missing its required `en` value.

Recognised suffix locales: `en, ne, ko` (the DB-materialised slots). The JSON can
hold any number of locales without a code change — adding language #4/#5 needs no
content-table ALTER (you only add a generated column if you want that locale
indexed/searchable).

---

## 2. The migration — canonical column-swap (per table)

Copy `database/migrations/tenant/2026_07_07_000001_convert_news_to_hybrid_json_i18n.php`
and change three things: the table name, the `$bases` map (base ⇒ [SQL type, indexed?]),
and the **index re-add list** (§2.5) to match that table's ORIGINAL suffix indexes.

Per-base SQL, in order (all reversible in `down()`):

**2.1 Add the canonical JSON column(s)**
```sql
ALTER TABLE `t` ADD COLUMN `title` JSON NULL AFTER `slug`;
```

**2.2 Backfill JSON from the existing suffix columns** — **STRIP null keys**
(BUG-1). A naked `JSON_OBJECT('en', title_en, 'ne', title_ne)` writes a
PRESENT-but-null key `{"en":"…","ne":null}` for any row whose `title_ne` is SQL
NULL, and that present-null key makes the generated column extract the literal
string `'null'`. Wrap it in `JSON_MERGE_PATCH(JSON_OBJECT(), …)` so RFC-7396
merge-patch semantics DROP the null-valued keys (an ABSENT key correctly
extracts to SQL NULL — the legacy semantic):
```sql
UPDATE `t`
   SET `title` = JSON_MERGE_PATCH(JSON_OBJECT(),
                     JSON_OBJECT('en', `title_en`, 'ne', `title_ne`))
 WHERE `title` IS NULL;
```
The `down()` backfill (JSON → plain `_en`/`_ne`) MUST use the same null-safe
extract as §2.4, not a naked `JSON_UNQUOTE(JSON_EXTRACT(...))`.

**2.3 Drop the ORIGINAL suffix indexes, then the plain suffix columns**
```sql
-- FIRST drop any index that references the suffix column (order matters):
ALTER TABLE `t` DROP INDEX `t_title_en_idx`;      -- only if it existed
ALTER TABLE `t` DROP COLUMN `title_en`, DROP COLUMN `title_ne`;
```
(`news` carried no suffix index, so this step was column-drop only.)

**2.4 Re-add the suffix columns as STORED generated columns** — match the
ORIGINAL type/length/collation exactly; add the new `_ko` slot; preserve NOT NULL
where the original was NOT NULL (the JSON key is guaranteed present for that base):
```sql
ALTER TABLE `t`
  ADD COLUMN `title_en` VARCHAR(200) COLLATE utf8mb4_unicode_ci
      GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`title`,'$.en'), CAST('null' AS JSON)))) STORED NOT NULL,
  ADD COLUMN `title_ne` VARCHAR(200) COLLATE utf8mb4_unicode_ci
      GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`title`,'$.ne'), CAST('null' AS JSON)))) STORED NULL,
  ADD COLUMN `title_ko` VARCHAR(200) COLLATE utf8mb4_unicode_ci
      GENERATED ALWAYS AS (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`title`,'$.ko'), CAST('null' AS JSON)))) STORED NULL;
```
- **Null-safe extract (LOCKED — BUG-1).** The `NULLIF(…, CAST('null' AS JSON))`
  wrapper is MANDATORY on every generated column. On MySQL 9.6 a PRESENT-but-null
  JSON key `{"ne":null}` (which a migration backfill produces for any row whose
  `x_ne` was SQL NULL) makes the naked `JSON_UNQUOTE(JSON_EXTRACT(base,'$.ne'))`
  return the 4-char STRING `'null'`, breaking the `_ne ? _ne : _en` fallback and
  byte-parity. `NULLIF(json_extract(...), CAST('null' AS JSON))` collapses a JSON
  null to SQL NULL while **preserving a legitimate literal `"null"` string** and
  never truncating LONGTEXT. The equivalent
  `IF(JSON_TYPE(json_extract(...)) = 'NULL', NULL, JSON_UNQUOTE(...))` form is
  accepted but the fan-out is standardised on the `NULLIF` form — use it verbatim.
- **Collation — DETECT, don't hardcode (FIX 4).** The generated column's
  collation MUST equal the ORIGINAL suffix column's, or `ORDER BY`/`LIKE`/index
  semantics silently change. `news` is all `utf8mb4_unicode_ci` so the pilot
  migration hardcodes it — **that value is table-specific.** For every fan-out
  table, read the real per-column collation and apply it verbatim:
  ```sql
  SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, COLLATION_NAME, IS_NULLABLE
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 't'
    AND COLUMN_NAME IN ('title_en','title_ne', /* … all suffix cols … */);
  ```
  Use each row's `COLLATION_NAME` (and `DATA_TYPE`/`CHARACTER_MAXIMUM_LENGTH`) in
  the `ADD COLUMN … COLLATE <that>` clause. Always `utf8mb4_*` (Devanagari/Hangul
  safe); never silently upgrade `utf8mb4_unicode_ci`→`utf8mb4_0900_ai_ci`.
- `TEXT`/`LONGTEXT` bases (summary/body) generate fine but are **not indexable
  by a plain BTREE without a prefix length** — leave them unindexed (they never
  were). If a base is full-text searched, see the FULLTEXT note in §4.
- **Make each step idempotent (FIX 6).** Guard every `ADD/DROP COLUMN` and
  backfill by an existence check (see the pilot migration's `plainColumnExists()`
  / `Schema::hasColumn()` / `indexExists()` helpers) so an interrupted run
  re-runs to completion instead of half-migrating. Backfill with
  `… WHERE {base} IS NULL` so re-runs don't clobber. Proven on `news` across
  happy-path, double-run, and two resume-from-interrupt states.

**2.5 Re-add the indexes** the table originally had on its suffix columns (now
pointing at the generated columns). Add a `_ko` index only where you index `_en`:
```sql
ALTER TABLE `t` ADD INDEX `t_title_en_idx` (`title_en`), ADD INDEX `t_title_ko_idx` (`title_ko`);
```
(The `news` pilot ADDED a `title_en`+`title_ko` index that didn't exist before —
purely to prove indexed generated columns; a real fan-out table just re-adds
whatever `name_en`/`title_en` index it already had.)

**`down()`** reverses precisely: **drop indexes conditionally (if-exists)** →
drop the 3× generated columns → re-add plain suffix columns as NULLABLE →
backfill them from JSON with the **same null-safe extract as §2.4**
(`JSON_UNQUOTE(NULLIF(JSON_EXTRACT(title,'$.en'), CAST('null' AS JSON)))`, never a
naked `JSON_UNQUOTE(JSON_EXTRACT(...))`) → restore
original NOT NULL via `MODIFY` → drop the JSON column. (Add-nullable-then-
MODIFY-NOT-NULL is required so `ADD COLUMN` succeeds on a populated table.
Drop indexes with an `indexExists()` guard — FIX 7 — because fan-out tables may
not carry a `_ko`/`_en` index.) Proven reversible + data-preserving on `news`.

**Verify** after `up()`:
```sql
SHOW CREATE TABLE `t`;
SELECT COLUMN_NAME, EXTRA, GENERATION_EXPRESSION, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 't' AND EXTRA LIKE '%GENERATED%';
```
Expect `EXTRA = 'STORED GENERATED'` for every `_en/_ne/_ko`, NOT NULL preserved on
the required base, and the indexes present.

---

## 3. Write-path change checklist (per model)

1. **Livewire `*Form`** — replace the suffix payload with JSON maps:
   ```php
   // BEFORE: 'title_en' => $v['titleEn'], 'title_ne' => $v['titleNe'],
   // AFTER:
   'title' => ['en' => $v['titleEn'], 'ne' => $v['titleNe'], 'ko' => $titleKo],
   ```
   (See `NewsForm::persist()`.) Add `_ko` wire-properties + a `koActive` flag from
   `in_array('ko', Settings::supportedLocales(), true)`; render/validate the KO
   input only when active; when inactive, **preserve** any existing KO value
   (`$model->translations('title')['ko'] ?? null`) so toggling KO off never wipes it.
   KO is always optional (only `_en` required).
2. **API form requests** (the 4 that validate suffix fields) — accept per-locale
   keys and write the JSON base. (News has no API write request — confirmed.)
3. **Factories/seeders/tests via the Eloquent model** — NO CHANGE NEEDED; the
   trait routes suffix writes into JSON.
4. **Blade admin form** — add a `@if ($koActive)` KO input beside each EN/NE input.
5. Add `_ko` field labels to `lang/{en,ne}/<model>.php`.

**NO change** to: model read accessors (`localizedX` shims keep working via
generated columns), API resources / serializers (`$m->title_en` still resolves),
`orderBy`/`where LIKE` sites (real indexed columns), or the 347 read-assertion tests.

---

## 4. GOTCHAS (read before every fan-out)

### 4.1 BLOCKING CHECKLIST — raw writers that bypass the model (FIX 3)

Generated columns are **READ-ONLY**. Any write that reaches `{base}_en/ne/ko`
without going through the model's `setAttribute()` hits the read-only column and
**errors in production** (`3105 The value specified for generated column … is not
allowed`, or `1048 Column cannot be null`). The trait absorbs *model* writes
(`->attr =`, `fill()`, `create()`, factories, `replicate()`), but the following
vectors **bypass it** and must each be rewritten to write the **JSON base column**
(`'title' => json_encode(['en'=>…,'ne'=>…])`), never a suffix column.

**Before merging any fan-out model, grep app/ + database/ + tests/ for ALL of
these against the target table and fix every hit:**

```bash
T=news   # target table
# query-builder (DB facade)
grep -rnE "DB::table\('$T'\)->(insert|insertGetId|insertOrIgnore|update|updateOrInsert|upsert)\(" app database tests
# Eloquent BUILDER mass-ops (bypass setAttribute — go straight to SQL)
grep -rnE "->(insert|insertOrIgnore|update|upsert|updateOrInsert)\(\s*\[" app database tests   # e.g. News::where(...)->update(['title_en'=>…])
grep -rnE "\b(News|<Model>)::(insert|upsert|insertOrIgnore)\(" app database tests
# seeders + bulk imports (PHPSpreadsheet / array hydration) touching the table
grep -rniE "$T|<Model>" database/seeders app/**/Import* app/**/*Importer* 2>/dev/null
# batch-E repositories with hand-rolled translate($en,$ne,$locale)
grep -rnE "translate\(" app/Support/Content app/Support/Cms
```

Vectors that BYPASS the trait (must write JSON base):
`DB::table()->insert/insertGetId/insertOrIgnore/update/updateOrInsert/upsert`;
Eloquent **builder** `Model::where(...)->update([...])`, `Model::insert()`,
`Model::upsert()`, `Model::insertOrIgnore()`, `Model::updateOrInsert()`;
`->increment/decrement` are numeric-only (safe); seeders doing raw inserts;
PHPSpreadsheet bulk imports building attribute arrays; the 3 `translate()`
content repositories (batch E). **Hard rule: every writer either goes through a
model instance, or writes the JSON base column via `json_encode` — never a
`_en/_ne/_ko` column.** On the pilot exactly one raw writer existed
(`NewsSubOrgScopingTest`'s `DB::table('news')->insert(['title_en'=>…])`) — fixed
to write `'title' => json_encode(['en'=>…])`.

### 4.2 Other gotchas

- **JSON key naming is `en`/`ne`/`ko`** (lowercase ISO codes), matching the
  registry `languages.code`. Never `en_US`.
- **Read contract (FIX 1):** `$m->title_en` reflects the current JSON — before
  save while the base is dirty, on fresh models, and on hydrated clean models
  (real column). After **mutate + save on an existing instance**, the in-memory
  generated column is stale until you call **`$m->refreshTranslatableSuffixes()`**
  (no DB round-trip) or `$m->fresh()`. Cheap in-request readers (slug regen,
  `SendNewsPublishedNotification`, audit logs) are covered automatically pre-save.
- **`NOT NULL` bases (FIX 5):** declare them in `protected array $translatableNotNull`
  (e.g. `['title']`). The trait throws a clear exception on save if the required
  `en` value is empty — instead of a cryptic DB 1048/3105. Keep the generated `_en`
  NOT NULL only where the original column was.
- **Serialization leak (FIX 2):** the trait adds the JSON bases to `$hidden` by
  **default**, so `toArray()`/`toJson()`/`JsonResource` spreads never leak the
  `{"en":…}` structure (protects Flutter byte-parity). Opt out per model with
  `protected bool $exposeTranslatableJson = true;` only if you intentionally
  expose them.
- **`include_all_locales` / serializers that emit raw `_en`/`_ne`** keep working
  unchanged (they read the generated columns). Do NOT add a `ko` key unless the
  product wants it — that would change the API bytes (Flutter parity).
- **FULLTEXT search (FIX 7):** STORED generated columns **DO** support FULLTEXT
  indexes in MySQL 8+/9, so a base you search with `MATCH…AGAINST` is fine — add
  it after the generated column:
  ```sql
  ALTER TABLE `t` ADD FULLTEXT INDEX `t_body_en_ft` (`body_en`);
  -- query: WHERE MATCH(`body_en`) AGAINST ('term' IN NATURAL LANGUAGE MODE)
  ```
  (Plain BTREE on TEXT/LONGTEXT still needs a prefix length; FULLTEXT does not.)
- **`accounting_transactions`** has a stray `_ne` with no `_en` pair — handle as a
  one-off (JSON with a single `ne`, or fix the orphan) — do not run the plain recipe.

---

## 5. Per-model test additions (copy `tests/Feature/I18n/NewsHybridJsonTest.php`)

1. JSON write round-trips into generated `_en/_ne/_ko` (`assertDatabaseHas`).
2. Legacy suffix write via factory routes into JSON + is readable back.
3. `localized()` resolves locale + falls back.
4. KO value set via `setTranslations` surfaces via `_ko`.
5. `EXPLAIN` on the table's real search/order query references the generated index.
6. `information_schema` shows the 9 (or N×3) STORED generated columns.
7. Serialization/API content identical for en/ne (test the service/resource that
   builds the payload; the `/api/v1/*` route itself is `module:*`-gated and needs
   the module enabled in the test env).
8. **Staleness (FIX 1):** hydrate → `setTranslations(...)` → assert `$m->title_en`
   reflects the NEW value **before** save; and after save+`refreshTranslatableSuffixes()`.
9. **Serialization (FIX 2):** the JSON base is **absent** from `$m->toArray()`
   (and from the API payload).
10. **NOT NULL guard (FIX 5):** saving a NOT NULL base with an empty `en` throws
    a clear exception (not a raw DB error).

---

## 6. Fan-out batches (ordered; 1 subagent per model unless noted)

Grouped by shape from the P3 inventory (`p3-content-storage-decision.md` §1).
Each batch is independent — dispatch concurrently within a batch.

### Batch A — core repeating content models (3–4 bases, have `*Form` + factory)
Straight recipe. Highest value (drive web + API + Flutter).
| Model / table | Bases | Indexed suffix today? |
|---|---|---|
| `Event` / `events` | title, summary, body, venue | title_en/name likely; verify |
| `PressRelease` / `press_releases` | title, summary, body, source_organization | verify |
| `Notice` / `notices` | title, body | verify |
| `Alert` / `alerts` | title, body | verify |
| `Download` / `downloads` | title, description | verify |
| `MediaAlbum` / `media_albums` | title, description | verify |
| `Training` / `trainings` | (3) | verify |
| `SavingScheme` / `saving_schemes` | (3) | verify |
| `FrCampaign` / `fr_campaigns` | (3) | verify |
| `RecallNotice` / `recall_notices` | (3) | verify |
| `BoardMember` / `board_members` | (4) | name_en indexed (sorted) |
| `PaymentMethodAccount` / `payment_method_accounts` | account_name, bank_name, branch (+1) | labels — low churn |

### Batch B — "light" 2-base models (~35 tables)
Same recipe, usually `title/body`, `name/description`, or `label/description`.
`membership_types`, `banners`, `document_types`, `media_items`, `vision_pages`,
`terms_pages`/`terms_sections`, `privacy_policy_pages`/`_sections`,
`about_page_faqs`/`_mottoes`, `certificate_template_fields`, `associates`/`associate_types`,
`activities`/`activity_categories`, `*_categories` tables, etc.
→ Many `name_en` columns are `orderBy`'d — **re-add those indexes in step 2.5.**

### Batch C — single-base lookup/taxonomy (~37 tables)
`provinces`, `districts`, `areas`, `local_levels`, `*_categories`,
`*_field_definitions`, `users.full_name`, `news_attachments.caption`,
`home_page_stats`, `sub_orgs.name`, `emergency_contacts`.
- Large row-count geo lookups (`provinces`/`districts`/`areas`/`local_levels`) are
  **rarely edited** → "batch backfill, no admin-form change" candidates (migration
  only; no `*Form` to touch).
- `users.full_name`, `sub_orgs.name` feed `orderBy`/search — keep their indexes.

### Batch D — CMS singletons (VARIANT — do NOT use the plain recipe as-is)
Low row count (1 row) but MANY bases; batch several bases per migration:
| Table | Bases | Variant note |
|---|---|---|
| `home_pages` | **21** (banner_*, who_*, president_*, mobile_app_*, associates_*, intro_*, latest_news_*) | 21 JSON columns in one migration; the `HomePageEditor` form + `HomePageRepository::translate()` must move to JSON together. Biggest single write-path change. |
| `contact_pages` | 7 | as above, smaller |
| `about_pages` | 5 | as above |
| `seo_meta` | 8 (`og_*`, `meta_*`, `twitter_*`, `og_locale`) | **Low value / semi-structural.** `og_locale_en` is a constant (`en_US`). JSONify is fine but optional; not free tenant prose. |

### Batch E — special cases (flag, don't auto-JSONify)
- `accounting_transactions` — **orphaned `_ne` with no `_en` pair.** Fix the orphan
  first; single-locale JSON or leave as-is.
- Repositories with hand-rolled `translate($en,$ne,$locale)` — `StaticPageRepository`,
  `HomePageRepository`, inline home logic — should adopt `localized()` when their
  model moves (Batch D), not before.
- Any JSON-in-JSON / already-`json` content columns — inspect before applying.

**Suggested dispatch order:** A (proves recipe on core) → B + C in parallel waves →
D one model per PR (bigger blast radius) → E last.
