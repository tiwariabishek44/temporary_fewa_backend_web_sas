# Multi-step Registration Wizard Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the minimal public `/register` (name+email+password) with a dynamic, mobile-first, multi-step Livewire wizard (type → account → details → documents → review → payment) that creates a `User` + a `pending_review` `MembershipRequest` from admin-controlled per-type fields and documents.

**Architecture:** One full-page Livewire component (`App\Livewire\Public\RegistrationWizard`), adapted from the existing `App\Livewire\User\ProfileCompletion` 5-step wizard, rendered through a dedicated minimal `public-wizard` layout that loads `@livewireScripts`. It reuses the existing dynamic-field engine (`RegistrationFieldService`), document requirements (`RequirementService`), submission (`RegistrationService::createAccount` + `completeProfile`), and the PR #158 payment services. Account is created at submit; payment (paid types) follows submission.

**Tech Stack:** Laravel 12, Livewire 3, Tailwind CSS 4, MySQL (two-database tenant test harness). Spec: `docs/superpowers/specs/2026-06-19-registration-multistep-wizard-design.md`.

## Global Constraints

- **Worktree:** all work on branch `feature/registration-wizard` in `web/.worktrees/feature-registration-wizard`. Verify branch in the same bash invocation as every commit; stage explicit paths only (never `git add -A`/`.`).
- **Tests run against this branch's code:** the worktree must have its **own `vendor` + `composer dump-autoload`** (or apply-to-main-and-test) or `php artisan test` silently tests `main`'s code. See Task 0.
- **Tenant feature tests** use `Tests\TestCase` + `use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;` (central + tenant DBs), mirroring `tests/Feature/Web/RegistrationFlowTest.php`.
- **Public pages have NO Alpine** except where `@livewireScripts` is explicitly loaded. The wizard's dedicated layout is the only public page that loads Livewire — do not add Livewire scripts to `layouts/public.blade.php`.
- **Design tokens only:** `text-text`, `text-text-muted`, `bg-brand-primary`, `bg-surface`, `bg-surface-alt`, `border-border`, `text-danger`, `text-success`. Sharp edges, no `dark:` variants.
- **Bilingual:** every user-facing string via `__('registration...')` / `__('profile_completion...')`; reuse existing keys in `lang/{en,ne}/registration.php` + `lang/{en,ne}/profile_completion.php`, add new keys to BOTH locales.
- **Field definition shape** (from `RegistrationFieldService::activeFieldsForMembershipType`): `['id','code','field_type','label_en','label_ne','placeholder_en','placeholder_ne','help_text_en','help_text_ne','options','validation_rules','requirement','order_index']`. `field_type` ∈ `text|number|email|phone|date|select|radio|checkbox|location`.
- **`fieldValues` init per type:** `checkbox => []`, `location => ['province_id'=>null,'district_id'=>null,'local_level_id'=>null]`, default `=> ''`.
- **Lifecycle invariant:** membership activates only on admin approval AND confirmed payment. The wizard must NOT auto-activate membership. After self-service payment the request stays `pending_review` (see Task 9 decision).
- **Worktree env reality (Task 0 outcome):** local PHP is 8.3.31 but the lock targets ≥8.4, so the worktree vendor was installed with `composer install --ignore-platform-reqs` (no runtime platform_check error observed). Tests use the shared committed test DBs `lak_101` (tenant/default) + `lak_100` (central) from `phpunit.xml`.
- **Test-harness recipe (REQUIRED — routes are module-gated):** `/register` lives behind `module:cms_pages`. Two test shapes:
  - **Livewire component tests** (`Livewire::test(RegistrationWizard::class)`) bypass HTTP middleware entirely and run on the default connection (`lak_101`) — no module setup needed; just seed `MembershipType`/`RegistrationField`/`DocumentType` rows.
  - **Full-page HTTP tests** (`$this->get('/register')`) MUST use this `setUp` (the `tests/Feature/Public/Recall/RecallShowBladeTest.php` pattern) or they 404:
    ```php
    use App\Http\Middleware\CheckModuleEnabled;
    use App\Models\AppSetting;
    use App\Support\Settings\Settings;
    use Illuminate\Auth\Middleware\Authenticate;
    use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
    use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            CheckModuleEnabled::class,
        ]); // do NOT bypass Authenticate — guest/auth behavior is under test
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.cms_pages'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }
    ```
    NOTE: the pre-existing `RegistrationFlowTest` fails identically on `main` (404) for this exact reason — Task 1 replaces it with the correct harness; this is not a regression introduced by this branch.

---

## Phase 1 — Dynamic multi-step wizard (no payment). Mergeable on its own.

At the end of Phase 1, `/register` is a working multi-step wizard. Free membership types complete end-to-end (account + pending_review request); paid types submit and land on a confirmation page that says payment will follow (Phase 2 adds the inline payment step).

### Task 0: Worktree test environment

**Files:** none (environment only).

- [ ] **Step 1: Give the worktree its own dependencies + autoloader**

```bash
cd web/.worktrees/feature-registration-wizard
[ -f .env ] || cp ../../.env .env   # copy the main checkout's env if absent
composer install --no-interaction   # own vendor (do NOT rely on main's symlinked vendor)
composer dump-autoload
```

- [ ] **Step 2: Confirm the baseline suite is green BEFORE changes**

Run: `php artisan test --filter=RegistrationFlowTest`
Expected: PASS (the existing simplified-flow test). If the test DB is unconfigured, set up the tenant test DB pair per `feedback_parallel_worktree_testing`, then re-run.

- [ ] **Step 3: No commit** (environment only).

---

### Task 1: Route + minimal layout + component skeleton + full-page smoke test

**Files:**
- Create: `app/Livewire/Public/RegistrationWizard.php`
- Create: `resources/views/livewire/public/registration-wizard.blade.php`
- Create: `resources/views/layouts/public-wizard.blade.php`
- Modify: `routes/tenant-web.php:215-216` (repoint `/register`)
- Modify: `tests/Feature/Web/RegistrationFlowTest.php` (the simplified POST flow is removed)

**Interfaces:**
- Produces: `App\Livewire\Public\RegistrationWizard` full-page component with `public int $currentStep = 1;` rendered via `->layout('layouts.public-wizard', ['title' => __('registration.heading')])`.
- Produces route name `register.show` → `GET /register` → `RegistrationWizard::class`.

- [ ] **Step 1: Write the failing full-page smoke test**

Replace the body of `tests/Feature/Web/RegistrationFlowTest.php`:

```php
<?php

namespace Tests\Feature\Web;

use App\Http\Middleware\CheckModuleEnabled;
use App\Livewire\Public\RegistrationWizard;
use App\Models\AppSetting;
use App\Models\MembershipType;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegistrationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            CheckModuleEnabled::class,
        ]);
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.cms_pages'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_register_page_renders_the_wizard(): void
    {
        MembershipType::factory()->create(['is_active' => true]);

        $this->get('/register')
            ->assertOk()
            ->assertSeeLivewire(RegistrationWizard::class);
    }

    public function test_register_page_loads_livewire_scripts(): void
    {
        // Guards the full-page testing gap: Livewire::test() renders only the
        // fragment and would miss a 500 in the layout or a missing scripts tag.
        MembershipType::factory()->create(['is_active' => true]);

        $this->get('/register')
            ->assertOk()
            ->assertSee('livewire', false); // @livewireScripts marker present
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --filter=RegistrationFlowTest`
Expected: FAIL — `RegistrationWizard` class / `public-wizard` layout not found.

- [ ] **Step 3: Create the minimal layout**

`resources/views/layouts/public-wizard.blade.php` — minimal focused chrome that loads Livewire. Mirror the `<head>` of `resources/views/layouts/public.blade.php` (theme colors, favicon, fonts, `@vite`) but DROP the site nav/footer/ticker/breadcrumbs, and ADD Livewire directives:

```blade
@php
    use App\Support\Settings\Settings;
    use App\Support\Theme\Theme;
    $locale = app()->getLocale();
    $orgName = Settings::get("org.name_{$locale}", Settings::get('org.name_en'));
    $theme = Theme::all();
    $themeColors = Theme::colors();
    $faviconUrl = $theme['theme.logo.favicon_path'] ?? asset('icons/favicon.png');
    $logoUrl = $theme['theme.logo.primary_path'] ?? null;
    $pageTitle = trim((string) ($title ?? ''));
    $fullTitle = $pageTitle ? $pageTitle.' — '.$orgName : $orgName;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" class="overflow-x-clip">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $fullTitle }}</title>
    <link rel="icon" type="image/png" href="{{ $faviconUrl }}">
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=open-sans:400,500,600&display=swap" media="print" onload="this.media='all'">
    <style>
        :root {
            @foreach ($themeColors as $key => $value) --color-{{ $key }}: {{ $value }}; @endforeach
        }
        [x-cloak] { display: none !important; }
    </style>
    @if (! app()->environment('testing') && (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    @livewireStyles
    @stack('head')
</head>
<body class="min-h-screen bg-surface-alt text-text antialiased">
    <header class="border-b border-border bg-surface">
        <div class="mx-auto flex max-w-3xl items-center justify-between px-4 py-3">
            <a href="{{ url('/') }}" class="flex items-center gap-2">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $orgName }}" class="h-8 w-auto">
                @else
                    <span class="text-sm font-semibold text-text">{{ $orgName }}</span>
                @endif
            </a>
            <x-nav.language-switcher />
        </div>
    </header>
    <main class="mx-auto max-w-3xl px-4 py-6 sm:py-10">
        {{ $slot }}
    </main>
    @livewireScripts
    @stack('scripts')
</body>
</html>
```

Note: the switcher component is `resources/views/components/nav/language-switcher.blade.php` → `<x-nav.language-switcher />`. It uses vanilla JS in `app.js` (`data-language-root`) and posts to `route('locale.store')`. If it renders standalone without errors, keep it; if it assumes parent-nav context and breaks, omit it for Phase 1 and add a plain `<form>` posting to `route('locale.store')` instead. `MembershipType::factory()` and `User::factory()` already exist — no factory creation needed.

- [ ] **Step 4: Create the component skeleton**

`app/Livewire/Public/RegistrationWizard.php`:

```php
<?php

namespace App\Livewire\Public;

use App\Livewire\Concerns\InteractsWithToasts;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class RegistrationWizard extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public int $currentStep = 1;

    public function render(): View
    {
        return view('livewire.public.registration-wizard')
            ->layout('layouts.public-wizard', ['title' => __('registration.heading')]);
    }
}
```

- [ ] **Step 5: Create a placeholder view**

`resources/views/livewire/public/registration-wizard.blade.php`:

```blade
<div>
    <h1 class="text-xl font-semibold text-text">{{ __('registration.heading') }}</h1>
    {{-- steps added in later tasks --}}
</div>
```

- [ ] **Step 6: Repoint the route**

In `routes/tenant-web.php`, inside the `module:cms_pages` → `guest:web` group, replace lines 215-216:

```php
Route::get('/register', \App\Livewire\Public\RegistrationWizard::class)->name('register.show');
```

(Remove the `POST /register` line and the `[RegistrationController::class, 'store']` reference. Leave the Google auth routes untouched.)

- [ ] **Step 7: Run the test to verify it passes**

Run: `php artisan test --filter=RegistrationFlowTest`
Expected: PASS (both tests). If `MembershipType::factory()` is missing, create `database/factories/MembershipTypeFactory.php` with sensible defaults (`name_en`, `name_ne`, `code_numeric`, `is_active`, `payment_mode => 'free'`, `default_renewal_charge => 0`) and add the `HasFactory` trait to the model if absent.

- [ ] **Step 8: Commit**

```bash
cd web/.worktrees/feature-registration-wizard
[ "$(git branch --show-current)" = "feature/registration-wizard" ] || { echo ABORT; exit 1; }
git add app/Livewire/Public/RegistrationWizard.php resources/views/livewire/public/registration-wizard.blade.php resources/views/layouts/public-wizard.blade.php routes/tenant-web.php tests/Feature/Web/RegistrationFlowTest.php
git commit -m "feat(registration): full-page wizard skeleton at /register"
```

---

### Task 2: Step 1 — membership type selection

**Files:**
- Modify: `app/Livewire/Public/RegistrationWizard.php`
- Modify: `resources/views/livewire/public/registration-wizard.blade.php`
- Test: `tests/Feature/Web/RegistrationWizardTest.php` (new)

**Interfaces:**
- Consumes: `App\Models\MembershipType::query()->where('is_active',true)->ordered()`, `App\Services\Registration\RegistrationFieldService::activeFieldsForMembershipType(int)`, `App\Services\Documents\RequirementService::activeRequirementsForMembershipType(int)`.
- Produces: properties `?int $membershipTypeId`, `array $membershipTypes`, `array $fields`, `array $fieldValues`, `array $documentRequirements`; method `selectType()` advancing `currentStep` 1→2.

- [ ] **Step 1: Write the failing test**

`tests/Feature/Web/RegistrationWizardTest.php`:

```php
<?php

namespace Tests\Feature\Web;

use App\Livewire\Public\RegistrationWizard;
use App\Models\MembershipType;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegistrationWizardTest extends TestCase
{
    use RefreshDatabase;

    public function test_selecting_a_membership_type_advances_to_account_step(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);

        Livewire::test(RegistrationWizard::class)
            ->assertSet('currentStep', 1)
            ->set('membershipTypeId', $type->id)
            ->call('selectType')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 2);
    }

    public function test_membership_type_is_required(): void
    {
        Livewire::test(RegistrationWizard::class)
            ->call('selectType')
            ->assertHasErrors('membershipTypeId');
    }
}
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=RegistrationWizardTest`
Expected: FAIL — `selectType` undefined.

- [ ] **Step 3: Add mount + selectType (mirror ProfileCompletion:55-85,195-217)**

Add to `RegistrationWizard`:

```php
use App\Models\MembershipType;
use App\Services\Documents\RequirementService;
use App\Services\Registration\RegistrationFieldService;

public ?int $membershipTypeId = null;
public array $membershipTypes = [];
public array $fields = [];
public array $fieldValues = [];
public array $documentRequirements = [];

public function mount(): void
{
    $this->membershipTypes = MembershipType::query()
        ->where('is_active', true)
        ->ordered()
        ->get()
        ->map(fn ($t) => [
            'id' => $t->id,
            'name_en' => $t->name_en,
            'name_ne' => $t->name_ne,
            'default_renewal_charge' => (float) $t->default_renewal_charge,
            'period_months' => $t->period_months,
        ])
        ->all();
}

public function selectType(): void
{
    $this->validate(['membershipTypeId' => ['required', 'integer', 'exists:membership_types,id']]);

    $this->fields = app(RegistrationFieldService::class)
        ->activeFieldsForMembershipType($this->membershipTypeId)->all();

    foreach ($this->fields as $field) {
        if (! isset($this->fieldValues[$field['code']])) {
            $this->fieldValues[$field['code']] = match ($field['field_type']) {
                'checkbox' => [],
                'location' => ['province_id' => null, 'district_id' => null, 'local_level_id' => null],
                default => '',
            };
        }
    }

    $this->documentRequirements = app(RequirementService::class)
        ->activeRequirementsForMembershipType($this->membershipTypeId)->all();

    $this->currentStep = 2;
}
```

- [ ] **Step 4: Render the type cards + stepper in the view**

Replace the view body with a stepper + step-1 panel. Stepper mirrors `profile-completion.blade.php:7-21` (circles always visible, labels `hidden md:inline`); use 6 steps: type, account, details, documents, review, payment. Step 1 panel:

```blade
@if ($currentStep === 1)
    <div class="space-y-3">
        <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.select_type') }}</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($membershipTypes as $t)
                <label class="flex cursor-pointer items-start gap-3 border border-border bg-surface p-4 has-[:checked]:border-brand-primary">
                    <input type="radio" wire:model="membershipTypeId" value="{{ $t['id'] }}" class="mt-1">
                    <span>
                        <span class="block font-medium text-text">{{ app()->getLocale() === 'ne' ? $t['name_ne'] : $t['name_en'] }}</span>
                        @if ($t['default_renewal_charge'] > 0)
                            <span class="block text-sm text-text-muted">NPR {{ number_format($t['default_renewal_charge'], 2) }}</span>
                        @endif
                    </span>
                </label>
            @endforeach
        </div>
        @error('membershipTypeId') <p class="text-sm text-danger">{{ $message }}</p> @enderror
        <div class="flex justify-end pt-2">
            <button type="button" wire:click="selectType" class="bg-brand-primary px-4 py-2 text-sm font-semibold text-white">{{ __('registration.actions.continue_next') }}</button>
        </div>
    </div>
@endif
```

- [ ] **Step 5: Run to verify it passes**

Run: `php artisan test --filter=RegistrationWizardTest`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/registration-wizard" ] || { echo ABORT; exit 1; }
git add app/Livewire/Public/RegistrationWizard.php resources/views/livewire/public/registration-wizard.blade.php tests/Feature/Web/RegistrationWizardTest.php
git commit -m "feat(registration): membership-type step + stepper"
```

---

### Task 3: Step 2 — account details with validation

**Files:**
- Modify: `app/Livewire/Public/RegistrationWizard.php`
- Modify: `resources/views/livewire/public/registration-wizard.blade.php`
- Test: `tests/Feature/Web/RegistrationWizardTest.php`

**Interfaces:**
- Produces: properties `?string $name, $email, $phone, $password, $passwordConfirmation`; method `saveAccount()` advancing 2→3 (or 2→nextNonEmptyStep). Email uniqueness validated here for early feedback.

- [ ] **Step 1: Write the failing test**

Add to `RegistrationWizardTest`:

```php
public function test_account_step_validates_and_advances(): void
{
    $type = MembershipType::factory()->create(['is_active' => true]);

    Livewire::test(RegistrationWizard::class)
        ->set('membershipTypeId', $type->id)->call('selectType')
        ->set('name', 'Jane Doe')
        ->set('email', 'jane@example.com')
        ->set('phone', '9800000000')
        ->set('password', 'secret123')
        ->set('passwordConfirmation', 'secret123')
        ->call('saveAccount')
        ->assertHasNoErrors()
        ->assertSet('currentStep', 3);
}

public function test_account_step_rejects_duplicate_email(): void
{
    $type = MembershipType::factory()->create(['is_active' => true]);
    \App\Models\User::factory()->create(['email' => 'taken@example.com']);

    Livewire::test(RegistrationWizard::class)
        ->set('membershipTypeId', $type->id)->call('selectType')
        ->set('name', 'Jane')->set('email', 'taken@example.com')
        ->set('phone', '9800000000')
        ->set('password', 'secret123')->set('passwordConfirmation', 'secret123')
        ->call('saveAccount')
        ->assertHasErrors('email');
}
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=RegistrationWizardTest`
Expected: FAIL — `saveAccount` undefined.

- [ ] **Step 3: Implement saveAccount**

```php
public ?string $name = null;
public ?string $email = null;
public ?string $phone = null;
public ?string $password = null;
public ?string $passwordConfirmation = null;

public function saveAccount(): void
{
    $this->validate([
        'name' => ['required', 'string', 'max:120'],
        'email' => ['required', 'email', 'max:160', 'unique:users,email'],
        'phone' => ['required', 'string', 'max:25'],
        'password' => ['required', 'string', 'min:8', 'same:passwordConfirmation'],
    ], [], [
        'passwordConfirmation' => __('registration.labels.password_confirm_en'),
    ]);

    $this->currentStep = $this->firstFieldStepOrSkip(); // returns 3 (details) or skips to 4/5
}
```

For Phase 1, add the skip helper (full skip-logic finalized in Task 6):

```php
private function firstFieldStepOrSkip(): int
{
    return ! empty($this->fields) ? 3 : (! empty($this->documentRequirements) ? 4 : 5);
}
```

- [ ] **Step 4: Render the account panel**

Add `@if ($currentStep === 2)` panel: text inputs for name/email/phone, password + confirm, each `wire:model.defer`, single-column on mobile, `sm:grid-cols-2` where sensible, Back (`wire:click="goToStep(1)"`) + Continue (`wire:click="saveAccount"`). Use labels from `lang/*/registration.php` (`labels.full_name_en`, `labels.email_en`, `labels.phone_en`, `labels.password_en`, `labels.password_confirm_en`) showing `_en`/`_ne` per locale. Show `@error` under each field.

- [ ] **Step 5: Run to verify it passes**

Run: `php artisan test --filter=RegistrationWizardTest`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/registration-wizard" ] || { echo ABORT; exit 1; }
git add app/Livewire/Public/RegistrationWizard.php resources/views/livewire/public/registration-wizard.blade.php tests/Feature/Web/RegistrationWizardTest.php
git commit -m "feat(registration): account step with validation"
```

---

### Task 4: Step 3 — dynamic details fields (incl. location cascade)

**Files:**
- Modify: `app/Livewire/Public/RegistrationWizard.php`
- Modify: `resources/views/livewire/public/registration-wizard.blade.php`
- Test: `tests/Feature/Web/RegistrationWizardTest.php`

**Interfaces:**
- Produces: method `saveFields()` advancing 3→(4 if documents else 5). Field values are validated by `RegistrationFieldService::validateFieldValues()` at final submit (Task 6), matching ProfileCompletion's deferred-validation model; the per-step `saveFields()` only advances.

- [ ] **Step 1: Write the failing test**

Add a test that a text field defined for the type renders and its value round-trips:

```php
public function test_dynamic_text_field_renders_and_advances(): void
{
    $type = MembershipType::factory()->create(['is_active' => true]);
    \App\Models\RegistrationField::create([
        'code' => 'user_name', 'field_type' => 'text',
        'label_en' => 'Business Name', 'label_ne' => 'व्यवसाय',
        'options' => null, 'validation_rules' => ['max' => 160],
        'order_index' => 10, 'is_active' => true,
        'for_membership_type_ids' => [$type->id],
    ]);

    Livewire::test(RegistrationWizard::class)
        ->set('membershipTypeId', $type->id)->call('selectType')
        ->assertSet('currentStep', 2)
        ->set('name', 'Jane')->set('email', 'j2@example.com')
        ->set('phone', '9800000000')
        ->set('password', 'secret123')->set('passwordConfirmation', 'secret123')
        ->call('saveAccount')
        ->assertSet('currentStep', 3)
        ->set('fieldValues.user_name', 'Acme Store')
        ->call('saveFields')
        ->assertHasNoErrors()
        ->assertSet('currentStep', 4); // documents step (none defined → Task 6 will skip to 5; here assert via firstDocStep)
}
```

Note: if no documents are defined, `saveFields()` skips to 5; adjust the asserted step to match the skip helper. Define a document requirement in the test, or assert `currentStep` ∈ {4,5} accordingly. Prefer: also seed one document requirement so the assertion is deterministic at 4.

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=RegistrationWizardTest::test_dynamic_text_field_renders_and_advances`
Expected: FAIL — `saveFields` undefined.

- [ ] **Step 3: Implement saveFields**

```php
public function saveFields(): void
{
    // Dynamic field validation runs in RegistrationFieldService at submit.
    $this->currentStep = ! empty($this->documentRequirements) ? 4 : 5;
}
```

- [ ] **Step 4: Build the dynamic field renderer in the view**

Add `@if ($currentStep === 3)` panel that loops `$fields` and renders each by `field_type`. Mirror the switch in `resources/views/livewire/admin/membership/member-create.blade.php:156-212`:

- text/number/email/phone/date → typed `<input wire:model.defer="fieldValues.{{ $field['code'] }}">`
- select → `<select wire:model.defer>` looping `$field['options']` (`value`, `label_en`/`label_ne`)
- radio / checkbox → inputs in `flex gap-4`, checkbox binds to `fieldValues.{code}` (array)
- location → `<x-registration.location-field :field-code="$field['code']" :level="$field['options']['level'] ?? 'district'" :wire-key-prefix="'fieldValues.'.$field['code']" />`

Show label `_en`/`_ne` by locale, optional help text, and `@error('fieldValues.'.$field['code'])`. Add Back (`goToStep(2)`) + Continue (`saveFields`). If `$fields` is empty, show `__('profile_completion.no_fields')` (this step is normally skipped when empty — see Task 6).

- [ ] **Step 5: Run to verify it passes**

Run: `php artisan test --filter=RegistrationWizardTest`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/registration-wizard" ] || { echo ABORT; exit 1; }
git add app/Livewire/Public/RegistrationWizard.php resources/views/livewire/public/registration-wizard.blade.php tests/Feature/Web/RegistrationWizardTest.php
git commit -m "feat(registration): dynamic details step (all field types + location)"
```

---

### Task 5: Step 4 — document uploads

**Files:**
- Modify: `app/Livewire/Public/RegistrationWizard.php`
- Modify: `resources/views/livewire/public/registration-wizard.blade.php`
- Test: `tests/Feature/Web/RegistrationWizardTest.php`

**Interfaces:**
- Produces: properties `array $documentFiles` (`WithFileUploads` temp uploads keyed by `document_type_id`), `array $documentData`; methods `saveDocuments()` advancing 4→5 and `prepareDocumentData()` (mirror ProfileCompletion:222-247).

- [ ] **Step 1: Write the failing test** (upload one file, advance, assert temp data prepared)

```php
public function test_document_upload_advances_to_review(): void
{
    \Illuminate\Support\Facades\Storage::fake('private');
    $type = MembershipType::factory()->create(['is_active' => true]);
    $docType = \App\Models\DocumentType::factory()->create(['is_active' => true]);
    // associate as required for the type via the requirement table/service used in the codebase

    Livewire::test(RegistrationWizard::class)
        ->set('membershipTypeId', $type->id)->call('selectType')
        ->set('name', 'Jane')->set('email', 'j3@example.com')->set('phone', '9800000000')
        ->set('password', 'secret123')->set('passwordConfirmation', 'secret123')->call('saveAccount')
        ->set('fieldValues', [])->call('saveFields')
        ->set('documentFiles.'.$docType->id, \Illuminate\Http\Testing\File::image('cit.jpg'))
        ->call('saveDocuments')
        ->assertHasNoErrors()
        ->assertSet('currentStep', 5);
}
```

Confirm the exact requirement-association API by reading `App\Services\Documents\RequirementService` and the admin doc-requirement editor; seed the requirement the same way the codebase does (do not invent a table name).

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=RegistrationWizardTest::test_document_upload_advances_to_review`
Expected: FAIL — `saveDocuments` undefined.

- [ ] **Step 3: Implement saveDocuments + prepareDocumentData**

```php
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null> */
public array $documentFiles = [];
public array $documentData = [];

public function saveDocuments(): void
{
    $this->documentData = $this->prepareDocumentData();
    $this->currentStep = 5;
}

/** @return array<int, array{path:string, original_name:string|null, mime_type:string|null, size:int|null}> */
private function prepareDocumentData(): array
{
    $prepared = [];
    $sessionId = session()->getId();
    foreach ($this->documentFiles as $documentTypeId => $file) {
        if (! $file) { continue; }
        $tmpDir = "registrations/tmp/{$sessionId}/doc_{$documentTypeId}";
        $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
        Storage::disk('private')->makeDirectory($tmpDir);
        $path = Storage::disk('private')->putFileAs($tmpDir, $file, $filename);
        $prepared[$documentTypeId] = [
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ];
    }
    return $prepared;
}
```

- [ ] **Step 4: Build the document upload panel** — loop `$documentRequirements`, render a file input `wire:model="documentFiles.{{ $req['document_type_id'] }}"` per requirement with name (`_en`/`_ne`), required/optional badge, `allowed_mime`/`max_size_kb` hints, `wire:loading` indicator, and `@error('documentFiles.'.$req['document_type_id'])`. Back (`goToStep(3)`) + Continue (`saveDocuments`). Add per-file validation rules in a `rules()` or inline `validate()` (`file`, `mimes:pdf,jpg,jpeg,png`, `max:5120`) matching ProfileCompletion.

- [ ] **Step 5: Run to verify it passes**

Run: `php artisan test --filter=RegistrationWizardTest`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/registration-wizard" ] || { echo ABORT; exit 1; }
git add app/Livewire/Public/RegistrationWizard.php resources/views/livewire/public/registration-wizard.blade.php tests/Feature/Web/RegistrationWizardTest.php
git commit -m "feat(registration): document upload step"
```

---

### Task 6: Step 5 — review + submit (create account, login, create request) + step skipping + back-nav

**Files:**
- Modify: `app/Livewire/Public/RegistrationWizard.php`
- Modify: `resources/views/livewire/public/registration-wizard.blade.php`
- Test: `tests/Feature/Web/RegistrationWizardTest.php`

**Interfaces:**
- Consumes: `App\Services\Membership\RegistrationService::createAccount(string,string,string): User` and `completeProfile(User,int,array,array,bool,?string): MembershipRequest`; `Illuminate\Support\Facades\Auth::login()`.
- Produces: `bool $acceptTerms`; methods `submit(RegistrationService)`, `goToStep(int)`. For a FREE type, submit redirects to the confirmation route (Task 7).

- [ ] **Step 1: Write the failing end-to-end test (free type)**

```php
public function test_full_free_registration_creates_user_and_pending_request(): void
{
    $type = MembershipType::factory()->create(['is_active' => true, 'payment_mode' => 'free', 'default_renewal_charge' => 0]);

    Livewire::test(RegistrationWizard::class)
        ->set('membershipTypeId', $type->id)->call('selectType')
        ->set('name', 'Jane Doe')->set('email', 'jane.full@example.com')->set('phone', '9800000000')
        ->set('password', 'secret123')->set('passwordConfirmation', 'secret123')->call('saveAccount')
        // no fields/docs for this minimal type → wizard skips to review (step 5)
        ->assertSet('currentStep', 5)
        ->set('acceptTerms', true)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('register.submitted'));

    $this->assertDatabaseHas('users', ['email' => 'jane.full@example.com', 'is_member' => false]);
    $this->assertDatabaseHas('membership_requests', ['email' => 'jane.full@example.com', 'status' => 'pending_review']);
    $this->assertAuthenticated('web');
}
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=RegistrationWizardTest::test_full_free_registration_creates_user_and_pending_request`
Expected: FAIL — `submit` undefined / `register.submitted` route missing (route added in Task 7; for this task, redirect to `route('register.submitted')` and add the route in Task 7, or temporarily assert redirect to `/dashboard` then update in Task 7).

- [ ] **Step 3: Implement submit + acceptTerms + goToStep**

```php
use App\Models\User;
use App\Services\Membership\PaymentRequirementResolver;
use App\Services\Membership\RegistrationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

public bool $acceptTerms = false;
public ?int $membershipRequestId = null;

public function submit(RegistrationService $registrationService): mixed
{
    $this->validate(['acceptTerms' => ['accepted']]);

    try {
        $user = $registrationService->createAccount($this->name, $this->email, $this->password);
        Auth::login($user);

        $request = $registrationService->completeProfile(
            user: $user,
            membershipTypeId: $this->membershipTypeId,
            fieldValues: $this->fieldValues,
            documentData: $this->documentData,
            acceptTerms: $this->acceptTerms,
            phone: $this->phone,
        );

        $this->membershipRequestId = $request->id;

        // Phase 2 inserts the payment branch here. Phase 1: always confirmation.
        return $this->redirect(route('register.submitted'));
    } catch (ValidationException $e) {
        foreach ($e->errors() as $key => $messages) {
            foreach ($messages as $message) {
                // Map dynamic-field errors (keyed by code) back onto fieldValues.* and documents.*
                $this->addError($this->mapErrorKey($key), $message);
            }
        }
        return null;
    }
}

private function mapErrorKey(string $key): string
{
    if (str_starts_with($key, 'documents.')) {
        return 'documentFiles.'.substr($key, strlen('documents.'));
    }
    // dynamic field codes → fieldValues.{code}; known account keys pass through
    if (in_array($key, ['email', 'name', 'phone', 'password', 'acceptTerms'], true)) {
        return $key;
    }
    return 'fieldValues.'.$key;
}

public function goToStep(int $step): void
{
    if ($step >= 1 && $step < $this->currentStep) {
        $this->currentStep = $step;
    }
}
```

- [ ] **Step 4: Finalize step-skipping** so empty Details/Documents steps are skipped both forward and backward. Update `saveAccount()` to use `firstFieldStepOrSkip()` (already added), update `saveFields()` to skip empty documents (already), and make the stepper buttons call a guarded `goToStep`. Confirm: account(2)→ details(3) if fields else documents(4) if docs else review(5).

- [ ] **Step 5: Build the review panel** — read-back of type, account (mask password), each dynamic field (label + value; for location, resolve names), each uploaded document (name + filename), and the accept-terms checkbox (`wire:model="acceptTerms"`, label `__('profile_completion.accept_terms')`). Back (`goToStep` to previous non-empty step) + Submit (`wire:click="submit"`, `wire:loading.attr="disabled"`).

- [ ] **Step 6: Run to verify it passes** (expect redirect to `register.submitted`; if Task 7 not yet done, temporarily point at `/dashboard`)

Run: `php artisan test --filter=RegistrationWizardTest`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/registration-wizard" ] || { echo ABORT; exit 1; }
git add app/Livewire/Public/RegistrationWizard.php resources/views/livewire/public/registration-wizard.blade.php tests/Feature/Web/RegistrationWizardTest.php
git commit -m "feat(registration): review + submit creates account and pending request"
```

---

### Task 7: Confirmation page + guest redirect handling

**Files:**
- Create: `resources/views/registration/submitted.blade.php`
- Modify: `routes/tenant-web.php` (add `register.submitted`; it must be reachable by the just-logged-in user, so place it under `auth:web` OR keep it public and pass the request id)
- Modify: `app/Livewire/Public/RegistrationWizard.php` (mount: redirect already-authenticated users)
- Test: `tests/Feature/Web/RegistrationWizardTest.php`

- [ ] **Step 1: Write the failing test**

```php
public function test_authenticated_user_is_redirected_away_from_register(): void
{
    $user = \App\Models\User::factory()->create();
    $this->actingAs($user, 'web')->get('/register')->assertRedirect(route('dashboard'));
}

public function test_submitted_page_renders(): void
{
    $user = \App\Models\User::factory()->create();
    $this->actingAs($user, 'web')->get(route('register.submitted'))->assertOk();
}
```

- [ ] **Step 2: Run to verify it fails** — `register.submitted` missing; mount has no guard.

- [ ] **Step 3: Add route + view + mount guard**

Route (inside `module:cms_pages`, under `auth:web` group so the freshly-logged-in user can see it):

```php
Route::view('/register/submitted', 'registration.submitted')->name('register.submitted');
```

`mount()` guard (top of method):

```php
if (Auth::check()) {
    $this->redirect(route('dashboard'));
    return;
}
```

`resources/views/registration/submitted.blade.php` extends `layouts.public`, shows a success card: "Application submitted — pending review" + (if applicable) "you can complete payment from your dashboard", with a link to `route('dashboard')`. Use `__('registration...')` keys (add `submitted.heading`, `submitted.body` to both locales).

- [ ] **Step 4: Run to verify it passes**

Run: `php artisan test --filter=RegistrationWizardTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/registration-wizard" ] || { echo ABORT; exit 1; }
git add resources/views/registration/submitted.blade.php routes/tenant-web.php app/Livewire/Public/RegistrationWizard.php tests/Feature/Web/RegistrationWizardTest.php lang/en/registration.php lang/ne/registration.php
git commit -m "feat(registration): confirmation page + guest redirect"
```

---

### Task 8: Mobile-first polish + real-browser verification

**Files:** `resources/views/livewire/public/registration-wizard.blade.php`, `resources/views/layouts/public-wizard.blade.php` (CSS-only).

- [ ] **Step 1:** Single-column on mobile; `sm:`/`md:` grids on larger screens; sticky bottom action bar on mobile (`sticky bottom-0` Back/Continue); ≥44px tap targets; stepper labels `hidden md:inline`; verify no horizontal overflow.
- [ ] **Step 2:** `npm run build` then run the wizard on a local tenant (per `reference_run_tenant_site_locally`). Screenshot at **390px** and **1280px** via Chrome DevTools / Playwright MCP. Confirm: all 6 steps reachable, no overflow, fields legible, file inputs usable, stepper readable.
- [ ] **Step 3:** Fix any layout issues found; re-verify.
- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/registration-wizard" ] || { echo ABORT; exit 1; }
git add resources/views/livewire/public/registration-wizard.blade.php resources/views/layouts/public-wizard.blade.php
git commit -m "style(registration): mobile-first polish, verified 390/1280"
```

**Phase 1 gate:** full suite green (`php artisan test`), Pint clean (`vendor/bin/pint`), real-browser verified. Phase 1 is independently mergeable.

---

## Phase 2 — Payment step (paid membership types)

### Task 9: Payment integration contract (investigation → documented contract)

**Files:** none (read-only). Output: a short note appended to the spec or a comment block in the component.

- [ ] **Step 1: Read and record exact signatures + behavior** from:
  - `app/Services/Payments/InvoiceService.php` — `issueForRequest(...)` exact params (does it take `MembershipRequest`, `$amountNpr`, `PaymentMethod`, `$type`?), return type, and whether it mutates request status.
  - `app/Services/Payments/ManualSlipService.php` — `submitSlip($invoice, $file, $userId, ?$account)` exact param types (UploadedFile vs File model) + return.
  - `app/Services/Payments/EsewaGatewayService.php` — `initiatePayment($invoice, $method, $successUrl, $failureUrl)` return shape (`form_url`, `form_params`).
  - `app/Http/Controllers/Api/V1/Payments/EsewaController.php` — the verify route's status logic: confirm that a `pending_review` request is **recorded-paid but NOT auto-approved** (only `awaiting_payment`/`approved` auto-onboard).
  - `app/Services/Membership/ApplicantInvoicePaymentService.php` — confirm `currentPayableInvoice()` gates on `awaiting_payment`/`approved` (so the wizard must hold the invoice id directly, not rely on this).
  - `app/Services/Membership/MembershipApplicationService.php::createApplication` — note whether it is a cleaner single entry point (creates request + issues invoice + handles `auto_approve`). If so, evaluate using it in place of `completeProfile` + manual invoice issue.
- [ ] **Step 2: Lock the lifecycle decision (DEFAULT = P1):** at wizard submit for a paid type, issue an invoice for `default_renewal_charge`, keep request status `pending_review`, allow the applicant to pay; payment is recorded but does **NOT** auto-approve — admin still approves, then `MembershipOnboardingService` activates. Confirm the system tolerates an invoice on a `pending_review` request (admin `RequestPayments` sets `awaiting_payment` when it issues; verify no invariant breaks). If an invariant requires `awaiting_payment` whenever an invoice exists, escalate to the orchestrator before proceeding (this is a lifecycle change that needs a user decision: pay-first-auto-activates vs review-still-required).
- [ ] **Step 3: No commit** (produces the contract used by Tasks 10-12).

---

### Task 10: Issue invoice at submit + branch to payment step

**Files:** `app/Livewire/Public/RegistrationWizard.php`, test.

**Interfaces:** uses `PaymentRequirementResolver::isRequired(MembershipType)` and `InvoiceService::issueForRequest(...)` (signature from Task 9). Produces `?int $invoiceId`, `bool $paymentRequired`; submit routes to step 6 (payment) for paid types, else `register.submitted`.

- [ ] **Step 1: Write failing test** — paid type → after submit, `currentStep === 6`, an invoice row exists for the request, `payment_status === 'pending'`.
- [ ] **Step 2: Run to verify it fails.**
- [ ] **Step 3:** In `submit()`, after `completeProfile()`:

```php
$type = MembershipType::findOrFail($this->membershipTypeId);
if (app(PaymentRequirementResolver::class)->isRequired($type)) {
    $invoice = app(\App\Services\Payments\InvoiceService::class)
        ->issueForRequest(/* args per Task 9 contract: $request, (float)$type->default_renewal_charge, default PaymentMethod */);
    $this->invoiceId = $invoice->id;
    $this->paymentMethods = \App\Models\PaymentMethod::query()
        ->where('is_active', true)->with('paymentAccounts')->orderByDesc('is_default')->get()->all();
    $this->currentStep = 6;
    return null;
}
return $this->redirect(route('register.submitted'));
```

- [ ] **Step 4: Run to verify it passes.**
- [ ] **Step 5: Commit** (`feat(registration): issue invoice + route to payment for paid types`).

---

### Task 11: Payment step — manual bank slip

**Files:** `app/Livewire/Public/RegistrationWizard.php`, view, test.

**Interfaces:** `ManualSlipService::submitSlip(...)` per Task 9. Produces property `?\Livewire\...\TemporaryUploadedFile $paymentSlip`, `?int $selectedPaymentMethodId`; method `payWithSlip(ManualSlipService)`.

- [ ] **Step 1: Write failing test** — upload a slip, call `payWithSlip`, assert a `Payment` row `pending_review` linked to the invoice, then redirect to `register.submitted`.
- [ ] **Step 2: Run to verify it fails.**
- [ ] **Step 3: Implement** `payWithSlip()`: persist the slip to a `payment_slip` collection file (match the API path's file handling), call `submitSlip($invoice, $file, Auth::id(), $account)`, then `redirect(route('register.submitted'))`.
- [ ] **Step 4: Build the step-6 panel** — show fee, list `$paymentMethods` (instructions + accounts), a "bank slip" sub-form (file input), an eSewa button (Task 12), and a "Pay later" link → `register.submitted`.
- [ ] **Step 5: Run to verify it passes.**
- [ ] **Step 6: Commit** (`feat(registration): manual bank-slip payment in wizard`).

---

### Task 12: Payment step — eSewa online + web return

**Files:** `app/Livewire/Public/RegistrationWizard.php`, view (hidden auto-submit form), possibly `app/Http/Controllers/Api/V1/Payments/EsewaController.php` (web-friendly return), test.

**Interfaces:** `EsewaGatewayService::initiatePayment($invoice, $esewaMethod, $successUrl, $failureUrl)` per Task 9.

- [ ] **Step 1: Write failing test** — call `payWithEsewa`, assert it returns/sets `form_url` + `form_params` for an active eSewa `PaymentMethod` and a pending `Payment` exists with `txn_ref`.
- [ ] **Step 2: Run to verify it fails.**
- [ ] **Step 3: Implement** `payWithEsewa()`: resolve the active eSewa `PaymentMethod`, call `initiatePayment()` with **web** success/failure URLs (a web confirmation route, not the mobile WebView result endpoint), store `form_url`/`form_params` in component state, and dispatch a browser event to auto-submit the hidden form. If the verify endpoint only renders mobile-WebView HTML, add a web branch/redirect param so a browser lands on `register.submitted` (or a dedicated `register.payment.result`) after verification. Keep API-tester seeder in sync if any `/api/v1/*` route changes (`database/seeders/ApiEndpointDescriptionsSeeder.php`).
- [ ] **Step 4: Build the hidden eSewa form** in the view (POST `form_url`, hidden inputs from `form_params`, `wire:ignore`, auto-submit on the dispatched event).
- [ ] **Step 5: Run to verify it passes.** (Gateway round-trip can't be unit-tested fully; test the initiate path + Payment record. Manually verify the redirect in a browser against eSewa sandbox.)
- [ ] **Step 6: Commit** (`feat(registration): eSewa online payment in wizard`).

**Phase 2 gate:** full suite green, Pint clean, paid-type flow verified in a real browser (slip + eSewa sandbox).

---

## Phase 3 — Cleanup & finalize

### Task 13: Remove dead session-based prep code (CONFIRM WITH USER FIRST)

**Files (delete, only after explicit user OK):**
- `resources/views/registration/{layout,step-account,step-store,step-documents,step-review}.blade.php`
- `app/Http/Requests/Registration/{AccountStepRequest,StoreStepRequest,DocumentStepRequest,SubmitStepRequest}.php`
- `app/Http/Requests/Registration/SimpleRegistrationRequest.php` (if the POST route was removed)
- `RegistrationService::register()` (`@deprecated`) and `handleDocumentUploads(DocumentStepRequest)` if unreferenced after `grep`.
- Trim `app/Http/Controllers/Web/RegistrationController.php` to only still-referenced actions (Google OAuth lives in `GoogleAuthController`, unaffected).

- [ ] **Step 1:** `rg "RegistrationController|SimpleRegistrationRequest|AccountStepRequest|StoreStepRequest|DocumentStepRequest|SubmitStepRequest|registration\.(layout|step-)|->register\(" app routes resources tests` — confirm no live references remain.
- [ ] **Step 2:** Delete the dead files (after user OK).
- [ ] **Step 3:** Run full suite + Pint.

Run: `php artisan test && vendor/bin/pint --test`
Expected: PASS / clean.

- [ ] **Step 4: Commit** (`chore(registration): remove dead session-based registration prep`).

---

## Self-Review (completed by author)

- **Spec coverage:** every spec section maps to a task — flow/steps (T1-T7), dynamic fields/docs (T4-T5), submit/account-at-submit (T6), payment (T9-T12), responsive (T8), testing incl. full-page smoke + worktree-vendor (T0, T1), cleanup (T13), confirmation/guest-redirect (T7). ✔
- **Placeholder scan:** the few "confirm/verify against the service" notes (T1 language-switcher, T5 requirement association, T9 signatures) are deliberate codebase-discovery instructions, not hand-waved logic — Phase 2's uncertain signatures are quarantined behind the T9 contract task by design. ✔
- **Type consistency:** `currentStep` (int), `fieldValues` keyed by code, `documentFiles`/`documentData` keyed by `document_type_id`, `completeProfile(user,membershipTypeId,fieldValues,documentData,acceptTerms,phone)` named args match `RegistrationService` and `ProfileCompletion`. ✔
- **Known risk:** the Phase 2 lifecycle decision (T9 Step 2) may surface an `awaiting_payment`-invoice invariant requiring a user decision — flagged to escalate rather than guess. ✔
