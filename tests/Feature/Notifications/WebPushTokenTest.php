<?php

namespace Tests\Feature\Notifications;

use App\Http\Controllers\Api\V1\Notifications\DeviceTokenController;
use App\Http\Middleware\EnsureSessionTenantMatches;
use App\Http\Requests\Api\V1\Notifications\StoreDeviceTokenRequest;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Notifications\PushNotifier;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Browser web-push reuses the SAME device-token plumbing the Flutter app uses:
 * the device_tokens.platform enum already includes 'web', the StoreDeviceToken
 * request already validates it, and PushNotifier::tokensForUser() returns every
 * active token regardless of platform — so a web FCM token registered through
 * POST /api/v1/devices is automatically included in the FCM PUSH send. These
 * tests prove the controller stores a web token and the push token resolver
 * picks it up. (HTTP-level /api/v1/* assertions are covered by
 * DeviceTokenTest; they 404 without a tenant context locally, a known gap, so
 * the storage contract is exercised at the controller level here.)
 */
class WebPushTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_registers_a_web_platform_device_token(): void
    {
        $user = User::factory()->create();

        $request = StoreDeviceTokenRequest::create('/api/v1/devices', 'POST', [
            'token' => 'web-fcm-token-abc',
            'platform' => 'web',
            'subscribed' => true,
        ]);
        $request->setUserResolver(fn () => $user);
        // Run the form-request validation pipeline so the rules are exercised.
        $request->setContainer(app())->validateResolved();

        $response = (new DeviceTokenController)->store($request);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token' => 'web-fcm-token-abc',
            'platform' => 'web',
            'is_active' => true,
        ]);
    }

    public function test_push_token_resolver_includes_web_tokens(): void
    {
        $user = User::factory()->create();

        DeviceToken::factory()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => 'android-token',
            'is_active' => true,
        ]);
        DeviceToken::factory()->create([
            'user_id' => $user->id,
            'platform' => 'web',
            'token' => 'web-token',
            'is_active' => true,
        ]);
        // An inactive web token must NOT be delivered to.
        DeviceToken::factory()->create([
            'user_id' => $user->id,
            'platform' => 'web',
            'token' => 'web-token-inactive',
            'is_active' => false,
        ]);

        $tokens = app(PushNotifier::class)->tokensForUser($user->id);

        $this->assertTrue($tokens->contains('web-token'), 'Active web token must be included in the push send.');
        $this->assertTrue($tokens->contains('android-token'), 'Active android token must be included.');
        $this->assertFalse($tokens->contains('web-token-inactive'), 'Inactive web token must be excluded.');
    }

    public function test_web_route_registers_a_web_token_for_logged_in_member(): void
    {
        // Tenant-web routes resolve under the tenant route group; in tests
        // without a real tenant host we drop the tenancy-init middleware (the
        // same pattern RegistrationFlowTest uses) so the central test request
        // matches them.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            EnsureSessionTenantMatches::class,
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'web')
            ->postJson(route('user.web-push.token.store'), [
                'token' => 'browser-token-xyz',
                'subscribed' => true,
            ]);

        $response->assertStatus(201)->assertJson(['success' => true]);

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token' => 'browser-token-xyz',
            'platform' => 'web',
            'is_active' => true,
        ]);
    }

    public function test_web_route_requires_authentication(): void
    {
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            EnsureSessionTenantMatches::class,
        ]);

        $response = $this->postJson(route('user.web-push.token.store'), [
            'token' => 'browser-token-xyz',
        ]);

        // Guest is rejected (401 for JSON, or a redirect to login).
        $this->assertContains($response->getStatusCode(), [401, 302]);

        $this->assertDatabaseMissing('device_tokens', [
            'token' => 'browser-token-xyz',
        ]);
    }
}
