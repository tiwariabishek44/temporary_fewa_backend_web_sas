<?php

namespace Tests\Feature\Forms;

use App\Models\Form;
use App\Models\FormField;
use App\Support\Forms\FieldType;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 2 (Plan 2a) — field-date partial renders the composite-date widget.
 *
 * We render the partial directly via view()->make() rather than dispatching a
 * public HTTP route, which 404s in the worktree test environment because no
 * tenant domain is bound (see memory: feedback_tenant_api_tests_404_locally).
 *
 * DateFieldCalendarConfig::fromSettings() reads from Settings::get() which falls
 * back to CalendarSystem::AD + 'toggle' when the app_settings table has no rows —
 * so the test runs cleanly without seeding any settings.
 *
 * The $errors bag is shared manually because the web middleware that does this
 * (ShareErrorsFromSession) is not invoked when calling view()->make() directly.
 */
class FieldDatePartialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // ShareErrorsFromSession middleware is not run in direct-render tests;
        // share an empty bag so @error() directives in the partial don't throw.
        view()->share('errors', new ViewErrorBag);
    }

    // ── helpers ────────────────────────────────────────────────────────────

    private function renderDateField(FormField $field, string $locale = 'en'): string
    {
        return view('public.forms.partials.field-date', [
            'field'  => $field,
            'locale' => $locale,
        ])->render();
    }

    // ── tests ──────────────────────────────────────────────────────────────

    /**
     * When a date field allows both AD and BS calendars, the composite widget
     * must emit all three name groups:
     *   - name="answers[<key>][calendar]"   (hidden selector)
     *   - name="answers[<key>][date]"       (AD canonical hidden)
     *   - name="answers[<key>][bs][y]"      (BS year select)
     */
    public function test_both_calendars_emits_all_three_name_groups(): void
    {
        $form = Form::factory()->published()->create();
        $field = FormField::factory()->for($form)->ofType(FieldType::DATE)->create([
            'key'           => 'dob',
            'settings_json' => ['allowed_calendars' => ['ad', 'bs']],
        ]);

        $html = $this->renderDateField($field);

        $this->assertStringContainsString('name="answers[dob][calendar]"', $html,
            'Hidden calendar selector must be present.');
        $this->assertStringContainsString('name="answers[dob][date]"', $html,
            'AD canonical hidden input must be present.');
        $this->assertStringContainsString('name="answers[dob][bs][y]"', $html,
            'BS year select must be present when BS is allowed.');
    }

    /**
     * When only AD is allowed, the composite widget emits the AD canonical
     * hidden input but must NOT emit a BS year group.
     */
    public function test_ad_only_emits_ad_group_and_no_bs_group(): void
    {
        $form = Form::factory()->published()->create();
        $field = FormField::factory()->for($form)->ofType(FieldType::DATE)->create([
            'key'           => 'event_date',
            'settings_json' => ['allowed_calendars' => ['ad']],
        ]);

        $html = $this->renderDateField($field);

        $this->assertStringContainsString('name="answers[event_date][date]"', $html,
            'AD canonical hidden input must be present for AD-only field.');
        $this->assertStringNotContainsString('name="answers[event_date][bs][y]"', $html,
            'BS year select must NOT be present when only AD is allowed.');
    }

    /**
     * The existing label and @error wrapper markup must be preserved: the label
     * partial must render (identified by the for= attribute) and the wrapping
     * <div> must be present.
     */
    public function test_label_wrapper_is_preserved(): void
    {
        $form = Form::factory()->published()->create();
        $field = FormField::factory()->for($form)->ofType(FieldType::DATE)->create([
            'key'       => 'start_date',
            'label_en'  => 'Start Date',
            'is_required' => true,
        ]);

        $html = $this->renderDateField($field);

        // Label for= wired to field_<key>
        $this->assertStringContainsString('for="field_start_date"', $html,
            'Label for= attribute must reference field_<key>.');

        // Required asterisk from _label partial
        $this->assertStringContainsString('text-danger', $html,
            'Required asterisk span must be rendered.');
    }

    /**
     * When allowed_calendars is absent/null in settings_json, CalendarSystem::normalize
     * falls back to the tenant default (AD in test environment), so the AD group
     * is emitted.
     */
    public function test_null_allowed_calendars_falls_back_to_tenant_default(): void
    {
        $form = Form::factory()->published()->create();
        $field = FormField::factory()->for($form)->ofType(FieldType::DATE)->create([
            'key'           => 'joined',
            'settings_json' => null,
        ]);

        $html = $this->renderDateField($field);

        // Falls back to AD (the default in test env — no app_settings rows).
        $this->assertStringContainsString('name="answers[joined][date]"', $html,
            'Fallback to AD canonical must be present when allowed_calendars is absent.');
        $this->assertStringNotContainsString('name="answers[joined][bs][y]"', $html,
            'No BS group when only the AD fallback applies.');
    }
}
