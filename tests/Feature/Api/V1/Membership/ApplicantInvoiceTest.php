<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Http\Controllers\Api\V1\Membership\ApplicantInvoiceController;
use App\Models\AdminUser;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\AppSetting;
use App\Services\Payments\InvoiceService;
use App\Support\Settings\Settings;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Tenant-API HTTP routes 404 locally without tenant context
 * (feedback_tenant_api_tests_404_locally), so the applicant invoice endpoint
 * is exercised at the controller/service level: build a Request bound to the
 * acting user and invoke the controller directly. This still exercises the real
 * resolver + the reused InvoiceController serializer, so the JSON shape is the
 * one the mobile app will receive.
 */
class ApplicantInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // payments module defaults to off in config; enable it for these tests.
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

    private function awaitingPaymentRequestWithInvoice(User $user): Invoice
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

    private function invokeShow(User $user): array
    {
        $request = Request::create('/api/v1/membership/application/invoice', 'GET');
        $request->setUserResolver(fn () => $user);

        $response = app(ApplicantInvoiceController::class)->show($request);

        return $response->getData(true);
    }

    public function test_returns_the_applicant_issued_invoice_with_full_shape(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $invoice = $this->awaitingPaymentRequestWithInvoice($user);

        $payload = $this->invokeShow($user);

        $this->assertNull($payload['error']);
        $this->assertNotNull($payload['data']['invoice']);

        $invoiceJson = $payload['data']['invoice'];
        // Same keys the member /invoices/{id} serializer returns.
        foreach (['id', 'reference', 'status', 'invoice_type', 'amount_npr', 'issued_at', 'due_at', 'paid_at', 'membership_type', 'payment_method', 'payment_accounts', 'payments', 'download'] as $key) {
            $this->assertArrayHasKey($key, $invoiceJson, "missing key {$key}");
        }

        $this->assertSame($invoice->id, $invoiceJson['id']);
        $this->assertSame('issued', $invoiceJson['status']);
        $this->assertEquals(1500.0, $invoiceJson['amount_npr']);
    }

    public function test_returns_null_when_no_payable_invoice(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        $payload = $this->invokeShow($user);

        $this->assertNull($payload['error']);
        $this->assertNull($payload['data']['invoice']);
    }

    public function test_does_not_return_another_users_invoice(): void
    {
        $owner = User::factory()->create(['is_member' => false]);
        $this->awaitingPaymentRequestWithInvoice($owner);

        $stranger = User::factory()->create(['is_member' => false]);

        $payload = $this->invokeShow($stranger);

        $this->assertNull($payload['error']);
        $this->assertNull($payload['data']['invoice']);
    }

    public function test_returns_null_when_payments_module_disabled(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => false]);
        Settings::flushCache();

        $user = User::factory()->create(['is_member' => false]);
        $this->awaitingPaymentRequestWithInvoice($user);

        $payload = $this->invokeShow($user);

        $this->assertNull($payload['error']);
        $this->assertNull($payload['data']['invoice']);
    }

    public function test_route_is_registered_outside_ensure_member(): void
    {
        $route = app('router')->getRoutes()->getByName('api.v1.membership.application.invoice');

        $this->assertNotNull($route, 'applicant invoice route must be registered');
        $this->assertContains('auth:sanctum', $route->gatherMiddleware());
        $this->assertNotContains('ensure.member', $route->gatherMiddleware());
    }
}
