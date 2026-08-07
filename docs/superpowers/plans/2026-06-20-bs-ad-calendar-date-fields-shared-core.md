# BS/AD Calendar Date Fields — Shared Core Implementation Plan (Plan 1 of 3)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the reusable, builder-agnostic foundation for BS (Bikram Sambat) / AD (Gregorian) calendar date fields — a calendar service, a per-field calendar config model, a composite day/month/year input widget, and a submission canonicalizer — all fully unit-tested, so the four web builders (Plan 2) and the API + mobile apps (Plan 3) can wire to it.

**Architecture:** A thin layer over the already-installed `proshore/nepali-date-converter` (wrapped by `app/Support/Calendar/AdBsConverter.php`). New pure-PHP units in `app/Support/Calendar/` and `app/Support/Forms/`, one Blade component + one vanilla-JS module for rendering, and one Livewire settings panel for the tenant master config. No new Composer/NPM dependencies.

**Tech Stack:** Laravel 12, Livewire 3, Tailwind 4 / Vite, PHPUnit (MySQL test DB `lak_100`), `proshore/nepali-date-converter ^1.0`.

This plan implements §3–§6 and §4 of the spec: `web/docs/superpowers/specs/2026-06-20-bs-ad-calendar-date-fields-design.md`.

## Global Constraints

- **No new dependencies.** Reuse `proshore/nepali-date-converter` via `App\Support\Calendar\AdBsConverter`. Mobile reuses `nepali_utils` (Plan 3).
- **Calendar values:** `ad` and `bs` only. `allowed_calendars` is a JSON array; subset of `['ad','bs']`; empty/null means "inherit tenant default".
- **Storage invariant:** a date value slot always holds canonical AD `YYYY-MM-DD`; the raw BS triplet lives in sibling key `<key>__bs` (only when BS was entered). AD-only entries never write `__bs`.
- **BS year range for pickers:** `[1970, 2099]` (one below the package's `maxBsYear=2100`, so next-month round-trips never fail). AD range: `[1900, currentYear+10]`.
- **Public pages have NO Alpine.js** — the composite widget's interactivity is plain vanilla JS bundled into `app.js`. (`reference_public_pages_no_alpine`.)
- **Tenant settings access:** read via `Settings::get()`; write via `AppSetting::query()->updateOrCreate([...],[...])` + `Settings::flushCache()`. There is no `Settings::set()`. (`reference_settings_api`.)
- **No tz shift:** dates are calendar-only; store plain `YYYY-MM-DD`, never a tz-localized datetime. (`feedback_datetime_local_kathmandu`.)
- **Worktree test caveat (critical):** running `php artisan test` from a `.worktrees/` worktree autoloads via the shared symlinked `vendor` whose baseDir is the MAIN checkout, so the suite can silently test main's code, not your uncommitted changes (`reference_worktree_tests_run_against_main`). Before running tests in this worktree, give it its own autoloader: `composer dump-autoload -o` from inside the worktree (it has its own `composer.json`/`vendor` symlink — verify `base_path()` resolves to the worktree). If unsure, confirm a test actually exercises your new file by temporarily breaking it and seeing the test fail.
- **Branch/commit discipline:** every commit chains `[ "$(git branch --show-current)" = "feature/bs-ad-calendar-date-fields" ] || { echo ABORT; exit 1; }` and stages explicit paths only — never `git add -A`/`.` (other worktrees share this repo). (`feedback_verify_branch_before_commit`, `feedback_parallel_branch_commit_hygiene`.)
- **Design tokens** for any admin UI: `text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, no `dark:` variants. (`feedback_tenant_admin_design_tokens`.)

---

### Task 1: `CalendarSystem` constants + `allowed_calendars` normalization

**Files:**
- Create: `app/Support/Forms/CalendarSystem.php`
- Test: `tests/Unit/Support/Forms/CalendarSystemTest.php`

**Interfaces:**
- Consumes: nothing.
- Produces:
  - `CalendarSystem::AD = 'ad'`, `CalendarSystem::BS = 'bs'`, `CalendarSystem::ALL = ['ad','bs']`
  - `CalendarSystem::normalize(?array $allowed, string $tenantDefault): array` → a non-empty, ordered (`ad` before `bs`), de-duplicated subset of `ALL`. Empty/null input → `[$tenantDefault]`. Unknown entries dropped. If all entries invalid → `[$tenantDefault]`.
  - `CalendarSystem::isValidList(mixed $value): bool` → true iff value is an array whose every element is in `ALL` (empty array allowed).

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Forms;

use App\Support\Forms\CalendarSystem;
use PHPUnit\Framework\TestCase;

class CalendarSystemTest extends TestCase
{
    public function test_normalize_empty_falls_back_to_tenant_default(): void
    {
        $this->assertSame(['ad'], CalendarSystem::normalize(null, 'ad'));
        $this->assertSame(['bs'], CalendarSystem::normalize([], 'bs'));
    }

    public function test_normalize_orders_and_dedupes_and_drops_unknown(): void
    {
        $this->assertSame(['ad', 'bs'], CalendarSystem::normalize(['bs', 'ad', 'bs'], 'ad'));
        $this->assertSame(['bs'], CalendarSystem::normalize(['bs', 'xx'], 'ad'));
        $this->assertSame(['ad'], CalendarSystem::normalize(['nonsense'], 'ad'));
    }

    public function test_is_valid_list(): void
    {
        $this->assertTrue(CalendarSystem::isValidList(['ad', 'bs']));
        $this->assertTrue(CalendarSystem::isValidList([]));
        $this->assertFalse(CalendarSystem::isValidList(['ad', 'x']));
        $this->assertFalse(CalendarSystem::isValidList('ad'));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Support/Forms/CalendarSystemTest.php`
Expected: FAIL — `Class "App\Support\Forms\CalendarSystem" not found`.

- [ ] **Step 3: Write minimal implementation**

```php
<?php

namespace App\Support\Forms;

class CalendarSystem
{
    public const AD = 'ad';
    public const BS = 'bs';

    /** @var string[] Canonical order: ad before bs. */
    public const ALL = [self::AD, self::BS];

    /**
     * @param array<int,string>|null $allowed
     * @return array<int,string> non-empty ordered subset of ALL
     */
    public static function normalize(?array $allowed, string $tenantDefault): array
    {
        $default = in_array($tenantDefault, self::ALL, true) ? $tenantDefault : self::AD;

        $filtered = array_values(array_filter(
            self::ALL,
            static fn (string $c) => is_array($allowed) && in_array($c, $allowed, true)
        ));

        return $filtered !== [] ? $filtered : [$default];
    }

    public static function isValidList(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $c) {
            if (! in_array($c, self::ALL, true)) {
                return false;
            }
        }

        return true;
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Support/Forms/CalendarSystemTest.php`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/bs-ad-calendar-date-fields" ] || { echo ABORT; exit 1; }
git add app/Support/Forms/CalendarSystem.php tests/Unit/Support/Forms/CalendarSystemTest.php
git commit -m "feat(calendar): CalendarSystem constants + allowed_calendars normalization"
```

---

### Task 2: `NepaliCalendar` service (range, months, days-in-month, convert, validate, JS data)

**Files:**
- Create: `app/Support/Calendar/NepaliCalendar.php`
- Test: `tests/Unit/Support/Calendar/NepaliCalendarTest.php`

(No change to `AdBsConverter` — `NepaliCalendar::isValid()` is self-contained: in-range + `day ≤ daysInMonth` + `toAd() !== null`. The day-overflow case is exactly when the package conversion returns null, so this is consistent by construction.)

**Interfaces:**
- Consumes: `App\Support\Calendar\AdBsConverter` (`toBsDate(Carbon): array{year,month,day}`, `toAdDate(int,int,int): ?Carbon`), `config('nepali-date')`.
- Produces:
  - `yearRange(): array{0:int,1:int}` → `[1970, 2099]`.
  - `months(string $locale): array<int,array{value:int,label:string}>` → 12 entries; `value` 1–12; `label` Devanagari when `$locale==='ne'`, else English (`['Baishakh','Jestha','Ashadh','Shrawan','Bhadra','Ashwin','Kartik','Mangsir','Poush','Magh','Falgun','Chaitra']`).
  - `daysInMonth(int $bsYear, int $bsMonth): int` (round-trip derived; consistent with the converter).
  - `toAd(int $y, int $m, int $d): ?\Carbon\CarbonImmutable`.
  - `toBs(\Carbon\CarbonInterface $date): ?array{year:int,month:int,day:int}`.
  - `isValid(int $y, int $m, int $d): bool`.
  - `calendarDataForJs(string $locale): array{minYear:int,maxYear:int,months:array,monthDays:array<int,array<int,int>>}` — `monthDays[year][month]` for every year in range. Cached.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Calendar;

use App\Support\Calendar\NepaliCalendar;
use Carbon\CarbonImmutable;
use Tests\TestCase; // boots app so config('nepali-date') is available

class NepaliCalendarTest extends TestCase
{
    private NepaliCalendar $cal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cal = new NepaliCalendar();
    }

    public function test_year_range_is_inside_package_bounds(): void
    {
        $this->assertSame([1970, 2099], $this->cal->yearRange());
    }

    public function test_months_localized(): void
    {
        $en = $this->cal->months('en');
        $ne = $this->cal->months('ne');
        $this->assertCount(12, $en);
        $this->assertSame(1, $en[0]['value']);
        $this->assertSame('Baishakh', $en[0]['label']);
        $this->assertSame('बैशाख', $ne[0]['label']);
    }

    public function test_days_in_month_is_consistent_with_validator(): void
    {
        // For a spread of years/months, the last day validates and one past it does not.
        foreach ([[2080, 1], [2081, 6], [2075, 12], [2090, 4]] as [$y, $m]) {
            $dim = $this->cal->daysInMonth($y, $m);
            $this->assertGreaterThanOrEqual(28, $dim);
            $this->assertLessThanOrEqual(32, $dim);
            $this->assertTrue($this->cal->isValid($y, $m, $dim), "last day $y-$m-$dim should be valid");
            $this->assertFalse($this->cal->isValid($y, $m, $dim + 1), "overflow $y-$m-".($dim + 1)." should be invalid");
        }
    }

    public function test_round_trip_ad_bs(): void
    {
        $bs = $this->cal->toBs(CarbonImmutable::create(2024, 1, 1)); // known AD date
        $this->assertIsArray($bs);
        $back = $this->cal->toAd($bs['year'], $bs['month'], $bs['day']);
        $this->assertNotNull($back);
        $this->assertSame('2024-01-01', $back->format('Y-m-d'));
    }

    public function test_is_valid_rejects_out_of_range_year(): void
    {
        $this->assertFalse($this->cal->isValid(1900, 1, 1));
        $this->assertFalse($this->cal->isValid(2100, 13, 1));
    }

    public function test_calendar_data_for_js_shape(): void
    {
        $data = $this->cal->calendarDataForJs('en');
        $this->assertSame(1970, $data['minYear']);
        $this->assertSame(2099, $data['maxYear']);
        $this->assertCount(12, $data['months']);
        $this->assertSame($this->cal->daysInMonth(2081, 6), $data['monthDays'][2081][6]);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Support/Calendar/NepaliCalendarTest.php`
Expected: FAIL — `Class "App\Support\Calendar\NepaliCalendar" not found`.

- [ ] **Step 3: Write minimal implementation**

Create `NepaliCalendar` (no `AdBsConverter` change needed):

```php
<?php

namespace App\Support\Calendar;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

class NepaliCalendar
{
    private const MIN_YEAR = 1970;
    private const MAX_YEAR = 2099; // one below package maxBsYear so next-month round-trips succeed

    private const MONTHS_EN = [
        'Baishakh', 'Jestha', 'Ashadh', 'Shrawan', 'Bhadra', 'Ashwin',
        'Kartik', 'Mangsir', 'Poush', 'Magh', 'Falgun', 'Chaitra',
    ];

    public function __construct(private readonly AdBsConverter $converter = new AdBsConverter()) {}

    /** @return array{0:int,1:int} */
    public function yearRange(): array
    {
        return [self::MIN_YEAR, self::MAX_YEAR];
    }

    /** @return array<int,array{value:int,label:string}> */
    public function months(string $locale): array
    {
        $ne = config('nepali-date.bsMonths'); // Devanagari names, index 0..11
        $out = [];
        foreach (range(1, 12) as $m) {
            $out[] = [
                'value' => $m,
                'label' => $locale === 'ne' ? $ne[$m - 1] : self::MONTHS_EN[$m - 1],
            ];
        }

        return $out;
    }

    public function daysInMonth(int $bsYear, int $bsMonth): int
    {
        // Last day of (y,m) = the BS day-of-month for (first AD day of next BS month) - 1 day.
        $nextYear = $bsMonth === 12 ? $bsYear + 1 : $bsYear;
        $nextMonth = $bsMonth === 12 ? 1 : $bsMonth + 1;

        $firstOfNext = $this->converter->toAdDate($nextYear, $nextMonth, 1);
        if ($firstOfNext === null) {
            return 30; // unreachable inside [MIN_YEAR, MAX_YEAR]; safe default
        }

        $lastAd = $firstOfNext->copy()->subDay();
        $bs = $this->converter->toBsDate(CarbonImmutable::instance($lastAd));

        return (int) ($bs['day'] ?? 30);
    }

    public function toAd(int $y, int $m, int $d): ?CarbonImmutable
    {
        $carbon = $this->converter->toAdDate($y, $m, $d);

        return $carbon ? CarbonImmutable::instance($carbon) : null;
    }

    /** @return array{year:int,month:int,day:int}|null */
    public function toBs(CarbonInterface $date): ?array
    {
        return $this->converter->toBsDate(CarbonImmutable::instance($date));
    }

    public function isValid(int $y, int $m, int $d): bool
    {
        if ($y < self::MIN_YEAR || $y > self::MAX_YEAR || $m < 1 || $m > 12 || $d < 1) {
            return false;
        }

        return $d <= $this->daysInMonth($y, $m) && $this->toAd($y, $m, $d) !== null;
    }

    /** @return array{minYear:int,maxYear:int,months:array,monthDays:array<int,array<int,int>>} */
    public function calendarDataForJs(string $locale): array
    {
        return Cache::rememberForever("bs_calendar_js_v1_{$locale}", function () use ($locale) {
            $monthDays = [];
            foreach (range(self::MIN_YEAR, self::MAX_YEAR) as $y) {
                foreach (range(1, 12) as $m) {
                    $monthDays[$y][$m] = $this->daysInMonth($y, $m);
                }
            }

            return [
                'minYear' => self::MIN_YEAR,
                'maxYear' => self::MAX_YEAR,
                'months' => $this->months($locale),
                'monthDays' => $monthDays,
            ];
        });
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Support/Calendar/NepaliCalendarTest.php`
Expected: PASS (6 tests). If `test_round_trip_ad_bs` reveals the package returns a different key than `day`, adjust `toBs` mapping (AdBsConverter already maps to `day`).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/bs-ad-calendar-date-fields" ] || { echo ABORT; exit 1; }
git add app/Support/Calendar/NepaliCalendar.php tests/Unit/Support/Calendar/NepaliCalendarTest.php
git commit -m "feat(calendar): NepaliCalendar service (range, months, days-in-month, convert, validate, JS data)"
```

---

### Task 3: Tenant calendar config (`default_calendar` + `both_render_mode`)

**Files:**
- Create: `app/Support/Forms/DateFieldCalendarConfig.php`
- Test: `tests/Unit/Support/Forms/DateFieldCalendarConfigTest.php`
- Test (feature): `tests/Feature/Support/DateFieldCalendarConfigSettingsTest.php`

**Interfaces:**
- Consumes: `Settings::get()` (read), `App\Models\AppSetting` + `Settings::flushCache()` (write), `CalendarSystem`.
- Produces:
  - immutable VO with `public readonly string $defaultCalendar` (`ad`|`bs`) and `public readonly string $bothRenderMode` (`toggle`|`side_by_side`).
  - `DateFieldCalendarConfig::fromSettings(): self` — reads keys `date_fields.default_calendar` (default `ad`) and `date_fields.both_render_mode` (default `toggle`); coerces invalid values to defaults.
  - `DateFieldCalendarConfig::save(string $defaultCalendar, string $bothRenderMode): void` — validates + persists + flushes cache.
  - constants `DEFAULT_CALENDAR_KEY`, `BOTH_RENDER_MODE_KEY`, `RENDER_MODES = ['toggle','side_by_side']`.

- [ ] **Step 1: Write the failing unit test (pure coercion)**

```php
<?php

namespace Tests\Unit\Support\Forms;

use App\Support\Forms\DateFieldCalendarConfig;
use PHPUnit\Framework\TestCase;

class DateFieldCalendarConfigTest extends TestCase
{
    public function test_coerces_invalid_to_defaults(): void
    {
        $c = DateFieldCalendarConfig::coerce('xx', 'weird');
        $this->assertSame('ad', $c->defaultCalendar);
        $this->assertSame('toggle', $c->bothRenderMode);
    }

    public function test_keeps_valid_values(): void
    {
        $c = DateFieldCalendarConfig::coerce('bs', 'side_by_side');
        $this->assertSame('bs', $c->defaultCalendar);
        $this->assertSame('side_by_side', $c->bothRenderMode);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Support/Forms/DateFieldCalendarConfigTest.php`
Expected: FAIL — class not found.

- [ ] **Step 3: Write minimal implementation**

```php
<?php

namespace App\Support\Forms;

use App\Models\AppSetting;
use App\Support\Settings\Settings;

class DateFieldCalendarConfig
{
    public const DEFAULT_CALENDAR_KEY = 'date_fields.default_calendar';
    public const BOTH_RENDER_MODE_KEY = 'date_fields.both_render_mode';
    public const RENDER_MODES = ['toggle', 'side_by_side'];

    private function __construct(
        public readonly string $defaultCalendar,
        public readonly string $bothRenderMode,
    ) {}

    public static function coerce(mixed $default, mixed $mode): self
    {
        $default = in_array($default, CalendarSystem::ALL, true) ? $default : CalendarSystem::AD;
        $mode = in_array($mode, self::RENDER_MODES, true) ? $mode : 'toggle';

        return new self($default, $mode);
    }

    public static function fromSettings(): self
    {
        return self::coerce(
            Settings::get(self::DEFAULT_CALENDAR_KEY, CalendarSystem::AD),
            Settings::get(self::BOTH_RENDER_MODE_KEY, 'toggle'),
        );
    }

    public static function save(string $defaultCalendar, string $bothRenderMode): void
    {
        $c = self::coerce($defaultCalendar, $bothRenderMode);

        AppSetting::query()->updateOrCreate(
            ['key' => self::DEFAULT_CALENDAR_KEY],
            ['value_string' => $c->defaultCalendar],
        );
        AppSetting::query()->updateOrCreate(
            ['key' => self::BOTH_RENDER_MODE_KEY],
            ['value_string' => $c->bothRenderMode],
        );

        Settings::flushCache();
    }
}
```

> Verify the exact `Settings` facade FQCN and the `AppSetting` value column (`value_string`) against `reference_settings_api` / `app/Support/Settings/`. Adjust the `use` import and the write column if the codebase differs.

- [ ] **Step 4: Run unit test to verify it passes**

Run: `php artisan test tests/Unit/Support/Forms/DateFieldCalendarConfigTest.php`
Expected: PASS (2 tests).

- [ ] **Step 5: Write the feature test (round-trips through tenant settings)**

```php
<?php

namespace Tests\Feature\Support;

use App\Support\Forms\DateFieldCalendarConfig;
use Tests\TestCase; // use the project's tenant-aware base test if one exists

class DateFieldCalendarConfigSettingsTest extends TestCase
{
    public function test_save_then_read_round_trips(): void
    {
        DateFieldCalendarConfig::save('bs', 'side_by_side');

        $c = DateFieldCalendarConfig::fromSettings();
        $this->assertSame('bs', $c->defaultCalendar);
        $this->assertSame('side_by_side', $c->bothRenderMode);
    }

    public function test_defaults_when_unset(): void
    {
        $c = DateFieldCalendarConfig::fromSettings();
        $this->assertSame('ad', $c->defaultCalendar);
        $this->assertSame('toggle', $c->bothRenderMode);
    }
}
```

- [ ] **Step 6: Run feature test**

Run: `php artisan test tests/Feature/Support/DateFieldCalendarConfigSettingsTest.php`
Expected: PASS (2 tests). If the suite needs tenant context for `AppSetting`, extend the project's tenant-aware base TestCase (grep `tests/` for how other settings tests boot a tenant).

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/bs-ad-calendar-date-fields" ] || { echo ABORT; exit 1; }
git add app/Support/Forms/DateFieldCalendarConfig.php tests/Unit/Support/Forms/DateFieldCalendarConfigTest.php tests/Feature/Support/DateFieldCalendarConfigSettingsTest.php
git commit -m "feat(calendar): tenant default_calendar + both_render_mode config VO"
```

---

### Task 4: `DateFieldSubmissionHandler` — validate + canonicalize to AD + `__bs` sibling

**Files:**
- Create: `app/Support/Forms/DateFieldSubmissionHandler.php`
- Test: `tests/Unit/Support/Forms/DateFieldSubmissionHandlerTest.php`

**Interfaces:**
- Consumes: `NepaliCalendar`, `CalendarSystem`.
- Produces:
  - `__construct(NepaliCalendar $cal)`.
  - `process(string $key, array $allowedCalendars, string $tenantDefault, array $input): array` where `$input` is the raw submitted shape:
    - `['calendar' => 'ad', 'date' => 'YYYY-MM-DD']` for AD, or
    - `['calendar' => 'bs', 'bs' => ['y'=>int,'m'=>int,'d'=>int]]` for BS, or
    - empty/absent parts → treated as empty.
  - Returns `array{values: array<string,mixed>, error: ?string}`:
    - valid AD → `values = ['<key>' => '2024-10-05']` (no `__bs`).
    - valid BS → `values = ['<key>' => '<AD ISO>', '<key>__bs' => ['y'=>..,'m'=>..,'d'=>..]]`.
    - empty → `values = ['<key>' => null]`.
    - disallowed calendar or invalid date → `values = []`, `error = '<message>'`.
  - `siblingKey(string $key): string` → `"{$key}__bs"`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Forms;

use App\Support\Calendar\NepaliCalendar;
use App\Support\Forms\DateFieldSubmissionHandler;
use Tests\TestCase;

class DateFieldSubmissionHandlerTest extends TestCase
{
    private DateFieldSubmissionHandler $h;

    protected function setUp(): void
    {
        parent::setUp();
        $this->h = new DateFieldSubmissionHandler(new NepaliCalendar());
    }

    public function test_ad_passthrough_no_sibling(): void
    {
        $r = $this->h->process('dob', ['ad'], 'ad', ['calendar' => 'ad', 'date' => '2024-10-05']);
        $this->assertNull($r['error']);
        $this->assertSame(['dob' => '2024-10-05'], $r['values']);
    }

    public function test_bs_converts_to_ad_and_keeps_sibling(): void
    {
        // 2081-06-19 BS  ->  2024-10-05 AD (verify with NepaliCalendar in the test)
        $cal = new NepaliCalendar();
        $expectedAd = $cal->toAd(2081, 6, 19)->format('Y-m-d');

        $r = $this->h->process('dob', ['bs'], 'ad', ['calendar' => 'bs', 'bs' => ['y' => 2081, 'm' => 6, 'd' => 19]]);
        $this->assertNull($r['error']);
        $this->assertSame($expectedAd, $r['values']['dob']);
        $this->assertSame(['y' => 2081, 'm' => 6, 'd' => 19], $r['values']['dob__bs']);
    }

    public function test_disallowed_calendar_is_rejected(): void
    {
        $r = $this->h->process('dob', ['ad'], 'ad', ['calendar' => 'bs', 'bs' => ['y' => 2081, 'm' => 6, 'd' => 19]]);
        $this->assertNotNull($r['error']);
        $this->assertSame([], $r['values']);
    }

    public function test_invalid_bs_date_is_rejected(): void
    {
        $r = $this->h->process('dob', ['bs'], 'ad', ['calendar' => 'bs', 'bs' => ['y' => 2081, 'm' => 13, 'd' => 40]]);
        $this->assertNotNull($r['error']);
    }

    public function test_empty_input_is_null(): void
    {
        $r = $this->h->process('dob', ['ad', 'bs'], 'ad', ['calendar' => 'ad', 'date' => '']);
        $this->assertNull($r['error']);
        $this->assertSame(['dob' => null], $r['values']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Support/Forms/DateFieldSubmissionHandlerTest.php`
Expected: FAIL — class not found.

- [ ] **Step 3: Write minimal implementation**

```php
<?php

namespace App\Support\Forms;

use App\Support\Calendar\NepaliCalendar;

class DateFieldSubmissionHandler
{
    public function __construct(private readonly NepaliCalendar $cal) {}

    public static function siblingKey(string $key): string
    {
        return "{$key}__bs";
    }

    /**
     * @param array<int,string> $allowedCalendars
     * @return array{values: array<string,mixed>, error: ?string}
     */
    public function process(string $key, array $allowedCalendars, string $tenantDefault, array $input): array
    {
        $allowed = CalendarSystem::normalize($allowedCalendars, $tenantDefault);
        $calendar = $input['calendar'] ?? $allowed[0];

        if (! in_array($calendar, $allowed, true)) {
            return ['values' => [], 'error' => "Calendar '{$calendar}' is not allowed for this field."];
        }

        if ($calendar === CalendarSystem::BS) {
            $bs = $input['bs'] ?? [];
            $y = (int) ($bs['y'] ?? 0);
            $m = (int) ($bs['m'] ?? 0);
            $d = (int) ($bs['d'] ?? 0);

            if ($y === 0 && $m === 0 && $d === 0) {
                return ['values' => [$key => null], 'error' => null];
            }
            if (! $this->cal->isValid($y, $m, $d)) {
                return ['values' => [], 'error' => 'Invalid Bikram Sambat date.'];
            }

            $ad = $this->cal->toAd($y, $m, $d);

            return [
                'values' => [
                    $key => $ad->format('Y-m-d'),
                    self::siblingKey($key) => ['y' => $y, 'm' => $m, 'd' => $d],
                ],
                'error' => null,
            ];
        }

        // AD
        $raw = trim((string) ($input['date'] ?? ''));
        if ($raw === '') {
            return ['values' => [$key => null], 'error' => null];
        }

        $ts = strtotime($raw);
        if ($ts === false || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return ['values' => [], 'error' => 'Invalid date.'];
        }

        return ['values' => [$key => date('Y-m-d', $ts)], 'error' => null];
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Support/Forms/DateFieldSubmissionHandlerTest.php`
Expected: PASS (5 tests).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/bs-ad-calendar-date-fields" ] || { echo ABORT; exit 1; }
git add app/Support/Forms/DateFieldSubmissionHandler.php tests/Unit/Support/Forms/DateFieldSubmissionHandlerTest.php
git commit -m "feat(calendar): DateFieldSubmissionHandler validate+canonicalize (AD + __bs sibling)"
```

---

### Task 5: Composite date Blade component + vanilla-JS behavior + BS data injection

**Files:**
- Create: `resources/views/components/forms/composite-date.blade.php`
- Create: `resources/js/composite-date.js`
- Modify: `resources/js/app.js` (import the module once)
- Create (partial): `resources/views/components/forms/_bs-calendar-data.blade.php` (the `@once` JSON injector)
- Test: `tests/Feature/Components/CompositeDateComponentTest.php`

**Interfaces:**
- Consumes: `NepaliCalendar` (for AD month labels + server-side default day options), `DateFieldCalendarConfig`, `CalendarSystem`, `DateFieldSubmissionHandler::siblingKey()`.
- Produces: a Blade component `<x-forms.composite-date>` with props:
  - `name` (string, the field key — used to build input names `name[calendar]`, `name[date]`, `name[bs][y|m|d]`),
  - `allowed` (array<string> resolved via `CalendarSystem::normalize`),
  - `mode` (`toggle`|`side_by_side` from tenant config; only relevant when `allowed` has both),
  - `value` (?string canonical AD) and `valueBs` (?array `{y,m,d}`) for redisplay,
  - `required` (bool), `locale` (string), `id` (string).
- The rendered markup carries `data-composite-date`, `data-allowed`, `data-mode`, and the three `<select>`s per calendar so `composite-date.js` can wire day recomputation and toggle. The BS data partial injects `window.__bsCalendar` once.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Components;

use Tests\TestCase;
use Illuminate\Support\Facades\Blade;

class CompositeDateComponentTest extends TestCase
{
    private function render(array $data): string
    {
        return Blade::render(
            '<x-forms.composite-date :name="$name" :allowed="$allowed" :mode="$mode" :value="$value" :value-bs="$valueBs" :required="$required" locale="en" id="f1" />',
            $data
        );
    }

    public function test_ad_only_renders_three_selects_and_hidden_calendar(): void
    {
        $html = $this->render([
            'name' => 'dob', 'allowed' => ['ad'], 'mode' => 'toggle',
            'value' => '2024-10-05', 'valueBs' => null, 'required' => true,
        ]);

        $this->assertStringContainsString('data-composite-date', $html);
        $this->assertStringContainsString('name="dob[date]"', $html); // hidden canonical assembled by JS, or three selects
        $this->assertStringContainsString('data-allowed="ad"', $html);
        // selected AD value parts present
        $this->assertStringContainsString('2024', $html);
    }

    public function test_bs_only_renders_bs_selects_and_devanagari_month(): void
    {
        $html = $this->render([
            'name' => 'dob', 'allowed' => ['bs'], 'mode' => 'toggle',
            'value' => null, 'valueBs' => ['y' => 2081, 'm' => 6, 'd' => 19], 'required' => false,
        ]);

        $this->assertStringContainsString('name="dob[bs][y]"', $html);
        $this->assertStringContainsString('name="dob[bs][m]"', $html);
        $this->assertStringContainsString('name="dob[bs][d]"', $html);
        $this->assertStringContainsString('name="dob[calendar]"', $html);
    }

    public function test_both_renders_toggle_and_data_mode(): void
    {
        $html = $this->render([
            'name' => 'dob', 'allowed' => ['ad', 'bs'], 'mode' => 'toggle',
            'value' => null, 'valueBs' => null, 'required' => false,
        ]);

        $this->assertStringContainsString('data-allowed="ad,bs"', $html);
        $this->assertStringContainsString('data-mode="toggle"', $html);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Components/CompositeDateComponentTest.php`
Expected: FAIL — component view `forms.composite-date` not found.

- [ ] **Step 3: Write the Blade component**

Create `resources/views/components/forms/composite-date.blade.php`. It accepts the props (use `@props`), resolves `$allowed`, and renders, per allowed calendar, a labelled group of year/month/day `<select>`s plus a hidden `name[calendar]` input. AD month options 1–12 (English names from `NepaliCalendar::months('en')` for AD month labels are the Gregorian ones — use `['January'...]`; reuse `config('nepali-date.adMonths')`), AD years `range(1900, now()->year + 10)`, AD days 1–31 (JS prunes). BS years from `NepaliCalendar::yearRange()`, BS months from `NepaliCalendar::months($locale)`, BS days 1–32 (JS prunes to `daysInMonth`). Preselect parts from `$value` (AD) / `$valueBs` (BS). Root element:

```blade
@props([
    'name', 'allowed' => ['ad'], 'mode' => 'toggle',
    'value' => null, 'valueBs' => null, 'required' => false, 'locale' => 'en', 'id' => null,
])
@php
    use App\Support\Calendar\NepaliCalendar;
    $cal = app(NepaliCalendar::class);
    $allowedList = \App\Support\Forms\CalendarSystem::normalize($allowed, $allowed[0] ?? 'ad');
    [$bsMin, $bsMax] = $cal->yearRange();
    $adParts = $value ? explode('-', $value) : [null, null, null]; // [Y,m,d]
    $id = $id ?? \Illuminate\Support\Str::slug($name).'-date';
@endphp
<div data-composite-date
     data-allowed="{{ implode(',', $allowedList) }}"
     data-mode="{{ $mode }}"
     id="{{ $id }}">
    <input type="hidden" name="{{ $name }}[calendar]" value="{{ $allowedList[0] }}" data-cd-calendar>

    {{-- AD group --}}
    @if (in_array('ad', $allowedList, true))
        <div data-cd-group="ad" class="grid grid-cols-3 gap-2">
            {{-- AD year/month/day selects are NAME-LESS (data-cd-ad-y/-m/-d only) so they
                 do NOT submit; JS assembles them into the single hidden [date] below.
                 Preselect from $adParts ([0]=Y,[1]=m,[2]=d). Months from config('nepali-date.adMonths'),
                 years range(1900, now()->year + 10), days 1..31 (JS prunes). --}}
            ... three name-less selects: data-cd-ad-y, data-cd-ad-m, data-cd-ad-d ...
            <input type="hidden" name="{{ $name }}[date]" value="{{ $value }}" data-cd-ad-canonical>
        </div>
    @endif

    {{-- BS group --}}
    @if (in_array('bs', $allowedList, true))
        <div data-cd-group="bs" class="grid grid-cols-3 gap-2">
            {{-- selects names: {{ $name }}[bs][y], {{ $name }}[bs][m], {{ $name }}[bs][d]; months from $cal->months($locale) --}}
            ...
        </div>
    @endif
</div>
@include('components.forms._bs-calendar-data')
```

> Fill in the three `<select>` blocks completely (no ellipses in the real file): each `<option value="N" @selected(...)>label</option>`. AD canonical hidden input is what the server reads for AD; JS keeps it in sync from the AD selects. For BS, the server reads `[bs][y|m|d]`. The `[calendar]` hidden input is set by JS to the active calendar (for `toggle`) or stays at `allowedList[0]` (single-calendar fields).

Create `resources/views/components/forms/_bs-calendar-data.blade.php`:

```blade
@once
    @if (in_array('bs', request()->attributes->get('_any_bs', ['bs']), true))
        <script type="application/json" id="bs-calendar-data">@json(app(\App\Support\Calendar\NepaliCalendar::class)->calendarDataForJs(app()->getLocale()))</script>
    @endif
@endonce
```

> Simpler robust form: always emit the JSON `@once` when the component renders a BS group. Keep the data lean (it's ~130×12 ints).

- [ ] **Step 4: Write the vanilla JS behavior**

Create `resources/js/composite-date.js`:

```js
// Wires every [data-composite-date] on the page: prunes day options to the
// real month length (BS from window.__bsCalendar, AD from Gregorian rules),
// keeps the AD canonical hidden input in sync, and handles the BS/AD toggle.
function bsData() {
  const el = document.getElementById('bs-calendar-data');
  return el ? JSON.parse(el.textContent) : null;
}
function adDaysInMonth(y, m) { return new Date(y, m, 0).getDate(); } // m: 1-12
function pruneDays(select, count) {
  const cur = parseInt(select.value || '1', 10);
  select.innerHTML = '';
  for (let d = 1; d <= count; d++) {
    const o = document.createElement('option');
    o.value = String(d); o.textContent = String(d);
    if (d === Math.min(cur, count)) o.selected = true;
    select.appendChild(o);
  }
}
function initComposite(root) {
  // read data-allowed/data-mode; find [data-cd-group="ad"|"bs"]; on year/month
  // change recompute day count and call pruneDays; sync [data-cd-ad-canonical]
  // from AD selects (YYYY-MM-DD); on toggle set [data-cd-calendar].value and
  // show/hide groups (toggle mode) — side_by_side shows both and cross-fills.
  // ... full implementation ...
}
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-composite-date]').forEach(initComposite);
});
```

Modify `resources/js/app.js` — add `import './composite-date.js';` (one line, near other imports).

- [ ] **Step 5: Run the component test to verify it passes**

Run: `php artisan test tests/Feature/Components/CompositeDateComponentTest.php`
Expected: PASS (3 tests). Adjust the assertions/input-name scheme to match the final Blade (keep names stable: `[calendar]`, `[date]`, `[bs][y|m|d]` — Plan 2/3 depend on them).

- [ ] **Step 6: Build assets + browser smoke (manual, required)**

Run: `npm run build` (must succeed). Then serve a scratch page rendering the component with `allowed=['ad','bs']` and verify in a real browser: switching month/year reprunes days; BS shows Devanagari months; toggle swaps groups. Automated Livewire/HTTP tests cannot cover the JS (`reference_public_pages_no_alpine`, `reference_livewire_fullpage_testing_gap`).

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/bs-ad-calendar-date-fields" ] || { echo ABORT; exit 1; }
git add resources/views/components/forms/composite-date.blade.php resources/views/components/forms/_bs-calendar-data.blade.php resources/js/composite-date.js resources/js/app.js tests/Feature/Components/CompositeDateComponentTest.php
git commit -m "feat(calendar): composite day/month/year date widget (Blade + vanilla JS, AD+BS)"
```

---

### Task 6: Tenant master-config settings panel (Livewire)

**Files:**
- Create: `app/Livewire/Admin/Settings/DateCalendarSettings.php`
- Create: `resources/views/livewire/admin/settings/date-calendar-settings.blade.php`
- Modify: the tenant/superadmin settings page that lists setting panels (grep for where other `*Settings` Livewire panels are registered/included) — add this panel.
- Test: `tests/Feature/Admin/Settings/DateCalendarSettingsTest.php`

**Interfaces:**
- Consumes: `DateFieldCalendarConfig` (`fromSettings`, `save`, `RENDER_MODES`), `CalendarSystem::ALL`.
- Produces: a Livewire component exposing `defaultCalendar` (ad|bs) and `bothRenderMode` (toggle|side_by_side), a `save()` action with validation, permission-gated like sibling settings panels.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Admin\Settings;

use App\Livewire\Admin\Settings\DateCalendarSettings;
use App\Support\Forms\DateFieldCalendarConfig;
use Livewire\Livewire;
use Tests\TestCase;

class DateCalendarSettingsTest extends TestCase
{
    public function test_admin_can_save_calendar_defaults(): void
    {
        // authenticate as an admin with the settings permission (mirror sibling settings tests)
        $this->actingAsTenantAdminWithPermission('settings.manage'); // adapt to project helper

        Livewire::test(DateCalendarSettings::class)
            ->set('defaultCalendar', 'bs')
            ->set('bothRenderMode', 'side_by_side')
            ->call('save')
            ->assertHasNoErrors();

        $c = DateFieldCalendarConfig::fromSettings();
        $this->assertSame('bs', $c->defaultCalendar);
        $this->assertSame('side_by_side', $c->bothRenderMode);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->actingAsTenantAdminWithPermission('settings.manage');

        Livewire::test(DateCalendarSettings::class)
            ->set('defaultCalendar', 'xx')
            ->call('save')
            ->assertHasErrors('defaultCalendar');
    }
}
```

> Replace `actingAsTenantAdminWithPermission` with the project's real admin-auth test helper (grep `tests/Feature/Admin` for how other settings panels authenticate; use `reference_test_credentials` only for live QA, not unit auth).

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Admin/Settings/DateCalendarSettingsTest.php`
Expected: FAIL — component class not found.

- [ ] **Step 3: Write the Livewire component**

```php
<?php

namespace App\Livewire\Admin\Settings;

use App\Support\Forms\CalendarSystem;
use App\Support\Forms\DateFieldCalendarConfig;
use Livewire\Component;

class DateCalendarSettings extends Component
{
    public string $defaultCalendar = 'ad';
    public string $bothRenderMode = 'toggle';

    public function mount(): void
    {
        $this->authorize('settings.manage'); // match sibling panels' gate
        $c = DateFieldCalendarConfig::fromSettings();
        $this->defaultCalendar = $c->defaultCalendar;
        $this->bothRenderMode = $c->bothRenderMode;
    }

    protected function rules(): array
    {
        return [
            'defaultCalendar' => ['required', 'in:'.implode(',', CalendarSystem::ALL)],
            'bothRenderMode' => ['required', 'in:'.implode(',', DateFieldCalendarConfig::RENDER_MODES)],
        ];
    }

    public function save(): void
    {
        $this->authorize('settings.manage');
        $this->validate();
        DateFieldCalendarConfig::save($this->defaultCalendar, $this->bothRenderMode);
        session()->flash('status', __('Calendar settings saved.'));
    }

    public function render()
    {
        return view('livewire.admin.settings.date-calendar-settings');
    }
}
```

Create the blade using design tokens (radio/select for the two settings, a Save button). No `dark:` variants; `bg-brand-primary` for the button.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/Admin/Settings/DateCalendarSettingsTest.php`
Expected: PASS (2 tests).

- [ ] **Step 5: Register the panel + browser check**

Include `<livewire:admin.settings.date-calendar-settings />` on the tenant settings page (match how sibling panels are placed). `npm run build` if needed; load the settings page in a browser and confirm the panel saves.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/bs-ad-calendar-date-fields" ] || { echo ABORT; exit 1; }
git add app/Livewire/Admin/Settings/DateCalendarSettings.php resources/views/livewire/admin/settings/date-calendar-settings.blade.php tests/Feature/Admin/Settings/DateCalendarSettingsTest.php
# also stage the settings page you modified to register the panel (explicit path)
git commit -m "feat(calendar): tenant settings panel for date calendar defaults"
```

---

## Definition of Done (Plan 1)

- `php artisan test tests/Unit/Support tests/Feature/Support tests/Feature/Components tests/Feature/Admin/Settings` green.
- `npm run build` succeeds; composite widget verified in a real browser (AD+BS+toggle).
- The shared core exposes the stable contracts Plan 2/3 depend on:
  - `CalendarSystem::normalize/isValidList`
  - `NepaliCalendar` (range/months/daysInMonth/toAd/toBs/isValid/calendarDataForJs)
  - `DateFieldCalendarConfig::fromSettings()`
  - `DateFieldSubmissionHandler::process()` + `siblingKey()`
  - `<x-forms.composite-date>` with the fixed input-name scheme `[calendar]`, `[date]`, `[bs][y|m|d]`.
- No `git add -A`; every commit branch-verified on `feature/bs-ad-calendar-date-fields`.

## What's NOT in this plan (handoff to Plans 2 & 3)

- **Plan 2 (web builders):** migrations adding `allowed_calendars` to `form_fields.settings_json`, `service_field_definitions`, `professional_field_definitions`, `registration_fields.options`; the admin "Calendar" multi-select per builder; swapping each public/value date render to `<x-forms.composite-date>`; routing each submit path through `DateFieldSubmissionHandler`; per-builder feature tests.
- **Plan 3 (API + mobile):** serialize `allowed_calendars` + tenant `default_calendar`/`both_render_mode` in field-definition API resources (+ `ApiEndpointDescriptionsSeeder` sync); a shared Flutter `BsAdDateField` (nepali_utils) wired into each app's dynamic-field renderer; submit through the same server handler.
