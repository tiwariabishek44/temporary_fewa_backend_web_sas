<?php

namespace Tests\Feature\Membership;

use App\Livewire\Public\RegistrationWizard;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies that RegistrationWizard surfaces date validation errors on the correct
 * Livewire error key ("fieldValues.<code>") so the blade @error() directive
 * can display them to the registrant.
 *
 * The underlying bug: ProcessesCustomFieldDates throws ValidationException with
 * key "custom_fields.<code>", but RegistrationWizard::mapErrorKey() had no branch
 * for that prefix, producing "fieldValues.custom_fields.dob" — a key that no
 * @error() directive ever matched, silently swallowing the error.
 *
 * Navigation note: the wizard review step (step 5) renders a summary of all field
 * values. The structured date array (['calendar', 'date', 'bs' => [...]] ) causes
 * a PHP "Array to string conversion" if the blade falls into the generic implode()
 * branch. To avoid that unrelated rendering issue, we advance directly to step 5
 * via set('currentStep', 5) rather than through saveFields(), which would trigger
 * a render of the review summary before submit() is called.
 */
class RegistrationWizardCalendarTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $membershipType;

    private RegistrationField $dateField;

    protected function setUp(): void
    {
        parent::setUp();

        $this->membershipType = MembershipType::factory()->create([
            'is_active'              => true,
            'payment_mode'           => 'free',
            'default_renewal_charge' => 0,
        ]);

        // Date field that allows AD only — submitting BS must be rejected.
        $this->dateField = RegistrationField::create([
            'code'        => 'dob',
            'field_type'  => RegistrationField::TYPE_DATE,
            'label_en'    => 'Date of Birth',
            'label_ne'    => 'जन्म मिति',
            'options'     => ['allowed_calendars' => ['ad']],
            'order_index' => 1,
            'is_active'   => true,
            'for_membership_type_ids' => [],
        ]);

        $this->dateField->update([
            'for_membership_type_ids' => [$this->membershipType->id],
        ]);
    }

    /**
     * Core regression: submitting a BS date on an AD-only field must surface as an
     * error on "fieldValues.dob" — not the swallowed "fieldValues.custom_fields.dob"
     * that the bug produced.
     *
     * We jump to step 5 via set('currentStep', 5) to bypass the review-step
     * rendering of the structured date array (an unrelated blade display issue).
     */
    public function test_disallowed_bs_calendar_surfaces_error_on_fieldValues_key(): void
    {
        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->call('selectType')
            ->set('name', 'Jane Doe')
            ->set('email', 'jane.caldob@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'secret1234')
            ->call('saveAccount')
            ->assertSet('currentStep', 3)
            // Set a disallowed BS structured value on the AD-only date field.
            ->set('fieldValues.dob', ['calendar' => 'bs', 'date' => '', 'bs' => ['y' => 2081, 'm' => 6, 'd' => 19]])
            ->set('acceptTerms', true)
            // Advance to review step (step 5) directly to avoid the generic
            // blade implode() crash on nested date arrays in the review summary.
            ->set('currentStep', 5)
            ->call('submit')
            // The error must appear on "fieldValues.dob", NOT "fieldValues.custom_fields.dob".
            ->assertHasErrors('fieldValues.dob');
    }

    /**
     * BUG A regression at the wizard level: the date step (step 3) renders the
     * composite-date component bound to the structured fieldValues array. Before
     * the fix, the component's preg_match() on that array threw the prod 500
     * ("Argument #2 must be of type string, array given") the moment the date step
     * rendered. Reaching step 3 must render the date field without any exception.
     */
    public function test_date_step_renders_with_structured_array_value(): void
    {
        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->call('selectType')
            ->set('name', 'Jane Doe')
            ->set('email', 'jane.datestep@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'secret1234')
            ->call('saveAccount')
            // selectType seeds fieldValues.dob as ['calendar'=>..,'date'=>'','bs'=>[...]],
            // so rendering step 3 exercises the array → composite-date path.
            ->assertSet('currentStep', 3)
            ->assertHasNoErrors()
            ->assertSee('Date of Birth');
    }

    /**
     * BUG A regression: a PRE-FILLED structured array date (as a back-navigation
     * re-hydration produces) must also render the date step without crashing.
     */
    public function test_date_step_renders_with_prefilled_ad_date_array(): void
    {
        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->call('selectType')
            ->set('name', 'Jane Doe')
            ->set('email', 'jane.datepre@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'secret1234')
            ->call('saveAccount')
            ->assertSet('currentStep', 3)
            ->set('fieldValues.dob', ['calendar' => 'ad', 'date' => '1990-01-01', 'bs' => ['y' => '', 'm' => '', 'd' => '']])
            ->assertHasNoErrors()
            ->assertSee('Date of Birth');
    }

    /**
     * A valid AD date on an AD-only field must NOT produce a date-validation error.
     */
    public function test_valid_ad_date_on_ad_only_field_passes_submit(): void
    {
        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->call('selectType')
            ->set('name', 'Jane Doe')
            ->set('email', 'jane.caldob.valid@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'secret1234')
            ->call('saveAccount')
            ->assertSet('currentStep', 3)
            ->set('fieldValues.dob', ['calendar' => 'ad', 'date' => '1995-06-15', 'bs' => ['y' => '', 'm' => '', 'd' => '']])
            ->set('acceptTerms', true)
            ->set('currentStep', 5)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'));
    }
}
