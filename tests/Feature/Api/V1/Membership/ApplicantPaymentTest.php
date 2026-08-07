<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Events\PaymentReceived;
use App\Http\Controllers\Api\V1\Membership\ApplicantPaymentController;
use App\Http\Requests\Api\V1\Membership\StoreApplicantPaymentRequest;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\File;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Payments\InvoiceService;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Applicant manual-slip payment endpoint. Tenant-API HTTP routes 404 locally
 * (feedback_tenant_api_tests_404_locally), so we exercise the controller at the
 * service level with a validated request DTO. This still drives the real
 * ManualSlipService path the member PaymentController@store uses, so admin
 * review + onboarding fire identically.
 */
class ApplicantPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::query()->firstOrCreate(
            ['code' => 'manual'],
            [
                'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
                'name_en' => 'Manual',
                'name_ne' => null,
                'instructions_en' => null,
                'instructions_ne' => null,
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 1,
                'config' => [],
            ]
        );
    }

    private function awaitingPaymentInvoice(User $user): Invoice
    {
        $type = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
        ]);

        return app(InvoiceService::class)->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $this->paymentMethod(),
            amountNpr: 1500.00,
            dueAt: now()->addDays(7),
            notes: null,
            memberId: null,
            membershipTermId: null,
            invoiceType: 'initial',
            issuedBy: AdminUser::factory()->create()->id,
        );
    }

    private function privateSlip(?User $owner = null): File
    {
        return File::factory()->create([
            'scope' => 'private',
            'collection' => 'payment_slip',
            'owner_user_id' => $owner?->id,
            'disk' => 'private',
            'path' => 'payments/slips/test/'.uniqid('slip_').'.pdf',
            'mime_type' => 'application/pdf',
        ]);
    }

    private function initiateEsewa(User $user, array $body): array
    {
        $request = Request::create('/api/v1/membership/application/payment/esewa/initiate', 'POST', $body);
        $request->setUserResolver(fn () => $user);

        $response = app(ApplicantPaymentController::class)->initiateEsewa(
            $request,
            app(\App\Services\Membership\ApplicantInvoicePaymentService::class),
            app(\App\Services\Payments\EsewaGatewayService::class),
        );

        return [$response->getStatusCode(), $response->getData(true)];
    }

    private function store(User $user, array $body): array
    {
        $request = StoreApplicantPaymentRequest::create('/api/v1/membership/application/payment', 'POST', $body);
        $request->setUserResolver(fn () => $user);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        $response = app(ApplicantPaymentController::class)->store(
            $request,
            app(\App\Services\Membership\ApplicantInvoicePaymentService::class),
            app(\App\Services\Payments\ManualSlipService::class),
        );

        return [$response->getStatusCode(), $response->getData(true)];
    }

    public function test_applicant_submits_manual_slip_for_their_invoice(): void
    {
        // Fake PaymentReceived so the (queued) member notification listener —
        // which builds a web route not registered in the tenant test context —
        // doesn't fire synchronously; we still assert it was dispatched, proving
        // the same pipeline runs as the member endpoint.
        Event::fake([PaymentReceived::class]);

        $user = User::factory()->create(['is_member' => false]);
        $invoice = $this->awaitingPaymentInvoice($user);
        $slip = $this->privateSlip($user);

        [$status, $payload] = $this->store($user, [
            'invoice_id' => $invoice->id,
            'slip_file_id' => $slip->id,
        ]);

        $this->assertSame(201, $status);
        $this->assertNull($payload['error']);
        $this->assertSame(Payment::STATUS_PENDING_REVIEW, $payload['data']['payment']['status']);

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'source' => Payment::SOURCE_MANUAL_SLIP,
            'submitted_by' => $user->id,
        ]);

        Event::assertDispatched(PaymentReceived::class);
    }

    public function test_rejects_slip_for_another_users_invoice(): void
    {
        $owner = User::factory()->create(['is_member' => false]);
        $ownerInvoice = $this->awaitingPaymentInvoice($owner);

        $stranger = User::factory()->create(['is_member' => false]);
        $this->awaitingPaymentInvoice($stranger);
        $slip = $this->privateSlip($stranger);

        $this->expectException(ModelNotFoundException::class);
        $this->store($stranger, [
            'invoice_id' => $ownerInvoice->id,
            'slip_file_id' => $slip->id,
        ]);
    }

    public function test_rejects_slip_owned_by_another_user(): void
    {
        // Owner-scope: the applicant pays their OWN payable invoice, but the
        // slip file belongs to a different user — the owner_user_id filter must
        // reject it (422) so one user can't submit another user's file.
        $user = User::factory()->create(['is_member' => false]);
        $invoice = $this->awaitingPaymentInvoice($user);

        $stranger = User::factory()->create(['is_member' => false]);
        $strangerSlip = $this->privateSlip($stranger);

        [$status, $payload] = $this->store($user, [
            'invoice_id' => $invoice->id,
            'slip_file_id' => $strangerSlip->id,
        ]);

        $this->assertSame(422, $status);
        $this->assertSame('VALIDATION_ERROR', $payload['error']['code']);
        $this->assertDatabaseMissing('payments', ['invoice_id' => $invoice->id]);
    }

    public function test_rejects_private_file_that_is_not_a_payment_slip(): void
    {
        // Security: an applicant must not be able to pass off an unrelated
        // private file (e.g. a citizenship scan) as a payment slip. Only files
        // in the 'payment_slip' collection are accepted.
        $user = User::factory()->create(['is_member' => false]);
        $invoice = $this->awaitingPaymentInvoice($user);

        $nonSlip = File::factory()->create([
            'scope' => 'private',
            'collection' => 'citizenship',
            'disk' => 'private',
            'path' => 'documents/citizenship/'.uniqid('doc_').'.pdf',
            'mime_type' => 'application/pdf',
        ]);

        [$status, $payload] = $this->store($user, [
            'invoice_id' => $invoice->id,
            'slip_file_id' => $nonSlip->id,
        ]);

        $this->assertSame(422, $status);
        $this->assertSame('VALIDATION_ERROR', $payload['error']['code']);
        $this->assertDatabaseMissing('payments', ['invoice_id' => $invoice->id]);
    }

    public function test_rejects_slip_for_paid_invoice(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $invoice = $this->awaitingPaymentInvoice($user);
        $invoice->forceFill(['status' => Invoice::STATUS_PAID, 'paid_at' => now()])->save();
        $slip = $this->privateSlip($user);

        // assertOwnedPayable no longer finds an ISSUED invoice -> 404.
        $this->expectException(ModelNotFoundException::class);
        $this->store($user, [
            'invoice_id' => $invoice->id,
            'slip_file_id' => $slip->id,
        ]);
    }

    public function test_payments_module_disabled_blocks_submission(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => false]);
        Settings::flushCache();

        $user = User::factory()->create(['is_member' => false]);
        $invoice = $this->awaitingPaymentInvoice($user);
        $slip = $this->privateSlip($user);

        [$status, $payload] = $this->store($user, [
            'invoice_id' => $invoice->id,
            'slip_file_id' => $slip->id,
        ]);

        $this->assertSame(404, $status);
        $this->assertNotNull($payload['error']);
        $this->assertDatabaseMissing('payments', ['invoice_id' => $invoice->id]);
    }

    /**
     * Ownership is enforced BEFORE the eSewa method lookup, so a non-owned
     * invoice 404s regardless of eSewa config. This is the security-relevant
     * logic unique to the applicant endpoint. The eSewa form-building itself is
     * the verbatim EsewaController@initiate path (shared EsewaGatewayService),
     * which is unreachable here because the tenant schema's
     * payment_methods.driver enum cannot store 'esewa' (documented gap) — that
     * leg is verified by live curl on ncda.fewaoms.com.
     */
    public function test_esewa_initiate_rejects_another_users_invoice(): void
    {
        $owner = User::factory()->create(['is_member' => false]);
        $ownerInvoice = $this->awaitingPaymentInvoice($owner);

        $stranger = User::factory()->create(['is_member' => false]);
        $this->awaitingPaymentInvoice($stranger);

        $this->expectException(ModelNotFoundException::class);
        $this->initiateEsewa($stranger, ['invoice_id' => $ownerInvoice->id]);
    }

    public function test_esewa_initiate_returns_422_when_esewa_not_configured(): void
    {
        // Owned, payable invoice but no active eSewa method -> 422 (proves the
        // ownership guard passed and the controller reaches the method lookup).
        $user = User::factory()->create(['is_member' => false]);
        $invoice = $this->awaitingPaymentInvoice($user);

        [$status, $payload] = $this->initiateEsewa($user, ['invoice_id' => $invoice->id]);

        $this->assertSame(422, $status);
        $this->assertSame('ESEWA_NOT_CONFIGURED', $payload['error']['code']);
    }

    public function test_esewa_initiate_blocked_when_payments_module_disabled(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => false]);
        Settings::flushCache();

        $user = User::factory()->create(['is_member' => false]);
        $invoice = $this->awaitingPaymentInvoice($user);

        [$status, $payload] = $this->initiateEsewa($user, ['invoice_id' => $invoice->id]);

        $this->assertSame(404, $status);
        $this->assertNotNull($payload['error']);
    }

    public function test_route_is_registered_outside_ensure_member(): void
    {
        foreach ([
            'api.v1.membership.application.payment',
            'api.v1.membership.application.payment.esewa.initiate',
        ] as $name) {
            $route = app('router')->getRoutes()->getByName($name);

            $this->assertNotNull($route, "route {$name} must be registered");
            $this->assertContains('auth:sanctum', $route->gatherMiddleware());
            $this->assertNotContains('ensure.member', $route->gatherMiddleware());
        }
    }
}
