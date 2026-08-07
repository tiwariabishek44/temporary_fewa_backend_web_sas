# Compliance & Regulation Module — Completion Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Finish the `legal_documents` module by rebranding it to "Compliance & Regulation", making it universal-sector, adding the API V1 + public tenant web pages, and building the NCDA mobile feature.

**Architecture:** The web admin surface already exists (Livewire CRUD, models `LegalCategory`/`LegalDocument`/`LegalDocumentAttachment`, 3 tenant migrations, permissions). This plan adds only consumer surfaces. The web API mirrors `Api/V1/Professionals/ApiProfessionalController` (cursor pagination + `ApiResponse` envelope). Public web mirrors `PublicNewsController`/`PublicNewsShowController`. The NCDA mobile feature mirrors `lib/features/downloads/`.

**Tech Stack:** Laravel 11 (tenant-scoped, stancl/tenancy), Livewire, PHPUnit; Flutter (flutter_bloc, equatable, Dio via `ApiClient`), `flutter_widget_from_html_core` (new), `pdfx` (existing).

**Repos & branches:**
- Web: `web/` — branch `feature/compliance-regulation-module` (already created, spec committed).
- Mobile: `fewaoms_clients_apps/ncda/` — create branch `feature/compliance-regulation` off `main` before Task 5.

**Isolation guarantee:** All changes are additive. The module is `default_install => false`, so existing tenants are unaffected until an admin enables it. No existing file's behavior changes except additive nav links (rendered behind a module-enabled check) and additive repository/provider wiring.

---

## Reference facts (read once before starting)

**`legal_documents` entry in `web/config/modules.php`** (current):
```php
'legal_documents' => [
    'name' => 'Legal Documents',
    'icon' => 'scale',
    'color' => 'gray',
    'category' => 'Documents',
    'default_sectors' => ['cooperative', 'ngo', 'trade'],
    'default_install' => false,
    'plan_capability' => 'documents',
],
```

**Models (already exist, do not modify):**
- `LegalCategory` — `id, slug, name_en, name_ne, description_en, description_ne, sort_order, is_active`. Has scopes; documents relation.
- `LegalDocument` — `id, legal_category_id, slug, title_en, title_ne, body_en, body_ne, status, effective_from, published_at, created_by, updated_by`. Has `category()`, `attachments()` (ordered `hasMany`), `scopePublished()`.
- `LegalDocumentAttachment` — `id, legal_document_id, file_id, caption_en, caption_ne, order_index`. Has `file()` BelongsTo → `File`.

**`ApiResponse` (`web/app/Support/Api/ApiResponse.php`):** `ApiResponse::success(array $data, array $meta = [], int $status = 200)` → `{data, meta, error:null}`.

**Route files:** `web/routes/tenant-api.php` (module groups like `Route::middleware('module:professionals')->group(...)`), `web/routes/tenant-web.php` (public routes ~line 101, admin legal routes ~line 805).

**NCDA mobile primitives:** `package:app/core/api/api_client.dart` (`ApiClient.get<T>(path, queryParameters, parser)` → `ApiEnvelope` with `.data`/`.meta`), `package:app/core/api/cursor_page.dart` (`CursorPage<T>`, `parseCursorPage`, `parseJsonMap`), `package:app/core/api/api_failure.dart` (`ApiFailure`). Repositories registered in `lib/app/view/app.dart` (`MultiRepositoryProvider`) and constructed in `lib/main_development.dart`, `lib/main_staging.dart`, `lib/main_production.dart`.

---

## Task 1: Rebrand module config + add lang files (web)

**Files:**
- Modify: `web/config/modules.php` (the `legal_documents` array)
- Create: `web/lang/en/legal.php`
- Create: `web/lang/ne/legal.php`
- Test: `web/tests/Feature/Modules/LegalModuleConfigTest.php`

- [ ] **Step 1: Write the failing test**

Create `web/tests/Feature/Modules/LegalModuleConfigTest.php`:
```php
<?php

namespace Tests\Feature\Modules;

use Tests\TestCase;

class LegalModuleConfigTest extends TestCase
{
    public function test_legal_module_is_universal_and_rebranded(): void
    {
        $module = config('modules.legal_documents');

        $this->assertNotNull($module);
        $this->assertSame('Compliance & Regulation', $module['name']);
        $this->assertSame(['*'], $module['default_sectors']);
        $this->assertSame('Compliance', $module['category']);
        $this->assertFalse($module['default_install']);
    }

    public function test_legal_lang_files_resolve(): void
    {
        $this->assertSame('Compliance & Regulation', __('legal.nav_label', [], 'en'));
        $this->assertIsString(__('legal.nav_label', [], 'ne'));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `cd web && php artisan test --filter=LegalModuleConfigTest`
Expected: FAIL (name still "Legal Documents"; `legal.nav_label` returns the key).

- [ ] **Step 3: Update `web/config/modules.php`**

Replace the `legal_documents` array with:
```php
    'legal_documents' => [
        'name' => 'Compliance & Regulation',
        'description' => 'Publish laws, policies, and compliance documents in bilingual rich text with PDF attachments.',
        'icon' => 'shield-check',
        'color' => 'sky',
        'category' => 'Compliance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'documents',
    ],
```

- [ ] **Step 4: Create `web/lang/en/legal.php`**

```php
<?php

return [
    'nav_label' => 'Compliance & Regulation',
    'public' => [
        'index' => [
            'title' => 'Compliance & Regulation',
            'pill' => 'Resources',
            'heading' => 'Compliance & Regulation',
            'subheading' => 'Laws, policies, and compliance documents.',
            'empty_title' => 'No documents available',
            'empty_body' => 'Published compliance documents will appear here.',
        ],
        'show' => [
            'effective_from' => 'Effective from :date',
            'attachments' => 'Attached documents',
            'download' => 'Download PDF',
            'back' => 'Back to Compliance & Regulation',
        ],
    ],
];
```

- [ ] **Step 5: Create `web/lang/ne/legal.php`**

```php
<?php

return [
    'nav_label' => 'अनुपालन र नियमन',
    'public' => [
        'index' => [
            'title' => 'अनुपालन र नियमन',
            'pill' => 'स्रोतहरू',
            'heading' => 'अनुपालन र नियमन',
            'subheading' => 'कानून, नीति, र अनुपालन कागजातहरू।',
            'empty_title' => 'कुनै कागजात उपलब्ध छैन',
            'empty_body' => 'प्रकाशित अनुपालन कागजातहरू यहाँ देखिनेछन्।',
        ],
        'show' => [
            'effective_from' => ':date देखि लागू',
            'attachments' => 'संलग्न कागजातहरू',
            'download' => 'PDF डाउनलोड गर्नुहोस्',
            'back' => 'अनुपालन र नियमनमा फर्कनुहोस्',
        ],
    ],
];
```

- [ ] **Step 6: Run test to verify it passes**

Run: `cd web && php artisan test --filter=LegalModuleConfigTest`
Expected: PASS (both tests).

- [ ] **Step 7: Commit**

```bash
cd web
[ "$(git branch --show-current)" = "feature/compliance-regulation-module" ] || { echo "ABORT: wrong branch"; exit 1; }
git add config/modules.php lang/en/legal.php lang/ne/legal.php tests/Feature/Modules/LegalModuleConfigTest.php
git commit -m "feat(legal): rebrand module to Compliance & Regulation, make universal"
```

---

## Task 2: API resources (web)

**Files:**
- Create: `web/app/Http/Resources/Legal/LegalCategoryResource.php`
- Create: `web/app/Http/Resources/Legal/LegalDocumentSummaryResource.php`
- Create: `web/app/Http/Resources/Legal/LegalDocumentResource.php`

These are pure data shapers, exercised by the Task 3 API test — no separate unit test.

- [ ] **Step 1: Create `LegalCategoryResource.php`**

```php
<?php

namespace App\Http\Resources\Legal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LegalCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name_en' => $this->name_en,
            'name_ne' => $this->name_ne,
            'description_en' => $this->description_en,
            'description_ne' => $this->description_ne,
            'sort_order' => $this->sort_order,
            'published_document_count' => $this->when(
                isset($this->published_documents_count),
                fn () => (int) $this->published_documents_count
            ),
        ];
    }
}
```

- [ ] **Step 2: Create `LegalDocumentSummaryResource.php`**

```php
<?php

namespace App\Http\Resources\Legal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LegalDocumentSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title_en' => $this->title_en,
            'title_ne' => $this->title_ne,
            'effective_from' => $this->effective_from?->toDateString(),
            'published_at' => $this->published_at?->toIso8601String(),
            'has_attachments' => $this->attachments_count > 0,
        ];
    }
}
```

- [ ] **Step 3: Create `LegalDocumentResource.php`**

```php
<?php

namespace App\Http\Resources\Legal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LegalDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title_en' => $this->title_en,
            'title_ne' => $this->title_ne,
            'body_en' => $this->body_en,
            'body_ne' => $this->body_ne,
            'effective_from' => $this->effective_from?->toDateString(),
            'published_at' => $this->published_at?->toIso8601String(),
            'category' => [
                'id' => $this->category->id,
                'slug' => $this->category->slug,
                'name_en' => $this->category->name_en,
                'name_ne' => $this->category->name_ne,
            ],
            'attachments' => $this->attachments->map(fn ($a) => [
                'id' => $a->id,
                'caption_en' => $a->caption_en,
                'caption_ne' => $a->caption_ne,
                'order_index' => $a->order_index,
                'name' => $a->file?->original_name,
                'url' => $a->file?->url,
                'size_bytes' => $a->file?->size_bytes,
                'mime_type' => $a->file?->mime_type,
            ])->values()->all(),
        ];
    }
}
```

Note: confirm the `File` model accessor for a public URL while implementing — if it is not `url`, use the actual accessor (check `web/app/Models/File.php`). Same for `original_name` / `size_bytes` / `mime_type` column names.

- [ ] **Step 4: Commit**

```bash
cd web
[ "$(git branch --show-current)" = "feature/compliance-regulation-module" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Http/Resources/Legal/
git commit -m "feat(legal): add API resources for categories and documents"
```

---

## Task 3: API V1 controller + routes + seeder (web)

**Files:**
- Create: `web/app/Http/Controllers/Api/V1/Legal/LegalController.php`
- Modify: `web/routes/tenant-api.php` (add a `module:legal_documents` group)
- Modify: `web/database/seeders/ApiEndpointDescriptionsSeeder.php`
- Test: `web/tests/Feature/Api/V1/LegalApiTest.php`

- [ ] **Step 1: Write the failing test**

Create `web/tests/Feature/Api/V1/LegalApiTest.php`. Mirror an existing tenant API test for bootstrapping (find one under `tests/Feature/Api/V1/` — e.g. the Professionals or Downloads API test — and copy its tenant/test-DB setup, module-enable helper, and `withoutMiddleware` usage). The test body must cover:

```php
<?php

namespace Tests\Feature\Api\V1;

use App\Models\LegalCategory;
use App\Models\LegalDocument;
// ... + the trait/setup imports used by the reference API test

class LegalApiTest extends /* same base as reference API test */
{
    // setUp(): boot tenant test context exactly like the reference test,
    // and enable the 'legal_documents' module for the tenant.

    public function test_categories_endpoint_returns_active_categories_with_published_counts(): void
    {
        $cat = LegalCategory::factory()->create(['is_active' => true]);
        LegalDocument::factory()->for($cat, 'category')->create(['status' => 'published', 'published_at' => now()]);
        LegalDocument::factory()->for($cat, 'category')->create(['status' => 'draft']);

        $res = $this->getJson('/api/v1/legal/categories');

        $res->assertOk()
            ->assertJsonPath('data.items.0.slug', $cat->slug)
            ->assertJsonPath('data.items.0.published_document_count', 1);
    }

    public function test_documents_endpoint_lists_only_published_and_paginates(): void
    {
        $cat = LegalCategory::factory()->create();
        LegalDocument::factory()->for($cat, 'category')->create(['status' => 'published', 'published_at' => now()]);
        LegalDocument::factory()->for($cat, 'category')->create(['status' => 'draft']);

        $res = $this->getJson("/api/v1/legal/categories/{$cat->slug}/documents");

        $res->assertOk()->assertJsonCount(1, 'data.items');
        $this->assertArrayHasKey('next_cursor', $res->json('meta'));
    }

    public function test_document_detail_returns_body_and_attachments(): void
    {
        $cat = LegalCategory::factory()->create();
        $doc = LegalDocument::factory()->for($cat, 'category')
            ->create(['status' => 'published', 'published_at' => now(), 'body_en' => '<p>Hello</p>']);

        $res = $this->getJson("/api/v1/legal/documents/{$doc->slug}");

        $res->assertOk()
            ->assertJsonPath('data.slug', $doc->slug)
            ->assertJsonPath('data.body_en', '<p>Hello</p>')
            ->assertJsonStructure(['data' => ['attachments', 'category']]);
    }

    public function test_draft_document_detail_returns_404(): void
    {
        $cat = LegalCategory::factory()->create();
        $doc = LegalDocument::factory()->for($cat, 'category')->create(['status' => 'draft']);

        $this->getJson("/api/v1/legal/documents/{$doc->slug}")->assertNotFound();
    }
}
```

If `LegalCategory`/`LegalDocument` factories do not exist, create them (`web/database/factories/LegalCategoryFactory.php`, `LegalDocumentFactory.php`) as part of this step — minimal factories producing valid bilingual rows; document factory defaults `status => 'draft'`.

- [ ] **Step 2: Run test to verify it fails**

Run: `cd web && php artisan test --filter=LegalApiTest`
Expected: FAIL (routes 404 — controller/routes not created).

- [ ] **Step 3: Create `LegalController.php`**

```php
<?php

namespace App\Http\Controllers\Api\V1\Legal;

use App\Http\Controllers\Controller;
use App\Http\Resources\Legal\LegalCategoryResource;
use App\Http\Resources\Legal\LegalDocumentResource;
use App\Http\Resources\Legal\LegalDocumentSummaryResource;
use App\Models\LegalCategory;
use App\Models\LegalDocument;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LegalController extends Controller
{
    public function categories(Request $request): JsonResponse
    {
        $categories = LegalCategory::query()
            ->where('is_active', true)
            ->withCount(['documents as published_documents_count' => fn ($q) => $q->published()])
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get();

        return ApiResponse::success(
            ['items' => LegalCategoryResource::collection($categories)->resolve($request)]
        );
    }

    public function documents(Request $request, LegalCategory $category): JsonResponse
    {
        $limit = min(max((int) $request->query('page_size', 20), 5), 50);

        $cursor = LegalDocument::query()
            ->where('legal_category_id', $category->id)
            ->published()
            ->withCount('attachments')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->cursorPaginate($limit);

        return ApiResponse::success(
            ['items' => LegalDocumentSummaryResource::collection($cursor->items())->resolve($request)],
            [
                'next_cursor' => $cursor->nextCursor()?->encode(),
                'prev_cursor' => $cursor->previousCursor()?->encode(),
                'page_size' => $limit,
            ]
        );
    }

    public function show(Request $request, LegalDocument $document): JsonResponse
    {
        abort_unless($document->status === 'published', 404);

        $document->load(['category', 'attachments.file']);

        return ApiResponse::success(
            (new LegalDocumentResource($document))->resolve($request)
        );
    }
}
```

Note: `LegalCategory` uses `{category}` route-model binding by `slug` — bind explicitly in the route (Step 4). `documents()` relation on `LegalCategory` must exist; if not, add `public function documents(): HasMany` to the model.

- [ ] **Step 4: Add routes to `web/routes/tenant-api.php`**

Inside the same authenticated tenant API group that holds the other `module:` groups (next to `module:professionals`), add:
```php
        // Compliance & Regulation — gated by module
        Route::middleware('module:legal_documents')->group(function (): void {
            Route::get('legal/categories', [\App\Http\Controllers\Api\V1\Legal\LegalController::class, 'categories']);
            Route::get('legal/categories/{category:slug}/documents', [\App\Http\Controllers\Api\V1\Legal\LegalController::class, 'documents']);
            Route::get('legal/documents/{document:slug}', [\App\Http\Controllers\Api\V1\Legal\LegalController::class, 'show']);
        });
```

- [ ] **Step 5: Update `ApiEndpointDescriptionsSeeder.php`**

Add three entries for the new endpoints, following the existing array shape in `web/database/seeders/ApiEndpointDescriptionsSeeder.php` (read the file, copy the structure used by e.g. the professionals endpoints — method, path, group/module, description).

- [ ] **Step 6: Run test to verify it passes**

Run: `cd web && php artisan test --filter=LegalApiTest`
Expected: PASS (4 tests).

- [ ] **Step 7: Commit**

```bash
cd web
[ "$(git branch --show-current)" = "feature/compliance-regulation-module" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Http/Controllers/Api/V1/Legal/ routes/tenant-api.php database/seeders/ApiEndpointDescriptionsSeeder.php database/factories/LegalCategoryFactory.php database/factories/LegalDocumentFactory.php tests/Feature/Api/V1/LegalApiTest.php
git commit -m "feat(legal): add API V1 endpoints for categories and documents"
```

---

## Task 4: Public tenant web pages (web)

**Files:**
- Create: `web/app/Http/Controllers/Web/PublicLegalController.php`
- Create: `web/app/Http/Controllers/Web/PublicLegalShowController.php`
- Create: `web/resources/views/public/legal/index.blade.php`
- Create: `web/resources/views/public/legal/show.blade.php`
- Modify: `web/routes/tenant-web.php`
- Modify: the public nav + footer Blade components (conditional link)
- Test: `web/tests/Feature/Web/LegalPublicAccessTest.php`

- [ ] **Step 1: Write the failing test**

Create `web/tests/Feature/Web/LegalPublicAccessTest.php`. Mirror the tenant/public-web setup of an existing public-web test (find one under `tests/Feature/Web/` — e.g. a `PublicNews*`/`PublicDownloads*` test — copy its tenant boot + module-toggle helpers):
```php
<?php

namespace Tests\Feature\Web;

use App\Models\LegalCategory;
use App\Models\LegalDocument;
// + reference test's setup imports

class LegalPublicAccessTest extends /* same base as reference public-web test */
{
    public function test_index_returns_200_when_module_enabled(): void
    {
        // enable 'legal_documents' module for the tenant
        $this->get('/legal')->assertOk();
    }

    public function test_index_returns_404_when_module_disabled(): void
    {
        // ensure 'legal_documents' module is disabled
        $this->get('/legal')->assertNotFound();
    }

    public function test_published_document_is_viewable_and_draft_is_404(): void
    {
        // enable module
        $cat = LegalCategory::factory()->create();
        $published = LegalDocument::factory()->for($cat, 'category')
            ->create(['status' => 'published', 'published_at' => now()]);
        $draft = LegalDocument::factory()->for($cat, 'category')->create(['status' => 'draft']);

        $this->get("/legal/{$published->slug}")->assertOk()->assertSee($published->title_en);
        $this->get("/legal/{$draft->slug}")->assertNotFound();
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `cd web && php artisan test --filter=LegalPublicAccessTest`
Expected: FAIL (routes not defined).

- [ ] **Step 3: Create `PublicLegalController.php`**

```php
<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LegalCategory;
use Illuminate\Contracts\View\View;

class PublicLegalController extends Controller
{
    public function __invoke(): View
    {
        $categories = LegalCategory::query()
            ->where('is_active', true)
            ->with(['documents' => fn ($q) => $q->published()->orderByDesc('published_at')])
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get()
            ->filter(fn ($c) => $c->documents->isNotEmpty())
            ->values();

        return view('public.legal.index', ['categories' => $categories]);
    }
}
```

- [ ] **Step 4: Create `PublicLegalShowController.php`**

```php
<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LegalDocument;
use Illuminate\Contracts\View\View;

class PublicLegalShowController extends Controller
{
    public function __invoke(LegalDocument $document): View
    {
        abort_unless($document->status === 'published', 404);

        $document->load(['category', 'attachments.file']);

        return view('public.legal.show', ['document' => $document]);
    }
}
```

- [ ] **Step 5: Add routes to `web/routes/tenant-web.php`**

In the public (non-admin) route group, near the `public.news` routes (~line 101), add:
```php
    Route::middleware('module:legal_documents')->group(function (): void {
        Route::get('/legal', \App\Http\Controllers\Web\PublicLegalController::class)->name('public.legal');
        Route::get('/legal/{document:slug}', \App\Http\Controllers\Web\PublicLegalShowController::class)->name('public.legal.show');
    });
```
Add the two `use` imports at the top of the file alongside the other `PublicNews*` imports (or use the fully-qualified names as shown).

- [ ] **Step 6: Create `web/resources/views/public/legal/index.blade.php`**

Mirror `web/resources/views/public/news/index.blade.php` structure (`@extends('layouts.public')`, hero section, content section). Render: hero using `__('legal.public.index.heading')` / `subheading` / `pill`; then for each `$categories` item a section with the category name (locale-aware: `app()->getLocale() === 'ne' ? $category->name_ne : $category->name_en`) and a list of its `$category->documents`, each linking to `route('public.legal.show', $document->slug)` showing the locale-aware title. Show the `empty_title`/`empty_body` block when `$categories` is empty.

- [ ] **Step 7: Create `web/resources/views/public/legal/show.blade.php`**

Mirror `web/resources/views/public/news/show.blade.php`. Render: breadcrumb back to `route('public.legal')`; locale-aware title; an "Effective from" line using `__('legal.public.show.effective_from', ['date' => $document->effective_from?->format('M d, Y')])` shown only when `effective_from` is set; the sanitized body via `{!! app()->getLocale() === 'ne' ? $document->body_ne : $document->body_en !!}`; then an "Attached documents" section (`__('legal.public.show.attachments')`) iterating `$document->attachments` — each rendered as:
```blade
<embed src="{{ $attachment->file->url }}" type="application/pdf" width="100%" height="800">
<a href="{{ $attachment->file->url }}" download>{{ __('legal.public.show.download') }}</a>
```
(Confirm the `File` URL accessor name during implementation.)

- [ ] **Step 8: Add conditional nav + footer links**

Find the public-site nav and footer Blade components (search `resources/views` for where other module-gated public links like News/Downloads are rendered — they use a tenant module-enabled check). Add a "Compliance & Regulation" link to `route('public.legal')` using `__('legal.nav_label')`, wrapped in the same module-enabled conditional those siblings use for `legal_documents`. Do not invent a new conditional helper — reuse the existing one.

- [ ] **Step 9: Run test to verify it passes**

Run: `cd web && php artisan test --filter=LegalPublicAccessTest`
Expected: PASS (3 tests).

- [ ] **Step 10: Run the full legal suite + commit**

Run: `cd web && php artisan test --filter=Legal`
Expected: PASS (all Legal* tests).

```bash
cd web
[ "$(git branch --show-current)" = "feature/compliance-regulation-module" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Http/Controllers/Web/PublicLegalController.php app/Http/Controllers/Web/PublicLegalShowController.php resources/views/public/legal/ routes/tenant-web.php resources/views tests/Feature/Web/LegalPublicAccessTest.php
git commit -m "feat(legal): add public tenant web pages for Compliance & Regulation"
```
(Stage the specific nav/footer component files actually edited in Step 8 — list them explicitly, not the whole `resources/views` tree.)

---

## Task 5: NCDA mobile — branch, dependency, models

**Files (repo `fewaoms_clients_apps/ncda`):**
- Modify: `pubspec.yaml`
- Create: `lib/features/legal/models/legal_category.dart`
- Create: `lib/features/legal/models/legal_document.dart`
- Create: `lib/features/legal/models/legal_attachment.dart`

- [ ] **Step 1: Create the feature branch**

```bash
cd fewaoms_clients_apps/ncda
git switch main && git switch -c feature/compliance-regulation
[ "$(git branch --show-current)" = "feature/compliance-regulation" ] || { echo "ABORT"; exit 1; }
```

- [ ] **Step 2: Add `flutter_widget_from_html_core` to `pubspec.yaml`**

Under `dependencies:` add `flutter_widget_from_html_core: ^0.16.0` (use the latest 0.16.x resolvable; `pdfx` and `url_launcher` already present). Run `flutter pub get`.

- [ ] **Step 3: Create `lib/features/legal/models/legal_attachment.dart`**

```dart
import 'package:equatable/equatable.dart';

class LegalAttachment extends Equatable {
  const LegalAttachment({
    required this.id,
    required this.name,
    required this.url,
    required this.sizeBytes,
    required this.mimeType,
    this.captionEn,
    this.captionNe,
  });

  factory LegalAttachment.fromJson(Map<String, dynamic> json) {
    return LegalAttachment(
      id: json['id'] as int? ?? 0,
      name: json['name'] as String? ?? '',
      url: json['url'] as String? ?? '',
      sizeBytes: json['size_bytes'] as int? ?? 0,
      mimeType: json['mime_type'] as String? ?? '',
      captionEn: json['caption_en'] as String?,
      captionNe: json['caption_ne'] as String?,
    );
  }

  final int id;
  final String name;
  final String url;
  final int sizeBytes;
  final String mimeType;
  final String? captionEn;
  final String? captionNe;

  bool get isPdf => mimeType.contains('pdf');

  @override
  List<Object?> get props => [id, name, url, sizeBytes, mimeType, captionEn, captionNe];
}
```

- [ ] **Step 4: Create `lib/features/legal/models/legal_category.dart`**

```dart
import 'package:equatable/equatable.dart';

class LegalCategory extends Equatable {
  const LegalCategory({
    required this.id,
    required this.slug,
    required this.nameEn,
    required this.nameNe,
    required this.publishedDocumentCount,
  });

  factory LegalCategory.fromJson(Map<String, dynamic> json) {
    return LegalCategory(
      id: json['id'] as int? ?? 0,
      slug: json['slug'] as String? ?? '',
      nameEn: json['name_en'] as String? ?? '',
      nameNe: json['name_ne'] as String? ?? '',
      publishedDocumentCount: json['published_document_count'] as int? ?? 0,
    );
  }

  final int id;
  final String slug;
  final String nameEn;
  final String nameNe;
  final int publishedDocumentCount;

  String displayName(String locale) => locale == 'ne' && nameNe.isNotEmpty ? nameNe : nameEn;

  @override
  List<Object?> get props => [id, slug, nameEn, nameNe, publishedDocumentCount];
}
```

- [ ] **Step 5: Create `lib/features/legal/models/legal_document.dart`**

```dart
import 'package:app/features/legal/models/legal_attachment.dart';
import 'package:equatable/equatable.dart';

class LegalDocument extends Equatable {
  const LegalDocument({
    required this.id,
    required this.slug,
    required this.titleEn,
    required this.titleNe,
    required this.bodyEn,
    required this.bodyNe,
    required this.effectiveFrom,
    required this.publishedAt,
    required this.hasAttachments,
    required this.attachments,
    this.categoryNameEn,
    this.categoryNameNe,
  });

  factory LegalDocument.fromJson(Map<String, dynamic> json) {
    final category = json['category'] as Map<String, dynamic>?;
    final rawAttachments = json['attachments'];
    return LegalDocument(
      id: json['id'] as int? ?? 0,
      slug: json['slug'] as String? ?? '',
      titleEn: json['title_en'] as String? ?? '',
      titleNe: json['title_ne'] as String? ?? '',
      bodyEn: json['body_en'] as String?,
      bodyNe: json['body_ne'] as String?,
      effectiveFrom: DateTime.tryParse(json['effective_from'] as String? ?? ''),
      publishedAt: DateTime.tryParse(json['published_at'] as String? ?? ''),
      hasAttachments: json['has_attachments'] as bool? ?? (rawAttachments is List && rawAttachments.isNotEmpty),
      attachments: rawAttachments is List
          ? rawAttachments
              .whereType<Map<String, dynamic>>()
              .map(LegalAttachment.fromJson)
              .toList(growable: false)
          : const <LegalAttachment>[],
      categoryNameEn: category?['name_en'] as String?,
      categoryNameNe: category?['name_ne'] as String?,
    );
  }

  final int id;
  final String slug;
  final String titleEn;
  final String titleNe;
  final String? bodyEn;
  final String? bodyNe;
  final DateTime? effectiveFrom;
  final DateTime? publishedAt;
  final bool hasAttachments;
  final List<LegalAttachment> attachments;
  final String? categoryNameEn;
  final String? categoryNameNe;

  String displayTitle(String locale) => locale == 'ne' && titleNe.isNotEmpty ? titleNe : titleEn;

  String? displayBody(String locale) {
    if (locale == 'ne' && (bodyNe?.isNotEmpty ?? false)) return bodyNe;
    return bodyEn;
  }

  @override
  List<Object?> get props => [id, slug, titleEn, titleNe, bodyEn, bodyNe, effectiveFrom, publishedAt, hasAttachments, attachments];
}
```

- [ ] **Step 6: Commit**

```bash
cd fewaoms_clients_apps/ncda
[ "$(git branch --show-current)" = "feature/compliance-regulation" ] || { echo "ABORT"; exit 1; }
git add pubspec.yaml pubspec.lock lib/features/legal/models/
git commit -m "feat(legal): add models and html-render dependency"
```

---

## Task 6: NCDA mobile — repository + tests

**Files:**
- Create: `lib/features/legal/data/legal_repository.dart`
- Create: `lib/features/legal/legal.dart` (barrel)
- Test: `test/features/legal/data/legal_repository_test.dart`

- [ ] **Step 1: Write the failing test**

Find an existing repository test under `test/features/downloads/` (or similar) to copy its `ApiClient` mocking approach. Create `test/features/legal/data/legal_repository_test.dart` covering: `listCategories` parses `data.items` into `LegalCategory`; `listDocuments` parses a `CursorPage<LegalDocument>`; `fetchDocument` parses a single `LegalDocument` with attachments; an `ApiFailure` from the client propagates.

- [ ] **Step 2: Run test to verify it fails**

Run: `cd fewaoms_clients_apps/ncda && flutter test test/features/legal/data/legal_repository_test.dart`
Expected: FAIL (repository not defined).

- [ ] **Step 3: Create `lib/features/legal/data/legal_repository.dart`**

```dart
import 'package:app/core/api/api_client.dart';
import 'package:app/core/api/cursor_page.dart';
import 'package:app/features/legal/models/legal_category.dart';
import 'package:app/features/legal/models/legal_document.dart';

abstract class LegalRepository {
  Future<List<LegalCategory>> listCategories({String? locale});

  Future<CursorPage<LegalDocument>> listDocuments({
    required String categorySlug,
    String? cursor,
    int pageSize,
    String? locale,
  });

  Future<LegalDocument> fetchDocument({required String slug, String? locale});
}

class HttpLegalRepository implements LegalRepository {
  HttpLegalRepository({required ApiClient apiClient}) : _apiClient = apiClient;

  final ApiClient _apiClient;

  @override
  Future<List<LegalCategory>> listCategories({String? locale}) async {
    final response = await _apiClient.get<Map<String, dynamic>>(
      '/api/v1/legal/categories',
      queryParameters: {if (locale != null) 'lang': locale},
      parser: parseJsonMap,
    );
    final items = response.data['items'];
    if (items is List) {
      return items
          .whereType<Map<String, dynamic>>()
          .map(LegalCategory.fromJson)
          .toList(growable: false);
    }
    return const <LegalCategory>[];
  }

  @override
  Future<CursorPage<LegalDocument>> listDocuments({
    required String categorySlug,
    String? cursor,
    int pageSize = 20,
    String? locale,
  }) async {
    final response = await _apiClient.get<Map<String, dynamic>>(
      '/api/v1/legal/categories/$categorySlug/documents',
      queryParameters: {
        'page_size': pageSize,
        if (cursor != null) 'cursor': cursor,
        if (locale != null) 'lang': locale,
      },
      parser: parseJsonMap,
    );
    return parseCursorPage<LegalDocument>(
      data: response.data,
      meta: response.meta,
      buildItem: LegalDocument.fromJson,
    );
  }

  @override
  Future<LegalDocument> fetchDocument({required String slug, String? locale}) async {
    final response = await _apiClient.get<Map<String, dynamic>>(
      '/api/v1/legal/documents/$slug',
      queryParameters: {if (locale != null) 'lang': locale},
      parser: parseJsonMap,
    );
    return LegalDocument.fromJson(response.data);
  }
}
```

Note: confirm `ApiClient.get` / `parseJsonMap` / `parseCursorPage` signatures against `lib/features/downloads/data/downloads_repository.dart` while implementing — they must match exactly.

- [ ] **Step 4: Create the barrel `lib/features/legal/legal.dart`**

```dart
export 'data/legal_repository.dart';
export 'models/legal_attachment.dart';
export 'models/legal_category.dart';
export 'models/legal_document.dart';
export 'view/legal_categories_page.dart';
```

- [ ] **Step 5: Run test to verify it passes**

Run: `cd fewaoms_clients_apps/ncda && flutter test test/features/legal/data/legal_repository_test.dart`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
cd fewaoms_clients_apps/ncda
[ "$(git branch --show-current)" = "feature/compliance-regulation" ] || { echo "ABORT"; exit 1; }
git add lib/features/legal/data/ lib/features/legal/legal.dart test/features/legal/data/
git commit -m "feat(legal): add mobile repository"
```

---

## Task 7: NCDA mobile — cubits + tests

**Files:**
- Create: `lib/features/legal/bloc/legal_categories_cubit.dart` (+ `legal_categories_state.dart`)
- Create: `lib/features/legal/bloc/legal_documents_cubit.dart` (+ `legal_documents_state.dart`)
- Create: `lib/features/legal/bloc/legal_document_detail_cubit.dart` (+ `legal_document_detail_state.dart`)
- Test: `test/features/legal/bloc/legal_categories_cubit_test.dart`, `legal_documents_cubit_test.dart`, `legal_document_detail_cubit_test.dart`

- [ ] **Step 1: Write the failing tests**

Create the three cubit test files. Mirror `test/features/downloads/` cubit tests (use `bloc_test` if the downloads tests do; otherwise plain async). Cover:
- categories: `initialize` → loading → ready with items / empty / failure.
- documents: `initialize` first page; `loadMore` appends with cursor; `loadMore` no-op when `hasReachedEnd`; failure path.
- detail: `load(slug)` → ready with document; failure path.

- [ ] **Step 2: Run tests to verify they fail**

Run: `cd fewaoms_clients_apps/ncda && flutter test test/features/legal/bloc/`
Expected: FAIL (cubits not defined).

- [ ] **Step 3: Create `legal_categories_cubit.dart` + state**

`legal_categories_cubit.dart`:
```dart
import 'package:app/core/api/api_failure.dart';
import 'package:app/features/legal/data/legal_repository.dart';
import 'package:app/features/legal/models/legal_category.dart';
import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

part 'legal_categories_state.dart';

class LegalCategoriesCubit extends Cubit<LegalCategoriesState> {
  LegalCategoriesCubit({required LegalRepository repository})
    : _repository = repository,
      super(const LegalCategoriesState());

  final LegalRepository _repository;

  Future<void> initialize(String locale) async {
    emit(state.copyWith(status: LegalCategoriesStatus.loading, locale: locale, clearFailure: true));
    await _load();
  }

  Future<void> setLocale(String locale) async {
    if (state.locale == locale) return;
    await initialize(locale);
  }

  Future<void> retry() async {
    if (state.locale == null) return;
    emit(state.copyWith(status: LegalCategoriesStatus.loading, clearFailure: true));
    await _load();
  }

  Future<void> _load() async {
    try {
      final items = await _repository.listCategories(locale: state.locale);
      emit(state.copyWith(
        status: items.isEmpty ? LegalCategoriesStatus.empty : LegalCategoriesStatus.ready,
        items: items,
        clearFailure: true,
      ));
    } on ApiFailure catch (failure) {
      emit(state.copyWith(status: LegalCategoriesStatus.failure, failure: failure));
    }
  }
}
```
`legal_categories_state.dart`:
```dart
part of 'legal_categories_cubit.dart';

enum LegalCategoriesStatus { initial, loading, ready, empty, failure }

class LegalCategoriesState extends Equatable {
  const LegalCategoriesState({
    this.status = LegalCategoriesStatus.initial,
    this.items = const [],
    this.locale,
    this.failure,
  });

  final LegalCategoriesStatus status;
  final List<LegalCategory> items;
  final String? locale;
  final ApiFailure? failure;

  LegalCategoriesState copyWith({
    LegalCategoriesStatus? status,
    List<LegalCategory>? items,
    String? locale,
    ApiFailure? failure,
    bool clearFailure = false,
  }) {
    return LegalCategoriesState(
      status: status ?? this.status,
      items: items ?? this.items,
      locale: locale ?? this.locale,
      failure: clearFailure ? null : failure ?? this.failure,
    );
  }

  @override
  List<Object?> get props => [status, items, locale, failure];
}
```

- [ ] **Step 4: Create `legal_documents_cubit.dart` + state**

Model this on `DownloadsCubit`/`DownloadsState` (cursor pagination, `loadMore`, `isLoadingMore`, `hasReachedEnd`, `_unset` sentinel for `nextCursor`). The cubit takes `{required LegalRepository repository, required String categorySlug}`; `initialize(locale)` loads the first page via `repository.listDocuments(categorySlug: categorySlug, ...)`; `loadMore()` appends; `setLocale` re-initializes. State holds `List<LegalDocument> items`, `String? nextCursor`, `String? locale`, `ApiFailure? failure`, `bool isLoadingMore`, `bool hasReachedEnd`, and a `LegalDocumentsStatus` enum `{initial, loading, ready, empty, failure}`. Copy the `DownloadsState` `copyWith` sentinel pattern verbatim for `nextCursor`.

- [ ] **Step 5: Create `legal_document_detail_cubit.dart` + state**

```dart
import 'package:app/core/api/api_failure.dart';
import 'package:app/features/legal/data/legal_repository.dart';
import 'package:app/features/legal/models/legal_document.dart';
import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

part 'legal_document_detail_state.dart';

class LegalDocumentDetailCubit extends Cubit<LegalDocumentDetailState> {
  LegalDocumentDetailCubit({required LegalRepository repository})
    : _repository = repository,
      super(const LegalDocumentDetailState());

  final LegalRepository _repository;

  Future<void> load(String slug, String locale) async {
    emit(state.copyWith(status: LegalDocumentDetailStatus.loading, clearFailure: true));
    try {
      final document = await _repository.fetchDocument(slug: slug, locale: locale);
      emit(state.copyWith(status: LegalDocumentDetailStatus.ready, document: document, clearFailure: true));
    } on ApiFailure catch (failure) {
      emit(state.copyWith(status: LegalDocumentDetailStatus.failure, failure: failure));
    }
  }
}
```
`legal_document_detail_state.dart`:
```dart
part of 'legal_document_detail_cubit.dart';

enum LegalDocumentDetailStatus { initial, loading, ready, failure }

class LegalDocumentDetailState extends Equatable {
  const LegalDocumentDetailState({
    this.status = LegalDocumentDetailStatus.initial,
    this.document,
    this.failure,
  });

  final LegalDocumentDetailStatus status;
  final LegalDocument? document;
  final ApiFailure? failure;

  LegalDocumentDetailState copyWith({
    LegalDocumentDetailStatus? status,
    LegalDocument? document,
    ApiFailure? failure,
    bool clearFailure = false,
  }) {
    return LegalDocumentDetailState(
      status: status ?? this.status,
      document: document ?? this.document,
      failure: clearFailure ? null : failure ?? this.failure,
    );
  }

  @override
  List<Object?> get props => [status, document, failure];
}
```

- [ ] **Step 6: Run tests to verify they pass**

Run: `cd fewaoms_clients_apps/ncda && flutter test test/features/legal/bloc/`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
cd fewaoms_clients_apps/ncda
[ "$(git branch --show-current)" = "feature/compliance-regulation" ] || { echo "ABORT"; exit 1; }
git add lib/features/legal/bloc/ test/features/legal/bloc/
git commit -m "feat(legal): add mobile cubits for categories, documents, detail"
```

---

## Task 8: NCDA mobile — views

**Files:**
- Create: `lib/features/legal/view/legal_categories_page.dart`
- Create: `lib/features/legal/view/legal_documents_page.dart`
- Create: `lib/features/legal/view/legal_document_detail_page.dart`
- Test: `test/features/legal/view/legal_categories_page_test.dart`, `legal_document_detail_page_test.dart`

- [ ] **Step 1: Write the failing widget tests**

Mirror `test/features/downloads/` widget tests. Cover: categories page renders a list and tapping an item navigates to the documents page; detail page renders the HTML body text and an attachment card. Provide a fake `LegalRepository` and wrap with the needed `RepositoryProvider`/`LocaleBloc` providers (copy the harness from the downloads widget test).

- [ ] **Step 2: Run tests to verify they fail**

Run: `cd fewaoms_clients_apps/ncda && flutter test test/features/legal/view/`
Expected: FAIL.

- [ ] **Step 3: Create `legal_categories_page.dart`**

Mirror `lib/features/downloads/view/downloads_page.dart`: `StatelessWidget` with a `static Route<void> route()`; in `build`, `context.read<LegalRepository>()` + `context.read<LocaleBloc>()` locale; wrap a `_LegalCategoriesBody` in `BlocProvider(create: (_) => LegalCategoriesCubit(repository: repository)..initialize(locale))` + a `BlocListener<LocaleBloc, LocaleState>` calling `setLocale`. Body renders states: loading spinner, failure (retry), empty, ready (list of category tiles showing `category.displayName(locale)` + `publishedDocumentCount`; tap → `Navigator.push(LegalDocumentsPage.route(category: category))`). Use `AppTopBar.standard` for the scaffold like `DownloadsPage`.

- [ ] **Step 4: Create `legal_documents_page.dart`**

Same shape; `route({required LegalCategory category})`; builds `LegalDocumentsCubit(repository: repository, categorySlug: category.slug)..initialize(locale)`. Body renders the paginated document list (scroll-to-end triggers `loadMore`, like `DownloadsPage`'s scroll handling); each row shows `document.displayTitle(locale)` and, if `effectiveFrom != null`, the effective date; tap → `Navigator.push(LegalDocumentDetailPage.route(slug: document.slug))`. AppBar title = `category.displayName(locale)`.

- [ ] **Step 5: Create `legal_document_detail_page.dart`**

`route({required String slug})`; builds `LegalDocumentDetailCubit(repository: repository)..load(slug, locale)`. Ready state renders: title (`displayTitle`), the effective-from line if set, the HTML body via `HtmlWidget(document.displayBody(locale) ?? '')` from `package:flutter_widget_from_html_core/flutter_widget_from_html_core.dart`, then an attachments section — one card per `LegalAttachment`: filename/caption, and for PDFs an "Open" action via `url_launcher` (`launchUrl(Uri.parse(attachment.url), mode: LaunchMode.externalApplication)`). Optionally render an inline `pdfx` preview of the first page; if `pdfx` integration is non-trivial in a list, the "Open externally" button alone is acceptable for this task.

- [ ] **Step 6: Run tests to verify they pass**

Run: `cd fewaoms_clients_apps/ncda && flutter test test/features/legal/`
Expected: PASS (all legal tests).

- [ ] **Step 7: Commit**

```bash
cd fewaoms_clients_apps/ncda
[ "$(git branch --show-current)" = "feature/compliance-regulation" ] || { echo "ABORT"; exit 1; }
git add lib/features/legal/view/ test/features/legal/view/
git commit -m "feat(legal): add mobile pages for categories, documents, detail"
```

---

## Task 9: NCDA mobile — wiring (DI, navigation, l10n)

**Files:**
- Modify: `lib/app/view/app.dart`
- Modify: `lib/main_development.dart`, `lib/main_staging.dart`, `lib/main_production.dart`
- Modify: `lib/features/resources/view/resources_page.dart`
- Modify: `lib/l10n/arb/app_en.arb`, `lib/l10n/arb/app_ne.arb`

- [ ] **Step 1: Register the repository in `app.dart`**

In `lib/app/view/app.dart`: add a `final LegalRepository legalRepository;` field next to `downloadsRepository`; add it to the constructor; add `RepositoryProvider<LegalRepository>.value(value: legalRepository),` to the `MultiRepositoryProvider` providers list (next to the `DownloadsRepository` provider). Import `package:app/features/legal/legal.dart`.

- [ ] **Step 2: Construct the repository in the three `main_*.dart` files**

In each of `lib/main_development.dart`, `lib/main_staging.dart`, `lib/main_production.dart`: after the `downloadsRepository` line add `final legalRepository = HttpLegalRepository(apiClient: apiClient);` and pass `legalRepository: legalRepository,` into the `App(...)` constructor call (next to `downloadsRepository:`). Add the import if the file uses explicit imports.

- [ ] **Step 3: Add l10n strings**

In `lib/l10n/arb/app_en.arb` add: `"legalTitle": "Compliance & Regulation"`, plus any other keys the views reference (`legalEmptyTitle`, `legalEmptyBody`, `legalAttachmentsTitle`, `legalOpenAttachment`, `legalEffectiveFrom`, `legalRetry`). In `lib/l10n/arb/app_ne.arb` add the Nepali equivalents (mirror the Nepali strings from `web/lang/ne/legal.php`). Keep each key's `@key` metadata block consistent with neighboring entries. Then regenerate: `flutter gen-l10n` (or `flutter pub get` if gen runs automatically).

- [ ] **Step 4: Add the Resources page entry**

In `lib/features/resources/view/resources_page.dart`: import `package:app/features/legal/legal.dart`; add a `_ResourceTarget` to the `tiles` list:
```dart
      _ResourceTarget(
        icon: Icons.gavel_rounded,
        label: l10n.legalTitle,
        builder: (_) => const LegalCategoriesPage(),
      ),
```

- [ ] **Step 5: Run analyzer + full test suite**

Run: `cd fewaoms_clients_apps/ncda && flutter analyze && flutter test`
Expected: analyzer clean (no new issues from this feature); all tests pass.

- [ ] **Step 6: Commit**

```bash
cd fewaoms_clients_apps/ncda
[ "$(git branch --show-current)" = "feature/compliance-regulation" ] || { echo "ABORT"; exit 1; }
git add lib/app/view/app.dart lib/main_development.dart lib/main_staging.dart lib/main_production.dart lib/features/resources/view/resources_page.dart lib/l10n/
git commit -m "feat(legal): wire Compliance & Regulation into app DI, nav, l10n"
```

---

## Task 10: Verify, build, push

- [ ] **Step 1: Web — full module test pass**

Run: `cd web && php artisan test --filter=Legal`
Expected: all Legal* feature tests PASS. Also run a broader sweep to confirm nothing else broke: `php artisan test --filter=Module` and the API tester seeder is consistent.

- [ ] **Step 2: Mobile — build check**

Run: `cd fewaoms_clients_apps/ncda && flutter analyze && flutter test`
Expected: clean. (A full `flutter build apk --debug` is optional but recommended to confirm the new dependency resolves on the build toolchain.)

- [ ] **Step 3: Push web branch**

```bash
cd web
[ "$(git branch --show-current)" = "feature/compliance-regulation-module" ] || { echo "ABORT"; exit 1; }
git push -u origin feature/compliance-regulation-module
```

- [ ] **Step 4: Push mobile branch**

```bash
cd fewaoms_clients_apps/ncda
[ "$(git branch --show-current)" = "feature/compliance-regulation" ] || { echo "ABORT"; exit 1; }
git push -u origin feature/compliance-regulation
```

- [ ] **Step 5: Report**

Summarize: branches pushed, test counts, and the manual smoke checklist from the spec (§8.3) for the user to run. Do NOT merge to `main` or `production` — leave that to the user.

---

## Self-review notes

- **Spec coverage:** Spec §4 → Task 1; §5 (API) → Tasks 2–3; §6 (public web) → Task 4; §7 (mobile) → Tasks 5–9; §8 (testing) → tests embedded per task + Task 10. All covered.
- **Isolation:** Module stays `default_install => false`; all route/nav/DI changes are additive and module-gated. Existing tenants and other modules unaffected — satisfies the user's deploy-safety requirement.
- **Deferred verification points** (flagged inline for the executor to confirm against real code, not guesses): `File` model URL/size/mime accessor names; `LegalCategory::documents()` relation existence; `ApiClient`/`parseCursorPage` signatures; reference test base classes for tenant API + public web tests; whether legal factories already exist.
