<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\PublicRemovalRequestController;
use App\Http\Requests\Web\RemovalRequestStoreRequest;
use App\Models\RemovalRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Service-level tests for the public removal-request flow.
 *
 * NOTE: tenant-web routes are wrapped in InitializeTenancyByDomainOrSubdomain +
 * PreventAccessFromCentralDomains, so HTTP feature tests against `localhost`
 * (a central domain) 404 locally without a resolvable tenant domain — a
 * documented harness limitation that also affects the existing
 * PublicStaticPagesTest. We therefore drive the controller + FormRequest
 * directly, which exercises the same validation rules, type binding, honeypot,
 * persistence, and redirect/flash contract.
 */
class RemovalRequestSubmitTest extends TestCase
{
    use RefreshDatabase;

    private function validate(array $payload): array
    {
        $request = RemovalRequestStoreRequest::create('/account-deletion', 'POST', $payload);
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);
        $request->validateResolved();

        return $request->validated();
    }

    public function test_valid_account_submit_persists_request_and_redirects_with_status(): void
    {
        $controller = new PublicRemovalRequestController;

        $formRequest = RemovalRequestStoreRequest::create('/account-deletion', 'POST', [
            'name' => 'Ram Bahadur',
            'phone' => '9800000001',
            'email' => 'ram@example.com',
            'reason' => 'I no longer use the app.',
        ]);
        $formRequest->setContainer($this->app)->setRedirector($this->app['redirect']);
        $formRequest->validateResolved();

        $response = $controller->store($formRequest, RemovalRequest::TYPE_ACCOUNT);

        $this->assertSame(route('public.account-deletion'), $response->getTargetUrl());

        $this->assertDatabaseHas('removal_requests', [
            'type' => 'account',
            'name' => 'Ram Bahadur',
            'phone' => '9800000001',
            'email' => 'ram@example.com',
            'status' => 'pending',
        ]);
    }

    public function test_valid_data_submit_persists_with_null_email(): void
    {
        $controller = new PublicRemovalRequestController;

        $formRequest = RemovalRequestStoreRequest::create('/data-deletion', 'POST', [
            'name' => 'Sita Devi',
            'phone' => '9800000002',
            'reason' => 'Hide my listing please.',
        ]);
        $formRequest->setContainer($this->app)->setRedirector($this->app['redirect']);
        $formRequest->validateResolved();

        $controller->store($formRequest, RemovalRequest::TYPE_DATA);

        $this->assertDatabaseHas('removal_requests', [
            'type' => 'data',
            'phone' => '9800000002',
            'email' => null,
        ]);
    }

    public function test_missing_phone_fails_validation(): void
    {
        $this->expectException(ValidationException::class);

        try {
            $this->validate(['name' => 'No Phone', 'reason' => 'reason text']);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
            $this->assertSame(0, RemovalRequest::query()->count());
            throw $e;
        }
    }

    public function test_missing_name_and_reason_fail_validation(): void
    {
        try {
            $this->validate(['phone' => '9800000003']);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name', $e->errors());
            $this->assertArrayHasKey('reason', $e->errors());
        }
    }

    public function test_honeypot_filled_fails_validation(): void
    {
        try {
            $this->validate([
                'name' => 'Bot',
                'phone' => '9800000004',
                'reason' => 'spam',
                'website' => 'http://spam.example',
            ]);
            $this->fail('Expected ValidationException for honeypot');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('website', $e->errors());
            $this->assertSame(0, RemovalRequest::query()->count());
        }
    }
}
