<?php

namespace Tests\Feature\Web;

use App\Livewire\Public\RegistrationWizard;
use App\Models\AppSetting;
use App\Models\DocumentType;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentMethodAccount;
use App\Models\RegistrationField;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegistrationWizardTest extends TestCase
{
    use RefreshDatabase;

    private function enablePayments(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_payment'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function makeManualSlipMethod(): PaymentMethod
    {
        $method = PaymentMethod::query()->create([
            'code' => 'bank',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Bank Transfer',
            'name_ne' => 'बैंक',
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
        ]);

        PaymentMethodAccount::query()->create([
            'payment_method_id' => $method->id,
            'label' => 'Main Account',
            'account_name_en' => 'Org Account',
            'account_number' => '0123456789',
            'bank_name_en' => 'Test Bank',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return $method;
    }

    private function makeEsewaMethod(): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'code' => 'esewa',
            'driver' => PaymentMethod::DRIVER_ESEWA,
            'name_en' => 'eSewa',
            'name_ne' => 'इसेवा',
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 2,
            'config' => ['environment' => 'test', 'merchant_code' => 'EPAYTEST', 'secret_key' => '8gBm/:&EnhH.1/q'],
        ]);
    }

    private function paidTypeAtPaymentStep(string $email): array
    {
        $this->enablePayments();
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 1500,
        ]);

        $component = Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', $email)->set('phone', '9800000000')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 5)
            ->set('acceptTerms', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 6);

        return [$type, $component];
    }

    public function test_paid_type_submit_issues_invoice_and_branches_to_payment(): void
    {
        $this->makeManualSlipMethod();
        [$type, $component] = $this->paidTypeAtPaymentStep('jane.paid@example.com');

        $component->assertSet('currentStep', 6);

        $this->assertDatabaseHas('membership_requests', [
            'email' => 'jane.paid@example.com',
            'status' => 'pending_review',
        ]);

        $request = MembershipRequest::where('email', 'jane.paid@example.com')->first();
        $this->assertNotNull($request);
        $this->assertDatabaseHas('invoices', [
            'membership_request_id' => $request->id,
            'status' => Invoice::STATUS_ISSUED,
        ]);
        $this->assertSame('pending', $request->payment_status);
    }

    public function test_submit_to_payment_step_dispatches_token_refresh_after_login(): void
    {
        // 419 regression guard. submit() logs the applicant in (Auth::login →
        // session migrate) just before the payment step, which leaves the browser
        // holding the pre-login CSRF token. The component MUST dispatch
        // `registration-authenticated` so the page can pull a fresh token from
        // /session/csrf and patch <meta> + livewireScriptConfig.csrf BEFORE any
        // step-6 request (slip upload / payWithSlip / payWithEsewa) — otherwise the
        // next request 419s, Livewire reloads guest-only /register, and the
        // now-authenticated user is bounced to /dashboard with the slip lost.
        $this->makeManualSlipMethod();
        [, $component] = $this->paidTypeAtPaymentStep('jane.tokenrefresh@example.com');

        // The applicant is now logged in (the boundary that rotates the session)…
        $this->assertAuthenticated('web');
        // …and the browser was told to refresh its CSRF token for the new session.
        $component
            ->assertSet('currentStep', 6)
            ->assertDispatched('registration-authenticated');
    }

    public function test_free_registration_does_not_dispatch_token_refresh(): void
    {
        // The free path redirects straight to the confirmation page (a full
        // navigation that re-renders with a fresh token of its own), so the
        // in-page token-refresh event is unnecessary there and must not fire.
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'free',
            'default_renewal_charge' => 0,
        ]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.freenorefresh@example.com')->set('phone', '9800000444')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 5)
            ->set('acceptTerms', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'))
            ->assertNotDispatched('registration-authenticated');
    }

    public function test_pay_with_slip_records_pending_payment_and_redirects(): void
    {
        Storage::fake('private');
        $this->makeManualSlipMethod();
        [$type, $component] = $this->paidTypeAtPaymentStep('jane.slip@example.com');

        $invoiceId = $component->get('invoiceId');
        $this->assertNotNull($invoiceId);

        $component
            ->set('paymentSlip', File::image('slip.jpg'))
            ->call('payWithSlip')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'));

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoiceId,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'source' => Payment::SOURCE_MANUAL_SLIP,
        ]);
    }

    public function test_pay_with_slip_rejects_inactive_or_mismatched_account(): void
    {
        Storage::fake('private');
        $this->makeManualSlipMethod();
        [$type, $component] = $this->paidTypeAtPaymentStep('jane.badaccount@example.com');

        // An account belonging to a DIFFERENT, inactive method must not be accepted.
        $otherMethod = PaymentMethod::query()->create([
            'code' => 'other-bank',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Other Bank',
            'name_ne' => 'अर्को बैंक',
            'is_active' => false,
            'is_default' => false,
            'sort_order' => 9,
        ]);
        $inactiveAccount = PaymentMethodAccount::query()->create([
            'payment_method_id' => $otherMethod->id,
            'label' => 'Inactive Account',
            'account_name_en' => 'Other Account',
            'account_number' => '9999999999',
            'bank_name_en' => 'Other Bank',
            'is_active' => false,
            'sort_order' => 1,
        ]);

        $component
            ->set('selectedPaymentMethodId', $inactiveAccount->id)
            ->set('paymentSlip', File::image('slip.jpg'))
            ->call('payWithSlip')
            ->assertHasErrors('paymentSlip');

        $this->assertDatabaseMissing('payments', [
            'invoice_id' => $component->get('invoiceId'),
            'source' => Payment::SOURCE_MANUAL_SLIP,
        ]);
    }

    public function test_pay_with_esewa_sets_form_payload_and_creates_pending_payment(): void
    {
        $this->makeManualSlipMethod();
        $this->makeEsewaMethod();
        [$type, $component] = $this->paidTypeAtPaymentStep('jane.esewa@example.com');

        $invoiceId = $component->get('invoiceId');

        $component
            ->call('payWithEsewa')
            ->assertHasNoErrors()
            ->assertDispatched('esewa-redirect');

        $this->assertNotEmpty($component->get('esewaFormUrl'));
        $params = $component->get('esewaFormParams');
        $this->assertArrayHasKey('transaction_uuid', $params);
        $this->assertArrayHasKey('signature', $params);

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoiceId,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'source' => Payment::SOURCE_GATEWAY,
            'txn_ref' => $params['transaction_uuid'],
        ]);
    }

    public function test_paid_type_with_date_field_reaches_payment_step(): void
    {
        // BUG D verification (and end-to-end A+D): a PAID type that also has a date
        // field must render the date step (no 500 from BUG A) and, after submit,
        // branch to the payment step (step 6). Before fixing BUG A the date step
        // 500'd, which is what blocked reaching payment for date-bearing types.
        $this->makeManualSlipMethod();
        $this->enablePayments();
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 1500,
        ]);
        RegistrationField::create([
            'code' => 'dob', 'field_type' => 'date',
            'label_en' => 'Date of Birth', 'label_ne' => 'जन्म मिति',
            'options' => ['allowed_calendars' => ['ad']],
            'order_index' => 1, 'is_active' => true,
            'for_membership_type_ids' => [$type->id],
        ]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.paiddate@example.com')->set('phone', '9800000123')
            ->set('password', 'secret123')->call('saveAccount')
            // Date step renders without the BUG-A crash.
            ->assertSet('currentStep', 3)
            ->assertHasNoErrors()
            ->assertSee('Date of Birth')
            ->set('fieldValues.dob', ['calendar' => 'ad', 'date' => '1990-05-05', 'bs' => ['y' => '', 'm' => '', 'd' => '']])
            ->call('saveFields')
            ->assertSet('currentStep', 5)
            ->set('acceptTerms', true)
            ->call('submit')
            ->assertHasNoErrors()
            // Gating works: paid type → payment step.
            ->assertSet('currentStep', 6)
            ->assertSet('paymentRequired', true);
    }

    public function test_paid_type_with_no_active_payment_methods_skips_to_submitted(): void
    {
        // BUG D residual-risk documentation: paymentRequired only branches to the
        // payment step when there is at least one ACTIVE PaymentMethod (the invoice
        // needs a method to attach to). With NO active methods the wizard finalizes
        // and redirects to the confirmation page rather than showing an empty
        // payment step. This is the expected behaviour, asserted here so a future
        // regression is caught.
        $this->enablePayments();
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 1500,
        ]);
        // Intentionally create NO PaymentMethod rows.

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.nopm@example.com')->set('phone', '9800000222')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 5)
            ->set('acceptTerms', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'));

        // Request still created and pending review.
        $this->assertDatabaseHas('membership_requests', [
            'email' => 'jane.nopm@example.com',
            'status' => 'pending_review',
        ]);
    }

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

    public function test_account_step_validates_and_advances(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        RegistrationField::create([
            'code' => 'user_name', 'field_type' => 'text',
            'label_en' => 'Business Name', 'label_ne' => 'व्यवसाय',
            'options' => null, 'validation_rules' => ['max' => 160],
            'order_index' => 10, 'is_active' => true,
            'for_membership_type_ids' => [$type->id],
        ]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')
            ->set('email', 'jane@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'secret123')
            ->call('saveAccount')
            ->call('saveAccount')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 3);
    }

    public function test_account_step_rejects_duplicate_email(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        User::factory()->create(['email' => 'taken@example.com']);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane')->set('email', 'taken@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'secret123')->call('saveAccount')
            ->call('saveAccount')
            ->assertHasErrors('email');
    }

    public function test_dynamic_text_field_renders_and_advances(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        RegistrationField::create([
            'code' => 'user_name', 'field_type' => 'text',
            'label_en' => 'Business Name', 'label_ne' => 'व्यवसाय',
            'options' => null, 'validation_rules' => ['max' => 160],
            'order_index' => 10, 'is_active' => true,
            'for_membership_type_ids' => [$type->id],
        ]);
        // Seed one required document so the step assertion is deterministic at 4.
        DocumentType::factory()->create([
            'is_active' => true,
            'for_membership_type_ids' => [$type->id],
        ]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->assertSet('currentStep', 2)
            ->set('name', 'Jane')->set('email', 'j2@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'secret123')->call('saveAccount')
            ->call('saveAccount')
            ->assertSet('currentStep', 3)
            ->assertSee('Business Name')
            ->set('fieldValues.user_name', 'Acme Store')
            ->call('saveFields')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 4);
    }

    public function test_dynamic_fields_step_skips_documents_when_none_required(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        RegistrationField::create([
            'code' => 'user_name', 'field_type' => 'text',
            'label_en' => 'Business Name', 'label_ne' => 'व्यवसाय',
            'options' => null, 'validation_rules' => ['max' => 160],
            'order_index' => 10, 'is_active' => true,
            'for_membership_type_ids' => [$type->id],
        ]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane')->set('email', 'j2b@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'secret123')->call('saveAccount')
            ->call('saveAccount')
            ->assertSet('currentStep', 3)
            ->set('fieldValues.user_name', 'Acme Store')
            ->call('saveFields')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 5);
    }

    public function test_document_upload_advances_to_review(): void
    {
        Storage::fake('private');
        $type = MembershipType::factory()->create(['is_active' => true]);
        $docType = DocumentType::factory()->create([
            'is_active' => true,
            // DocumentType is associated to a membership type via the
            // for_membership_type_ids JSON column (DocumentType::scopeForMembershipType).
            'for_membership_type_ids' => [$type->id],
        ]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane')->set('email', 'j3@example.com')->set('phone', '9800000000')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 4)
            ->set('documentFiles.'.$docType->id, File::image('cit.jpg'))
            ->call('saveDocuments')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 5);
    }

    public function test_full_free_registration_creates_user_and_pending_request(): void
    {
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'free',
            'default_renewal_charge' => 0,
        ]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.full@example.com')->set('phone', '9800000000')
            ->set('password', 'secret123')->call('saveAccount')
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

    public function test_account_step_passes_with_single_password_no_confirmation(): void
    {
        // BUG C: the confirmation field was removed; a single password field must
        // be sufficient to pass the account step (no `confirmed`/`same` rule).
        $type = MembershipType::factory()->create(['is_active' => true]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.singlepw@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'secret123')
            ->call('saveAccount')
            ->assertHasNoErrors()
            // No fields/docs for this minimal type → wizard skips to review (step 5).
            ->assertSet('currentStep', 5);
    }

    public function test_account_step_still_enforces_password_min_length(): void
    {
        // BUG C: dropping the confirmation rule must NOT weaken the min:8 rule.
        $type = MembershipType::factory()->create(['is_active' => true]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.shortpw@example.com')
            ->set('phone', '9800000000')
            ->set('password', 'short')
            ->call('saveAccount')
            ->assertHasErrors('password')
            ->assertSet('currentStep', 2);
    }

    public function test_account_step_renders_single_password_with_eye_toggle(): void
    {
        // BUG C: exactly one password input (id wz-password) with an Alpine
        // show/hide eye toggle — and NO confirmation field.
        $type = MembershipType::factory()->create(['is_active' => true]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->assertSet('currentStep', 2)
            ->assertSee('id="wz-password"', false)
            ->assertDontSee('id="wz-password-confirm"', false)
            ->assertSee('wire:model.blur="password"', false)
            ->assertDontSee('wire:model.blur="passwordConfirmation"', false)
            // Eye toggle: Alpine x-data + type switch + eye glyphs.
            ->assertSee('show: false', false)
            ->assertSee("show ? 'text' : 'password'", false)
            ->assertSee('ph-eye', false);
    }

    public function test_account_step_rejects_duplicate_phone(): void
    {
        // Prod bug: users.phone carries a UNIQUE index but the wizard wrote it
        // without checking, so a duplicate raised "1062 Duplicate entry ...
        // users_phone_unique" → 500 at submit. The account step must now catch a
        // duplicate phone with a friendly validation error (no orphan user).
        $type = MembershipType::factory()->create(['is_active' => true]);
        // The incumbent holds the CANONICAL bare 10-digit form — the only shape a
        // stored phone can take now that every write path normalizes (task-217).
        // The registrant submits the same number in "+977 …" form; server-side
        // normalization collapses it to the same 9705834173 BEFORE the unique
        // rule, so the duplicate is caught across differing input formats.
        User::factory()->create(['phone' => '9705834173']);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.dupphone@example.com')
            ->set('phone', '+9779705834173')
            ->set('password', 'secret123')
            ->call('saveAccount')
            ->assertHasErrors('phone')
            ->assertSet('currentStep', 2);

        // No account was created for the new registrant.
        $this->assertDatabaseMissing('users', ['email' => 'jane.dupphone@example.com']);
        $this->assertSame(1, User::where('phone', '9705834173')->count());
    }

    public function test_unique_phone_passes_account_step_and_submits(): void
    {
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'free',
            'default_renewal_charge' => 0,
        ]);
        // A different user owns a DIFFERENT phone — must not block this registration.
        User::factory()->create(['phone' => '+9779800000001']);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.uniquephone@example.com')
            ->set('phone', '+9779705834173')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 5)
            ->set('acceptTerms', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'));

        // Stored in the CANONICAL bare 10-digit login form — the "+977 …" the
        // registrant typed is normalized before it lands on users.phone
        // (task-217), so it matches what LoginIdentifierResolver derives at login.
        $this->assertDatabaseHas('users', [
            'email' => 'jane.uniquephone@example.com',
            'phone' => '9705834173',
        ]);
    }

    public function test_service_guard_surfaces_phone_error_on_race_condition(): void
    {
        // Defense-in-depth: if the phone is free at the account step but is claimed
        // by another user before submit (a race), the service-level uniqueness
        // guard in completeProfile() must surface a friendly 'phone' error rather
        // than letting the unique-index 1062 escape as a 500.
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'free',
            'default_renewal_charge' => 0,
        ]);

        $service = app(\App\Services\Membership\RegistrationService::class);
        // A freshly-created registrant whose profile we are about to complete.
        $user = $service->createAccount('Jane Doe', 'jane.race@example.com', 'secret123');
        // Another user grabs the phone after account creation but before
        // completeProfile — stored in the CANONICAL bare 10-digit form, the only
        // shape a stored phone can take post-normalization (task-217). The
        // registrant then submits the same number as "+977 …"; completeProfile()
        // normalizes it to the same 9705834173 before its uniqueness pre-check,
        // so the guard fires across differing input formats.
        User::factory()->create(['phone' => '9705834173']);

        try {
            $service->completeProfile(
                user: $user,
                membershipTypeId: $type->id,
                fieldValues: [],
                documentData: [],
                acceptTerms: true,
                phone: '+9779705834173',
            );
            $this->fail('Expected a ValidationException for the duplicate phone.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }

        // The registrant's phone must NOT have been written (still the other user's).
        $this->assertSame(1, User::where('phone', '9705834173')->count());
        $this->assertNull($user->fresh()->phone);
    }

    public function test_submit_requires_accept_terms(): void
    {
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'free',
            'default_renewal_charge' => 0,
        ]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.terms@example.com')->set('phone', '9800000000')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 5)
            ->call('submit')
            ->assertHasErrors('acceptTerms');

        $this->assertDatabaseMissing('users', ['email' => 'jane.terms@example.com']);
    }
}
