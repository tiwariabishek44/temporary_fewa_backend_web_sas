<?php

namespace Tests\Feature\Forms;

use App\Http\Controllers\Web\PublicFormController;
use App\Livewire\Admin\Forms\FormsTable;
use App\Models\AdminUser;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\Permission;
use App\Services\Forms\FormSubmissionService;
use App\Services\Forms\FormValidationRuleBuilder;
use App\Support\Forms\AnswerRenderer;
use App\Support\Forms\FieldType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 14 — Phase 5 hardening: edge-case / spam / gating assertions that close
 * the gaps left by Phases 1-4. Cases already covered elsewhere are intentionally
 * NOT duplicated here (see the per-test notes); this file adds only what was
 * genuinely untested:
 *   - the public submit throttle contract at the route-collection level (a live
 *     429 cannot be asserted in-suite — tenant-web routes 404 without a bound
 *     tenant domain, per memory feedback_tenant_api_tests_404_locally — so the
 *     middleware presence is the testable contract, mirroring PublicFormTest),
 *   - the closed `status` (vs over-cap / before-open) path through show(),
 *   - the max_submissions one-under-cap boundary (at-cap is covered already),
 *   - soft-deleted forms vanishing from the public binding AND the admin list,
 *   - unicode (Devanagari) + max-length-boundary inputs validating and
 *     round-tripping through answers + the shared renderer.
 *
 * Already-covered cases SKIPPED here (and where they live):
 *   - honeypot drop                  → PublicFormTest::test_honeypot_filled_drops_silently_without_persisting
 *   - too-fast / missing form_ts trap → PublicFormTest::test_too_fast_submit_drops_silently
 *                                       + ::test_missing_form_ts_is_treated_as_a_bot_and_dropped
 *   - draft → 404 (show + submit)    → PublicFormTest::test_show_404s_for_a_draft_form (+ submit variant)
 *   - over-cap closed view (GET)     → PublicFormTest::test_show_renders_closed_view_when_over_cap
 *   - before-open closed view (GET)  → PublicFormTest::test_show_renders_closed_view_before_open_window
 *   - over-cap closed redirect (POST)→ PublicFormTest::test_submit_on_a_closed_form_redirects_to_closed_view_not_404
 *   - opens_at-future model gate     → FormModelTest::test_is_accepting_respects_status_and_window
 *   - max_submissions at-cap gate    → FormModelTest::test_max_submissions_cap_blocks_when_reached
 *   - atomic final-slot cap race     → FormSubmissionServiceTest::test_only_one_of_two_final_slot_submissions_wins
 *   - per-type validation rules      → FormValidationRuleBuilderTest (whole file)
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // ── Throttle contract ─────────────────────────────────────────────────

    public function test_public_submit_route_carries_the_throttle_middleware(): void
    {
        // A live 429 can't be exercised here (the route 404s without a bound
        // tenant domain), so the rate-limit guarantee is asserted as the
        // middleware contract on the registered route — the same approach
        // PublicFormTest uses for module gating.
        $route = Route::getRoutes()->getByName('public.forms.submit');
        $this->assertNotNull($route, 'public.forms.submit should be registered.');

        $this->assertContains('throttle:10,1', $route->gatherMiddleware());
    }

    public function test_location_cascade_routes_are_throttled(): void
    {
        foreach (['public.forms.locations.districts', 'public.forms.locations.local-levels'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "{$name} should be registered.");
            $this->assertContains('throttle:60,1', $route->gatherMiddleware(), "{$name} should be throttled.");
        }
    }

    // ── status=closed gate (distinct from over-cap / before-open) ─────────

    public function test_closed_status_form_renders_the_closed_view(): void
    {
        // A form explicitly set to status=closed (not merely over-cap or before
        // its opens_at) must render the closed state, not the form.
        $form = Form::factory()->closed()->create();
        FormField::factory()->for($form)->create(['key' => 'name', 'type' => FieldType::TEXT]);

        $this->assertFalse($form->isAcceptingSubmissions());

        $response = app(PublicFormController::class)->show($form->fresh());

        $this->assertInstanceOf(View::class, $response);
        $this->assertSame('public.forms.closed', $response->name());
    }

    // ── max_submissions boundary ──────────────────────────────────────────

    public function test_one_under_cap_accepts_and_at_cap_blocks(): void
    {
        // At-cap=false is covered by FormModelTest; this nails the boundary —
        // one submission under a cap of 2 still accepts, the second fills it.
        $form = Form::factory()->published()->create(['max_submissions' => 2]);

        $this->assertTrue($form->isAcceptingSubmissions(), 'Empty under a cap of 2 should accept.');

        FormSubmission::factory()->for($form)->create();
        $this->assertTrue($form->fresh()->isAcceptingSubmissions(), 'One under a cap of 2 should still accept.');

        FormSubmission::factory()->for($form)->create();
        $this->assertFalse($form->fresh()->isAcceptingSubmissions(), 'At a cap of 2 should block.');
    }

    // ── soft-deleted forms ────────────────────────────────────────────────

    public function test_soft_deleted_form_is_unresolvable_by_the_public_route_binding(): void
    {
        // The public routes bind {form:slug} with the default (trashed-excluding)
        // implicit binding — a soft-deleted form's slug resolves to null, which
        // the router turns into a 404. Assert the binding contract directly
        // (a live GET would 404 in this env for the unrelated tenant-domain
        // reason, so it can't prove trashed-exclusion specifically).
        $form = Form::factory()->published()->create(['slug' => 'gone-survey']);
        $form->delete();

        $this->assertSoftDeleted('forms', ['id' => $form->id]);

        $route = Route::getRoutes()->getByName('public.forms.show');
        $this->assertNotNull($route);

        // resolveRouteBinding mirrors what the router runs for {form:slug}.
        $resolved = (new Form)->resolveRouteBinding('gone-survey', 'slug');
        $this->assertNull($resolved, 'A trashed form must not resolve via the slug binding.');

        // The live form still resolves, proving the binding itself works.
        $live = Form::factory()->published()->create(['slug' => 'live-survey']);
        $this->assertTrue((new Form)->resolveRouteBinding('live-survey', 'slug')?->is($live));
    }

    public function test_soft_deleted_form_is_excluded_from_the_admin_list(): void
    {
        $admin = $this->adminWith(['form_generator.view']);

        $visible = Form::factory()->create(['title_en' => 'Active Intake']);
        $trashed = Form::factory()->create(['title_en' => 'Archived Intake']);
        $trashed->delete();

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->assertSee('Active Intake')
            ->assertDontSee('Archived Intake');
    }

    // ── unicode + long input ──────────────────────────────────────────────

    public function test_devanagari_answer_validates_and_round_trips(): void
    {
        // A Nepali (Devanagari) answer must pass the built rules, persist into
        // `answers` byte-for-byte, and render back through the shared renderer.
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'full_name', 'type' => FieldType::TEXT, 'is_required' => true,
        ]);
        $form = $form->fresh()->load('fields');

        $nepaliName = 'सीता कुमारी श्रेष्ठ';

        // 1. validates
        $rules = app(FormValidationRuleBuilder::class)->build($form);
        $validator = Validator::make(['answers' => ['full_name' => $nepaliName]], $rules);
        $this->assertFalse($validator->fails(), 'Devanagari text should pass string validation.');

        // 2. round-trips through the service into answers
        $submission = app(FormSubmissionService::class)->submit(
            $form,
            ['answers' => ['full_name' => $nepaliName]],
            Request::create('/forms/'.$form->slug, 'POST'),
        );
        $this->assertNotNull($submission);
        $this->assertSame($nepaliName, $submission->fresh()->answers['full_name']);
        $this->assertSame($nepaliName, $submission->respondent_name, 'name-ish text field denormalizes to respondent_name.');

        // 3. renders back unchanged
        $field = $form->fields->firstWhere('key', 'full_name');
        $this->assertSame($nepaliName, app(AnswerRenderer::class)->toText($field, $nepaliName));
    }

    public function test_max_length_boundary_value_validates_and_over_length_fails(): void
    {
        // A value at exactly validation_json.max must validate; one character
        // over must fail. max counts characters (mb-safe), so a multibyte
        // boundary string is the honest test.
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'note', 'type' => FieldType::TEXT, 'is_required' => true,
            'validation_json' => ['max' => 10],
        ]);
        $form = $form->fresh()->load('fields');
        $rules = app(FormValidationRuleBuilder::class)->build($form);

        $atBoundary = str_repeat('क', 10);       // exactly 10 multibyte chars
        $overBoundary = str_repeat('क', 11);      // 11 chars

        $this->assertFalse(
            Validator::make(['answers' => ['note' => $atBoundary]], $rules)->fails(),
            'A value at exactly max:10 should validate.',
        );
        $this->assertTrue(
            Validator::make(['answers' => ['note' => $overBoundary]], $rules)->fails(),
            'A value one character over max:10 should fail.',
        );

        // The boundary value also round-trips through answers intact.
        $submission = app(FormSubmissionService::class)->submit(
            $form,
            ['answers' => ['note' => $atBoundary]],
            Request::create('/forms/'.$form->slug, 'POST'),
        );
        $this->assertNotNull($submission);
        $this->assertSame($atBoundary, $submission->fresh()->answers['note']);
    }

    // ── helpers ────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)),
                    'group' => 'form_generator',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
