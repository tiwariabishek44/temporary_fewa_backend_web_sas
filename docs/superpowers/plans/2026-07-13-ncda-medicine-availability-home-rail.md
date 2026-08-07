# Medicine Availability Home Rail — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a horizontal "Medicine Availability" rail to the NCDA home screen (between Shortcuts and Latest Updates) listing published availability networks with their district-coverage numbers, tapping through to the already-shipped-but-orphaned locator page.

**Architecture:** Two repos, strictly sequenced. `web` gains one new public endpoint `GET /api/v1/availability` (no migration, no new SQL — the numbers already exist in `AvailabilityMapService`). `ncda` gains a model, a repository method, a cubit, a widget, and six lines of wiring in `home_page.dart`. The section is **data-dynamic**, not SDUI: the widget is compiled into the app, the content and its very existence come from the backend.

**Tech Stack:** Laravel 11 + PHPUnit (web) · Flutter + flutter_bloc/Cubit + Equatable + mocktail (ncda)

**Spec:** [2026-07-13-ncda-medicine-availability-home-rail-design.md](../specs/2026-07-13-ncda-medicine-availability-home-rail-design.md)

## Global Constraints

- **Envelope:** `ApiResponse::success()` emits **`{data, meta, error}`** — singular `error`, **no `success` key**. CLAUDE.md's `{success, data, meta, errors}` is stale. On the Flutter side, `ApiClient` already unwraps it: `response.data` **is** the envelope's `data` object, so `{data:{items:[…]}}` reads as `response.data['items']`.
- **Branch guard:** every commit chains `[ "$(git branch --show-current)" = "<expected>" ]` and stages **explicit paths only** — never `git add -A` or `git add .`. Six other worktrees are live in this repo.
- **Web worktree:** `/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/availability-home-api` on branch `feature/availability-home-api`.
- **NCDA worktree:** `/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail` on branch `feature/availability-home-rail`.
- **API-tester sync is mandatory:** any `/api/v1/*` route change updates `ApiEndpointDescriptionsSeeder` in the **same commit**.
- **No destructive DB commands.** Never run `migrate:fresh`, `db:wipe`, or anything that drops data — the test DBs are shared.
- **Models are hand-written `Equatable` classes** with `factory X.fromJson(Map<String, dynamic>)`. No json_serializable, no freezed, no build_runner, no `.g.dart`.
- **Sequencing:** Tasks W1–W2 (web) must be merged **and deployed to production** before Tasks M1–M6 (ncda) can be verified against a real backend. The mobile tasks can be *written* in parallel but not *verified* until the endpoint is live.

---

## File Structure

**web** (`.worktrees/availability-home-api`)

| File | Responsibility |
|---|---|
| `app/Models/AvailabilityNetwork.php` | **Modify** — add the missing `banner()` BelongsTo relation |
| `app/Http/Controllers/Api/V1/Availability/PublicAvailabilityController.php` | **Modify** — add `index()` |
| `routes/tenant-api.php` | **Modify** — register `GET availability` |
| `tests/Feature/Api/V1/Availability/PublicAvailabilityApiTest.php` | **Modify** — add index tests |
| `database/seeders/ApiEndpointDescriptionsSeeder.php` | **Modify** — document the new route |

**ncda** (`.worktrees/ncda-availability-rail`)

| File | Responsibility |
|---|---|
| `lib/features/availability_networks/models/availability_network_summary.dart` | **Create** — the rail card's model |
| `lib/features/availability_networks/data/availability_repository.dart` | **Modify** — declare `fetchPublicNetworks()` |
| `lib/features/availability_networks/data/http_availability_repository.dart` | **Modify** — implement it |
| `lib/features/availability_networks/data/in_memory_availability_repository.dart` | **Modify** — implement the fake |
| `lib/features/home/bloc/home_availability_cubit.dart` + `home_availability_state.dart` | **Create** — 5-state cubit |
| `lib/features/home/widgets/home_availability_section.dart` | **Create** — the rail |
| `lib/l10n/arb/app_en.arb`, `lib/l10n/arb/app_ne.arb` | **Modify** — 5 new keys |
| `lib/features/home/view/home_page.dart` | **Modify** — provider + locale listener + refresh fan-out + insertion |
| `test/features/home/...` | **Create** — model, repo, cubit, widget tests |

---

# PART A — WEB (`feature/availability-home-api`)

### Task W1: `GET /api/v1/availability`

**Files:**
- Modify: `app/Models/AvailabilityNetwork.php` (add `banner()` relation)
- Modify: `app/Http/Controllers/Api/V1/Availability/PublicAvailabilityController.php` (add `index()`)
- Modify: `routes/tenant-api.php:319` (register the route above `availability.show`)
- Test: `tests/Feature/Api/V1/Availability/PublicAvailabilityApiTest.php` (extend)

**Interfaces:**
- Consumes: `AvailabilityMapService::coverageStats(AvailabilityNetwork): array{total_districts:int, covered_districts:int, coverage_pct:float, gap_districts:array}` and `::districtCounts(AvailabilityNetwork): array<string,int>` — both already exist, both cached 5 min.
- Produces: `GET /api/v1/availability` → `{data: {items: [{slug: string, title: string, description: string|null, banner_url: string|null, districts_covered: int, districts_total: int, providers_available: int}]}, meta: {}, error: null}`. Task M1 writes the Dart model against this exact shape.

- [ ] **Step 1: Write the failing tests**

Append these to `tests/Feature/Api/V1/Availability/PublicAvailabilityApiTest.php` (the class, its `setUp`, `enableModule()`, `seedDistrict()` and `makePublishedNetworkWithSubmission()` helpers already exist — reuse them). Add `use App\Models\File;` and `use Illuminate\Support\Facades\Storage;` to the imports.

```php
    public function test_index_lists_published_networks_with_coverage_counts(): void
    {
        $network = $this->makePublishedNetworkWithSubmission();

        $response = $this->getJson('/api/v1/availability');

        $response->assertOk()
            ->assertJsonPath('data.items.0.slug', $network->slug)
            // seedDistrict() inserts exactly one district, and districts.is_active
            // defaults to true, so coverageStats sees 1 active district, covered.
            ->assertJsonPath('data.items.0.districts_covered', 1)
            ->assertJsonPath('data.items.0.districts_total', 1)
            ->assertJsonPath('data.items.0.providers_available', 1)
            ->assertJsonPath('data.items.0.banner_url', null);
    }

    public function test_index_omits_draft_and_closed_networks(): void
    {
        AvailabilityNetwork::factory()->create(['status' => 'draft']);
        AvailabilityNetwork::factory()->create(['status' => 'closed']);

        $this->getJson('/api/v1/availability')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_index_returns_empty_items_when_nothing_is_published(): void
    {
        $this->getJson('/api/v1/availability')
            ->assertOk()
            ->assertExactJson(['data' => ['items' => []], 'meta' => [], 'error' => null]);
    }

    public function test_index_exposes_the_banner_url(): void
    {
        $file = File::factory()->create([
            'disk' => 'public',
            'path' => 'availability-banners/banner.jpg',
            'collection' => 'availability-banners',
        ]);
        AvailabilityNetwork::factory()->create([
            'status' => 'published',
            'banner_file_id' => $file->id,
        ]);

        $this->getJson('/api/v1/availability')
            ->assertOk()
            ->assertJsonPath(
                'data.items.0.banner_url',
                Storage::disk('public')->url('availability-banners/banner.jpg'),
            );
    }

    public function test_index_returns_the_nepali_title_when_lang_is_ne(): void
    {
        AvailabilityNetwork::factory()->create([
            'status' => 'published',
            'title_en' => 'Rabies Vaccine',
            'title_ne' => 'रेबिज खोप',
        ]);

        $this->getJson('/api/v1/availability?lang=ne')
            ->assertOk()
            ->assertJsonPath('data.items.0.title', 'रेबिज खोप');
    }

    public function test_index_returns_403_when_module_disabled(): void
    {
        $this->makePublishedNetworkWithSubmission();
        $this->enableModule(false);

        $this->getJson('/api/v1/availability')->assertStatus(403);
    }
```

- [ ] **Step 2: Run the tests to verify they fail**

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/availability-home-api
php artisan test --filter=PublicAvailabilityApiTest
```

Expected: the six new `test_index_*` tests FAIL with a 404 (route not registered). The four pre-existing tests must still PASS.

- [ ] **Step 3: Add the `banner()` relation**

In `app/Models/AvailabilityNetwork.php`, add the import and the relation. `File` is in the same `App\Models` namespace so it needs no `use`; `BelongsTo` does.

```php
use Illuminate\Database\Eloquent\Relations\BelongsTo;
```

Then, next to the existing `fields()` / `submissions()` relations (mirrors `Form::banner()` at `app/Models/Form.php:100-104`):

```php
    /** Optional 3:2 cover/banner image, stored as a File on the public disk. */
    public function banner(): BelongsTo
    {
        return $this->belongsTo(File::class, 'banner_file_id');
    }
```

- [ ] **Step 4: Add the `index()` action**

In `app/Http/Controllers/Api/V1/Availability/PublicAvailabilityController.php`, add `index()` above the existing `show()`. No new imports are needed — `Request`, `JsonResponse`, `AvailabilityNetwork`, `AvailabilityMapService` and `ApiResponse` are already imported.

```php
    /**
     * Public index of PUBLISHED networks for the mobile home rail: identity +
     * optional cover banner + the coverage headline numbers. Draft/closed
     * networks are simply absent (not a 404) — the client self-hides its
     * section on an empty list, so "no published content" and "module off"
     * both degrade to the same silent no-op.
     *
     * Counts reuse AvailabilityMapService so this never drifts from the map
     * page; both helpers are cached 5 minutes per network.
     */
    public function index(Request $request): JsonResponse
    {
        $isNe = $this->resolveLocale($request) === 'ne';
        $svc = app(AvailabilityMapService::class);

        $networks = AvailabilityNetwork::query()
            ->where('status', 'published')
            ->with('banner')
            ->orderBy('title_en')
            ->get();

        $items = $networks->map(function (AvailabilityNetwork $network) use ($isNe, $svc): array {
            $coverage = $svc->coverageStats($network);

            return [
                'slug' => $network->slug,
                'title' => $network->title($isNe ? 'ne' : 'en'),
                'description' => $isNe
                    ? ($network->description_ne ?: $network->description_en)
                    : $network->description_en,
                'banner_url' => $network->banner?->url(),
                'districts_covered' => (int) $coverage['covered_districts'],
                'districts_total' => (int) $coverage['total_districts'],
                'providers_available' => array_sum($svc->districtCounts($network)),
            ];
        })->values()->all();

        return ApiResponse::success(['items' => $items]);
    }
```

- [ ] **Step 5: Register the route**

In `routes/tenant-api.php`, directly above the existing `api.v1.availability.show` route (~line 320), inside the same public `throttle:100,1,api` group:

```php
        Route::get('availability', [PublicAvailabilityController::class, 'index'])
            ->middleware('module:availability_networks')
            ->name('api.v1.availability.index');
```

The `PublicAvailabilityController` import already exists at `routes/tenant-api.php:40`. No collision with `availability/{network:slug}` — different segment count.

- [ ] **Step 6: Run the tests to verify they pass**

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/availability-home-api
php artisan test --filter=PublicAvailabilityApiTest
vendor/bin/pint app/Models/AvailabilityNetwork.php app/Http/Controllers/Api/V1/Availability/PublicAvailabilityController.php routes/tenant-api.php
php artisan route:list --name=api.v1.availability --columns=Method,URI,Name,Middleware
```

Expected: all 10 tests PASS. `route:list` shows `GET api/v1/availability → api.v1.availability.index` carrying `module:availability_networks`.

- [ ] **Step 7: Commit**

```bash
WT=/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/availability-home-api
[ "$(git -C "$WT" branch --show-current)" = "feature/availability-home-api" ] || { echo "ABORT: wrong branch"; exit 1; }
git -C "$WT" add app/Models/AvailabilityNetwork.php \
                 app/Http/Controllers/Api/V1/Availability/PublicAvailabilityController.php \
                 routes/tenant-api.php \
                 tests/Feature/Api/V1/Availability/PublicAvailabilityApiTest.php
git -C "$WT" commit -m "feat(api): public index of published availability networks

GET /api/v1/availability returns published networks with their coverage
headline numbers (districts_covered/total, providers_available) and the
cover banner URL, for the NCDA home rail. No migration and no new SQL —
coverageStats() and districtCounts() already compute all of it.

Adds the missing banner() relation to AvailabilityNetwork (the column
existed, the relation did not) and eager-loads it to avoid an N+1."
```

---

### Task W2: API-tester sync

**Files:**
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php:1370` (insert before the existing `api/v1/availability/{slug}` entry)

**Interfaces:**
- Consumes: the route from Task W1.
- Produces: nothing consumed downstream. This is a project-mandated hygiene step.

- [ ] **Step 1: Add the seeder entry**

In `database/seeders/ApiEndpointDescriptionsSeeder.php`, immediately after the `// === Availability Networks — public map/list ... ===` comment at line 1370 and **before** the existing `api/v1/availability/{slug}` entry, insert:

Do **not** include the `<!-- auto-seeded -->` marker — `run()` prepends it.

```php
            ['method' => 'GET', 'uri' => 'api/v1/availability',
                'description' => '## Availability networks — published index

Public list of every PUBLISHED availability network (e.g. "Rabies Vaccine Availability Network"), with the coverage headline numbers used by the NCDA mobile home rail. Public, no auth. Module-gated: `availability_networks` (403 when the module is disabled for an API/JSON request).

Draft and closed networks are simply absent from the list — this endpoint never 404s on an empty catalogue, it returns `{ "items": [] }`, and the mobile client self-hides its home section on an empty list.

Counts come from `AvailabilityMapService` (cached 5 minutes per network) and only ever reflect published + moderated submissions.

**Query:** `lang` (en|ne, default app locale).

**Response:** `{ data: { items }, meta: {}, error: null }`.

- `items[]`: `{ slug (string), title (string), description (string|null), banner_url (string|null), districts_covered (int), districts_total (int), providers_available (int) }`.
- `districts_covered` / `districts_total`: active districts with at least one published+available submission, over all active districts.
- `providers_available`: total published+available submissions across every district.
- Ordered alphabetically by English title.

**Errors:** 403 (module disabled).', ],
```

- [ ] **Step 2: Sync and seed**

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/availability-home-api
php artisan apis:sync
php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

Expected: `apis:sync` reports the new endpoint discovered/upserted; the seeder runs without error.

- [ ] **Step 3: Run the full availability suite once more**

```bash
php artisan test --filter=Availability
```

Expected: PASS (the seeder must not have broken anything).

- [ ] **Step 4: Commit**

```bash
WT=/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/availability-home-api
[ "$(git -C "$WT" branch --show-current)" = "feature/availability-home-api" ] || { echo "ABORT: wrong branch"; exit 1; }
git -C "$WT" add database/seeders/ApiEndpointDescriptionsSeeder.php
git -C "$WT" commit -m "docs(api): describe GET /api/v1/availability in the API tester"
```

---

> ## 🚦 GATE — web must merge AND deploy before Part B can be verified
>
> After W1–W2: adversarial review on the diff → PR → **owner approves the deploy** → production.
> The ncda code below can be *written* before the deploy, but its emulator verification (Task M6, Step 6) is meaningless until `GET /api/v1/availability` answers on `https://ncda.fewaoms.com`.

---

# PART B — NCDA (`feature/availability-home-rail`)

### Task M1: `AvailabilityNetworkSummary` model

**Files:**
- Create: `lib/features/availability_networks/models/availability_network_summary.dart`
- Test: `test/features/availability_networks/models/availability_network_summary_test.dart`

**Interfaces:**
- Consumes: the JSON shape produced by Task W1.
- Produces: `class AvailabilityNetworkSummary` with fields `slug: String`, `title: String`, `description: String?`, `bannerUrl: String?`, `districtsCovered: int`, `districtsTotal: int`, `providersAvailable: int`, and `factory AvailabilityNetworkSummary.fromJson(Map<String, dynamic>)`. Tasks M2, M3, M5 all depend on these exact names.

- [ ] **Step 1: Write the failing test**

Create `test/features/availability_networks/models/availability_network_summary_test.dart`:

```dart
import 'package:app/features/availability_networks/models/availability_network_summary.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('AvailabilityNetworkSummary.fromJson', () {
    test('parses a complete payload', () {
      final summary = AvailabilityNetworkSummary.fromJson(const {
        'slug': 'rabies-vaccine',
        'title': 'Rabies Vaccine',
        'description': 'Where to find it.',
        'banner_url': 'https://example.test/banner.jpg',
        'districts_covered': 34,
        'districts_total': 77,
        'providers_available': 61,
      });

      expect(summary.slug, 'rabies-vaccine');
      expect(summary.title, 'Rabies Vaccine');
      expect(summary.description, 'Where to find it.');
      expect(summary.bannerUrl, 'https://example.test/banner.jpg');
      expect(summary.districtsCovered, 34);
      expect(summary.districtsTotal, 77);
      expect(summary.providersAvailable, 61);
    });

    test('tolerates nulls and missing keys', () {
      final summary = AvailabilityNetworkSummary.fromJson(const {
        'slug': 'snake-antivenom',
        'title': 'Snake Antivenom',
        'description': null,
        'banner_url': null,
      });

      expect(summary.description, isNull);
      expect(summary.bannerUrl, isNull);
      expect(summary.districtsCovered, 0);
      expect(summary.districtsTotal, 0);
      expect(summary.providersAvailable, 0);
    });

    test('collapses blank strings to null', () {
      final summary = AvailabilityNetworkSummary.fromJson(const {
        'slug': 'x',
        'title': 'X',
        'description': '   ',
        'banner_url': '',
      });

      expect(summary.description, isNull);
      expect(summary.bannerUrl, isNull);
    });
  });
}
```

- [ ] **Step 2: Run it to verify it fails**

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
flutter test test/features/availability_networks/models/availability_network_summary_test.dart
```

Expected: FAIL — `Target of URI doesn't exist: 'package:app/features/availability_networks/models/availability_network_summary.dart'`.

- [ ] **Step 3: Write the model**

Create `lib/features/availability_networks/models/availability_network_summary.dart`:

```dart
import 'package:equatable/equatable.dart';

/// One entry of `GET /api/v1/availability`'s `data.items[]` — a published
/// availability network as shown on the home rail: identity, an optional 3:2
/// cover banner, and the coverage headline numbers.
///
/// Distinct from [AvailabilityNetwork] (the `{id, slug, title, description}`
/// identity object nested in the owner and per-network endpoints), which
/// carries neither a banner nor any counts.
class AvailabilityNetworkSummary extends Equatable {
  const AvailabilityNetworkSummary({
    required this.slug,
    required this.title,
    this.description,
    this.bannerUrl,
    this.districtsCovered = 0,
    this.districtsTotal = 0,
    this.providersAvailable = 0,
  });

  factory AvailabilityNetworkSummary.fromJson(Map<String, dynamic> json) {
    return AvailabilityNetworkSummary(
      slug: (json['slug'] as String?)?.trim() ?? '',
      title: (json['title'] as String?)?.trim() ?? '',
      description: _trimmedOrNull(json['description']),
      bannerUrl: _trimmedOrNull(json['banner_url']),
      districtsCovered: (json['districts_covered'] as num?)?.toInt() ?? 0,
      districtsTotal: (json['districts_total'] as num?)?.toInt() ?? 0,
      providersAvailable: (json['providers_available'] as num?)?.toInt() ?? 0,
    );
  }

  static String? _trimmedOrNull(Object? value) {
    final text = (value as String?)?.trim();
    return text != null && text.isNotEmpty ? text : null;
  }

  final String slug;
  final String title;
  final String? description;

  /// Absolute URL of the cover image, or null when the admin uploaded none.
  final String? bannerUrl;

  final int districtsCovered;
  final int districtsTotal;
  final int providersAvailable;

  @override
  List<Object?> get props => [
    slug,
    title,
    description,
    bannerUrl,
    districtsCovered,
    districtsTotal,
    providersAvailable,
  ];
}
```

- [ ] **Step 4: Run the test to verify it passes**

```bash
flutter test test/features/availability_networks/models/availability_network_summary_test.dart
```

Expected: PASS — 3 tests.

- [ ] **Step 5: Commit**

```bash
WT=/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
[ "$(git -C "$WT" branch --show-current)" = "feature/availability-home-rail" ] || { echo "ABORT: wrong branch"; exit 1; }
git -C "$WT" add lib/features/availability_networks/models/availability_network_summary.dart \
                 test/features/availability_networks/models/availability_network_summary_test.dart
git -C "$WT" commit -m "feat(availability): AvailabilityNetworkSummary model for the home rail"
```

---

### Task M2: `fetchPublicNetworks()` on all three repositories

**Files:**
- Modify: `lib/features/availability_networks/data/availability_repository.dart`
- Modify: `lib/features/availability_networks/data/http_availability_repository.dart`
- Modify: `lib/features/availability_networks/data/in_memory_availability_repository.dart`
- Test: `test/features/availability_networks/data/http_availability_repository_test.dart` (extend — it exists)

**Interfaces:**
- Consumes: `AvailabilityNetworkSummary` (Task M1). `ApiClient.get<T>(String path, {Map<String, dynamic>? queryParameters, ResponseParser<T>? parser})` returning `ApiEnvelope<T>` whose `.data` **is** the envelope's `data` object.
- Produces: `Future<List<AvailabilityNetworkSummary>> fetchPublicNetworks({String? locale})` on `AvailabilityRepository`. Task M3 calls it.

> **Why `locale` is a parameter:** the backend index honours `?lang=en|ne`. The existing availability methods don't pass it and rely on the server default, which means they don't re-localize on an in-app EN/NE switch. The rail *is* wired into the locale listener (Task M6), so it must actually send the language or that wiring is a no-op.

- [ ] **Step 1: Write the failing test**

Append to `test/features/availability_networks/data/http_availability_repository_test.dart` (inside the existing `main()`; the file already mocks `ApiClient` — follow its established setup). Add the import:

```dart
import 'package:app/features/availability_networks/models/availability_network_summary.dart';
```

```dart
  group('fetchPublicNetworks', () {
    test('parses items and forwards the locale as ?lang', () async {
      final apiClient = _MockApiClient();
      final repository = HttpAvailabilityRepository(apiClient);

      when(
        () => apiClient.get<Map<String, dynamic>>(
          '/api/v1/availability',
          queryParameters: any(named: 'queryParameters'),
          parser: any(named: 'parser'),
        ),
      ).thenAnswer(
        (_) async => const ApiEnvelope<Map<String, dynamic>>(
          data: {
            'items': [
              {
                'slug': 'rabies-vaccine',
                'title': 'Rabies Vaccine',
                'banner_url': 'https://example.test/b.jpg',
                'districts_covered': 34,
                'districts_total': 77,
                'providers_available': 61,
              },
            ],
          },
        ),
      );

      final networks = await repository.fetchPublicNetworks(locale: 'ne');

      expect(networks, hasLength(1));
      expect(networks.first.slug, 'rabies-vaccine');
      expect(networks.first.districtsCovered, 34);
      expect(networks.first.providersAvailable, 61);

      final captured = verify(
        () => apiClient.get<Map<String, dynamic>>(
          '/api/v1/availability',
          queryParameters: captureAny(named: 'queryParameters'),
          parser: any(named: 'parser'),
        ),
      ).captured.single as Map<String, dynamic>?;
      expect(captured, {'lang': 'ne'});
    });

    test('returns an empty list when items is absent', () async {
      final apiClient = _MockApiClient();
      final repository = HttpAvailabilityRepository(apiClient);

      when(
        () => apiClient.get<Map<String, dynamic>>(
          '/api/v1/availability',
          queryParameters: any(named: 'queryParameters'),
          parser: any(named: 'parser'),
        ),
      ).thenAnswer(
        (_) async => const ApiEnvelope<Map<String, dynamic>>(data: {}),
      );

      expect(await repository.fetchPublicNetworks(), isEmpty);
    });
  });
```

> If the existing test file's mock class is named differently than `_MockApiClient`, or `ApiEnvelope`'s constructor differs, **match the file you find** — do not rewrite its conventions. Read it first.

- [ ] **Step 2: Run it to verify it fails**

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
flutter test test/features/availability_networks/data/http_availability_repository_test.dart
```

Expected: FAIL — `The method 'fetchPublicNetworks' isn't defined for the type 'HttpAvailabilityRepository'`.

- [ ] **Step 3: Declare it on the abstract repository**

In `lib/features/availability_networks/data/availability_repository.dart`, add the import and the method to the `abstract class AvailabilityRepository`:

```dart
import 'package:app/features/availability_networks/models/availability_network_summary.dart';
```

```dart
  /// Every PUBLISHED availability network with its coverage headline numbers
  /// — powers the home rail. Public: works for guests as well as members.
  /// Returns an empty list when nothing is published (the caller self-hides).
  ///
  /// [locale] is forwarded as `?lang=` so an in-app EN/NE switch re-localizes
  /// the titles.
  Future<List<AvailabilityNetworkSummary>> fetchPublicNetworks({String? locale});
```

- [ ] **Step 4: Implement it on the HTTP repository**

In `lib/features/availability_networks/data/http_availability_repository.dart`, add the import, the path constant next to `_myNetworksPath`, and the method:

```dart
import 'package:app/features/availability_networks/models/availability_network_summary.dart';
```

```dart
  static const _publicNetworksPath = '/api/v1/availability';
```

```dart
  @override
  Future<List<AvailabilityNetworkSummary>> fetchPublicNetworks({String? locale}) async {
    final response = await _apiClient.get<Map<String, dynamic>>(
      _publicNetworksPath,
      queryParameters: locale != null ? {'lang': locale} : null,
      parser: parseJsonMap,
    );
    final items = response.data['items'];
    if (items is! List) return const [];
    return items
        .whereType<Map<String, dynamic>>()
        .map(AvailabilityNetworkSummary.fromJson)
        .toList();
  }
```

- [ ] **Step 5: Implement it on the in-memory repository**

In `lib/features/availability_networks/data/in_memory_availability_repository.dart`, add the import and the method (the file already has `_latency`):

```dart
import 'package:app/features/availability_networks/models/availability_network_summary.dart';
```

```dart
  @override
  Future<List<AvailabilityNetworkSummary>> fetchPublicNetworks({String? locale}) async {
    await Future<void>.delayed(_latency);
    return const [
      AvailabilityNetworkSummary(
        slug: 'rabies-vaccine',
        title: 'Rabies Vaccine',
        description: 'Find which listed pharmacies currently stock the rabies vaccine.',
        districtsCovered: 2,
        districtsTotal: 77,
        providersAvailable: 4,
      ),
      AvailabilityNetworkSummary(
        slug: 'snake-antivenom',
        title: 'Snake Antivenom',
        districtsCovered: 1,
        districtsTotal: 77,
        providersAvailable: 1,
      ),
    ];
  }
```

- [ ] **Step 6: Run the tests to verify they pass**

```bash
flutter test test/features/availability_networks/
flutter analyze lib/features/availability_networks/
```

Expected: all PASS, analyze clean. (`flutter analyze` will fail loudly if either implementation is missing the new abstract method — that's the point of adding it to the abstract class first.)

- [ ] **Step 7: Commit**

```bash
WT=/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
[ "$(git -C "$WT" branch --show-current)" = "feature/availability-home-rail" ] || { echo "ABORT: wrong branch"; exit 1; }
git -C "$WT" add lib/features/availability_networks/data/ \
                 test/features/availability_networks/data/
git -C "$WT" commit -m "feat(availability): fetchPublicNetworks() against GET /api/v1/availability"
```

---

### Task M3: `HomeAvailabilityCubit`

**Files:**
- Create: `lib/features/home/bloc/home_availability_cubit.dart`
- Create: `lib/features/home/bloc/home_availability_state.dart`
- Test: `test/features/home/bloc/home_availability_cubit_test.dart`

**Interfaces:**
- Consumes: `AvailabilityRepository.fetchPublicNetworks({String? locale})` (Task M2); `ApiFailure` from `package:app/core/api/api_failure.dart`.
- Produces: `HomeAvailabilityCubit({required AvailabilityRepository repository})` with `Future<void> load({String? locale})` and `Future<void> refresh()`; `enum HomeAvailabilityStatus { initial, loading, ready, empty, failure }`; `class HomeAvailabilityState` with `status`, `networks`, `failure`, `locale`. Tasks M5 and M6 depend on these names.

- [ ] **Step 1: Write the failing test**

Create `test/features/home/bloc/home_availability_cubit_test.dart`:

```dart
import 'package:app/core/api/api_failure.dart';
import 'package:app/features/availability_networks/data/availability_repository.dart';
import 'package:app/features/availability_networks/models/availability_network_summary.dart';
import 'package:app/features/home/bloc/home_availability_cubit.dart';
import 'package:bloc_test/bloc_test.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';

class _MockAvailabilityRepository extends Mock implements AvailabilityRepository {}

const _network = AvailabilityNetworkSummary(
  slug: 'rabies-vaccine',
  title: 'Rabies Vaccine',
  districtsCovered: 34,
  districtsTotal: 77,
  providersAvailable: 61,
);

void main() {
  late AvailabilityRepository repository;

  setUp(() => repository = _MockAvailabilityRepository());

  blocTest<HomeAvailabilityCubit, HomeAvailabilityState>(
    'emits loading then ready when networks are returned',
    setUp: () {
      when(() => repository.fetchPublicNetworks(locale: any(named: 'locale')))
          .thenAnswer((_) async => const [_network]);
    },
    build: () => HomeAvailabilityCubit(repository: repository),
    act: (cubit) => cubit.load(locale: 'en'),
    expect: () => const [
      HomeAvailabilityState(status: HomeAvailabilityStatus.loading, locale: 'en'),
      HomeAvailabilityState(
        status: HomeAvailabilityStatus.ready,
        networks: [_network],
        locale: 'en',
      ),
    ],
  );

  blocTest<HomeAvailabilityCubit, HomeAvailabilityState>(
    'emits empty when the backend has no published networks',
    setUp: () {
      when(() => repository.fetchPublicNetworks(locale: any(named: 'locale')))
          .thenAnswer((_) async => const []);
    },
    build: () => HomeAvailabilityCubit(repository: repository),
    act: (cubit) => cubit.load(locale: 'en'),
    expect: () => const [
      HomeAvailabilityState(status: HomeAvailabilityStatus.loading, locale: 'en'),
      HomeAvailabilityState(status: HomeAvailabilityStatus.empty, locale: 'en'),
    ],
  );

  blocTest<HomeAvailabilityCubit, HomeAvailabilityState>(
    'emits failure on ApiFailure',
    setUp: () {
      when(() => repository.fetchPublicNetworks(locale: any(named: 'locale')))
          .thenThrow(const ApiFailure(code: 'BOOM', message: 'nope'));
    },
    build: () => HomeAvailabilityCubit(repository: repository),
    act: (cubit) => cubit.load(locale: 'en'),
    expect: () => const [
      HomeAvailabilityState(status: HomeAvailabilityStatus.loading, locale: 'en'),
      HomeAvailabilityState(
        status: HomeAvailabilityStatus.failure,
        failure: ApiFailure(code: 'BOOM', message: 'nope'),
        locale: 'en',
      ),
    ],
  );

  blocTest<HomeAvailabilityCubit, HomeAvailabilityState>(
    'refresh reuses the last locale',
    setUp: () {
      when(() => repository.fetchPublicNetworks(locale: any(named: 'locale')))
          .thenAnswer((_) async => const [_network]);
    },
    build: () => HomeAvailabilityCubit(repository: repository),
    act: (cubit) async {
      await cubit.load(locale: 'ne');
      await cubit.refresh();
    },
    verify: (_) {
      verify(() => repository.fetchPublicNetworks(locale: 'ne')).called(2);
    },
  );
}
```

- [ ] **Step 2: Run it to verify it fails**

```bash
flutter test test/features/home/bloc/home_availability_cubit_test.dart
```

Expected: FAIL — `Target of URI doesn't exist: '.../home_availability_cubit.dart'`.

- [ ] **Step 3: Write the state**

Create `lib/features/home/bloc/home_availability_state.dart`:

```dart
part of 'home_availability_cubit.dart';

enum HomeAvailabilityStatus { initial, loading, ready, empty, failure }

class HomeAvailabilityState extends Equatable {
  const HomeAvailabilityState({
    this.status = HomeAvailabilityStatus.initial,
    this.networks = const [],
    this.failure,
    this.locale,
  });

  final HomeAvailabilityStatus status;
  final List<AvailabilityNetworkSummary> networks;
  final ApiFailure? failure;
  final String? locale;

  HomeAvailabilityState copyWith({
    HomeAvailabilityStatus? status,
    List<AvailabilityNetworkSummary>? networks,
    ApiFailure? failure,
    bool clearFailure = false,
    String? locale,
  }) {
    return HomeAvailabilityState(
      status: status ?? this.status,
      networks: networks ?? this.networks,
      failure: clearFailure ? null : failure ?? this.failure,
      locale: locale ?? this.locale,
    );
  }

  @override
  List<Object?> get props => [status, networks, failure, locale];
}
```

- [ ] **Step 4: Write the cubit**

Create `lib/features/home/bloc/home_availability_cubit.dart`:

```dart
import 'package:app/core/api/api_failure.dart';
import 'package:app/features/availability_networks/data/availability_repository.dart';
import 'package:app/features/availability_networks/models/availability_network_summary.dart';
import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

part 'home_availability_state.dart';

/// Drives the home Medicine Availability rail off the public
/// `GET /api/v1/availability` index.
///
/// [HomeAvailabilityStatus.empty] is a first-class, expected state, not an
/// error: the NCDA tenant ships with the demo network in `draft` and no
/// approved submissions, so until content is published the backend correctly
/// returns zero networks and the section hides itself entirely.
class HomeAvailabilityCubit extends Cubit<HomeAvailabilityState> {
  HomeAvailabilityCubit({required AvailabilityRepository repository})
    : _repository = repository,
      super(const HomeAvailabilityState());

  final AvailabilityRepository _repository;

  Future<void> load({String? locale}) async {
    final resolvedLocale = locale ?? state.locale;
    emit(
      state.copyWith(
        status: HomeAvailabilityStatus.loading,
        clearFailure: true,
        locale: resolvedLocale,
      ),
    );

    try {
      final networks = await _repository.fetchPublicNetworks(
        locale: resolvedLocale,
      );
      emit(
        state.copyWith(
          status: networks.isEmpty
              ? HomeAvailabilityStatus.empty
              : HomeAvailabilityStatus.ready,
          networks: networks,
          clearFailure: true,
          locale: resolvedLocale,
        ),
      );
    } on ApiFailure catch (failure) {
      emit(
        state.copyWith(
          status: HomeAvailabilityStatus.failure,
          failure: failure,
          networks: const [],
          locale: resolvedLocale,
        ),
      );
    }
  }

  Future<void> refresh() => load(locale: state.locale);
}
```

- [ ] **Step 5: Run the test to verify it passes**

```bash
flutter test test/features/home/bloc/home_availability_cubit_test.dart
```

Expected: PASS — 4 tests.

- [ ] **Step 6: Commit**

```bash
WT=/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
[ "$(git -C "$WT" branch --show-current)" = "feature/availability-home-rail" ] || { echo "ABORT: wrong branch"; exit 1; }
git -C "$WT" add lib/features/home/bloc/home_availability_cubit.dart \
                 lib/features/home/bloc/home_availability_state.dart \
                 test/features/home/bloc/home_availability_cubit_test.dart
git -C "$WT" commit -m "feat(home): HomeAvailabilityCubit (empty is an expected state, not an error)"
```

---

### Task M4: i18n keys

**Files:**
- Modify: `lib/l10n/arb/app_en.arb`
- Modify: `lib/l10n/arb/app_ne.arb`
- Regenerate: `lib/l10n/gen/*` and `lib/i18n/gen/dynamic_app_localizations.g.dart`

**Interfaces:**
- Produces: `l10n.homeAvailabilityTitle`, `l10n.homeAvailabilitySubtitle`, `l10n.homeAvailabilityDistricts(int covered, int total)`, `l10n.homeAvailabilityPharmacies(int count)`, `l10n.homeAvailabilityError`, `l10n.homeAvailabilityRetry`. Task M5 uses all six.

- [ ] **Step 1: Add the English keys**

In `lib/l10n/arb/app_en.arb`, next to the existing `availability*` keys (~line 3711):

```json
  "homeAvailabilityTitle": "Medicine Availability",
  "@homeAvailabilityTitle": {
    "description": "Title of the home-screen rail listing published medicine-availability networks"
  },
  "homeAvailabilitySubtitle": "Find pharmacies stocking what you need",
  "@homeAvailabilitySubtitle": {
    "description": "Subtitle of the home-screen medicine-availability rail"
  },
  "homeAvailabilityDistricts": "{covered} of {total} districts",
  "@homeAvailabilityDistricts": {
    "description": "Coverage stat on a medicine-availability rail card",
    "placeholders": {
      "covered": { "type": "int" },
      "total": { "type": "int" }
    }
  },
  "homeAvailabilityPharmacies": "{count, plural, =1{1 pharmacy} other{{count} pharmacies}}",
  "@homeAvailabilityPharmacies": {
    "description": "Provider-count stat on a medicine-availability rail card",
    "placeholders": {
      "count": { "type": "int" }
    }
  },
  "homeAvailabilityError": "Could not load medicine availability",
  "@homeAvailabilityError": {
    "description": "Error message shown in the home medicine-availability rail"
  },
  "homeAvailabilityRetry": "Retry",
  "@homeAvailabilityRetry": {
    "description": "Retry button in the home medicine-availability rail error state"
  },
```

- [ ] **Step 2: Add the Nepali keys**

In `lib/l10n/arb/app_ne.arb`, next to the existing `availability*` keys (~line 3809). Nepali entries carry **no** `@`-metadata in this block — plain key/value only.

```json
  "homeAvailabilityTitle": "औषधि उपलब्धता",
  "homeAvailabilitySubtitle": "आवश्यक औषधि भएका फार्मेसी खोज्नुहोस्",
  "homeAvailabilityDistricts": "{total} मध्ये {covered} जिल्ला",
  "homeAvailabilityPharmacies": "{count, plural, =1{१ फार्मेसी} other{{count} फार्मेसी}}",
  "homeAvailabilityError": "औषधि उपलब्धता लोड गर्न सकिएन",
  "homeAvailabilityRetry": "पुनः प्रयास गर्नुहोस्",
```

- [ ] **Step 3: Regenerate BOTH localization layers**

This is two commands, not one. Skipping the second leaves the dynamic overlay stale — and it does **not** fail the build, so it is easy to miss.

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
flutter gen-l10n && dart run tool/i18n/gen_dynamic_localizations.dart
```

- [ ] **Step 4: Verify the generated getters exist**

```bash
grep -n "homeAvailabilityDistricts\|homeAvailabilityPharmacies" lib/l10n/gen/app_localizations.dart lib/i18n/gen/dynamic_app_localizations.g.dart
flutter analyze lib/l10n/ lib/i18n/
```

Expected: `String homeAvailabilityDistricts(int covered, int total);` and `String homeAvailabilityPharmacies(int count);` appear in **both** generated files. Analyze clean.

- [ ] **Step 5: Commit**

```bash
WT=/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
[ "$(git -C "$WT" branch --show-current)" = "feature/availability-home-rail" ] || { echo "ABORT: wrong branch"; exit 1; }
git -C "$WT" add lib/l10n/arb/app_en.arb lib/l10n/arb/app_ne.arb lib/l10n/gen/ lib/i18n/gen/
git -C "$WT" commit -m "i18n: strings for the home medicine-availability rail (en + ne)"
```

---

### Task M5: `HomeAvailabilitySection` widget

**Files:**
- Create: `lib/features/home/widgets/home_availability_section.dart`
- Test: `test/features/home/widgets/home_availability_section_test.dart`

**Interfaces:**
- Consumes: `HomeAvailabilityCubit` / `HomeAvailabilityState` / `HomeAvailabilityStatus` (M3); `AvailabilityNetworkSummary` (M1); the six l10n getters (M4); `ThemeCubit` for module gating; `AvailabilityNetworkPage.route(String slug)` (already exists).
- Produces: `class HomeAvailabilitySection extends StatelessWidget` with a `const` constructor. Task M6 mounts it.

> **⚠ Deliberate divergence from `HomeBoardMembersSection`.** The board template self-hides only on `initial`; its `empty` state still renders the header plus a "no members" message. **This section must render `SizedBox.shrink()` for `empty` too** — from `build()`, before the header, not from the inner state switch. Copying the template faithfully would leave a permanent "no networks" header on every NCDA home screen until content is published, which is precisely what the self-hide decision exists to prevent.
>
> Same for the module gate: flag off → nothing at all.

- [ ] **Step 1: Write the failing test**

Create `test/features/home/widgets/home_availability_section_test.dart`:

```dart
import 'package:app/core/api/api_failure.dart';
import 'package:app/core/meta/models/meta_config.dart';
import 'package:app/core/theme/theme_cubit.dart';
import 'package:app/features/availability_networks/data/availability_repository.dart';
import 'package:app/features/availability_networks/models/availability_network_summary.dart';
import 'package:app/features/availability_networks/view/availability_network_page.dart';
import 'package:app/features/home/bloc/home_availability_cubit.dart';
import 'package:app/features/home/widgets/home_availability_section.dart';
import 'package:app/l10n/l10n.dart';
import 'package:bloc_test/bloc_test.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';

class _MockAvailabilityRepository extends Mock implements AvailabilityRepository {}

class _MockThemeCubit extends MockCubit<ThemeState> implements ThemeCubit {}

const _network = AvailabilityNetworkSummary(
  slug: 'rabies-vaccine',
  title: 'Rabies Vaccine',
  districtsCovered: 34,
  districtsTotal: 77,
  providersAvailable: 61,
);

void main() {
  /// A ThemeCubit whose MetaConfig reports availability_networks on/off.
  ThemeCubit themeCubit({required bool availabilityEnabled}) {
    final cubit = _MockThemeCubit();
    when(() => cubit.state).thenReturn(
      ThemeState(
        config: MetaConfig(
          modules: ModuleFlags(availabilityNetworks: availabilityEnabled),
        ),
      ),
    );
    return cubit;
  }

  Widget harness(
    HomeAvailabilityCubit cubit, {
    bool availabilityEnabled = true,
  }) {
    return BlocProvider<ThemeCubit>.value(
      value: themeCubit(availabilityEnabled: availabilityEnabled),
      child: MaterialApp(
        theme: ThemeData(useMaterial3: true),
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: Scaffold(
          body: BlocProvider<HomeAvailabilityCubit>.value(
            value: cubit,
            child: const HomeAvailabilitySection(),
          ),
        ),
      ),
    );
  }

  HomeAvailabilityCubit cubitWith(HomeAvailabilityState state) {
    final cubit = HomeAvailabilityCubit(repository: _MockAvailabilityRepository());
    addTearDown(cubit.close);
    cubit.emit(state);
    return cubit;
  }

  testWidgets('renders a card per network when ready', (tester) async {
    await tester.pumpWidget(
      harness(
        cubitWith(
          const HomeAvailabilityState(
            status: HomeAvailabilityStatus.ready,
            networks: [_network],
          ),
        ),
      ),
    );
    await tester.pump();

    expect(find.byKey(const ValueKey('homeAvailabilityReady')), findsOneWidget);
    expect(find.text('Rabies Vaccine'), findsOneWidget);
    expect(find.text('34 of 77 districts'), findsOneWidget);
    expect(find.text('61 pharmacies'), findsOneWidget);
  });

  testWidgets('shows a skeleton while loading', (tester) async {
    await tester.pumpWidget(
      harness(cubitWith(const HomeAvailabilityState(status: HomeAvailabilityStatus.loading))),
    );
    await tester.pump();

    expect(find.byKey(const ValueKey('homeAvailabilityLoading')), findsOneWidget);
  });

  testWidgets('shows an error with retry on failure', (tester) async {
    await tester.pumpWidget(
      harness(
        cubitWith(
          const HomeAvailabilityState(
            status: HomeAvailabilityStatus.failure,
            failure: ApiFailure(code: 'BOOM', message: 'nope'),
          ),
        ),
      ),
    );
    await tester.pump();

    expect(find.byKey(const ValueKey('homeAvailabilityError')), findsOneWidget);
    expect(find.text('Retry'), findsOneWidget);
  });

  testWidgets('renders NOTHING when there are no published networks', (tester) async {
    await tester.pumpWidget(
      harness(cubitWith(const HomeAvailabilityState(status: HomeAvailabilityStatus.empty))),
    );
    await tester.pump();

    // Self-hide: not even the section header may appear.
    expect(find.text('Medicine Availability'), findsNothing);
    expect(find.byKey(const ValueKey('homeAvailabilityReady')), findsNothing);
    expect(find.byKey(const ValueKey('homeAvailabilityEmpty')), findsNothing);
  });

  testWidgets('renders NOTHING when the module flag is off', (tester) async {
    await tester.pumpWidget(
      harness(
        cubitWith(
          const HomeAvailabilityState(
            status: HomeAvailabilityStatus.ready,
            networks: [_network],
          ),
        ),
        availabilityEnabled: false,
      ),
    );
    await tester.pump();

    expect(find.text('Medicine Availability'), findsNothing);
    expect(find.text('Rabies Vaccine'), findsNothing);
  });

  testWidgets('tapping a card opens the locator page', (tester) async {
    await tester.pumpWidget(
      harness(
        cubitWith(
          const HomeAvailabilityState(
            status: HomeAvailabilityStatus.ready,
            networks: [_network],
          ),
        ),
      ),
    );
    await tester.pump();

    await tester.tap(find.text('Rabies Vaccine'));
    await tester.pumpAndSettle();

    expect(find.byType(AvailabilityNetworkPage), findsOneWidget);
  });
}
```

> `ThemeState` / `MetaConfig` / `ModuleFlags` constructor arguments must match the real classes — read `lib/core/theme/theme_cubit.dart` and `lib/core/meta/models/meta_config.dart` and adapt if they differ. `test/features/availability_networks/view/you_availability_tile_test.dart` already builds a ThemeCubit harness for exactly this flag; **copy its approach** rather than inventing one.

- [ ] **Step 2: Run it to verify it fails**

```bash
flutter test test/features/home/widgets/home_availability_section_test.dart
```

Expected: FAIL — `Target of URI doesn't exist: '.../home_availability_section.dart'`.

- [ ] **Step 3: Write the widget**

Create `lib/features/home/widgets/home_availability_section.dart`:

```dart
import 'package:app/core/theme/app_colors.dart';
import 'package:app/core/theme/theme_cubit.dart';
import 'package:app/features/availability_networks/models/availability_network_summary.dart';
import 'package:app/features/availability_networks/view/availability_network_page.dart';
import 'package:app/features/home/bloc/home_availability_cubit.dart';
import 'package:app/l10n/l10n.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

/// Home rail of published Medicine Availability networks — the entry point
/// into [AvailabilityNetworkPage], which until now was registered at
/// `/availability/:slug` and reachable from nowhere in the UI.
///
/// Self-hides completely (no header, no whitespace) when the
/// `availability_networks` module is off, when the cubit is still `initial`,
/// or when the backend returns no published networks. That last case is the
/// normal state today: NCDA ships the demo network as `draft` with no approved
/// submissions, so the section stays invisible until content is published —
/// no app release needed to make it appear.
class HomeAvailabilitySection extends StatelessWidget {
  const HomeAvailabilitySection({super.key});

  /// Reactively reads the `availability_networks` module flag.
  ///
  /// `watch`, not `read`: [ThemeCubit.load] is fire-and-forget at boot, so
  /// `config` is null on first build and a non-reactive read would freeze this
  /// at `false` for the whole session (the bug documented on
  /// `AvailabilityYouTile` and `HomeShortcutsSection`).
  ///
  /// Defensive `on Object` catch: isolated widget/golden tests pump this
  /// section without a [ThemeCubit] in scope.
  static bool _enabled(BuildContext context) {
    try {
      return context
              .watch<ThemeCubit>()
              .state
              .config
              ?.modules
              .availabilityNetworks ??
          false;
    } on Object {
      return false;
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!_enabled(context)) return const SizedBox.shrink();

    final l10n = context.l10n;
    final theme = Theme.of(context);

    return BlocBuilder<HomeAvailabilityCubit, HomeAvailabilityState>(
      builder: (context, state) {
        // Self-hide: initial (not loaded yet) and empty (nothing published)
        // both render nothing at all — NOT an empty-state card. Diverges from
        // HomeBoardMembersSection on purpose.
        if (state.status == HomeAvailabilityStatus.initial ||
            state.status == HomeAvailabilityStatus.empty) {
          return const SizedBox.shrink();
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  l10n.homeAvailabilityTitle,
                  style: theme.textTheme.headlineSmall?.copyWith(
                    fontWeight: FontWeight.w600,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  l10n.homeAvailabilitySubtitle,
                  style: theme.textTheme.titleMedium?.copyWith(
                    color: theme.colorScheme.onSurfaceVariant,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            SizedBox(height: 232, child: _buildContent(context, state)),
          ],
        );
      },
    );
  }

  Widget _buildContent(BuildContext context, HomeAvailabilityState state) {
    switch (state.status) {
      case HomeAvailabilityStatus.loading:
        return const _AvailabilitySkeleton(
          key: ValueKey('homeAvailabilityLoading'),
        );
      case HomeAvailabilityStatus.failure:
        return _AvailabilityError(
          key: const ValueKey('homeAvailabilityError'),
          failureMessage: state.failure?.message,
        );
      case HomeAvailabilityStatus.ready:
        return _AvailabilityList(
          key: const ValueKey('homeAvailabilityReady'),
          networks: state.networks,
        );
      case HomeAvailabilityStatus.initial:
      case HomeAvailabilityStatus.empty:
        // Unreachable: build() short-circuits both above.
        return const SizedBox.shrink();
    }
  }
}

class _AvailabilityList extends StatelessWidget {
  const _AvailabilityList({required this.networks, super.key});

  final List<AvailabilityNetworkSummary> networks;

  @override
  Widget build(BuildContext context) {
    return ListView.separated(
      scrollDirection: Axis.horizontal,
      physics: const BouncingScrollPhysics(),
      itemCount: networks.length,
      separatorBuilder: (_, __) => const SizedBox(width: 16),
      itemBuilder: (context, index) {
        final network = networks[index];
        return _AvailabilityCard(
          network: network,
          onTap: () => Navigator.of(
            context,
          ).push(AvailabilityNetworkPage.route(network.slug)),
        );
      },
    );
  }
}

class _AvailabilityCard extends StatelessWidget {
  const _AvailabilityCard({required this.network, required this.onTap});

  final AvailabilityNetworkSummary network;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;

    return Material(
      color: AppColors.white,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Container(
          width: 200,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: AppColors.fewaBorder),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ClipRRect(
                borderRadius: const BorderRadius.vertical(
                  top: Radius.circular(15),
                ),
                child: AspectRatio(
                  aspectRatio: 3 / 2,
                  child: _Banner(url: network.bannerUrl),
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      network.title,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: AppColors.fewaInk,
                        fontSize: 14,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      l10n.homeAvailabilityDistricts(
                        network.districtsCovered,
                        network.districtsTotal,
                      ),
                      style: const TextStyle(
                        color: AppColors.fewaInk2,
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      l10n.homeAvailabilityPharmacies(
                        network.providersAvailable,
                      ),
                      style: const TextStyle(
                        color: AppColors.fewaInk3,
                        fontSize: 12,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The 3:2 cover image, or a tinted glyph placeholder. The box keeps its size
/// in every case — a missing, broken, or slow image must never change the
/// card's height, or the rail jitters as images resolve.
class _Banner extends StatelessWidget {
  const _Banner({this.url});

  final String? url;

  @override
  Widget build(BuildContext context) {
    final url = this.url;
    if (url == null) return const _BannerPlaceholder();

    return Image.network(
      url,
      fit: BoxFit.cover,
      errorBuilder: (_, __, ___) => const _BannerPlaceholder(),
    );
  }
}

class _BannerPlaceholder extends StatelessWidget {
  const _BannerPlaceholder();

  @override
  Widget build(BuildContext context) {
    return ColoredBox(
      color: AppColors.fewaBlueSoft,
      child: const Center(
        child: Icon(
          Icons.medication_rounded,
          color: AppColors.fewaBlue,
          size: 32,
        ),
      ),
    );
  }
}

class _AvailabilitySkeleton extends StatelessWidget {
  const _AvailabilitySkeleton({super.key});

  @override
  Widget build(BuildContext context) {
    final color = Theme.of(
      context,
    ).colorScheme.surfaceVariant.withOpacity(0.35);
    return ListView.separated(
      scrollDirection: Axis.horizontal,
      physics: const BouncingScrollPhysics(),
      itemCount: 3,
      separatorBuilder: (_, __) => const SizedBox(width: 16),
      itemBuilder: (_, __) => Container(
        width: 200,
        decoration: BoxDecoration(
          color: color,
          borderRadius: BorderRadius.circular(16),
        ),
      ),
    );
  }
}

class _AvailabilityError extends StatelessWidget {
  const _AvailabilityError({this.failureMessage, super.key});

  final String? failureMessage;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final l10n = context.l10n;
    return Center(
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(Icons.error_outline, color: theme.colorScheme.error),
          const SizedBox(height: 8),
          Text(
            failureMessage ?? l10n.homeAvailabilityError,
            style: theme.textTheme.bodyMedium,
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: 12),
          OutlinedButton(
            onPressed: () => context.read<HomeAvailabilityCubit>().refresh(),
            child: Text(l10n.homeAvailabilityRetry),
          ),
        ],
      ),
    );
  }
}
```

- [ ] **Step 4: Run the tests to verify they pass**

```bash
flutter test test/features/home/widgets/home_availability_section_test.dart
flutter analyze lib/features/home/
```

Expected: all 6 widget tests PASS, analyze clean.

- [ ] **Step 5: Commit**

```bash
WT=/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
[ "$(git -C "$WT" branch --show-current)" = "feature/availability-home-rail" ] || { echo "ABORT: wrong branch"; exit 1; }
git -C "$WT" add lib/features/home/widgets/home_availability_section.dart \
                 test/features/home/widgets/home_availability_section_test.dart
git -C "$WT" commit -m "feat(home): Medicine Availability rail widget

Self-hides on empty AND on module-off — diverging from the board-rail
template, whose empty state still renders a header. NCDA has no published
network yet, so a faithful clone would have left a permanent 'no networks'
header on every home screen."
```

---

### Task M6: Wire the section into `home_page.dart`

**Files:**
- Modify: `lib/features/home/view/home_page.dart` (4 separate edits)

**Interfaces:**
- Consumes: `HomeAvailabilityCubit` (M3), `HomeAvailabilitySection` (M5), the app-wide `RepositoryProvider<AvailabilityRepository>` (already provided at `lib/app/view/app.dart:297`).
- Produces: the rail, live on the home screen.

> All four edits are required. Miss #2 or #3 and the rail silently rots behind the `IndexedStack` (`wantKeepAlive => true`, no on-resume refetch): it will never refresh on pull-to-refresh and never re-localize on an EN/NE switch.

- [ ] **Step 1: Add the imports**

At the top of `lib/features/home/view/home_page.dart`:

```dart
import 'package:app/features/availability_networks/data/availability_repository.dart';
import 'package:app/features/home/bloc/home_availability_cubit.dart';
import 'package:app/features/home/widgets/home_availability_section.dart';
```

- [ ] **Step 2 (edit 1/4): Provide the cubit**

In the `MultiBlocProvider` in `HomePage.build` (~line 47-63), add alongside `TickerCubit`:

```dart
        BlocProvider<HomeAvailabilityCubit>(
          create: (context) => HomeAvailabilityCubit(
            repository: context.read<AvailabilityRepository>(),
          )..load(locale: locale),
        ),
```

- [ ] **Step 3 (edit 2/4): Reload on locale switch**

In the `BlocListener<LocaleBloc, LocaleState>` listener body (~line 76), next to the existing two reloads:

```dart
          context.read<HomeAvailabilityCubit>().load(locale: lang);
```

- [ ] **Step 4 (edit 3/4): Join the pull-to-refresh fan-out**

In `RefreshIndicator.onRefresh`'s `futures` list (~line 159-166), next to `BoardCubit`:

```dart
                context.read<HomeAvailabilityCubit>().load(
                  locale: refreshLocale,
                ),
```

- [ ] **Step 5 (edit 4/4): Mount the section**

In the content `Column`, between `if (isAuthenticated) const _HomeMemberOverview(),` (line 227) and the `// 3c. Remaining content sections.` comment (line 228):

```dart
                    // 3b.i. Medicine Availability rail — the entry point into
                    //       the locator (/availability/:slug), which shipped
                    //       with no UI route into it. Self-hides when the
                    //       module is off or nothing is published, so no
                    //       `if (...)` guard is needed here.
                    const HomeAvailabilitySection(),
                    const _SectionGap(),
```

- [ ] **Step 6: Verify**

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
flutter analyze
flutter test
```

Expected: analyze clean; the whole suite passes. Note `test/features/settings/settings_page_test.dart` has **7 pre-existing failures on `main`** unrelated to this work — confirm they are the same 7 by running `flutter test` on a clean `main` checkout if in doubt. Do not "fix" them here.

- [ ] **Step 7: Commit**

```bash
WT=/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/.worktrees/ncda-availability-rail
[ "$(git -C "$WT" branch --show-current)" = "feature/availability-home-rail" ] || { echo "ABORT: wrong branch"; exit 1; }
git -C "$WT" add lib/features/home/view/home_page.dart
git -C "$WT" commit -m "feat(home): mount the Medicine Availability rail above Latest Updates

Wired into the MultiBlocProvider, the locale listener AND the pull-to-refresh
fan-out — home lives in an IndexedStack with wantKeepAlive:true and no
on-resume refetch, so a section missing from those two lists goes stale on
every tab switch."
```

---

## Manual verification (after the web deploy — this is the real gate)

Green tests are not sufficient. The populated path has never run.

- [ ] **1. Publish content.** In NCDA admin (`/admin/availability`), set the demo network to **published**, then approve at least one pharmacy submission so `is_published` is set. Without both, the API correctly returns `{"items": []}` and the rail correctly renders nothing — which proves only the empty path.
- [ ] **2. Hit the endpoint directly.**
  ```bash
  curl -s https://ncda.fewaoms.com/api/v1/availability | jq
  ```
  Expect `data.items[0]` with non-zero `districts_covered` and `providers_available`.
- [ ] **3. Run the app.** Reuse the already-booted emulator (`adb devices` first — never spawn a second AVD). Use the **production** flavour; `development` cannot build Firebase on this app.
  ```bash
  flutter run --flavor production --target lib/main_production.dart --dart-define=APP_ENV=production
  ```
- [ ] **4. Confirm the flow.** Rail appears between Shortcuts and Latest Updates → card shows the real coverage numbers → **tap → lands on the locator page** → district list → tap a district → provider drill-down. This is the first time that page has ever been reachable from the UI.
- [ ] **5. Confirm the negative cases.** Un-publish the network → pull to refresh → the rail (and its whitespace) disappears entirely.
- [ ] **6. Confirm both locales.** Switch to Nepali → pull to refresh → titles and stat lines are Nepali.

## Out of scope (do not do these)

- "Near me" / cross-network district query.
- SDUI integration.
- Extracting a shared section-header/rail widget.
- `is_featured` / manual network ordering.
- A "View all" link or a networks-index screen.
- Any coupling to the `medicines` catalog — the modules are unrelated by design.
