<?php

namespace Tests\Feature\Components;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Smoke-tests for the composite-date Blade component.
 *
 * The tests verify the input-name CONTRACT (load-bearing — Plans 2 & 3 depend
 * on exactly these names):
 *
 *   name[calendar]      data-cd-calendar    hidden, tracks active calendar
 *   name[date]          data-cd-ad-canonical hidden, AD 'YYYY-MM-DD'
 *   name[bs][y]         data-cd-bs-y        BS year select (submitted)
 *   name[bs][m]         data-cd-bs-m        BS month select (submitted)
 *   name[bs][d]         data-cd-bs-d        BS day select (submitted)
 *
 * AD selects carry NO name attribute (data-cd-ad-y/-m/-d only).
 */
class CompositeDateComponentTest extends TestCase
{
    // ── AD-only field ─────────────────────────────────────────────────────────

    public function test_ad_only_renders_calendar_hidden_and_canonical(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\']" default="ad" />',
        );

        // Hidden calendar tracker
        $this->assertStringContainsString('name="answers[dob][calendar]"', $html);
        $this->assertStringContainsString('data-cd-calendar', $html);
        $this->assertStringContainsString('value="ad"', $html);

        // Canonical hidden for AD date
        $this->assertStringContainsString('name="answers[dob][date]"', $html);
        $this->assertStringContainsString('data-cd-ad-canonical', $html);

        // No BS submitting selects
        $this->assertStringNotContainsString('name="answers[dob][bs][y]"', $html);
        $this->assertStringNotContainsString('name="answers[dob][bs][m]"', $html);
        $this->assertStringNotContainsString('name="answers[dob][bs][d]"', $html);
    }

    public function test_ad_only_selects_have_no_name_attribute(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\']" default="ad" />',
        );

        // The AD selects must carry data attributes but NO name attribute.
        $this->assertStringContainsString('data-cd-ad-y', $html);
        $this->assertStringContainsString('data-cd-ad-m', $html);
        $this->assertStringContainsString('data-cd-ad-d', $html);

        // Ensure the data attrs are on <select> elements without name (check
        // by asserting the name variants for AD do not appear).
        $this->assertStringNotContainsString('name="answers[dob][y]"', $html);
        $this->assertStringNotContainsString('name="answers[dob][m]"', $html);
        $this->assertStringNotContainsString('name="answers[dob][d]"', $html);
        // Specifically no AD named selects of the form [ad][y] etc.
        $this->assertStringNotContainsString('name="answers[dob][ad]', $html);
    }

    // ── BS-only field ─────────────────────────────────────────────────────────

    public function test_bs_only_renders_bs_submitting_selects(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'bs\']" default="bs" />',
        );

        // Hidden calendar tracker fixed to 'bs'
        $this->assertStringContainsString('name="answers[dob][calendar]"', $html);
        $this->assertStringContainsString('value="bs"', $html);

        // BS submitting selects must carry both name AND data-cd-bs-* hooks.
        $this->assertStringContainsString('name="answers[dob][bs][y]"', $html);
        $this->assertStringContainsString('name="answers[dob][bs][m]"', $html);
        $this->assertStringContainsString('name="answers[dob][bs][d]"', $html);
        $this->assertStringContainsString('data-cd-bs-y', $html);
        $this->assertStringContainsString('data-cd-bs-m', $html);
        $this->assertStringContainsString('data-cd-bs-d', $html);

        // No AD date hidden (no AD group rendered)
        $this->assertStringNotContainsString('name="answers[dob][date]"', $html);
    }

    public function test_bs_only_emits_calendar_data_script(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'bs\']" default="bs" />',
        );

        // The _bs-calendar-data partial must inject the JSON block.
        $this->assertStringContainsString('id="bs-calendar-data"', $html);
        $this->assertStringContainsString('application/json', $html);
        $this->assertStringContainsString('monthDays', $html);
    }

    // ── Both calendars — toggle mode (default) ────────────────────────────────

    public function test_both_toggle_renders_all_inputs(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\',\'bs\']" default="ad" mode="toggle" />',
        );

        // Hidden calendar tracker
        $this->assertStringContainsString('name="answers[dob][calendar]"', $html);
        $this->assertStringContainsString('data-cd-calendar', $html);

        // AD canonical hidden
        $this->assertStringContainsString('name="answers[dob][date]"', $html);
        $this->assertStringContainsString('data-cd-ad-canonical', $html);

        // BS submitting selects
        $this->assertStringContainsString('name="answers[dob][bs][y]"', $html);
        $this->assertStringContainsString('name="answers[dob][bs][m]"', $html);
        $this->assertStringContainsString('name="answers[dob][bs][d]"', $html);

        // AD selects (no name)
        $this->assertStringContainsString('data-cd-ad-y', $html);
        $this->assertStringContainsString('data-cd-ad-m', $html);
        $this->assertStringContainsString('data-cd-ad-d', $html);
    }

    public function test_both_toggle_renders_toggle_buttons(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\',\'bs\']" default="ad" mode="toggle" />',
        );

        $this->assertStringContainsString('data-cd-toggle', $html);
        $this->assertStringContainsString('data-cd-toggle-btn="ad"', $html);
        $this->assertStringContainsString('data-cd-toggle-btn="bs"', $html);
    }

    public function test_toggle_initial_calendar_is_default_when_no_prefill(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\',\'bs\']" default="bs" mode="toggle" />',
        );

        // When default='bs' and no prefill, calendar hidden value should be 'bs'.
        $this->assertStringContainsString('value="bs"', $html);
    }

    public function test_toggle_initial_calendar_is_ad_when_value_prefilled(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\',\'bs\']" default="bs" mode="toggle" value="2000-06-15" />',
        );

        // Pre-filled AD value → initial calendar = 'ad' regardless of $default.
        $this->assertStringContainsString('value="ad"', $html);
    }

    public function test_toggle_initial_calendar_is_bs_when_value_bs_prefilled(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\',\'bs\']" default="ad" mode="toggle" :value-bs="[\'y\'=>2080,\'m\'=>3,\'d\'=>15]" />',
        );

        // Pre-filled BS value → initial calendar = 'bs'.
        $this->assertStringContainsString('value="bs"', $html);
    }

    // ── Side-by-side mode ─────────────────────────────────────────────────────

    public function test_side_by_side_renders_both_groups_visible(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\',\'bs\']" default="ad" mode="side_by_side" />',
        );

        // Both groups present
        $this->assertStringContainsString('data-cd-ad-group', $html);
        $this->assertStringContainsString('data-cd-bs-group', $html);

        // No groups should be hidden (style="display:none" absent)
        // When side_by_side and initial=ad, bs group is NOT hidden.
        // Count occurrences of style="display:none" — should be 0 for side_by_side.
        $hiddenCount = substr_count($html, 'style="display:none"');
        $this->assertSame(0, $hiddenCount,
            'side_by_side mode must not hide any groups');
    }

    public function test_side_by_side_does_not_render_toggle_buttons(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\',\'bs\']" default="ad" mode="side_by_side" />',
        );

        $this->assertStringNotContainsString('data-cd-toggle-btn', $html);
    }

    // ── Pre-fill round-trip ────────────────────────────────────────────────────

    public function test_prefilled_ad_value_appears_in_canonical_hidden(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\']" default="ad" value="1995-03-25" />',
        );

        $this->assertStringContainsString('value="1995-03-25"', $html);
    }

    public function test_prefilled_bs_year_month_day_selected_in_selects(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'bs\']" default="bs" :value-bs="[\'y\'=>2079,\'m\'=>6,\'d\'=>12]" />',
        );

        // Selected year option in the BS year select
        $this->assertMatchesRegularExpression(
            '/value="2079"\s+selected/',
            preg_replace('/\s+/', ' ', $html),
        );
    }

    // ── Data attribute presence ───────────────────────────────────────────────

    public function test_root_wrapper_has_data_composite_date_attribute(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\']" default="ad" />',
        );

        $this->assertStringContainsString('data-composite-date="answers[dob]"', $html);
    }

    // ── No toggle when single calendar ────────────────────────────────────────

    public function test_single_calendar_does_not_render_toggle(): void
    {
        $htmlAd = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\']" default="ad" />',
        );
        $htmlBs = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'bs\']" default="bs" />',
        );

        $this->assertStringNotContainsString('data-cd-toggle', $htmlAd);
        $this->assertStringNotContainsString('data-cd-toggle', $htmlBs);
    }

    // ── @once deduplication of BS calendar data ───────────────────────────────

    public function test_bs_calendar_data_emitted_only_once_for_two_bs_widgets(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[a]" :allowed="[\'bs\']" default="bs" />
             <x-forms.composite-date name="answers[b]" :allowed="[\'bs\']" default="bs" />',
        );

        // The script tag with id="bs-calendar-data" should appear exactly once.
        $this->assertSame(1, substr_count($html, 'id="bs-calendar-data"'),
            '@once guard must prevent duplicate bs-calendar-data emission');
    }

    // ── Livewire / Alpine binding mode (wireModel prop) ───────────────────────

    public function test_wire_model_renders_x_data_block(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="dob" :allowed="[\'ad\']" default="ad" wire-model="custom_fields.dob" />',
        );

        $this->assertStringContainsString('x-data=', $html);
    }

    public function test_wire_model_output_contains_entangle_reference(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="dob" :allowed="[\'ad\']" default="ad" wire-model="custom_fields.dob" />',
        );

        // @js('custom_fields.dob') compiles to 'custom_fields.dob' (single-quoted),
        // so $wire.entangle(@js($wireModel)) renders as $wire.entangle('custom_fields.dob').
        $this->assertStringContainsString("\$wire.entangle('custom_fields.dob')", $html);
    }

    /**
     * RACE FIX guard — the Livewire-mode x-data must push each user mutation to
     * the Livewire property synchronously via `$wire.set(path, field, false)`,
     * because `$wire.entangle` propagates only on Alpine's next tick (Livewire
     * 3.8) and a racing commit (the admin member-create applicant_photo upload)
     * could otherwise ship the stale/empty seed → spurious "… is required".
     * Asserts the wire path is captured and the synchronous, network-deferred
     * set is present, and that the setters actually invoke it.
     */
    public function test_wire_model_pushes_value_synchronously_with_wire_set(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="dob" :allowed="[\'ad\',\'bs\']" default="ad" wire-model="custom_fields.dob" />',
        );

        // The wire-model path is captured for the explicit set.
        $this->assertStringContainsString("wireModelPath: 'custom_fields.dob'", $html);

        // The synchronous, network-deferred push itself (the load-bearing line).
        $this->assertStringContainsString('$wire.set(this.wireModelPath, this.field, false)', $html);

        // And the setters must actually call the sync helper (guard against a
        // future edit that keeps the helper but drops every call site).
        $this->assertStringContainsString('this._syncField();', $html);
    }

    /**
     * The explicit `$wire.set` must be a Livewire-mode-only affordance. The
     * plain-POST branch (wireModel === null) has no `$wire` at all and must be
     * left byte-for-byte as before — assert it emits no `$wire.set(`.
     */
    public function test_plain_post_mode_has_no_wire_set(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\',\'bs\']" default="ad" />',
        );

        $this->assertStringNotContainsString('$wire.set(', $html);
        $this->assertStringNotContainsString('wireModelPath', $html);
    }

    public function test_wire_model_both_calendars_renders_both_groups(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="dob" :allowed="[\'ad\',\'bs\']" default="ad" wire-model="custom_fields.dob" />',
        );

        // Both calendar select groups must be present (AD and BS).
        $this->assertStringContainsString('aria-label="Year (AD)"', $html);
        $this->assertStringContainsString('aria-label="Year (BS)"', $html);
    }

    public function test_wire_model_does_not_emit_plain_post_name_attributes(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="custom_fields.dob" :allowed="[\'ad\',\'bs\']" default="ad" wire-model="custom_fields.dob" />',
        );

        // Livewire mode must NOT emit form[name] attributes — Livewire owns the state.
        $this->assertStringNotContainsString('name="custom_fields.dob[calendar]"', $html);
        $this->assertStringNotContainsString('name="custom_fields.dob[date]"', $html);
        $this->assertStringNotContainsString('name="custom_fields.dob[bs][y]"', $html);
    }

    public function test_wire_model_bs_group_emits_bs_calendar_data(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="dob" :allowed="[\'bs\']" default="bs" wire-model="custom_fields.dob" />',
        );

        // BS calendar JSON data block must still be injected for Alpine to use.
        $this->assertStringContainsString('id="bs-calendar-data"', $html);
        $this->assertStringContainsString('monthDays', $html);
    }

    // ── BUG A regression: $value arriving as an ARRAY must not crash ──────────

    /**
     * Prod bug: a date registration field's stored value is structured
     * (e.g. ['calendar'=>'ad','date'=>'1990-01-01','bs'=>[...]] or ['date'=>...]),
     * and when that array reached :value the component's preg_match() on $value
     * threw "Argument #2 ($subject) must be of type string, array given". The
     * component must coerce $value to ?string before any preg_match so an array
     * never reaches the parser. This is the load-bearing defensive fix because
     * the component has multiple callers.
     */
    public function test_array_value_does_not_crash_and_parses_inner_ad_date(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\']" default="ad" :value="[\'date\'=>\'1990-01-01\']" />',
        );

        // No exception, and the inner AD date is parsed into the canonical hidden.
        $this->assertStringContainsString('value="1990-01-01"', $html);
        // Year 1990 must be selected in the AD year select.
        $this->assertMatchesRegularExpression(
            '/value="1990"\s+selected/',
            preg_replace('/\s+/', ' ', $html),
        );
    }

    public function test_structured_array_value_with_calendar_and_bs_does_not_crash(): void
    {
        // Full structured shape as the wizard stores it.
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\',\'bs\']" default="ad" mode="toggle" '
            .':value="[\'calendar\'=>\'ad\',\'date\'=>\'2001-12-31\',\'bs\'=>[\'y\'=>\'\',\'m\'=>\'\',\'d\'=>\'\']]" />',
        );

        $this->assertStringContainsString('value="2001-12-31"', $html);
    }

    public function test_array_value_without_date_key_is_treated_as_empty(): void
    {
        // An array with no usable 'date' key must coerce to null, not crash, and
        // render no pre-filled canonical date.
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\']" default="ad" :value="[\'foo\'=>\'bar\']" />',
        );

        // Empty canonical hidden (no YYYY-MM-DD value baked in).
        $this->assertStringContainsString('data-cd-ad-canonical', $html);
        $this->assertDoesNotMatchRegularExpression('/data-cd-ad-canonical[^>]*value="\d{4}-\d{2}-\d{2}"/', $html);
    }

    public function test_plain_string_value_still_parses(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\']" default="ad" value="1985-07-20" />',
        );

        $this->assertStringContainsString('value="1985-07-20"', $html);
    }

    public function test_null_value_renders_empty_without_error(): void
    {
        $html = Blade::render(
            '<x-forms.composite-date name="answers[dob]" :allowed="[\'ad\']" default="ad" :value="null" />',
        );

        $this->assertStringContainsString('data-cd-ad-canonical', $html);
        $this->assertDoesNotMatchRegularExpression('/data-cd-ad-canonical[^>]*value="\d{4}-\d{2}-\d{2}"/', $html);
    }

    public function test_array_value_in_wire_model_mode_does_not_crash(): void
    {
        // Livewire mode (wire-model set) still runs the preg_match on $value at the
        // top of the @php block, so an array must be coerced there too.
        $html = Blade::render(
            '<x-forms.composite-date name="dob" :allowed="[\'ad\']" default="ad" wire-model="fieldValues.dob" '
            .':value="[\'date\'=>\'1990-01-01\']" />',
        );

        $this->assertStringContainsString('x-data=', $html);
        $this->assertStringContainsString("\$wire.entangle('fieldValues.dob')", $html);
    }

    // ── Bug 1 regression: BS calendar JSON must be emitted UNESCAPED ─────────

    /**
     * The <script type="application/json"> block is a raw-text element.
     * The browser does NOT HTML-decode its content, so Blade's {{ }} (which
     * emits &quot; etc.) would break JSON.parse().  We must use {!! !!} plus
     * JSON_HEX_TAG so that raw quotes are present in the output but <script>
     * injection via </script> inside a value is still neutralised.
     */
    public function test_bs_calendar_data_partial_emits_unescaped_json(): void
    {
        $html = Blade::render(
            '@include("components.forms._bs-calendar-data", ["locale" => "en"])',
        );

        // Raw double-quote must be present — not HTML-escaped as &quot;
        $this->assertStringContainsString('{"minYear":', $html,
            'BS calendar JSON must be emitted unescaped so JSON.parse() works in the browser');

        // Confirm the HTML-escaped variant is absent
        $this->assertStringNotContainsString('&quot;minYear&quot;', $html,
            'Blade {{ }} HTML-escaping must NOT be applied inside <script type="application/json">');
    }
}
