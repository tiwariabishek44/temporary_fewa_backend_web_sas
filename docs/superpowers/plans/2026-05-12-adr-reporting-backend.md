# ADR Reporting — Backend Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the Laravel backend (REST API + admin Livewire panel) for the ADR Reporting module per [the design spec](../specs/2026-05-12-adr-reporting-design.md), so NCDA pharmacy members can submit Adverse Drug Reaction reports from mobile and admin can review/feedback/export them.

**Architecture:** Tenant-scoped module gated by `module:adr_reporting` middleware. Five new tables in tenant DB (one extension to members + four ADR-owned). REST endpoints under `/api/v1/adr/*` using existing `ApiResponse` envelope. Admin pages as Livewire components under `/admin/adr/*` with permission gating. All ADR ops route through service layer (`App\Services\Adr\*`). Tracking IDs generated race-safe via dedicated counter table.

**Tech Stack:** Laravel 12, Livewire 3, Sanctum (API auth), MySQL (tenant DBs), PHPUnit, stancl/tenancy.

**Companion plan:** Mobile (Flutter NCDA app) — to be authored after Phase 2 lands. Until then the Flutter team builds against fixtures derived from the spec's "Sample payloads for mobile mocks" section.

**Deferred to v1.1 (out of this plan's scope):**
- Admin Settings tab `/admin/settings/adr` for default feedback templates (canned responses). Admins can type feedback messages directly in v1; templates are a UX enhancement.
- Admin "edit on behalf" endpoint for typo corrections (spec mentions as "deferred unless needed").
- The duplicated `resolveMember()` helper across 4 API controllers can be extracted into `App\Http\Controllers\Api\V1\Adr\Concerns\ResolvesAuthenticatedMember` after Phase 4 lands.

---

## File structure (new files only)

```
app/Models/
├── AdrReport.php
├── AdrReportAttachment.php
├── AdrReportFeedback.php
├── AdrReportCounter.php
└── PharmacyDdaInfo.php

app/Http/Controllers/Api/V1/Adr/
├── AdrMetaController.php
├── AdrEligibilityController.php
├── AdrReportController.php           # POST submit, GET list, GET show
├── AdrAttachmentController.php       # GET signed URL
└── AdrFeedbackController.php         # POST .../feedback/read

app/Http/Requests/Api/V1/Adr/
└── SubmitAdrReportRequest.php

app/Http/Resources/Api/V1/Adr/
├── AdrReportResource.php
└── AdrReportSummaryResource.php

app/Livewire/Admin/Adr/
├── ReportListPage.php
├── ReportDetailPage.php
└── ReportExportPage.php

app/Services/Adr/
├── AdrReportService.php              # submit, transition, snapshot
├── AdrFeedbackService.php            # send + notify
├── AdrExportService.php              # CSV builder
└── PharmacyEligibilityService.php

app/Support/Adr/
└── TrackingId.php                    # ADR-{YYYY}-{NNNNNN} race-safe generator

app/Notifications/Adr/
├── AdrFeedbackReceived.php
└── AdrReportClosed.php

config/adr.php                         # NEW: enums + attachment limits

database/migrations/tenant/
├── 2026_05_12_130000_create_sector_pharma_dda_info_table.php
├── 2026_05_12_130100_create_adr_report_counters_table.php
├── 2026_05_12_130200_create_adr_reports_table.php
├── 2026_05_12_130300_create_adr_report_attachments_table.php
└── 2026_05_12_130400_create_adr_report_feedback_table.php

database/factories/
├── AdrReportFactory.php
├── AdrReportAttachmentFactory.php
├── AdrReportFeedbackFactory.php
└── PharmacyDdaInfoFactory.php

database/seeders/
└── AdrPermissionsSeeder.php

resources/views/livewire/admin/adr/
├── report-list-page.blade.php
├── report-detail-page.blade.php
└── report-export-page.blade.php

tests/Feature/Api/V1/Adr/
├── MetaTest.php
├── EligibilityTest.php
├── SubmitReportTest.php
├── ListReportsTest.php
├── ShowReportTest.php
├── AttachmentTest.php
└── FeedbackReadTest.php

tests/Feature/Admin/Adr/
├── ReportListPageTest.php
├── ReportDetailPageTest.php
└── ReportExportPageTest.php

tests/Feature/Adr/
└── ModuleGatingTest.php

tests/Unit/Services/Adr/
├── AdrReportServiceTest.php
├── AdrFeedbackServiceTest.php
└── PharmacyEligibilityServiceTest.php

tests/Unit/Support/Adr/
└── TrackingIdTest.php
```

**Files modified:**
- `config/modules.php` — register `adr_reporting`
- `database/seeders/ApiEndpointDescriptionsSeeder.php` — add 7 endpoints (mandatory per project rule)
- `routes/tenant-api.php` — register 7 API routes
- `routes/tenant-web.php` — register 3 admin routes
- `resources/views/admin/_layouts/sidebar.blade.php` (or wherever sidebar lives — verify in Task B26) — add nav entry

---

# PHASE 1 — Foundation

Goal: tables exist, models exist, module is registered, tracking ID generator works.

## Task B1: Module registry entry

**Files:**
- Modify: `config/modules.php` (append a new array entry under "Documents" category)

- [ ] **Step 1: Add `adr_reporting` to module registry**

In `config/modules.php`, after the `legal_documents` entry under the Documents category, add:

```php
    'adr_reporting' => [
        'name' => 'ADR Reporting',
        'description' => 'Adverse Drug Reaction reporting for pharmacies. Members submit reports via mobile; admin reviews and exports for DDA.',
        'icon' => 'shield-exclamation',
        'color' => 'red',
        'category' => 'Documents',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => null,
        'requires' => ['members'],
    ],
```

- [ ] **Step 2: Verify it shows up in superadmin module catalog**

Run: `php artisan tinker --execute="dump(app(\App\Support\Modules\ModuleRegistry::class)->all()->has('adr_reporting'))"`
Expected: `true`

- [ ] **Step 3: Commit**

```bash
git add config/modules.php
git commit -m "feat(adr): register adr_reporting module in registry"
```

---

## Task B2: `config/adr.php` with enums and limits

**Files:**
- Create: `config/adr.php`

- [ ] **Step 1: Create config file**

```php
<?php

return [

    'enums' => [
        'gender' => [
            ['value' => 'male',   'label' => 'Male'],
            ['value' => 'female', 'label' => 'Female'],
            ['value' => 'other',  'label' => 'Other'],
        ],

        'route_of_administration' => [
            ['value' => 'oral',          'label' => 'Oral'],
            ['value' => 'intravenous',   'label' => 'Intravenous (IV)'],
            ['value' => 'intramuscular', 'label' => 'Intramuscular (IM)'],
            ['value' => 'subcutaneous',  'label' => 'Subcutaneous (SC)'],
            ['value' => 'topical',       'label' => 'Topical'],
            ['value' => 'inhalation',    'label' => 'Inhalation'],
            ['value' => 'rectal',        'label' => 'Rectal'],
            ['value' => 'ophthalmic',    'label' => 'Ophthalmic'],
            ['value' => 'other',         'label' => 'Other'],
        ],

        'seriousness' => [
            ['value' => 'serious',     'label' => 'Serious'],
            ['value' => 'non_serious', 'label' => 'Non-serious'],
        ],

        'outcome' => [
            ['value' => 'recovered',              'label' => 'Recovered'],
            ['value' => 'recovering',             'label' => 'Recovering'],
            ['value' => 'not_recovered',          'label' => 'Not Recovered'],
            ['value' => 'recovered_with_sequelae','label' => 'Recovered with sequelae'],
            ['value' => 'fatal',                  'label' => 'Fatal'],
            ['value' => 'unknown',                'label' => 'Unknown'],
        ],

        'report_status' => [
            ['value' => 'submitted',    'label' => 'Submitted'],
            ['value' => 'under_review', 'label' => 'Under Review'],
            ['value' => 'reviewed',     'label' => 'Reviewed'],
        ],
    ],

    'attachments' => [
        'max_count' => 3,
        'max_size_kb' => 5120,
        'allowed_mimes' => [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
            'image/heic',
            'image/heif',
            'image/bmp',
            'application/pdf',
        ],
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'bmp', 'pdf'],
    ],

    'field_limits' => [
        'patient_initials_max' => 20,
        'patient_age_min' => 0,
        'patient_age_max' => 150,
        'patient_weight_min' => 0,
        'patient_weight_max' => 500,
        'drug_name_max' => 255,
        'drug_strength_dose_max' => 120,
        'reaction_description_max' => 5000,
        'other_medicines_max' => 2000,
        'medical_history_max' => 2000,
        'other_comments_max' => 2000,
    ],

    'storage_disk' => 'private',
    'storage_path_prefix' => 'adr/reports',
];
```

- [ ] **Step 2: Verify config loads**

Run: `php artisan tinker --execute="dump(config('adr.attachments.max_count'))"`
Expected: `3`

- [ ] **Step 3: Commit**

```bash
git add config/adr.php
git commit -m "feat(adr): add config/adr.php with enums and limits"
```

---

## Task B3: Migration — `sector_pharma_dda_info`

**Files:**
- Create: `database/migrations/tenant/2026_05_12_130000_create_sector_pharma_dda_info_table.php`

- [ ] **Step 1: Write migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sector_pharma_dda_info', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')
                ->constrained('members')
                ->cascadeOnDelete()
                ->unique();
            $table->string('dda_license_no', 64)->nullable()->index();
            $table->string('pharmacist_in_charge_name', 255)->nullable();
            $table->string('pharmacist_in_charge_phone', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sector_pharma_dda_info');
    }
};
```

- [ ] **Step 2: Run migration on a test tenant DB**

Run: `php artisan tenants:migrate --force`
Expected: migration runs successfully on all tenant DBs.

- [ ] **Step 3: Verify schema**

Run: `php artisan tinker --execute="dump(Schema::connection('tenant')->getColumnListing('sector_pharma_dda_info'))"`
Expected: array containing `id, member_id, dda_license_no, pharmacist_in_charge_name, pharmacist_in_charge_phone, created_at, updated_at`.

- [ ] **Step 4: Commit**

```bash
git add database/migrations/tenant/2026_05_12_130000_create_sector_pharma_dda_info_table.php
git commit -m "feat(adr): add sector_pharma_dda_info migration (1:1 with members)"
```

---

## Task B4: Migration — `adr_report_counters`

**Files:**
- Create: `database/migrations/tenant/2026_05_12_130100_create_adr_report_counters_table.php`

- [ ] **Step 1: Write migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('adr_report_counters', function (Blueprint $table) {
            $table->smallInteger('year')->unsigned()->primary();
            $table->unsignedInteger('last_seq')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adr_report_counters');
    }
};
```

- [ ] **Step 2: Run + verify**

Run: `php artisan tenants:migrate --force`
Then: `php artisan tinker --execute="dump(Schema::connection('tenant')->getColumnListing('adr_report_counters'))"`
Expected: `[year, last_seq, created_at, updated_at]`

- [ ] **Step 3: Commit**

```bash
git add database/migrations/tenant/2026_05_12_130100_create_adr_report_counters_table.php
git commit -m "feat(adr): add adr_report_counters table for race-safe tracking IDs"
```

---

## Task B5: Migration — `adr_reports`

**Files:**
- Create: `database/migrations/tenant/2026_05_12_130200_create_adr_reports_table.php`

- [ ] **Step 1: Write migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('adr_reports', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_id', 20)->unique();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->enum('status', ['submitted', 'under_review', 'reviewed'])->default('submitted')->index();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();

            // Patient
            $table->string('patient_initials', 20);
            $table->unsignedSmallInteger('patient_age');
            $table->enum('patient_gender', ['male', 'female', 'other']);
            $table->decimal('patient_weight_kg', 5, 2)->nullable();

            // Drug
            $table->string('drug_name', 255);
            $table->string('drug_strength_dose', 120)->nullable();
            $table->string('drug_route', 60)->nullable();
            $table->date('therapy_from')->nullable();
            $table->date('therapy_to')->nullable();

            // Reaction
            $table->text('reaction_description');
            $table->date('reaction_onset_date')->nullable();
            $table->enum('seriousness', ['serious', 'non_serious']);
            $table->string('outcome', 60)->nullable();

            // Additional
            $table->text('other_medicines')->nullable();
            $table->text('medical_history')->nullable();
            $table->text('other_comments')->nullable();

            // Snapshot at submit time (audit-friendly)
            $table->string('pharmacy_name_snapshot', 255);
            $table->string('dda_license_snapshot', 64)->nullable();

            $table->timestamps();

            $table->index(['member_id', 'status', 'submitted_at']);
            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adr_reports');
    }
};
```

- [ ] **Step 2: Run + verify**

Run: `php artisan tenants:migrate --force`
Verify tracking_id column is unique: `php artisan tinker --execute="dump(\DB::connection('tenant')->select('SHOW INDEX FROM adr_reports'))"`

- [ ] **Step 3: Commit**

```bash
git add database/migrations/tenant/2026_05_12_130200_create_adr_reports_table.php
git commit -m "feat(adr): add adr_reports table"
```

---

## Task B6: Migration — `adr_report_attachments`

**Files:**
- Create: `database/migrations/tenant/2026_05_12_130300_create_adr_report_attachments_table.php`

- [ ] **Step 1: Write migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('adr_report_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adr_report_id')->constrained('adr_reports')->cascadeOnDelete();
            $table->string('disk', 20)->default('private');
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adr_report_attachments');
    }
};
```

- [ ] **Step 2: Run + commit**

```bash
php artisan tenants:migrate --force
git add database/migrations/tenant/2026_05_12_130300_create_adr_report_attachments_table.php
git commit -m "feat(adr): add adr_report_attachments table"
```

---

## Task B7: Migration — `adr_report_feedback`

**Files:**
- Create: `database/migrations/tenant/2026_05_12_130400_create_adr_report_feedback_table.php`

- [ ] **Step 1: Write migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('adr_report_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adr_report_id')->constrained('adr_reports')->cascadeOnDelete();
            $table->foreignId('admin_user_id')->constrained('admin_users')->restrictOnDelete();
            $table->text('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['adr_report_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adr_report_feedback');
    }
};
```

- [ ] **Step 2: Run + commit**

```bash
php artisan tenants:migrate --force
git add database/migrations/tenant/2026_05_12_130400_create_adr_report_feedback_table.php
git commit -m "feat(adr): add adr_report_feedback table"
```

---

## Task B8: Models + factories

**Files:**
- Create: `app/Models/PharmacyDdaInfo.php`
- Create: `app/Models/AdrReportCounter.php`
- Create: `app/Models/AdrReport.php`
- Create: `app/Models/AdrReportAttachment.php`
- Create: `app/Models/AdrReportFeedback.php`
- Create: `database/factories/PharmacyDdaInfoFactory.php`
- Create: `database/factories/AdrReportFactory.php`
- Create: `database/factories/AdrReportAttachmentFactory.php`
- Create: `database/factories/AdrReportFeedbackFactory.php`

- [ ] **Step 1: PharmacyDdaInfo model**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyDdaInfo extends Model
{
    use HasFactory;

    protected $table = 'sector_pharma_dda_info';

    protected $fillable = [
        'member_id',
        'dda_license_no',
        'pharmacist_in_charge_name',
        'pharmacist_in_charge_phone',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
```

- [ ] **Step 2: AdrReportCounter model**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdrReportCounter extends Model
{
    protected $table = 'adr_report_counters';
    protected $primaryKey = 'year';
    public $incrementing = false;
    protected $keyType = 'int';

    protected $fillable = ['year', 'last_seq'];
}
```

- [ ] **Step 3: AdrReport model**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdrReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'tracking_id', 'member_id', 'status', 'submitted_at', 'reviewed_at',
        'patient_initials', 'patient_age', 'patient_gender', 'patient_weight_kg',
        'drug_name', 'drug_strength_dose', 'drug_route', 'therapy_from', 'therapy_to',
        'reaction_description', 'reaction_onset_date', 'seriousness', 'outcome',
        'other_medicines', 'medical_history', 'other_comments',
        'pharmacy_name_snapshot', 'dda_license_snapshot',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'therapy_from' => 'date',
        'therapy_to' => 'date',
        'reaction_onset_date' => 'date',
        'patient_weight_kg' => 'decimal:2',
        'patient_age' => 'integer',
    ];

    public function getRouteKeyName(): string
    {
        return 'tracking_id';
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AdrReportAttachment::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(AdrReportFeedback::class)->orderBy('created_at');
    }

    public function scopeOwnedBy($query, int $memberId)
    {
        return $query->where('member_id', $memberId);
    }
}
```

- [ ] **Step 4: AdrReportAttachment + AdrReportFeedback models**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdrReportAttachment extends Model
{
    use HasFactory;

    protected $fillable = ['adr_report_id', 'disk', 'path', 'original_name', 'mime_type', 'size_bytes'];

    protected $casts = ['size_bytes' => 'integer'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(AdrReport::class, 'adr_report_id');
    }
}
```

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdrReportFeedback extends Model
{
    use HasFactory;

    protected $table = 'adr_report_feedback';

    protected $fillable = ['adr_report_id', 'admin_user_id', 'message', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(AdrReport::class, 'adr_report_id');
    }

    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }
}
```

- [ ] **Step 5: Factories**

`database/factories/PharmacyDdaInfoFactory.php`:
```php
<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use Illuminate\Database\Eloquent\Factories\Factory;

class PharmacyDdaInfoFactory extends Factory
{
    protected $model = PharmacyDdaInfo::class;

    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'dda_license_no' => 'DDA-LP-'.$this->faker->numerify('####-####'),
            'pharmacist_in_charge_name' => $this->faker->name(),
            'pharmacist_in_charge_phone' => '98'.$this->faker->numerify('########'),
        ];
    }
}
```

`database/factories/AdrReportFactory.php`:
```php
<?php

namespace Database\Factories;

use App\Models\AdrReport;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

class AdrReportFactory extends Factory
{
    protected $model = AdrReport::class;

    public function definition(): array
    {
        $year = now()->year;
        $seq = $this->faker->unique()->numberBetween(1, 999999);

        return [
            'tracking_id' => sprintf('ADR-%d-%06d', $year, $seq),
            'member_id' => Member::factory(),
            'status' => 'submitted',
            'submitted_at' => now(),
            'patient_initials' => $this->faker->lexify('???'),
            'patient_age' => $this->faker->numberBetween(1, 95),
            'patient_gender' => $this->faker->randomElement(['male', 'female', 'other']),
            'patient_weight_kg' => $this->faker->randomFloat(2, 3, 150),
            'drug_name' => $this->faker->randomElement(['Paracetamol', 'Amoxicillin', 'Ibuprofen', 'Cetirizine']),
            'drug_strength_dose' => $this->faker->randomElement(['250 mg', '500 mg', '5 ml']),
            'drug_route' => 'oral',
            'reaction_description' => $this->faker->paragraph(),
            'seriousness' => 'non_serious',
            'pharmacy_name_snapshot' => $this->faker->company().' Pharmacy',
            'dda_license_snapshot' => 'DDA-LP-'.$this->faker->numerify('####-####'),
        ];
    }

    public function reviewed(): static
    {
        return $this->state(fn () => ['status' => 'reviewed', 'reviewed_at' => now()]);
    }

    public function underReview(): static
    {
        return $this->state(fn () => ['status' => 'under_review']);
    }
}
```

`database/factories/AdrReportAttachmentFactory.php` and `AdrReportFeedbackFactory.php` follow the same pattern (linking to `AdrReport::factory()` and `AdminUser::factory()` respectively).

- [ ] **Step 6: Quick smoke test**

```bash
php artisan tinker --tenant=<test-tenant> --execute="dump(\App\Models\AdrReport::factory()->make()->toArray())"
```
Expected: realistic-looking record with tracking_id, drug_name, etc.

- [ ] **Step 7: Commit**

```bash
git add app/Models/AdrReport.php app/Models/AdrReportAttachment.php app/Models/AdrReportFeedback.php app/Models/AdrReportCounter.php app/Models/PharmacyDdaInfo.php database/factories/AdrReportFactory.php database/factories/AdrReportAttachmentFactory.php database/factories/AdrReportFeedbackFactory.php database/factories/PharmacyDdaInfoFactory.php
git commit -m "feat(adr): add models and factories"
```

---

## Task B9: TrackingId support class (TDD)

**Files:**
- Create: `app/Support/Adr/TrackingId.php`
- Test: `tests/Unit/Support/Adr/TrackingIdTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Adr;

use App\Models\AdrReportCounter;
use App\Support\Adr\TrackingId;
use Carbon\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrackingIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_call_in_a_year_returns_sequence_one(): void
    {
        Carbon::setTestNow('2026-05-12');
        $id = (new TrackingId())->next();
        $this->assertSame('ADR-2026-000001', $id);
    }

    public function test_subsequent_calls_in_same_year_increment(): void
    {
        Carbon::setTestNow('2026-05-12');
        $generator = new TrackingId();
        $generator->next();
        $generator->next();
        $third = $generator->next();
        $this->assertSame('ADR-2026-000003', $third);
    }

    public function test_year_change_resets_sequence(): void
    {
        Carbon::setTestNow('2026-12-31');
        $generator = new TrackingId();
        $generator->next();
        $generator->next();

        Carbon::setTestNow('2027-01-01');
        $first2027 = $generator->next();
        $this->assertSame('ADR-2027-000001', $first2027);
    }

    public function test_counter_row_is_persisted(): void
    {
        Carbon::setTestNow('2026-05-12');
        (new TrackingId())->next();

        $counter = AdrReportCounter::find(2026);
        $this->assertNotNull($counter);
        $this->assertSame(1, $counter->last_seq);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=TrackingIdTest
```
Expected: FAIL — class `App\Support\Adr\TrackingId` not found.

- [ ] **Step 3: Implement TrackingId**

```php
<?php

namespace App\Support\Adr;

use App\Models\AdrReportCounter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TrackingId
{
    public function next(): string
    {
        $year = Carbon::now()->year;

        $seq = DB::transaction(function () use ($year) {
            // Lock the row (or create it) and atomically bump.
            $counter = AdrReportCounter::lockForUpdate()->find($year);

            if ($counter === null) {
                AdrReportCounter::create(['year' => $year, 'last_seq' => 1]);
                return 1;
            }

            $counter->last_seq = $counter->last_seq + 1;
            $counter->save();
            return $counter->last_seq;
        });

        return sprintf('ADR-%d-%06d', $year, $seq);
    }
}
```

- [ ] **Step 4: Re-run test**

```bash
php artisan test --filter=TrackingIdTest
```
Expected: 4 PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Support/Adr/TrackingId.php tests/Unit/Support/Adr/TrackingIdTest.php
git commit -m "feat(adr): add TrackingId race-safe ID generator with tests"
```

---

# PHASE 2 — Meta + Eligibility (no auth, no submission yet)

## Task B10: GET `/adr/meta` endpoint (TDD)

**Files:**
- Create: `app/Http/Controllers/Api/V1/Adr/AdrMetaController.php`
- Create: `tests/Feature/Api/V1/Adr/MetaTest.php`
- Modify: `routes/tenant-api.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Api\V1\Adr;

use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MetaTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_endpoint_is_public_and_returns_enums(): void
    {
        $response = $this->getJson('/api/v1/adr/meta');

        $response->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('data.enums.gender.0.value', 'male')
            ->assertJsonPath('data.enums.seriousness.1.value', 'non_serious')
            ->assertJsonPath('data.attachments.max_count', 3)
            ->assertJsonPath('data.attachments.max_size_kb', 5120)
            ->assertJsonPath('data.field_limits.reaction_description_max', 5000);
    }
}
```

- [ ] **Step 2: Run test — verify FAIL (route 404)**

```bash
php artisan test --filter=MetaTest
```

- [ ] **Step 3: Implement controller**

```php
<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdrMetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'enums' => config('adr.enums'),
            'attachments' => config('adr.attachments'),
            'field_limits' => config('adr.field_limits'),
        ]);
    }
}
```

- [ ] **Step 4: Register route**

In `routes/tenant-api.php`, add the import and route. Find the existing `Route::prefix('v1')->...` group (or however v1 is grouped — verify the existing pattern) and add inside it:

```php
use App\Http\Controllers\Api\V1\Adr\AdrMetaController;

// ... inside the v1 group ...
Route::prefix('adr')->middleware(['module:adr_reporting'])->group(function () {
    Route::get('meta', AdrMetaController::class)->name('api.v1.adr.meta');
});
```

Note: Verify that `module:adr_reporting` middleware allows public (unauth) access for `/meta` — check existing `CheckModuleEnabled` behavior. If it requires auth, register `/meta` outside the module-gated group OR add it to the explicit public exceptions.

- [ ] **Step 5: Re-run test**

```bash
php artisan test --filter=MetaTest
```
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Api/V1/Adr/AdrMetaController.php tests/Feature/Api/V1/Adr/MetaTest.php routes/tenant-api.php
git commit -m "feat(adr): add GET /api/v1/adr/meta endpoint"
```

---

## Task B11: PharmacyEligibilityService (TDD)

**Files:**
- Create: `app/Services/Adr/PharmacyEligibilityService.php`
- Test: `tests/Unit/Services/Adr/PharmacyEligibilityServiceTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Services\Adr;

use App\Models\Member;
use App\Models\Membership;
use App\Models\PharmacyDdaInfo;
use App\Services\Adr\PharmacyEligibilityService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PharmacyEligibilityServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_eligible_when_member_active_and_has_dda_license(): void
    {
        $member = Member::factory()->create(['is_active' => true]);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id]);

        $result = (new PharmacyEligibilityService())->check($member);

        $this->assertTrue($result['eligible']);
        $this->assertNull($result['reason_code']);
    }

    public function test_inactive_member_is_not_eligible(): void
    {
        $member = Member::factory()->create(['is_active' => false]);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id]);

        $result = (new PharmacyEligibilityService())->check($member);

        $this->assertFalse($result['eligible']);
        $this->assertSame('MEMBERSHIP_INACTIVE', $result['reason_code']);
    }

    public function test_member_without_dda_license_is_not_eligible(): void
    {
        $member = Member::factory()->create(['is_active' => true]);

        $result = (new PharmacyEligibilityService())->check($member);

        $this->assertFalse($result['eligible']);
        $this->assertSame('NO_DDA_LICENSE', $result['reason_code']);
    }
}
```

Note: verify Member's "active" check by reading `app/Models/Member.php` first — the property may be `is_active` or related via `Membership` model. Adjust factory state accordingly.

- [ ] **Step 2: Run test — verify FAIL (class missing)**

- [ ] **Step 3: Implement service**

```php
<?php

namespace App\Services\Adr;

use App\Models\Member;

class PharmacyEligibilityService
{
    /**
     * Check whether a member can submit an ADR report.
     *
     * @return array{eligible: bool, reason_code: ?string, reason: ?string, pharmacy: ?array}
     */
    public function check(Member $member): array
    {
        if (! $this->isMembershipActive($member)) {
            return $this->fail('MEMBERSHIP_INACTIVE', 'Your NCDA membership is not active. Please renew to file ADR reports.');
        }

        $dda = $member->pharmacyDdaInfo()->first();
        if ($dda === null || empty($dda->dda_license_no)) {
            return $this->fail('NO_DDA_LICENSE', 'Pharmacy DDA license is required before submitting reports. Please contact NCDA admin.');
        }

        return [
            'eligible' => true,
            'reason_code' => null,
            'reason' => null,
            'pharmacy' => [
                'member_id' => $member->id,
                'name' => $member->full_name ?? $member->name ?? '',
                'dda_license_no' => $dda->dda_license_no,
            ],
        ];
    }

    private function isMembershipActive(Member $member): bool
    {
        // Adjust based on actual Member model — may be $member->is_active or via membership relation.
        return (bool) ($member->is_active ?? false);
    }

    private function fail(string $code, string $message): array
    {
        return [
            'eligible' => false,
            'reason_code' => $code,
            'reason' => $message,
            'pharmacy' => null,
        ];
    }
}
```

- [ ] **Step 4: Add `pharmacyDdaInfo` relation to Member model**

Modify `app/Models/Member.php` (find existing relations area) and add:

```php
public function pharmacyDdaInfo(): \Illuminate\Database\Eloquent\Relations\HasOne
{
    return $this->hasOne(\App\Models\PharmacyDdaInfo::class);
}
```

- [ ] **Step 5: Re-run test**

```bash
php artisan test --filter=PharmacyEligibilityServiceTest
```
Expected: 3 PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Services/Adr/PharmacyEligibilityService.php app/Models/Member.php tests/Unit/Services/Adr/PharmacyEligibilityServiceTest.php
git commit -m "feat(adr): add PharmacyEligibilityService with tests"
```

---

## Task B12: GET `/adr/eligibility` endpoint (TDD)

**Files:**
- Create: `app/Http/Controllers/Api/V1/Adr/AdrEligibilityController.php`
- Create: `tests/Feature/Api/V1/Adr/EligibilityTest.php`
- Modify: `routes/tenant-api.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class EligibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $this->getJson('/api/v1/adr/eligibility')->assertStatus(401);
    }

    public function test_eligible_member_with_dda_license(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id, 'dda_license_no' => 'DDA-XYZ']);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.pharmacy.dda_license_no', 'DDA-XYZ');
    }

    public function test_inactive_member_returns_eligible_false_with_reason(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', false)
            ->assertJsonPath('data.reason_code', 'MEMBERSHIP_INACTIVE');
    }
}
```

Note: verify the actual user→member resolution path by reading existing Member-related controllers (e.g., `app/Http/Controllers/Api/V1/Me/ProfileController.php`).

- [ ] **Step 2: Run test — FAIL**

- [ ] **Step 3: Implement controller**

```php
<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\Adr\PharmacyEligibilityService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdrEligibilityController extends Controller
{
    public function __invoke(Request $request, PharmacyEligibilityService $service): JsonResponse
    {
        $member = $this->resolveMember($request);

        if ($member === null) {
            return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        return ApiResponse::success($service->check($member));
    }

    private function resolveMember(Request $request): ?Member
    {
        $user = $request->user();
        return $user ? Member::where('user_id', $user->id)->first() : null;
    }
}
```

- [ ] **Step 4: Register route**

In `routes/tenant-api.php`, inside the existing v1 + sanctum-auth group, append to the ADR module-gated group:

```php
use App\Http\Controllers\Api\V1\Adr\AdrEligibilityController;

// ... within Route::prefix('adr')->middleware(['auth:sanctum', 'module:adr_reporting'])->group(...) ...
Route::get('eligibility', AdrEligibilityController::class)->name('api.v1.adr.eligibility');
```

- [ ] **Step 5: Re-run test → PASS**

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Api/V1/Adr/AdrEligibilityController.php tests/Feature/Api/V1/Adr/EligibilityTest.php routes/tenant-api.php
git commit -m "feat(adr): add GET /api/v1/adr/eligibility endpoint"
```

---

# PHASE 3 — Submit endpoint

## Task B13: SubmitAdrReportRequest validation rules

**Files:**
- Create: `app/Http/Requests/Api/V1/Adr/SubmitAdrReportRequest.php`

- [ ] **Step 1: Write the FormRequest**

```php
<?php

namespace App\Http\Requests\Api\V1\Adr;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitAdrReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $limits = config('adr.field_limits');
        $att = config('adr.attachments');

        $genderValues = array_column(config('adr.enums.gender'), 'value');
        $routeValues = array_column(config('adr.enums.route_of_administration'), 'value');
        $seriousnessValues = array_column(config('adr.enums.seriousness'), 'value');
        $outcomeValues = array_column(config('adr.enums.outcome'), 'value');

        return [
            'patient_initials' => ['required', 'string', 'max:'.$limits['patient_initials_max']],
            'patient_age' => ['required', 'integer', 'between:'.$limits['patient_age_min'].','.$limits['patient_age_max']],
            'patient_gender' => ['required', Rule::in($genderValues)],
            'patient_weight_kg' => ['nullable', 'numeric', 'between:'.$limits['patient_weight_min'].','.$limits['patient_weight_max']],

            'drug_name' => ['required', 'string', 'max:'.$limits['drug_name_max']],
            'drug_strength_dose' => ['nullable', 'string', 'max:'.$limits['drug_strength_dose_max']],
            'drug_route' => ['nullable', Rule::in($routeValues)],
            'therapy_from' => ['nullable', 'date_format:Y-m-d'],
            'therapy_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:therapy_from'],

            'reaction_description' => ['required', 'string', 'max:'.$limits['reaction_description_max']],
            'reaction_onset_date' => ['nullable', 'date_format:Y-m-d'],
            'seriousness' => ['required', Rule::in($seriousnessValues)],
            'outcome' => ['nullable', Rule::in($outcomeValues)],

            'other_medicines' => ['nullable', 'string', 'max:'.$limits['other_medicines_max']],
            'medical_history' => ['nullable', 'string', 'max:'.$limits['medical_history_max']],
            'other_comments' => ['nullable', 'string', 'max:'.$limits['other_comments_max']],

            'attachments' => ['nullable', 'array', 'max:'.$att['max_count']],
            'attachments.*' => [
                'file',
                'max:'.$att['max_size_kb'],
                'mimetypes:'.implode(',', $att['allowed_mimes']),
            ],
        ];
    }
}
```

- [ ] **Step 2: Commit (no test yet — covered by SubmitReportTest in Task B15)**

```bash
git add app/Http/Requests/Api/V1/Adr/SubmitAdrReportRequest.php
git commit -m "feat(adr): add SubmitAdrReportRequest with validation rules"
```

---

## Task B14: AdrReportService (submit method, TDD)

**Files:**
- Create: `app/Services/Adr/AdrReportService.php`
- Create: `tests/Unit/Services/Adr/AdrReportServiceTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Services\Adr;

use App\Models\AdrReport;
use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Services\Adr\AdrReportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdrReportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_submit_creates_report_with_tracking_id_and_snapshot(): void
    {
        Storage::fake('private');

        $member = Member::factory()->create([
            'is_active' => true,
            'name' => 'Sundar Pharmacy Pvt. Ltd.',
        ]);
        PharmacyDdaInfo::factory()->create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-LP-2023-0456',
        ]);

        $payload = [
            'patient_initials' => 'ABC',
            'patient_age' => 35,
            'patient_gender' => 'male',
            'drug_name' => 'Paracetamol',
            'reaction_description' => 'Skin rash',
            'seriousness' => 'non_serious',
        ];

        $report = (new AdrReportService())->submit($member, $payload, []);

        $this->assertInstanceOf(AdrReport::class, $report);
        $this->assertMatchesRegularExpression('/^ADR-\d{4}-\d{6}$/', $report->tracking_id);
        $this->assertSame('submitted', $report->status);
        $this->assertSame('Sundar Pharmacy Pvt. Ltd.', $report->pharmacy_name_snapshot);
        $this->assertSame('DDA-LP-2023-0456', $report->dda_license_snapshot);
    }

    public function test_submit_persists_attachments_to_private_disk(): void
    {
        Storage::fake('private');

        $member = Member::factory()->create(['is_active' => true]);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id]);

        $file = UploadedFile::fake()->image('rash.jpg');

        $report = (new AdrReportService())->submit($member, [
            'patient_initials' => 'ABC',
            'patient_age' => 35,
            'patient_gender' => 'male',
            'drug_name' => 'Paracetamol',
            'reaction_description' => 'Rash',
            'seriousness' => 'non_serious',
        ], [$file]);

        $this->assertCount(1, $report->attachments);
        $att = $report->attachments->first();
        Storage::disk('private')->assertExists($att->path);
        $this->assertSame('rash.jpg', $att->original_name);
    }
}
```

- [ ] **Step 2: Run test — FAIL**

- [ ] **Step 3: Implement AdrReportService::submit**

```php
<?php

namespace App\Services\Adr;

use App\Models\AdrReport;
use App\Models\AdrReportAttachment;
use App\Models\Member;
use App\Support\Adr\TrackingId;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class AdrReportService
{
    public function __construct(private TrackingId $trackingIds = new TrackingId()) {}

    /**
     * Submit a new ADR report for a member.
     *
     * @param  Member  $member  the reporting pharmacy
     * @param  array  $data     validated form fields
     * @param  UploadedFile[]  $attachments
     */
    public function submit(Member $member, array $data, array $attachments): AdrReport
    {
        return DB::transaction(function () use ($member, $data, $attachments) {
            $dda = $member->pharmacyDdaInfo;

            $report = AdrReport::create(array_merge($data, [
                'tracking_id' => $this->trackingIds->next(),
                'member_id' => $member->id,
                'status' => 'submitted',
                'submitted_at' => now(),
                'pharmacy_name_snapshot' => $member->name ?? $member->full_name ?? '',
                'dda_license_snapshot' => $dda?->dda_license_no,
            ]));

            foreach ($attachments as $file) {
                $stored = $file->store(
                    config('adr.storage_path_prefix').'/'.$report->id,
                    config('adr.storage_disk')
                );

                AdrReportAttachment::create([
                    'adr_report_id' => $report->id,
                    'disk' => config('adr.storage_disk'),
                    'path' => $stored,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
            }

            return $report->fresh(['attachments']);
        });
    }
}
```

- [ ] **Step 4: Re-run test → PASS**

- [ ] **Step 5: Commit**

```bash
git add app/Services/Adr/AdrReportService.php tests/Unit/Services/Adr/AdrReportServiceTest.php
git commit -m "feat(adr): add AdrReportService::submit"
```

---

## Task B15: AdrReportResource + AdrReportSummaryResource

**Files:**
- Create: `app/Http/Resources/Api/V1/Adr/AdrReportResource.php`
- Create: `app/Http/Resources/Api/V1/Adr/AdrReportSummaryResource.php`

- [ ] **Step 1: Implement AdrReportResource (full)**

```php
<?php

namespace App\Http\Resources\Api\V1\Adr;

use App\Models\AdrReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AdrReport */
class AdrReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $statusLabel = collect(config('adr.enums.report_status'))->firstWhere('value', $this->status)['label'] ?? $this->status;
        $genderLabel = collect(config('adr.enums.gender'))->firstWhere('value', $this->patient_gender)['label'] ?? $this->patient_gender;
        $routeLabel = collect(config('adr.enums.route_of_administration'))->firstWhere('value', $this->drug_route)['label'] ?? $this->drug_route;
        $seriousnessLabel = collect(config('adr.enums.seriousness'))->firstWhere('value', $this->seriousness)['label'] ?? $this->seriousness;
        $outcomeLabel = $this->outcome
            ? (collect(config('adr.enums.outcome'))->firstWhere('value', $this->outcome)['label'] ?? $this->outcome)
            : null;

        return [
            'tracking_id' => $this->tracking_id,
            'status' => $this->status,
            'status_label' => $statusLabel,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),

            'patient' => [
                'initials' => $this->patient_initials,
                'age' => $this->patient_age,
                'gender' => $this->patient_gender,
                'gender_label' => $genderLabel,
                'weight_kg' => $this->patient_weight_kg ? (float) $this->patient_weight_kg : null,
            ],
            'drug' => [
                'name' => $this->drug_name,
                'strength_dose' => $this->drug_strength_dose,
                'route' => $this->drug_route,
                'route_label' => $routeLabel,
                'therapy_from' => optional($this->therapy_from)->format('Y-m-d'),
                'therapy_to' => optional($this->therapy_to)->format('Y-m-d'),
            ],
            'reaction' => [
                'description' => $this->reaction_description,
                'onset_date' => optional($this->reaction_onset_date)->format('Y-m-d'),
                'seriousness' => $this->seriousness,
                'seriousness_label' => $seriousnessLabel,
                'outcome' => $this->outcome,
                'outcome_label' => $outcomeLabel,
            ],
            'additional' => [
                'other_medicines' => $this->other_medicines,
                'medical_history' => $this->medical_history,
                'other_comments' => $this->other_comments,
            ],
            'pharmacy' => [
                'name' => $this->pharmacy_name_snapshot,
                'dda_license_no' => $this->dda_license_snapshot,
            ],
            'attachments' => $this->whenLoaded('attachments', function () {
                return $this->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'original_name' => $a->original_name,
                    'mime_type' => $a->mime_type,
                    'size_bytes' => $a->size_bytes,
                    'download_url' => route('api.v1.adr.attachment', [
                        'tracking_id' => $this->tracking_id,
                        'attachment' => $a->id,
                    ]),
                ]);
            }, []),
            'feedback' => $this->whenLoaded('feedback', function () {
                return $this->feedback->map(fn ($f) => [
                    'id' => $f->id,
                    'message' => $f->message,
                    'sent_at' => $f->created_at->toIso8601String(),
                    'from_admin_name' => $f->adminUser?->name ?? 'Admin',
                ]);
            }, []),
        ];
    }
}
```

- [ ] **Step 2: Implement AdrReportSummaryResource**

```php
<?php

namespace App\Http\Resources\Api\V1\Adr;

use App\Models\AdrReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AdrReport */
class AdrReportSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $statusLabel = collect(config('adr.enums.report_status'))->firstWhere('value', $this->status)['label'] ?? $this->status;

        return [
            'tracking_id' => $this->tracking_id,
            'status' => $this->status,
            'status_label' => $statusLabel,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'patient_initials' => $this->patient_initials,
            'patient_age' => $this->patient_age,
            'patient_gender' => $this->patient_gender,
            'drug_name' => $this->drug_name,
            'seriousness' => $this->seriousness,
            'has_unread_feedback' => (bool) ($this->unread_feedback_count ?? 0),
        ];
    }
}
```

- [ ] **Step 3: Commit**

```bash
git add app/Http/Resources/Api/V1/Adr/
git commit -m "feat(adr): add AdrReportResource + AdrReportSummaryResource"
```

---

## Task B16: POST `/adr/reports` controller (TDD)

**Files:**
- Create: `app/Http/Controllers/Api/V1/Adr/AdrReportController.php`
- Create: `tests/Feature/Api/V1/Adr/SubmitReportTest.php`
- Modify: `routes/tenant-api.php`

- [ ] **Step 1: Write the failing test (covers happy path + 3 error paths)**

```php
<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SubmitReportTest extends TestCase
{
    use RefreshDatabase;

    private function eligibleUser(): User
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true, 'name' => 'Test Pharmacy']);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id, 'dda_license_no' => 'DDA-XYZ']);
        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'patient_initials' => 'ABC',
            'patient_age' => 35,
            'patient_gender' => 'male',
            'drug_name' => 'Paracetamol',
            'reaction_description' => 'Skin rash and itching.',
            'seriousness' => 'non_serious',
        ], $overrides);
    }

    public function test_unauthenticated_returns_401(): void
    {
        $this->postJson('/api/v1/adr/reports', $this->payload())->assertStatus(401);
    }

    public function test_eligible_user_can_submit_and_receives_tracking_id(): void
    {
        Storage::fake('private');
        Sanctum::actingAs($this->eligibleUser());

        $response = $this->postJson('/api/v1/adr/reports', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('error', null)
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonStructure(['data' => ['tracking_id', 'status', 'submitted_at', 'report']]);

        $tid = $response->json('data.tracking_id');
        $this->assertMatchesRegularExpression('/^ADR-\d{4}-\d{6}$/', $tid);
    }

    public function test_validation_error_returns_422_with_error_envelope(): void
    {
        Sanctum::actingAs($this->eligibleUser());

        $this->postJson('/api/v1/adr/reports', $this->payload(['patient_age' => 'not-a-number']))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION')
            ->assertJsonPath('data', null);
    }

    public function test_inactive_member_gets_403_membership_inactive(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/adr/reports', $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'MEMBERSHIP_INACTIVE');
    }

    public function test_member_without_dda_license_gets_403(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/adr/reports', $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'NO_DDA_LICENSE');
    }

    public function test_attachment_oversize_is_rejected(): void
    {
        Storage::fake('private');
        Sanctum::actingAs($this->eligibleUser());

        $bigFile = UploadedFile::fake()->create('big.pdf', 6000); // 6 MB > 5 MB cap

        $this->postJson('/api/v1/adr/reports', array_merge($this->payload(), ['attachments' => [$bigFile]]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION');
    }
}
```

- [ ] **Step 2: Run test — FAIL**

- [ ] **Step 3: Implement controller**

```php
<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Adr\SubmitAdrReportRequest;
use App\Http\Resources\Api\V1\Adr\AdrReportResource;
use App\Models\Member;
use App\Services\Adr\AdrReportService;
use App\Services\Adr\PharmacyEligibilityService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdrReportController extends Controller
{
    public function store(
        SubmitAdrReportRequest $request,
        PharmacyEligibilityService $eligibility,
        AdrReportService $reports,
    ): JsonResponse {
        $member = $this->resolveMember($request);
        if ($member === null) {
            return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        $check = $eligibility->check($member);
        if (! $check['eligible']) {
            return ApiResponse::error($check['reason_code'], $check['reason'], [], 403);
        }

        $report = $reports->submit(
            $member,
            $request->safe()->except('attachments'),
            $request->file('attachments') ?? [],
        );

        $report->loadMissing(['attachments', 'feedback']);

        return ApiResponse::success([
            'tracking_id' => $report->tracking_id,
            'status' => $report->status,
            'submitted_at' => $report->submitted_at->toIso8601String(),
            'report' => (new AdrReportResource($report))->toArray($request),
        ], status: 201);
    }

    private function resolveMember(Request $request): ?Member
    {
        $user = $request->user();
        return $user ? Member::where('user_id', $user->id)->first() : null;
    }
}
```

- [ ] **Step 4: Register route**

```php
use App\Http\Controllers\Api\V1\Adr\AdrReportController;

// inside the auth+module-gated adr group:
Route::post('reports', [AdrReportController::class, 'store'])->name('api.v1.adr.reports.store');
```

- [ ] **Step 5: Re-run tests → all PASS**

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Api/V1/Adr/AdrReportController.php tests/Feature/Api/V1/Adr/SubmitReportTest.php routes/tenant-api.php
git commit -m "feat(adr): add POST /api/v1/adr/reports endpoint"
```

---

# PHASE 4 — Read endpoints

## Task B17: GET `/adr/reports` (list, cursor pagination, TDD)

**Files:**
- Modify: `app/Http/Controllers/Api/V1/Adr/AdrReportController.php` — add `index` method
- Create: `tests/Feature/Api/V1/Adr/ListReportsTest.php`
- Modify: `routes/tenant-api.php`

- [ ] **Step 1: Failing test**

```php
<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AdrReport;
use App\Models\Member;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ListReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_only_callers_own_reports(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $mine = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $other = Member::factory()->create(['is_active' => true]);

        AdrReport::factory()->count(2)->create(['member_id' => $mine->id]);
        AdrReport::factory()->count(3)->create(['member_id' => $other->id]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/adr/reports')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_status_filter_works(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        AdrReport::factory()->create(['member_id' => $member->id, 'status' => 'submitted']);
        AdrReport::factory()->reviewed()->create(['member_id' => $member->id]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/reports?status=reviewed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'reviewed');
    }

    public function test_cursor_pagination_returns_meta(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        AdrReport::factory()->count(5)->create(['member_id' => $member->id]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/reports?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['meta' => ['next_cursor', 'prev_cursor', 'per_page']]);
    }
}
```

- [ ] **Step 2: Run — FAIL**

- [ ] **Step 3: Add `index` method to AdrReportController**

```php
public function index(Request $request, AdrReportService $reports): JsonResponse
{
    $member = $this->resolveMember($request);
    if ($member === null) {
        return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
    }

    $perPage = (int) min(50, max(5, (int) $request->query('per_page', 20)));
    $statusFilter = $request->query('status');

    $query = AdrReport::query()
        ->ownedBy($member->id)
        ->orderByDesc('submitted_at')
        ->orderByDesc('id');

    if (in_array($statusFilter, ['submitted', 'under_review', 'reviewed'], true)) {
        $query->where('status', $statusFilter);
    }

    $page = $query->cursorPaginate($perPage);

    $items = $page->items();
    foreach ($items as $report) {
        $report->unread_feedback_count = $report->feedback()->whereNull('read_at')->count();
    }

    return ApiResponse::success(
        \App\Http\Resources\Api\V1\Adr\AdrReportSummaryResource::collection($items)->resolve(),
        meta: [
            'next_cursor' => $page->nextCursor()?->encode(),
            'prev_cursor' => $page->previousCursor()?->encode(),
            'per_page' => $perPage,
        ],
    );
}
```

- [ ] **Step 4: Register route**

```php
Route::get('reports', [AdrReportController::class, 'index'])->name('api.v1.adr.reports.index');
```

- [ ] **Step 5: Re-run → PASS**

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Api/V1/Adr/AdrReportController.php tests/Feature/Api/V1/Adr/ListReportsTest.php routes/tenant-api.php
git commit -m "feat(adr): add GET /api/v1/adr/reports list endpoint"
```

---

## Task B18: GET `/adr/reports/{tracking_id}` (show, TDD)

**Files:**
- Modify: `AdrReportController` — add `show` method
- Create: `tests/Feature/Api/V1/Adr/ShowReportTest.php`
- Modify: `routes/tenant-api.php`

- [ ] **Step 1: Failing test**

```php
<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AdrReport;
use App\Models\AdrReportFeedback;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ShowReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_full_resource_with_feedback(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create(['member_id' => $member->id]);
        AdrReportFeedback::factory()->create([
            'adr_report_id' => $report->id,
            'admin_user_id' => AdminUser::factory()->create()->id,
            'message' => 'Could you confirm the dose?',
        ]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/adr/reports/{$report->tracking_id}")
            ->assertOk()
            ->assertJsonPath('data.tracking_id', $report->tracking_id)
            ->assertJsonPath('data.feedback.0.message', 'Could you confirm the dose?');
    }

    public function test_other_members_report_returns_404(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $report = AdrReport::factory()->create(); // belongs to a different member

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/adr/reports/{$report->tracking_id}")
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }
}
```

- [ ] **Step 2: Run → FAIL**

- [ ] **Step 3: Add `show` method**

```php
public function show(Request $request, string $trackingId): JsonResponse
{
    $member = $this->resolveMember($request);
    if ($member === null) {
        return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
    }

    $report = AdrReport::with(['attachments', 'feedback.adminUser'])
        ->ownedBy($member->id)
        ->where('tracking_id', $trackingId)
        ->first();

    if ($report === null) {
        return ApiResponse::error('NOT_FOUND', 'Report not found.', [], 404);
    }

    return ApiResponse::success(
        (new \App\Http\Resources\Api\V1\Adr\AdrReportResource($report))->toArray($request),
    );
}
```

- [ ] **Step 4: Register route**

```php
Route::get('reports/{trackingId}', [AdrReportController::class, 'show'])->name('api.v1.adr.reports.show');
```

- [ ] **Step 5: Run → PASS, commit**

```bash
git add app/Http/Controllers/Api/V1/Adr/AdrReportController.php tests/Feature/Api/V1/Adr/ShowReportTest.php routes/tenant-api.php
git commit -m "feat(adr): add GET /api/v1/adr/reports/{trackingId} show endpoint"
```

---

## Task B19: GET attachment signed URL (TDD)

**Files:**
- Create: `app/Http/Controllers/Api/V1/Adr/AdrAttachmentController.php`
- Create: `tests/Feature/Api/V1/Adr/AttachmentTest.php`
- Modify: `routes/tenant-api.php`

- [ ] **Step 1: Failing test**

```php
<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AdrReport;
use App\Models\AdrReportAttachment;
use App\Models\Member;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AttachmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_gets_signed_url_for_their_attachment(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create(['member_id' => $member->id]);
        $att = AdrReportAttachment::factory()->create([
            'adr_report_id' => $report->id,
            'path' => 'adr/reports/'.$report->id.'/foo.jpg',
            'original_name' => 'foo.jpg',
            'mime_type' => 'image/jpeg',
        ]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/adr/reports/{$report->tracking_id}/attachments/{$att->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['url', 'expires_at', 'mime_type', 'original_name']])
            ->assertJsonPath('data.original_name', 'foo.jpg');
    }

    public function test_attachment_for_other_members_report_returns_404(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $otherReport = AdrReport::factory()->create();
        $att = AdrReportAttachment::factory()->create(['adr_report_id' => $otherReport->id]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/adr/reports/{$otherReport->tracking_id}/attachments/{$att->id}")
            ->assertStatus(404);
    }
}
```

- [ ] **Step 2: Run → FAIL**

- [ ] **Step 3: Implement controller**

```php
<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Models\AdrReport;
use App\Models\AdrReportAttachment;
use App\Models\Member;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class AdrAttachmentController extends Controller
{
    public function __invoke(Request $request, string $trackingId, int $attachmentId): JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member === null) {
            return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        $report = AdrReport::ownedBy($member->id)->where('tracking_id', $trackingId)->first();
        if ($report === null) {
            return ApiResponse::error('NOT_FOUND', 'Report not found.', [], 404);
        }

        $att = AdrReportAttachment::where('adr_report_id', $report->id)->find($attachmentId);
        if ($att === null) {
            return ApiResponse::error('NOT_FOUND', 'Attachment not found.', [], 404);
        }

        // Use the existing files.private signed-URL controller.
        $url = URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(60),
            ['path' => $att->path],
        );

        return ApiResponse::success([
            'url' => $url,
            'expires_at' => now()->addMinutes(60)->toIso8601String(),
            'mime_type' => $att->mime_type,
            'original_name' => $att->original_name,
        ]);
    }

    private function resolveMember(Request $request): ?Member
    {
        $user = $request->user();
        return $user ? Member::where('user_id', $user->id)->first() : null;
    }
}
```

Note: confirm the existing `files.private` route name and signature. If different, adjust accordingly.

- [ ] **Step 4: Register route**

```php
Route::get('reports/{trackingId}/attachments/{attachment}', AdrAttachmentController::class)
    ->name('api.v1.adr.attachment');
```

- [ ] **Step 5: Run → PASS, commit**

```bash
git add app/Http/Controllers/Api/V1/Adr/AdrAttachmentController.php tests/Feature/Api/V1/Adr/AttachmentTest.php routes/tenant-api.php
git commit -m "feat(adr): add GET attachment signed-URL endpoint"
```

---

## Task B20: POST feedback/read endpoint (TDD)

**Files:**
- Create: `app/Http/Controllers/Api/V1/Adr/AdrFeedbackController.php`
- Create: `tests/Feature/Api/V1/Adr/FeedbackReadTest.php`
- Modify: `routes/tenant-api.php`

- [ ] **Step 1: Failing test**

```php
<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AdrReport;
use App\Models\AdrReportFeedback;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class FeedbackReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_marks_unread_feedback_as_read(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create(['member_id' => $member->id]);
        $admin = AdminUser::factory()->create();

        AdrReportFeedback::factory()->count(2)->create([
            'adr_report_id' => $report->id,
            'admin_user_id' => $admin->id,
            'read_at' => null,
        ]);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/adr/reports/{$report->tracking_id}/feedback/read")
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        $this->assertSame(0, AdrReportFeedback::where('adr_report_id', $report->id)->whereNull('read_at')->count());
    }
}
```

- [ ] **Step 2: Run → FAIL**

- [ ] **Step 3: Implement controller**

```php
<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Models\AdrReport;
use App\Models\AdrReportFeedback;
use App\Models\Member;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdrFeedbackController extends Controller
{
    public function markRead(Request $request, string $trackingId): JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member === null) {
            return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        $report = AdrReport::ownedBy($member->id)->where('tracking_id', $trackingId)->first();
        if ($report === null) {
            return ApiResponse::error('NOT_FOUND', 'Report not found.', [], 404);
        }

        AdrReportFeedback::where('adr_report_id', $report->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return ApiResponse::success(['unread_count' => 0]);
    }

    private function resolveMember(Request $request): ?Member
    {
        $user = $request->user();
        return $user ? Member::where('user_id', $user->id)->first() : null;
    }
}
```

- [ ] **Step 4: Register route**

```php
Route::post('reports/{trackingId}/feedback/read', [AdrFeedbackController::class, 'markRead'])
    ->name('api.v1.adr.feedback.read');
```

- [ ] **Step 5: Run → PASS, commit**

```bash
git add app/Http/Controllers/Api/V1/Adr/AdrFeedbackController.php tests/Feature/Api/V1/Adr/FeedbackReadTest.php routes/tenant-api.php
git commit -m "feat(adr): add POST /reports/{tid}/feedback/read endpoint"
```

---

## Task B21: Module gating test

**Files:**
- Create: `tests/Feature/Adr/ModuleGatingTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Adr;

use App\Models\Member;
use App\Models\User;
use App\Support\Modules\ModuleStateService;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ModuleGatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_returns_403_module_disabled_when_not_installed(): void
    {
        // Ensure module is uninstalled for the current tenant
        app(ModuleStateService::class)->setInstalled('adr_reporting', false);

        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/eligibility')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'MODULE_DISABLED');
    }

    public function test_api_works_when_module_installed(): void
    {
        app(ModuleStateService::class)->setInstalled('adr_reporting', true);

        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/eligibility')->assertOk();
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test --filter=ModuleGatingTest
```
Expected: PASS (the existing `CheckModuleEnabled` middleware should produce the right error code; if it returns a different code, update either the middleware or this test).

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Adr/ModuleGatingTest.php
git commit -m "test(adr): module gating returns MODULE_DISABLED when uninstalled"
```

---

# PHASE 5 — Admin Livewire pages

## Task B22: AdrPermissionsSeeder

**Files:**
- Create: `database/seeders/AdrPermissionsSeeder.php`

- [ ] **Step 1: Read existing permission-seeder pattern**

Read `database/seeders/RolesAndPermissionsSeeder.php` (or similar) to learn the project's pattern for declaring permissions and bundling into roles.

- [ ] **Step 2: Implement seeder following that pattern**

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AdrPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $perms = [
            'adr.reports.view',
            'adr.reports.feedback',
            'adr.reports.transition',
            'adr.reports.export',
        ];

        foreach ($perms as $name) {
            Permission::findOrCreate($name, 'admin');
        }

        $reviewer = Role::findOrCreate('ADR Reviewer', 'admin');
        $reviewer->syncPermissions([
            'adr.reports.view',
            'adr.reports.feedback',
            'adr.reports.transition',
        ]);

        // Tenant Admin gets everything including export.
        $tenantAdmin = Role::firstOrCreate(['name' => 'Tenant Admin', 'guard_name' => 'admin']);
        $tenantAdmin->givePermissionTo($perms);
    }
}
```

- [ ] **Step 3: Run seeder + verify**

```bash
php artisan db:seed --class=AdrPermissionsSeeder
php artisan tinker --execute="dump(\Spatie\Permission\Models\Permission::where('name','like','adr.%')->pluck('name'))"
```
Expected: 4 permission names listed.

- [ ] **Step 4: Commit**

```bash
git add database/seeders/AdrPermissionsSeeder.php
git commit -m "feat(adr): add AdrPermissionsSeeder with ADR Reviewer role"
```

---

## Task B23: AdrFeedbackService + Notifications

**Files:**
- Create: `app/Services/Adr/AdrFeedbackService.php`
- Create: `app/Notifications/Adr/AdrFeedbackReceived.php`
- Create: `app/Notifications/Adr/AdrReportClosed.php`
- Create: `tests/Unit/Services/Adr/AdrFeedbackServiceTest.php`

- [ ] **Step 1: Failing test for AdrFeedbackService**

```php
<?php

namespace Tests\Unit\Services\Adr;

use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\Member;
use App\Models\User;
use App\Notifications\Adr\AdrFeedbackReceived;
use App\Services\Adr\AdrFeedbackService;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdrFeedbackServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_creates_feedback_row_and_transitions_status(): void
    {
        Notification::fake();

        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create(['member_id' => $member->id, 'status' => 'submitted']);
        $admin = AdminUser::factory()->create();

        $svc = new AdrFeedbackService();
        $feedback = $svc->send($report, $admin, 'Please confirm the dose.');

        $this->assertSame('Please confirm the dose.', $feedback->message);
        $this->assertSame('under_review', $report->fresh()->status);

        Notification::assertSentTo($user, AdrFeedbackReceived::class);
    }

    public function test_send_does_not_change_status_when_already_reviewed(): void
    {
        Notification::fake();

        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->reviewed()->create(['member_id' => $member->id]);
        $admin = AdminUser::factory()->create();

        (new AdrFeedbackService())->send($report, $admin, 'Late note.');

        $this->assertSame('reviewed', $report->fresh()->status);
    }
}
```

- [ ] **Step 2: Run → FAIL**

- [ ] **Step 3: Implement notification**

```php
<?php

namespace App\Notifications\Adr;

use App\Models\AdrReport;
use App\Models\AdrReportFeedback;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class AdrFeedbackReceived extends Notification
{
    use Queueable;

    public function __construct(
        public AdrReport $report,
        public AdrReportFeedback $feedback,
    ) {}

    public function via(object $notifiable): array
    {
        // Reuse existing channels: 'database' for in-app, 'fcm' if FCM driver registered.
        $channels = ['database'];
        if (config('services.fcm.enabled', false)) {
            $channels[] = 'fcm';
        }
        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'adr.feedback',
            'tracking_id' => $this->report->tracking_id,
            'preview' => mb_substr($this->feedback->message, 0, 80),
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
```

`AdrReportClosed` follows the same pattern, with `type => 'adr.report_closed'` and a fixed message.

- [ ] **Step 4: Implement AdrFeedbackService**

```php
<?php

namespace App\Services\Adr;

use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\AdrReportFeedback;
use App\Notifications\Adr\AdrFeedbackReceived;
use App\Notifications\Adr\AdrReportClosed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class AdrFeedbackService
{
    public function send(AdrReport $report, AdminUser $admin, string $message): AdrReportFeedback
    {
        return DB::transaction(function () use ($report, $admin, $message) {
            $feedback = AdrReportFeedback::create([
                'adr_report_id' => $report->id,
                'admin_user_id' => $admin->id,
                'message' => $message,
            ]);

            if ($report->status === 'submitted') {
                $report->status = 'under_review';
                $report->save();
            }

            $this->notifyReporter($report, new AdrFeedbackReceived($report, $feedback));

            return $feedback;
        });
    }

    public function markReviewed(AdrReport $report): void
    {
        DB::transaction(function () use ($report) {
            $report->status = 'reviewed';
            $report->reviewed_at = now();
            $report->save();

            $this->notifyReporter($report, new AdrReportClosed($report));
        });
    }

    private function notifyReporter(AdrReport $report, $notification): void
    {
        $user = $report->member?->user;
        if ($user !== null) {
            Notification::send($user, $notification);
        }
    }
}
```

- [ ] **Step 5: Re-run → PASS, commit**

```bash
git add app/Services/Adr/AdrFeedbackService.php app/Notifications/Adr/ tests/Unit/Services/Adr/AdrFeedbackServiceTest.php
git commit -m "feat(adr): add AdrFeedbackService + notifications"
```

---

## Task B24: Admin nav + ReportListPage Livewire

**Files:**
- Create: `app/Livewire/Admin/Adr/ReportListPage.php`
- Create: `resources/views/livewire/admin/adr/report-list-page.blade.php`
- Create: `tests/Feature/Admin/Adr/ReportListPageTest.php`
- Modify: `routes/tenant-web.php`
- Modify: admin sidebar partial (verify exact path before editing)

- [ ] **Step 1: Failing test**

```php
<?php

namespace Tests\Feature\Admin\Adr;

use App\Livewire\Admin\Adr\ReportListPage;
use App\Models\AdminUser;
use App\Models\AdrReport;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ReportListPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_with_view_permission_sees_reports(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->givePermissionTo('adr.reports.view');

        AdrReport::factory()->count(3)->create();

        $this->actingAs($admin, 'admin');

        Livewire::test(ReportListPage::class)
            ->assertSee('ADR-')
            ->assertSeeText('Submitted');
    }

    public function test_admin_without_permission_cannot_access(): void
    {
        $admin = AdminUser::factory()->create();
        $this->actingAs($admin, 'admin');

        $this->get('/admin/adr/reports')->assertStatus(403);
    }

    public function test_status_filter_narrows_results(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->givePermissionTo('adr.reports.view');
        $this->actingAs($admin, 'admin');

        AdrReport::factory()->create(['drug_name' => 'AlphaDrug']);
        AdrReport::factory()->reviewed()->create(['drug_name' => 'BetaDrug']);

        Livewire::test(ReportListPage::class)
            ->set('statusFilter', 'reviewed')
            ->assertSee('BetaDrug')
            ->assertDontSee('AlphaDrug');
    }
}
```

- [ ] **Step 2: Run → FAIL**

- [ ] **Step 3: Implement Livewire component**

```php
<?php

namespace App\Livewire\Admin\Adr;

use App\Models\AdrReport;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
class ReportListPage extends Component
{
    use WithPagination;

    public string $statusFilter = '';
    public string $seriousnessFilter = '';
    public string $search = '';

    protected $queryString = ['statusFilter', 'seriousnessFilter', 'search'];

    public function mount(): void
    {
        abort_unless(auth('admin')->user()?->can('adr.reports.view'), 403);
    }

    public function updatingStatusFilter(): void { $this->resetPage(); }
    public function updatingSeriousnessFilter(): void { $this->resetPage(); }
    public function updatingSearch(): void { $this->resetPage(); }

    public function render()
    {
        $query = AdrReport::query()
            ->with('member')
            ->orderByDesc('submitted_at');

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }
        if ($this->seriousnessFilter !== '') {
            $query->where('seriousness', $this->seriousnessFilter);
        }
        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('drug_name', 'like', '%'.$this->search.'%')
                    ->orWhere('tracking_id', 'like', '%'.$this->search.'%')
                    ->orWhere('patient_initials', 'like', '%'.$this->search.'%');
            });
        }

        return view('livewire.admin.adr.report-list-page', [
            'reports' => $query->paginate(25),
            'statuses' => config('adr.enums.report_status'),
            'seriousness' => config('adr.enums.seriousness'),
        ]);
    }
}
```

- [ ] **Step 4: Implement Blade view**

```blade
<div class="p-6">
    <h1 class="text-2xl font-semibold mb-4">ADR Reports</h1>

    <div class="flex gap-3 mb-4">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search tracking ID, drug, patient initials" class="border rounded px-3 py-2 flex-1" />
        <select wire:model.live="statusFilter" class="border rounded px-3 py-2">
            <option value="">All statuses</option>
            @foreach ($statuses as $s)
                <option value="{{ $s['value'] }}">{{ $s['label'] }}</option>
            @endforeach
        </select>
        <select wire:model.live="seriousnessFilter" class="border rounded px-3 py-2">
            <option value="">All seriousness</option>
            @foreach ($seriousness as $s)
                <option value="{{ $s['value'] }}">{{ $s['label'] }}</option>
            @endforeach
        </select>
    </div>

    <table class="w-full text-sm border">
        <thead class="bg-gray-50">
            <tr>
                <th class="text-left p-2">Tracking ID</th>
                <th class="text-left p-2">Pharmacy</th>
                <th class="text-left p-2">Patient</th>
                <th class="text-left p-2">Drug</th>
                <th class="text-left p-2">Seriousness</th>
                <th class="text-left p-2">Status</th>
                <th class="text-left p-2">Submitted</th>
                <th class="text-right p-2">Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($reports as $report)
                <tr class="border-t">
                    <td class="p-2 font-mono">{{ $report->tracking_id }}</td>
                    <td class="p-2">{{ $report->pharmacy_name_snapshot }}</td>
                    <td class="p-2">{{ $report->patient_initials }} ({{ $report->patient_age }}y, {{ $report->patient_gender }})</td>
                    <td class="p-2">{{ $report->drug_name }}</td>
                    <td class="p-2">
                        <span class="px-2 py-1 rounded text-xs {{ $report->seriousness === 'serious' ? 'bg-red-100 text-red-800' : 'bg-gray-100' }}">
                            {{ $report->seriousness === 'serious' ? 'Serious' : 'Non-serious' }}
                        </span>
                    </td>
                    <td class="p-2">{{ $report->status }}</td>
                    <td class="p-2">{{ $report->submitted_at?->format('Y-m-d H:i') }}</td>
                    <td class="p-2 text-right">
                        <a href="{{ route('admin.adr.reports.show', $report->tracking_id) }}" class="text-blue-600 hover:underline">View</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="p-6 text-center text-gray-500">No ADR reports yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-4">{{ $reports->links() }}</div>
</div>
```

- [ ] **Step 5: Register route**

In `routes/tenant-web.php`, inside the admin group:

```php
use App\Livewire\Admin\Adr\ReportListPage;

Route::middleware(['auth:admin', 'module:adr_reporting'])->prefix('admin/adr')->group(function () {
    Route::get('reports', ReportListPage::class)->name('admin.adr.reports.index');
});
```

- [ ] **Step 6: Add nav entry to admin sidebar**

Read the existing admin sidebar partial (e.g., `resources/views/admin/_layouts/sidebar.blade.php` or wherever `business_directory` registers its nav entry — grep for "Business Directory" to find it). Follow the same pattern, add an "ADR Reports" entry under Documents that's hidden when the module is not installed:

```blade
@if (app(\App\Support\Modules\ModuleRegistry::class)->isInstalledForCurrentTenant('adr_reporting'))
    <a href="{{ route('admin.adr.reports.index') }}" class="...">
        <x-heroicon-o-shield-exclamation class="w-5 h-5" />
        ADR Reports
    </a>
@endif
```

- [ ] **Step 7: Re-run tests → PASS**

- [ ] **Step 8: Commit**

```bash
git add app/Livewire/Admin/Adr/ReportListPage.php resources/views/livewire/admin/adr/report-list-page.blade.php routes/tenant-web.php tests/Feature/Admin/Adr/ReportListPageTest.php resources/views/admin/_layouts/sidebar.blade.php
git commit -m "feat(adr): add admin ReportListPage Livewire + nav entry"
```

---

## Task B25: ReportDetailPage Livewire (with feedback composer)

**Files:**
- Create: `app/Livewire/Admin/Adr/ReportDetailPage.php`
- Create: `resources/views/livewire/admin/adr/report-detail-page.blade.php`
- Create: `tests/Feature/Admin/Adr/ReportDetailPageTest.php`
- Modify: `routes/tenant-web.php`

- [ ] **Step 1: Failing test**

```php
<?php

namespace Tests\Feature\Admin\Adr;

use App\Livewire\Admin\Adr\ReportDetailPage;
use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Notifications\Adr\AdrFeedbackReceived;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ReportDetailPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_send_feedback_and_status_transitions(): void
    {
        Notification::fake();

        $admin = AdminUser::factory()->create();
        $admin->givePermissionTo(['adr.reports.view', 'adr.reports.feedback']);

        $report = AdrReport::factory()->create(['status' => 'submitted']);

        $this->actingAs($admin, 'admin');

        Livewire::test(ReportDetailPage::class, ['trackingId' => $report->tracking_id])
            ->set('newFeedback', 'Please confirm dose.')
            ->call('sendFeedback')
            ->assertHasNoErrors()
            ->assertSee('Please confirm dose.');

        $this->assertSame('under_review', $report->fresh()->status);
        Notification::assertSentTo($report->member->user, AdrFeedbackReceived::class);
    }

    public function test_mark_reviewed_requires_under_review_status(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->givePermissionTo(['adr.reports.view', 'adr.reports.transition']);

        $report = AdrReport::factory()->underReview()->create();
        $this->actingAs($admin, 'admin');

        Livewire::test(ReportDetailPage::class, ['trackingId' => $report->tracking_id])
            ->call('markReviewed')
            ->assertHasNoErrors();

        $this->assertSame('reviewed', $report->fresh()->status);
    }
}
```

- [ ] **Step 2: Run → FAIL**

- [ ] **Step 3: Implement component**

```php
<?php

namespace App\Livewire\Admin\Adr;

use App\Models\AdrReport;
use App\Services\Adr\AdrFeedbackService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class ReportDetailPage extends Component
{
    public string $trackingId;
    public string $newFeedback = '';

    public function mount(string $trackingId): void
    {
        abort_unless(auth('admin')->user()?->can('adr.reports.view'), 403);
        $this->trackingId = $trackingId;
    }

    public function sendFeedback(AdrFeedbackService $service): void
    {
        abort_unless(auth('admin')->user()?->can('adr.reports.feedback'), 403);

        $this->validate([
            'newFeedback' => ['required', 'string', 'min:1', 'max:5000'],
        ]);

        $report = $this->loadReport();
        $service->send($report, auth('admin')->user(), $this->newFeedback);

        $this->newFeedback = '';
    }

    public function markReviewed(AdrFeedbackService $service): void
    {
        abort_unless(auth('admin')->user()?->can('adr.reports.transition'), 403);

        $report = $this->loadReport();
        if ($report->status !== 'under_review') {
            $this->addError('status', 'Report must be Under Review before it can be marked Reviewed.');
            return;
        }

        $service->markReviewed($report);
    }

    private function loadReport(): AdrReport
    {
        return AdrReport::with(['member', 'attachments', 'feedback.adminUser'])
            ->where('tracking_id', $this->trackingId)
            ->firstOrFail();
    }

    public function render()
    {
        return view('livewire.admin.adr.report-detail-page', [
            'report' => $this->loadReport(),
        ]);
    }
}
```

- [ ] **Step 4: Implement Blade view (key sections)**

```blade
<div class="p-6 max-w-4xl mx-auto">
    <a href="{{ route('admin.adr.reports.index') }}" class="text-blue-600 hover:underline">&larr; Back to reports</a>

    <h1 class="text-2xl font-semibold mt-2 mb-4">{{ $report->tracking_id }}</h1>

    {{-- Report card --}}
    <section class="bg-white border rounded p-4 mb-4">
        <h2 class="font-semibold mb-3">Report</h2>
        <dl class="grid grid-cols-2 gap-2 text-sm">
            <dt>Status</dt><dd>{{ $report->status }}</dd>
            <dt>Submitted</dt><dd>{{ $report->submitted_at?->format('Y-m-d H:i') }}</dd>
            <dt>Patient</dt><dd>{{ $report->patient_initials }}, {{ $report->patient_age }}y, {{ $report->patient_gender }}, {{ $report->patient_weight_kg ?? '—' }} kg</dd>
            <dt>Drug</dt><dd>{{ $report->drug_name }} {{ $report->drug_strength_dose }} ({{ $report->drug_route }})</dd>
            <dt>Therapy</dt><dd>{{ optional($report->therapy_from)->format('Y-m-d') ?? '—' }} → {{ optional($report->therapy_to)->format('Y-m-d') ?? '—' }}</dd>
            <dt>Reaction</dt><dd>{{ $report->reaction_description }}</dd>
            <dt>Onset</dt><dd>{{ optional($report->reaction_onset_date)->format('Y-m-d') ?? '—' }}</dd>
            <dt>Seriousness</dt><dd>{{ $report->seriousness }}</dd>
            <dt>Outcome</dt><dd>{{ $report->outcome ?? '—' }}</dd>
            <dt>Other meds</dt><dd>{{ $report->other_medicines ?? '—' }}</dd>
            <dt>Medical history</dt><dd>{{ $report->medical_history ?? '—' }}</dd>
            <dt>Comments</dt><dd>{{ $report->other_comments ?? '—' }}</dd>
        </dl>
    </section>

    {{-- Pharmacy card --}}
    <section class="bg-white border rounded p-4 mb-4">
        <h2 class="font-semibold mb-3">Pharmacy</h2>
        <p>{{ $report->pharmacy_name_snapshot }}</p>
        <p>DDA License: <span class="font-mono">{{ $report->dda_license_snapshot ?? '—' }}</span></p>
    </section>

    {{-- Attachments --}}
    @if ($report->attachments->isNotEmpty())
        <section class="bg-white border rounded p-4 mb-4">
            <h2 class="font-semibold mb-3">Attachments</h2>
            <ul class="space-y-2">
                @foreach ($report->attachments as $att)
                    <li>
                        <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('files.private', now()->addMinutes(60), ['path' => $att->path]) }}"
                           target="_blank" class="text-blue-600 hover:underline">
                            {{ $att->original_name }}
                        </a>
                        <span class="text-gray-500 text-sm">({{ number_format($att->size_bytes / 1024, 1) }} KB)</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Feedback thread --}}
    <section class="bg-white border rounded p-4 mb-4">
        <h2 class="font-semibold mb-3">Feedback Thread</h2>
        @forelse ($report->feedback as $f)
            <div class="border-l-2 border-blue-300 pl-3 mb-3">
                <p class="text-sm text-gray-600">{{ $f->adminUser?->name ?? 'Admin' }} · {{ $f->created_at->format('Y-m-d H:i') }}</p>
                <p>{{ $f->message }}</p>
            </div>
        @empty
            <p class="text-gray-500">No feedback yet.</p>
        @endforelse

        @can('adr.reports.feedback')
            <form wire:submit.prevent="sendFeedback" class="mt-4">
                <textarea wire:model="newFeedback" rows="3" class="w-full border rounded p-2" placeholder="Send feedback to the pharmacy..."></textarea>
                @error('newFeedback') <p class="text-red-600 text-sm">{{ $message }}</p> @enderror
                <button type="submit" class="mt-2 bg-blue-600 text-white px-4 py-2 rounded">Send Feedback</button>
            </form>
        @endcan
    </section>

    {{-- Status actions --}}
    @can('adr.reports.transition')
        <section>
            @if ($report->status === 'under_review')
                <button wire:click="markReviewed" class="bg-green-600 text-white px-4 py-2 rounded">Mark as Reviewed</button>
            @else
                <p class="text-gray-500 text-sm">Status is {{ $report->status }}. "Mark as Reviewed" is only available when status is Under Review.</p>
            @endif
            @error('status') <p class="text-red-600 text-sm">{{ $message }}</p> @enderror
        </section>
    @endcan
</div>
```

- [ ] **Step 5: Register route**

```php
Route::get('reports/{trackingId}', ReportDetailPage::class)->name('admin.adr.reports.show');
```

- [ ] **Step 6: Re-run → PASS, commit**

```bash
git add app/Livewire/Admin/Adr/ReportDetailPage.php resources/views/livewire/admin/adr/report-detail-page.blade.php routes/tenant-web.php tests/Feature/Admin/Adr/ReportDetailPageTest.php
git commit -m "feat(adr): add admin ReportDetailPage with feedback composer"
```

---

## Task B26: AdrExportService + ReportExportPage (CSV)

**Files:**
- Create: `app/Services/Adr/AdrExportService.php`
- Create: `app/Livewire/Admin/Adr/ReportExportPage.php`
- Create: `resources/views/livewire/admin/adr/report-export-page.blade.php`
- Create: `tests/Feature/Admin/Adr/ReportExportPageTest.php`
- Modify: `routes/tenant-web.php`

- [ ] **Step 1: Implement AdrExportService**

```php
<?php

namespace App\Services\Adr;

use App\Models\AdrReport;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdrExportService
{
    public function csvStream(Builder $query, string $filename): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        return new StreamedResponse(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Tracking ID', 'Status', 'Submitted At', 'Pharmacy', 'DDA License',
                'Patient Initials', 'Patient Age', 'Patient Gender', 'Patient Weight (kg)',
                'Drug Name', 'Strength/Dose', 'Route', 'Therapy From', 'Therapy To',
                'Reaction', 'Onset', 'Seriousness', 'Outcome',
                'Other Medicines', 'Medical History', 'Other Comments',
            ]);

            $query->orderByDesc('submitted_at')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->tracking_id, $r->status, $r->submitted_at,
                        $r->pharmacy_name_snapshot, $r->dda_license_snapshot,
                        $r->patient_initials, $r->patient_age, $r->patient_gender, $r->patient_weight_kg,
                        $r->drug_name, $r->drug_strength_dose, $r->drug_route, $r->therapy_from, $r->therapy_to,
                        $r->reaction_description, $r->reaction_onset_date, $r->seriousness, $r->outcome,
                        $r->other_medicines, $r->medical_history, $r->other_comments,
                    ]);
                }
            });

            fclose($out);
        }, 200, $headers);
    }
}
```

- [ ] **Step 2: Test export**

```php
<?php

namespace Tests\Feature\Admin\Adr;

use App\Models\AdminUser;
use App\Models\AdrReport;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ReportExportPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_route_returns_csv_for_admins_with_export_permission(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->givePermissionTo(['adr.reports.view', 'adr.reports.export']);
        $this->actingAs($admin, 'admin');

        AdrReport::factory()->count(2)->create(['drug_name' => 'TestDrug']);

        $response = $this->get('/admin/adr/reports/export?download=1');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
        $this->assertStringContainsString('TestDrug', $response->streamedContent());
    }
}
```

- [ ] **Step 3: Implement ReportExportPage Livewire (filter UI + download action)**

```php
<?php

namespace App\Livewire\Admin\Adr;

use App\Models\AdrReport;
use App\Services\Adr\AdrExportService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class ReportExportPage extends Component
{
    public string $statusFilter = '';
    public string $seriousnessFilter = '';
    public string $dateFrom = '';
    public string $dateTo = '';

    public function mount(): void
    {
        abort_unless(auth('admin')->user()?->can('adr.reports.export'), 403);

        if (request()->boolean('download')) {
            return $this->download(app(AdrExportService::class));
        }
    }

    public function download(AdrExportService $svc)
    {
        abort_unless(auth('admin')->user()?->can('adr.reports.export'), 403);

        $query = AdrReport::query();
        if ($this->statusFilter !== '') $query->where('status', $this->statusFilter);
        if ($this->seriousnessFilter !== '') $query->where('seriousness', $this->seriousnessFilter);
        if ($this->dateFrom !== '') $query->whereDate('submitted_at', '>=', $this->dateFrom);
        if ($this->dateTo !== '') $query->whereDate('submitted_at', '<=', $this->dateTo);

        return $svc->csvStream($query, 'adr-reports-'.now()->format('Y-m-d-His').'.csv');
    }

    public function render()
    {
        return view('livewire.admin.adr.report-export-page', [
            'statuses' => config('adr.enums.report_status'),
            'seriousness' => config('adr.enums.seriousness'),
        ]);
    }
}
```

Blade view: filter form with date pickers + a "Generate CSV" button that submits with `download=1`.

- [ ] **Step 4: Register route + commit**

```php
Route::get('reports/export', ReportExportPage::class)->name('admin.adr.reports.export');
```

```bash
git add app/Services/Adr/AdrExportService.php app/Livewire/Admin/Adr/ReportExportPage.php resources/views/livewire/admin/adr/report-export-page.blade.php routes/tenant-web.php tests/Feature/Admin/Adr/ReportExportPageTest.php
git commit -m "feat(adr): add CSV export for admin reports"
```

---

# PHASE 6 — API tester sync + smoke

## Task B27: ApiEndpointDescriptionsSeeder additions (mandatory project rule)

**Files:**
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`

- [ ] **Step 1: Add 7 endpoint entries**

Append to the seeder array (preserve `<!-- auto-seeded -->` markers per the project's pattern — read the existing seeder first to follow the format exactly):

```php
[
    'method' => 'GET',
    'path' => '/api/v1/adr/meta',
    'category' => 'ADR',
    'description' => "<!-- auto-seeded -->\nReturns enums (gender, route, seriousness, outcome, status), attachment limits, and field length caps for the ADR submission form. Public endpoint; cache 24h client-side.",
],
[
    'method' => 'GET',
    'path' => '/api/v1/adr/eligibility',
    'category' => 'ADR',
    'description' => "<!-- auto-seeded -->\nWhether the logged-in member can submit an ADR report. Returns {eligible, reason_code, reason, pharmacy}. Reason codes: MEMBERSHIP_INACTIVE, NO_DDA_LICENSE.",
],
[
    'method' => 'POST',
    'path' => '/api/v1/adr/reports',
    'category' => 'ADR',
    'description' => "<!-- auto-seeded -->\nSubmit a new ADR report. Multipart form (attachments[] up to 3 files, 5MB each, image/* + pdf). Returns 201 with tracking_id. 422 for validation, 403 for eligibility errors.",
],
[
    'method' => 'GET',
    'path' => '/api/v1/adr/reports',
    'category' => 'ADR',
    'description' => "<!-- auto-seeded -->\nList caller's own ADR reports (cursor pagination). Filters: ?status=submitted|under_review|reviewed. Each item includes has_unread_feedback flag.",
],
[
    'method' => 'GET',
    'path' => '/api/v1/adr/reports/{tracking_id}',
    'category' => 'ADR',
    'description' => "<!-- auto-seeded -->\nShow a single ADR report (caller's own only). Includes patient/drug/reaction/additional sections, pharmacy snapshot, attachments, and feedback thread.",
],
[
    'method' => 'GET',
    'path' => '/api/v1/adr/reports/{tracking_id}/attachments/{id}',
    'category' => 'ADR',
    'description' => "<!-- auto-seeded -->\nReturn a short-lived signed URL (60min) to download a private attachment file.",
],
[
    'method' => 'POST',
    'path' => '/api/v1/adr/reports/{tracking_id}/feedback/read',
    'category' => 'ADR',
    'description' => "<!-- auto-seeded -->\nMark all unread feedback messages on a report as read. Returns {unread_count: 0}.",
],
```

- [ ] **Step 2: Run sync command**

```bash
php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```
Expected: no errors; 7 new entries created in `api_endpoints` (or whatever table holds them).

- [ ] **Step 3: Commit**

```bash
git add database/seeders/ApiEndpointDescriptionsSeeder.php
git commit -m "feat(adr): register 7 ADR endpoints in ApiEndpointDescriptionsSeeder"
```

---

## Task B28: End-to-end smoke test

**Files:**
- Create: `tests/Feature/Adr/EndToEndTest.php`

- [ ] **Step 1: Write smoke test**

```php
<?php

namespace Tests\Feature\Adr;

use App\Models\AdminUser;
use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use App\Notifications\Adr\AdrFeedbackReceived;
use App\Notifications\Adr\AdrReportClosed;
use App\Services\Adr\AdrFeedbackService;
use App\Support\Modules\ModuleStateService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class EndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_cycle_submit_review_close(): void
    {
        Notification::fake();
        Storage::fake('private');

        app(ModuleStateService::class)->setInstalled('adr_reporting', true);

        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true, 'name' => 'Test Pharmacy']);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id, 'dda_license_no' => 'DDA-XYZ']);

        // 1. Pharmacy submits
        Sanctum::actingAs($user);
        $payload = [
            'patient_initials' => 'ABC',
            'patient_age' => 35,
            'patient_gender' => 'male',
            'drug_name' => 'Paracetamol',
            'reaction_description' => 'Skin rash.',
            'seriousness' => 'non_serious',
            'attachments' => [UploadedFile::fake()->image('rash.jpg')],
        ];
        $tid = $this->postJson('/api/v1/adr/reports', $payload)
            ->assertCreated()
            ->json('data.tracking_id');

        // 2. Pharmacy sees it in list
        $this->getJson('/api/v1/adr/reports')
            ->assertOk()
            ->assertJsonPath('data.0.tracking_id', $tid);

        // 3. Admin sends feedback (uses service directly to avoid Livewire boot)
        $report = \App\Models\AdrReport::where('tracking_id', $tid)->first();
        $admin = AdminUser::factory()->create();
        app(AdrFeedbackService::class)->send($report, $admin, 'Confirm dose?');

        // 4. Pharmacy sees status flipped + feedback
        $this->getJson("/api/v1/adr/reports/{$tid}")
            ->assertOk()
            ->assertJsonPath('data.status', 'under_review')
            ->assertJsonPath('data.feedback.0.message', 'Confirm dose?');

        Notification::assertSentTo($user, AdrFeedbackReceived::class);

        // 5. Admin marks reviewed
        app(AdrFeedbackService::class)->markReviewed($report->fresh());

        $this->getJson("/api/v1/adr/reports/{$tid}")
            ->assertJsonPath('data.status', 'reviewed');

        Notification::assertSentTo($user, AdrReportClosed::class);
    }
}
```

- [ ] **Step 2: Run smoke**

```bash
php artisan test --filter=EndToEndTest
```
Expected: PASS.

- [ ] **Step 3: Run the full test suite**

```bash
composer test
```
Expected: all tests green.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Adr/EndToEndTest.php
git commit -m "test(adr): full submit→feedback→review smoke test"
```

---

# PHASE 7 — Final integration

## Task B29: Manually install module on NCDA tenant + smoke

- [ ] **Step 1: Install via superadmin UI or tinker**

```bash
php artisan tinker --execute="
\App\Models\Tenant::all()->each(function(\$t) {
    \$t->run(function() {
        app(\App\Support\Modules\ModuleStateService::class)->setInstalled('adr_reporting', false);
    });
});
\App\Models\Tenant::where('id','ncda')->first()->run(function() {
    app(\App\Support\Modules\ModuleStateService::class)->setInstalled('adr_reporting', true);
});
"
```
(Adjust tenant identifier as appropriate.)

- [ ] **Step 2: Hit endpoints from tenant subdomain**

```bash
curl -s https://ncda.fewaoms.com/api/v1/adr/meta | jq .data.attachments
```
Expected: JSON with `max_count: 3`.

- [ ] **Step 3: Open admin panel, verify "ADR Reports" appears in nav**

Visit `https://ncda.fewaoms.com/admin/adr/reports`. Empty list expected.

## Task B30: Open PR

- [ ] **Step 1: Push and open PR**

```bash
git push -u origin feature/adr-reporting
gh pr create --title "feat(adr): ADR Reporting module (backend)" --body "$(cat <<'EOF'
## Summary
- Implements the backend (REST API + admin Livewire panel) for the ADR Reporting module per [the design spec](docs/superpowers/specs/2026-05-12-adr-reporting-design.md).
- 5 new tenant-scoped tables, 7 REST endpoints, 3 admin pages, full TDD.
- Mobile (Flutter) work proceeds in parallel against the spec's API contract; mobile plan to follow.

## Test plan
- [ ] `composer test` — full suite green
- [ ] Install `adr_reporting` module on staging NCDA tenant
- [ ] Submit a sample ADR via curl (see Task B29 in plan)
- [ ] Verify admin sees the report at /admin/adr/reports
- [ ] Send feedback as admin → confirm pharmacy notification fires
- [ ] Mark reviewed → confirm closing notification fires
- [ ] Export CSV → verify all 21 columns present

🤖 Generated with [Claude Code](https://claude.com/claude-code)
EOF
)"
```

- [ ] **Step 2: Restore stashed training-module WIP after merge**

```bash
git switch feature/training-module
git stash pop  # restores migration
git stash pop  # restores founding-member tests
```

---

## Mobile Track Reference (companion plan TBD)

The Flutter team can begin work in parallel using:

- **API contract** — [spec Section 3, "REST API surface"](../specs/2026-05-12-adr-reporting-design.md#rest-api-surface)
- **Sample payloads for mocks** — same spec, "Sample payloads for mobile mocks" subsection
- **Feature module layout** — [spec Section 5, "Mobile app"](../specs/2026-05-12-adr-reporting-design.md#mobile-app-flutter--clients_appsncda)
- **Mockup reference** — Yellow Card Nepal screens 1–11 attached to the brainstorming session

Suggested mobile build order:
1. Scaffold `lib/features/adr/` directory tree per spec
2. Place fixtures under `assets/mocks/adr/` matching spec's sample payloads
3. Build `AdrRepositoryMock` returning fixtures, `AdrRepositoryImpl` returning `Future.error(UnimplementedError())` initially
4. Build all BLoCs and pages against `AdrRepositoryMock`
5. Switch DI to `AdrRepositoryImpl` and wire Dio once Backend Phase 2–3 is on staging
6. Integration test on staging tenant

A dedicated mobile plan with bite-sized tasks should be written after Backend Phase 2 lands (i.e., once `/adr/meta` and `/adr/eligibility` are live and shape-stable on staging).
