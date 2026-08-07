<?php

namespace Tests\Feature\Web;

use App\Livewire\Public\RegistrationWizard;
use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentMethodAccount;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The registration confirmation page (route register.submitted) must render an
 * informative, status-aware "Application received" state in place for the
 * freshly-authenticated applicant — NOT bounce them to /dashboard/profile, and
 * NOT show a bare stub. Covers the three derived states the controller resolves.
 */
class RegisterSubmittedLandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            InitializeTenancyByDomainOrSubdomain::class,
            PreventAccessFromCentralDomains::class,
        ]);

        // cms_pages module gates the route group; enable it for the test.
        AppSetting::query()->updateOrCreate(['key' => 'modules.cms_pages'], ['value_bool' => true]);
        Settings::flushCache();
    }

    public function test_authenticated_applicant_gets_confirmation_page_not_dashboard(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($user, 'web')->get(route('register.submitted'));

        // The page renders IN PLACE — no bounce to /dashboard/profile.
        $response->assertOk();
        $response->assertViewIs('registration.submitted');
        $this->assertFalse($response->isRedirect(), 'Confirmation page must not redirect away.');
    }

    public function test_free_request_shows_application_received_state(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'payment_status' => 'not_required',
        ]);

        $this->actingAs($user, 'web')->get(route('register.submitted'))
            ->assertOk()
            ->assertViewIs('registration.submitted')
            ->assertSee(__('registration.submitted.received.badge'))
            ->assertDontSee(__('registration.submitted.payment_review.badge'));
    }

    public function test_paid_request_with_pending_slip_shows_payment_review_state(): void
    {
        $method = PaymentMethod::query()->create([
            'code' => 'bank', 'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Bank', 'name_ne' => 'बैंक', 'is_active' => true, 'is_default' => true, 'sort_order' => 1,
        ]);
        $user = User::factory()->create(['is_member' => false]);
        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'payment_status' => 'pending',
        ]);
        $invoice = Invoice::query()->create([
            'membership_request_id' => $request->id, 'payment_method_id' => $method->id,
            'reference_no' => 'INV-'.now()->year.'-00001',
            'amount_npr' => 1500, 'status' => Invoice::STATUS_ISSUED,
        ]);
        Payment::query()->create([
            'invoice_id' => $invoice->id, 'payment_method_id' => $method->id,
            'method' => Payment::METHOD_MANUAL_SLIP, 'source' => Payment::SOURCE_MANUAL_SLIP,
            'amount_npr' => 1500, 'status' => Payment::STATUS_PENDING_REVIEW,
            'submitted_by' => $user->id, 'submitted_at' => now(),
        ]);

        $this->actingAs($user, 'web')->get(route('register.submitted'))
            ->assertOk()
            ->assertSee(__('registration.submitted.payment_review.badge'))
            ->assertSee(__('registration.submitted.view_invoices'));
    }

    public function test_paid_request_without_payment_shows_awaiting_payment_state(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'payment_status' => 'pending',
        ]);

        $this->actingAs($user, 'web')->get(route('register.submitted'))
            ->assertOk()
            ->assertSee(__('registration.submitted.awaiting_payment.badge'))
            ->assertSee(__('registration.submitted.view_invoices'));
    }

    public function test_free_submit_then_following_redirect_lands_on_confirmation_page(): void
    {
        // End-to-end: drive the wizard free path, then GET the redirect target as
        // the now-authenticated applicant — it must render the confirmation page
        // in place (no bounce to /dashboard/profile).
        $type = MembershipType::factory()->create([
            'is_active' => true, 'payment_mode' => 'free', 'default_renewal_charge' => 0,
        ]);

        $component = Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.free.land@example.com')->set('phone', '9800000901')
            ->set('password', 'secret123')->call('saveAccount')
            ->set('acceptTerms', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'));

        // The wizard logged the applicant in; follow the redirect as that user.
        $this->assertTrue(Auth::guard('web')->check());

        $this->get(route('register.submitted'))
            ->assertOk()
            ->assertViewIs('registration.submitted')
            ->assertSee(__('registration.submitted.received.badge'));
    }

    /**
     * The one hop that actually dumped a fresh registrant into the old portal was
     * this screen's primary CTA: it pointed at route('dashboard'), which is a
     * Route::redirect to /dashboard/profile. It must lead into the You shell.
     *
     * HTTP smoke, not Livewire::test() — the CTA lives in the rendered page
     * (CLAUDE.md rule #10), and we pin the exact href rather than "a link exists"
     * so re-pointing it back at the portal fails here (rule #11).
     */
    public function test_confirmation_cta_leads_to_the_you_page_not_the_dashboard_portal(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($user, 'web')->get(route('register.submitted'));

        $response->assertOk();
        $response->assertSee('href="'.route('public.you').'"', false);
        $response->assertSee(__('registration.submitted.go_to_you'));

        // route('dashboard') is the Route::redirect('/dashboard', '/dashboard/profile')
        // bounce — the exact thing the owner did not want to land on.
        $response->assertDontSee('href="'.route('dashboard').'"', false);
    }

    public function test_paid_slip_submit_then_following_redirect_shows_payment_review(): void
    {
        // End-to-end: paid type → payment step → upload slip → payWithSlip
        // redirects to the confirmation page, which shows the payment-review state.
        Storage::fake('private');
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_payment'], ['value_bool' => true]);
        Settings::flushCache();

        $method = PaymentMethod::query()->create([
            'code' => 'bank', 'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Bank', 'name_ne' => 'बैंक', 'is_active' => true, 'is_default' => true, 'sort_order' => 1,
        ]);
        PaymentMethodAccount::query()->create([
            'payment_method_id' => $method->id, 'label' => 'Main',
            'account_name_en' => 'Org', 'account_number' => '0123456789',
            'bank_name_en' => 'Bank', 'is_active' => true, 'sort_order' => 1,
        ]);
        $type = MembershipType::factory()->create([
            'is_active' => true, 'payment_mode' => 'paid', 'default_renewal_charge' => 1500,
        ]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Paid')->set('email', 'jane.paid.land@example.com')->set('phone', '9800000902')
            ->set('password', 'secret123')->call('saveAccount')
            ->set('acceptTerms', true)
            ->call('submit')
            ->assertSet('currentStep', 6)
            ->set('paymentSlip', File::image('slip.jpg'))
            ->call('payWithSlip')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'));

        $this->assertTrue(Auth::guard('web')->check());

        $this->get(route('register.submitted'))
            ->assertOk()
            ->assertViewIs('registration.submitted')
            ->assertSee(__('registration.submitted.payment_review.badge'));
    }
}
