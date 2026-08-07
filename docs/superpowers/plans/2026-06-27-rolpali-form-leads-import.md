# Rolpali Form-Leads → Membership Import — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Import the 10 real submissions of Rolpali's custom Form #1 into the membership-request review pipeline — creating user accounts, two membership types, mirrored registration fields, attaching payment slips, and closing the form — via one idempotent, tenant-scoped artisan command with `--dry-run`.

**Architecture:** A testable service `FormSubmissionMembershipImporter` does all the work (ensure types → ensure registration fields → per-submission: create user, create request + field values, re-file slip/photo). A thin artisan command `forms:import-rolpali-leads` resolves the tenant, runs the service inside tenant context, and prints a mapping table. A tiny additive tenant migration adds `source_form_submission_id` to `membership_requests` for idempotency + provenance.

**Tech Stack:** Laravel 11, stancl/tenancy (multi-DB), PHPUnit feature tests, MySQL/MariaDB.

## Global Constraints

- Tenant: `rolpali-sewa` (DB `tenantrolpali-sewa`). Source: Form #1 ("General Membership Application Form").
- Import submission ids **3, 6, 7, 8, 9, 10, 11, 12, 13, 14**; **skip 1, 2, 4, 5** (junk) — pass skip list as arg, do not hard-code junk in the service.
- Account password for all imported users: **`12345678`** (plain — `User.password` has the `hashed` cast; never call bcrypt yourself).
- `submitted_via = 'admin_import'`; `status = 'pending_review'`; `payment_status ∈ {pending, not_required, paid}`.
- Two types: **Lifetime** (`is_lifetime=true`, `payment_mode='paid'`, `default_renewal_charge=10000`, `period_months=null`) and **General** (`is_lifetime=false`, `payment_mode='paid'`, `default_renewal_charge=500`, `period_months=12`). `code_numeric` is a unique 2-digit string.
- Type mapping: form `membership_type` answer `lifetime`→Lifetime; `new-general`/`renewal-general`→General.
- Payment mapping: form `payment_status` answer `already`→request `paid`; `new`/blank→request `pending`.
- Registration fields are created **idempotently by `code`**; valid `field_type` ∈ {text,number,email,phone,date,select,radio,checkbox,location} (NO file/textarea — long text → `text`).
- Idempotency everywhere: re-running the command must NOT create duplicates (guard on `source_form_submission_id`, `users.email`, `registration_fields.code`, type name/code).
- `--dry-run` writes NOTHING and prints the full mapping table.
- Built-in field mapping: `full_name`→`name`, `contact_number`→`phone` (only if clean+unique digits, else null), `email`→`email`, `current_address`→`user_address`.
- Custom registration fields (all `text` unless noted): `fathers_name`, `grandfathers_name`, `gender`(select male/female/other), `date_of_birth`(date), `citizenship_number`, `permanent_address`, `educational_qualification`, `profession`, `reason_for_joining`, `social_service_experience`. Photo (`applicant_photo_2`) → user `profile_photo_file_id`. Slip (`payment_slip`) → request `payment_slip_file_id`.

---

## File Structure

- **Create** `database/migrations/tenant/2026_06_27_090000_add_source_form_submission_id_to_membership_requests_table.php` — nullable `source_form_submission_id` + index.
- **Create** `app/Services/Membership/FormSubmissionMembershipImporter.php` — the importer (all logic, testable).
- **Create** `app/Console/Commands/ImportRolpaliFormLeadsCommand.php` — thin CLI wrapper (`forms:import-rolpali-leads`), tenant resolution + `--dry-run` + table output.
- **Create** `tests/Feature/Membership/FormSubmissionMembershipImporterTest.php` — feature tests (run inside a tenant test context).

---

### Task 1: Migration — `source_form_submission_id` on `membership_requests`

**Files:**
- Create: `database/migrations/tenant/2026_06_27_090000_add_source_form_submission_id_to_membership_requests_table.php`

**Interfaces:**
- Produces: column `membership_requests.source_form_submission_id` (nullable unsignedBigInteger, indexed) used by the importer for idempotency/provenance.

- [ ] **Step 1: Write the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('membership_requests', 'source_form_submission_id')) {
                $table->unsignedBigInteger('source_form_submission_id')->nullable()->after('submitted_via');
                $table->index('source_form_submission_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('membership_requests', function (Blueprint $table) {
            if (Schema::hasColumn('membership_requests', 'source_form_submission_id')) {
                $table->dropIndex(['source_form_submission_id']);
                $table->dropColumn('source_form_submission_id');
            }
        });
    }
};
```

- [ ] **Step 2: Add `source_form_submission_id` to `MembershipRequest::$fillable`** in `app/Models/MembershipRequest.php` (append to the fillable array).

- [ ] **Step 3: Run the tenant migration against the test tenant** and confirm the column exists. Commit.

```bash
git add database/migrations/tenant/2026_06_27_090000_add_source_form_submission_id_to_membership_requests_table.php app/Models/MembershipRequest.php
git commit -m "feat(membership): add source_form_submission_id for form-lead import provenance"
```

---

### Task 2: Importer service — types + registration fields (idempotent setup)

**Files:**
- Create: `app/Services/Membership/FormSubmissionMembershipImporter.php`
- Test: `tests/Feature/Membership/FormSubmissionMembershipImporterTest.php`

**Interfaces:**
- Consumes: `App\Models\{MembershipType, RegistrationField, Form, FormField, FormSubmission, MembershipRequest, MembershipRequestFieldValue, User, File}`; `App\Services\Membership\RegistrationFieldService::setForMembershipTypes(RegistrationField, array $typeIds)`.
- Produces:
  - `ensureTypes(): array` → `['lifetime' => MembershipType, 'general' => MembershipType]`
  - `ensureRegistrationFields(array $typeIds): Collection<RegistrationField>` (keyed by `code`)
  - constant `REGISTRATION_FIELDS` (the field definitions array, see below)

- [ ] **Step 1: Write failing test for `ensureTypes()` idempotency**

```php
public function test_ensure_types_creates_lifetime_and_general_once(): void
{
    $importer = app(\App\Services\Membership\FormSubmissionMembershipImporter::class);

    $first = $importer->ensureTypes();
    $second = $importer->ensureTypes(); // re-run

    $this->assertSame($first['lifetime']->id, $second['lifetime']->id);
    $this->assertSame($first['general']->id, $second['general']->id);
    $this->assertTrue($first['lifetime']->is_lifetime);
    $this->assertEquals('10000.00', (string) $first['lifetime']->default_renewal_charge);
    $this->assertEquals('500.00', (string) $first['general']->default_renewal_charge);
    $this->assertEquals('paid', $first['lifetime']->payment_mode);
    $this->assertEquals(1, \App\Models\MembershipType::where('name_en', 'Lifetime')->count());
}
```

- [ ] **Step 2: Run it, confirm it fails** (class missing).

- [ ] **Step 3: Implement `ensureTypes()` + a `code_numeric` allocator**

```php
public function ensureTypes(): array
{
    return [
        'lifetime' => $this->ensureType('Lifetime', 'आजीवन सदस्य', true, 10000, null),
        'general'  => $this->ensureType('General', 'साधारण सदस्य', false, 500, 12),
    ];
}

private function ensureType(string $nameEn, string $nameNe, bool $lifetime, int $charge, ?int $months): MembershipType
{
    $existing = MembershipType::query()->where('name_en', $nameEn)->first();
    if ($existing) {
        return $existing;
    }

    return MembershipType::query()->create([
        'code_numeric' => $this->nextTypeCode(),
        'name_en' => $nameEn,
        'name_ne' => $nameNe,
        'is_lifetime' => $lifetime,
        'payment_mode' => 'paid',
        'default_renewal_charge' => $charge,
        'period_months' => $months,
        'is_active' => true,
        'order_index' => (int) MembershipType::query()->max('order_index') + 10,
    ]);
}

private function nextTypeCode(): string
{
    for ($i = 1; $i <= 99; $i++) {
        $code = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        if (! MembershipType::query()->where('code_numeric', $code)->exists()) {
            return $code;
        }
    }
    throw new \RuntimeException('No free 2-digit membership type code');
}
```

- [ ] **Step 4: Run the test, confirm it passes.**

- [ ] **Step 5: Write failing test for `ensureRegistrationFields()` idempotency + count**

```php
public function test_ensure_registration_fields_creates_ten_text_and_select_fields_once(): void
{
    $importer = app(\App\Services\Membership\FormSubmissionMembershipImporter::class);
    $types = $importer->ensureTypes();
    $ids = [$types['lifetime']->id, $types['general']->id];

    $importer->ensureRegistrationFields($ids);
    $importer->ensureRegistrationFields($ids); // re-run

    $this->assertEquals(10, \App\Models\RegistrationField::count());
    $gender = \App\Models\RegistrationField::where('code', 'gender')->firstOrFail();
    $this->assertEquals('select', $gender->field_type);
    $this->assertEqualsCanonicalizing(['male', 'female', 'other'], array_column($gender->options, 'value'));
    $dob = \App\Models\RegistrationField::where('code', 'date_of_birth')->firstOrFail();
    $this->assertEquals('date', $dob->field_type);
}
```

- [ ] **Step 6: Run it, confirm it fails.**

- [ ] **Step 7: Implement `REGISTRATION_FIELDS` + `ensureRegistrationFields()`**

```php
public const REGISTRATION_FIELDS = [
    ['code' => 'fathers_name',              'field_type' => 'text',   'label_en' => "Father's Name",            'label_ne' => 'बुबाको नाम'],
    ['code' => 'grandfathers_name',         'field_type' => 'text',   'label_en' => "Grandfather's Name",       'label_ne' => 'हजुरबुबाको नाम'],
    ['code' => 'gender',                    'field_type' => 'select', 'label_en' => 'Gender',                   'label_ne' => 'लिङ्ग',
     'options' => [['value' => 'male', 'label_en' => 'Male', 'label_ne' => 'पुरुष'], ['value' => 'female', 'label_en' => 'Female', 'label_ne' => 'महिला'], ['value' => 'other', 'label_en' => 'Other', 'label_ne' => 'अन्य']]],
    ['code' => 'date_of_birth',             'field_type' => 'date',   'label_en' => 'Date of Birth',            'label_ne' => 'जन्म मिति'],
    ['code' => 'citizenship_number',        'field_type' => 'text',   'label_en' => 'Citizenship Number',       'label_ne' => 'नागरिकता नम्बर'],
    ['code' => 'permanent_address',         'field_type' => 'text',   'label_en' => 'Permanent Address',        'label_ne' => 'स्थायी ठेगाना'],
    ['code' => 'educational_qualification', 'field_type' => 'text',   'label_en' => 'Educational Qualification','label_ne' => 'शैक्षिक योग्यता'],
    ['code' => 'profession',                'field_type' => 'text',   'label_en' => 'Profession',               'label_ne' => 'पेशा'],
    ['code' => 'reason_for_joining',        'field_type' => 'text',   'label_en' => 'Reason for Joining',       'label_ne' => 'सम्मिलित हुनुको कारण'],
    ['code' => 'social_service_experience', 'field_type' => 'text',   'label_en' => 'Social Service Experience','label_ne' => 'सामाजिक सेवाको अनुभव'],
];

public function ensureRegistrationFields(array $typeIds): \Illuminate\Support\Collection
{
    $order = (int) RegistrationField::query()->max('order_index');
    foreach (self::REGISTRATION_FIELDS as $def) {
        $field = RegistrationField::query()->firstOrCreate(
            ['code' => $def['code']],
            [
                'field_type' => $def['field_type'],
                'label_en' => $def['label_en'],
                'label_ne' => $def['label_ne'] ?? null,
                'options' => $def['options'] ?? null,
                'is_active' => true,
                'order_index' => $order += 10,
            ]
        );
        app(\App\Services\Membership\RegistrationFieldService::class)->setForMembershipTypes($field, $typeIds);
    }
    return RegistrationField::query()->get()->keyBy('code');
}
```

> Note: verify `RegistrationFieldService::setForMembershipTypes` signature against the codebase; if it differs, set `for_membership_type_ids = $typeIds` directly on each field and save.

- [ ] **Step 8: Run the test, confirm it passes. Commit.**

```bash
git add app/Services/Membership/FormSubmissionMembershipImporter.php tests/Feature/Membership/FormSubmissionMembershipImporterTest.php
git commit -m "feat(membership): importer scaffolding — ensure Lifetime/General types + mirrored registration fields"
```

---

### Task 3: Importer — per-submission mapping (user + request + field values)

**Files:**
- Modify: `app/Services/Membership/FormSubmissionMembershipImporter.php`
- Test: `tests/Feature/Membership/FormSubmissionMembershipImporterTest.php`

**Interfaces:**
- Produces:
  - `import(Form $form, array $skipIds, bool $dryRun): array` → list of row-result arrays: `['submission_id','name','email','type','payment_status','amount_due','has_slip','action']` where action ∈ `created|skipped_junk|skipped_exists|would_create`.
  - private helpers: `mapType(string $answer, array $types): MembershipType`, `mapPaymentStatus(?string $answer): string`, `cleanPhone(?string): ?string`, `reFile(?int $fileId, string $collection): ?File`, `writeFieldValues(MembershipRequest, array $answers, Collection $fields): void`.

- [ ] **Step 1: Write failing test for a full single-submission import** (seed a Form + FormField rows matching Form #1 keys + one FormSubmission with a lifetime/new answer set incl. a `payment_slip` file id; assert a User with hashed password `12345678`, a `pending_review` request on Lifetime with `payment_status=pending`, 10 field values written, `custom_field_values` populated, `payment_slip_file_id` set to a NEW File row whose `collection='payment_slip'`, and `source_form_submission_id` set).

```php
public function test_imports_one_lifetime_new_submission_fully(): void
{
    [$form, $fields] = $this->seedRolpaliForm();
    $slip = \App\Models\File::factory()->create(['scope' => 'private', 'collection' => 'form-uploads']);
    $sub = \App\Models\FormSubmission::create([
        'form_id' => $form->id,
        'answers' => [
            'membership_type' => 'lifetime', 'full_name' => 'Ram Bahadur', 'fathers_name' => 'Hari',
            'grandfathers_name' => 'Krishna', 'gender' => 'male', 'date_of_birth' => '1990-01-01',
            'citizenship_number' => '12-34', 'permanent_address' => 'Rolpa', 'current_address' => 'Ktm',
            'contact_number' => '9841000000', 'email' => 'ram@example.com',
            'educational_qualification' => 'BA', 'profession' => 'Teacher',
            'reason_for_joining_the_organization' => 'Service', 'social_service_experience' => '5y',
            'payment_status' => 'new', 'payment_slip' => $slip->id,
        ],
        'submitted_at' => now(),
    ]);
    $importer = app(\App\Services\Membership\FormSubmissionMembershipImporter::class);

    $importer->import($form, skipIds: [], dryRun: false);

    $user = \App\Models\User::where('email', 'ram@example.com')->firstOrFail();
    $this->assertTrue(\Illuminate\Support\Facades\Hash::check('12345678', $user->password));
    $req = \App\Models\MembershipRequest::where('user_id', $user->id)->firstOrFail();
    $this->assertEquals('pending_review', $req->status);
    $this->assertEquals('pending', $req->payment_status);
    $this->assertEquals('admin_import', $req->submitted_via);
    $this->assertEquals($sub->id, $req->source_form_submission_id);
    $this->assertTrue(\App\Models\MembershipType::find($req->membership_type_id)->is_lifetime);
    $this->assertEquals(10, $req->fieldValues()->count());
    $this->assertEquals('Hari', $req->custom_field_values['fathers_name']);
    $newSlip = \App\Models\File::find($req->payment_slip_file_id);
    $this->assertEquals('payment_slip', $newSlip->collection);
    $this->assertNotEquals($slip->id, $newSlip->id);
    $this->assertEquals($slip->path, $newSlip->path);
}
```

(`seedRolpaliForm()` is a test helper that creates the Form + the 18 FormField rows by `key`/`type` — write it in the test file.)

- [ ] **Step 2: Run it, confirm it fails.**

- [ ] **Step 3: Implement `import()` + helpers**

```php
public function import(Form $form, array $skipIds, bool $dryRun): array
{
    $types = $this->ensureTypes();
    $fields = $this->ensureRegistrationFields([$types['lifetime']->id, $types['general']->id]);
    $results = [];

    foreach ($form->submissions()->orderBy('id')->get() as $sub) {
        if (in_array($sub->id, $skipIds, true)) {
            $results[] = $this->row($sub, $types, 'skipped_junk');
            continue;
        }
        if (MembershipRequest::query()->where('source_form_submission_id', $sub->id)->exists()) {
            $results[] = $this->row($sub, $types, 'skipped_exists');
            continue;
        }
        if ($dryRun) {
            $results[] = $this->row($sub, $types, 'would_create');
            continue;
        }

        DB::transaction(function () use ($sub, $types, $fields, &$results) {
            $a = $sub->answers;
            $type = $this->mapType($a['membership_type'] ?? '', $types);
            $payStatus = $this->mapPaymentStatus($a['payment_status'] ?? null);

            $user = User::query()->firstOrCreate(
                ['email' => $a['email']],
                [
                    'name' => $a['full_name'] ?? ($a['email']),
                    'password' => '12345678', // hashed cast
                    'phone' => $this->cleanPhone($a['contact_number'] ?? null),
                    'email_verified_at' => now(),
                    'is_active' => true,
                ]
            );

            $photo = $this->reFile($a['applicant_photo_2'] ?? null, 'avatars');
            if ($photo && ! $user->profile_photo_file_id) {
                $user->forceFill(['profile_photo_file_id' => $photo->id])->save();
            }

            $req = MembershipRequest::query()->create([
                'user_id' => $user->id,
                'membership_type_id' => $type->id,
                'name' => $a['full_name'] ?? null,
                'phone' => $this->cleanPhone($a['contact_number'] ?? null),
                'email' => $a['email'] ?? null,
                'user_address' => $a['current_address'] ?? null,
                'custom_field_values' => $this->customJson($a, $fields),
                'status' => 'pending_review',
                'payment_status' => $payStatus,
                'submitted_via' => 'admin_import',
                'submitted_at' => $sub->submitted_at,
                'source_form_submission_id' => $sub->id,
                'payment_slip_file_id' => optional($this->reFile($a['payment_slip'] ?? null, 'payment_slip'))->id,
                'review_notes' => $this->originNote($a),
            ]);

            $this->writeFieldValues($req, $a, $fields);
            $results[] = $this->row($sub, $types, 'created');
        });
    }
    return $results;
}

private function mapType(string $answer, array $types): MembershipType
{
    return $answer === 'lifetime' ? $types['lifetime'] : $types['general'];
}

private function mapPaymentStatus(?string $answer): string
{
    return $answer === 'already' ? 'paid' : 'pending';
}

private function cleanPhone(?string $raw): ?string
{
    if (! $raw) return null;
    $digits = preg_replace('/\D+/', '', $raw);
    if (strlen($digits) < 7 || strlen($digits) > 15) return null;          // reject gibberish
    if (User::query()->where('phone', $digits)->exists()) return null;     // unique constraint guard
    return $digits;
}

private function reFile(?int $fileId, string $collection): ?File
{
    if (! $fileId) return null;
    $src = File::query()->find($fileId);
    if (! $src) return null;
    return File::query()->create([
        'disk' => $src->disk, 'path' => $src->path, 'original_name' => $src->original_name,
        'mime_type' => $src->mime_type, 'size' => $src->size, 'scope' => 'private',
        'collection' => $collection, 'meta_json' => $src->meta_json,
    ]);
}

private const CUSTOM_KEYS = [
    'fathers_name' => 'fathers_name', 'grandfathers_name' => 'grandfathers_name', 'gender' => 'gender',
    'date_of_birth' => 'date_of_birth', 'citizenship_number' => 'citizenship_number',
    'permanent_address' => 'permanent_address', 'educational_qualification' => 'educational_qualification',
    'profession' => 'profession', 'reason_for_joining_the_organization' => 'reason_for_joining',
    'social_service_experience' => 'social_service_experience',
];

private function customJson(array $a, $fields): array
{
    $out = [];
    foreach (self::CUSTOM_KEYS as $formKey => $code) {
        if (array_key_exists($formKey, $a) && $a[$formKey] !== null && $a[$formKey] !== '') {
            $out[$code] = $a[$formKey];
        }
    }
    return $out;
}

private function writeFieldValues(MembershipRequest $req, array $a, $fields): void
{
    foreach (self::CUSTOM_KEYS as $formKey => $code) {
        $val = $a[$formKey] ?? null;
        if ($val === null || $val === '') continue;
        $field = $fields->get($code);
        if (! $field) continue;
        MembershipRequestFieldValue::query()->create([
            'membership_request_id' => $req->id,
            'registration_field_id' => $field->id,
            'value' => is_array($val) ? json_encode($val) : $val,
        ]);
    }
}

private function originNote(array $a): string
{
    return 'Imported from Form #1 ('.($a['membership_type'] ?? 'n/a').', payment: '.($a['payment_status'] ?? 'n/a').').';
}

private function row(FormSubmission $sub, array $types, string $action): array
{
    $a = $sub->answers;
    $type = $this->mapType($a['membership_type'] ?? '', $types);
    $pay = $this->mapPaymentStatus($a['payment_status'] ?? null);
    return [
        'submission_id' => $sub->id, 'name' => $a['full_name'] ?? '', 'email' => $a['email'] ?? '',
        'type' => $type->name_en, 'payment_status' => $pay,
        'amount_due' => $pay === 'paid' ? 0 : (int) $type->default_renewal_charge,
        'has_slip' => ! empty($a['payment_slip']), 'action' => $action,
    ];
}
```

Add the imports at top of the service: `use App\Models\{Form, FormSubmission, MembershipRequest, MembershipRequestFieldValue, MembershipType, RegistrationField, User, File}; use Illuminate\Support\Facades\DB;`.

- [ ] **Step 4: Run the single-import test, confirm it passes.**

- [ ] **Step 5: Write failing tests for the remaining behaviors** and implement until green:
  - `test_already_paid_maps_to_paid_status` (answer `payment_status='already'` → request `paid`).
  - `test_new_general_and_renewal_general_both_map_to_general`.
  - `test_rerun_is_idempotent` (run `import` twice → exactly one user + one request per submission; second pass actions are `skipped_exists`).
  - `test_skip_ids_are_not_imported` (pass `skipIds:[1]` → that submission `skipped_junk`, no request).
  - `test_dry_run_writes_nothing` (`dryRun:true` → 0 users, 0 requests created; result actions `would_create`).
  - `test_gibberish_phone_becomes_null` (`contact_number='fasf'` → user.phone null).

- [ ] **Step 6: Run the full test file, confirm all pass. Commit.**

```bash
git add app/Services/Membership/FormSubmissionMembershipImporter.php tests/Feature/Membership/FormSubmissionMembershipImporterTest.php
git commit -m "feat(membership): per-submission import — user+request+field values, slip/photo re-file, idempotent"
```

---

### Task 4: Artisan command + close-form step

**Files:**
- Create: `app/Console/Commands/ImportRolpaliFormLeadsCommand.php`

**Interfaces:**
- Consumes: `FormSubmissionMembershipImporter::import()`, `App\Models\{Tenant, Form}`.
- Produces: CLI `forms:import-rolpali-leads {--tenant=rolpali-sewa} {--form=1} {--skip=1,2,4,5} {--dry-run} {--close-form}`.

- [ ] **Step 1: Implement the command**

```php
<?php

namespace App\Console\Commands;

use App\Models\Form;
use App\Models\MembershipType;
use App\Models\Tenant;
use App\Services\Membership\FormSubmissionMembershipImporter;
use Illuminate\Console\Command;

class ImportRolpaliFormLeadsCommand extends Command
{
    protected $signature = 'forms:import-rolpali-leads
        {--tenant=rolpali-sewa}
        {--form=1}
        {--skip=1,2,4,5}
        {--dry-run}
        {--close-form}';

    protected $description = 'One-time import of Rolpali Form #1 submissions into membership requests';

    public function handle(): int
    {
        $tenant = Tenant::query()->where('id', $this->option('tenant'))->first();
        if (! $tenant) {
            $this->error('Tenant not found: '.$this->option('tenant'));
            return self::FAILURE;
        }
        $skip = array_filter(array_map('intval', explode(',', (string) $this->option('skip'))));
        $dry = (bool) $this->option('dry-run');

        $tenant->run(function () use ($skip, $dry) {
            $form = Form::query()->findOrFail((int) $this->option('form'));
            $rows = app(FormSubmissionMembershipImporter::class)->import($form, $skip, $dry);

            $this->table(
                ['sub', 'name', 'email', 'type', 'pay', 'due', 'slip', 'action'],
                array_map(fn ($r) => [
                    $r['submission_id'], mb_strimwidth($r['name'], 0, 22, '…'), $r['email'],
                    $r['type'], $r['payment_status'], $r['amount_due'], $r['has_slip'] ? 'Y' : '', $r['action'],
                ], $rows)
            );
            $created = collect($rows)->where('action', 'created')->count();
            $would = collect($rows)->where('action', 'would_create')->count();
            $this->info($dry ? "DRY-RUN: would create {$would} requests." : "Created {$created} requests.");

            if (! $dry && $this->option('close-form')) {
                $form->update(['status' => 'closed']);
                MembershipType::query()->where('name_en', 'Default')->update(['is_active' => false]);
                $this->info('Form #1 closed; Default type deactivated.');
            }
        });

        return self::SUCCESS;
    }
}
```

- [ ] **Step 2: Verify it registers** (`php artisan list | grep import-rolpali`). Commit.

```bash
git add app/Console/Commands/ImportRolpaliFormLeadsCommand.php
git commit -m "feat(membership): forms:import-rolpali-leads command (dry-run, close-form, deactivate Default)"
```

---

### Task 5: Full-suite green + manual dry-run against a real tenant snapshot

- [ ] **Step 1: Run the whole membership test group** — `php artisan test --filter=FormSubmissionMembershipImporter` — all green.
- [ ] **Step 2: Run the broader membership suite** to catch regressions from the new fillable/migration — `php artisan test --filter=Membership`.
- [ ] **Step 3:** Hand back to the orchestrator for adversarial review + prod dry-run (do NOT run against prod from the worktree).

---

## Self-Review (against the spec)

- **Spec §3 decisions** → Tasks 2–4 (types, accounts, payment mapping, review-gate status, close form). ✅
- **Spec §4.2 registration fields** → Task 2 `REGISTRATION_FIELDS` (10 fields; photo handled as user photo per the no-file-type finding). ✅
- **Spec §4.3 built-in mapping** → Task 3 `import()`. ✅
- **Spec §4.4 file handling** → Task 3 `reFile()` (copy row into `payment_slip` / `avatars`). ✅
- **Spec §5 idempotency** → Task 1 column + Task 3 `source_form_submission_id` guard + `firstOrCreate`/`firstOrCreate` on user/fields/types; `--dry-run`. ✅
- **Spec §4.6 close form / registration intake** → Task 4 `--close-form` + Default deactivation; registration fields auto-surface in `/register`. ✅
- **Placeholder scan:** none — all steps carry real code. ✅
- **Type consistency:** `import(Form,$skipIds,$dryRun)`, `ensureTypes()`, `ensureRegistrationFields(array)`, `reFile(?int,string)`, `mapType`, `mapPaymentStatus` used consistently across tasks. ✅
- **Open verification (flagged for implementer):** exact `RegistrationFieldService::setForMembershipTypes` signature; `MembershipType` 2-digit `code_numeric` vs existing 4-char `_DF_` (allocator skips collisions); `File` factory existence for tests; whether `User` requires any extra non-null column in this tenant.

## Out of scope (later phases — separate plans)
- Phase 2: payment QR code + details on the membership payment step (web).
- Phase 3: same on mobile APKs (all apps — scope TBC).
- Phase 4: any additional web tests beyond this command's suite.
