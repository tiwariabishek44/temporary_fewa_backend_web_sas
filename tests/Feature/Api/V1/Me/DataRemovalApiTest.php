<?php

namespace Tests\Feature\Api\V1\Me;

use App\Mail\RemovalRequestReceivedMail;
use App\Models\AppSetting;
use App\Models\Member;
use App\Models\RemovalRequest;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * POST /api/v1/me/data-removal — in-app data removal (Google Play compliance).
 *
 * Tenant /api/v1/* routes resolve BY DOMAIN, so a bare-path request 404s without
 * tenant context. We drop the tenancy middleware the same way the other tenant
 * API feature tests do (see LoanApiTest) so bare paths reach the route.
 */
class DataRemovalApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_unauthenticated_user_gets_401(): void
    {
        $this->postJson('/api/v1/me/data-removal')->assertUnauthorized();

        $this->assertSame(0, RemovalRequest::query()->count());
    }

    public function test_files_a_pending_data_request_and_hides_public_data(): void
    {
        $user = User::factory()->create([
            'email' => 'data@example.com',
            'phone' => '9800000011',
            'password' => Hash::make('Secret123!'),
            'is_active' => true,
        ]);
        $user->createToken('app');

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/me/data-removal', ['reason' => 'Please unlist me'])
            ->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('data.requested', true)
            ->assertJsonPath('data.status', RemovalRequest::STATUS_PENDING);

        // (a) exactly ONE pending DATA request, matched to this user.
        $requests = RemovalRequest::query()->where('type', RemovalRequest::TYPE_DATA)->get();
        $this->assertCount(1, $requests);
        $this->assertSame(RemovalRequest::STATUS_PENDING, $requests->first()->status);
        $this->assertSame($user->id, (int) $requests->first()->matched_user_id);
        $this->assertSame('Please unlist me', $requests->first()->reason);
        $this->assertSame('9800000011', $requests->first()->phone);

        // (b) nothing destructive: account intact, tokens intact, not trashed.
        $user->refresh();
        $this->assertFalse($user->trashed(), 'data removal must never delete the account');
        $this->assertTrue((bool) $user->is_active);
        $this->assertSame('data@example.com', $user->email);
        $this->assertSame(1, $user->tokens()->count(), 'tokens must NOT be revoked');

        // (c) reversible public-data hide ran immediately.
        $this->assertFalse((bool) $member->fresh()->is_public);
    }

    public function test_reason_is_optional_and_defaults(): void
    {
        $user = User::factory()->create(['phone' => '9800000012', 'is_active' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/me/data-removal')->assertOk();

        $this->assertSame(
            'In-app data removal request',
            RemovalRequest::query()->where('type', RemovalRequest::TYPE_DATA)->first()->reason
        );
    }

    public function test_too_long_reason_is_422_in_the_app_parseable_shape(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/me/data-removal', ['reason' => str_repeat('x', 1001)])
            ->assertStatus(422)
            ->assertJsonPath('data', null)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            // The mobile app parses error.details.<field> — pin that exact shape.
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['reason']]]);

        $this->assertSame(0, RemovalRequest::query()->count(), 'no request on a rejected payload');
    }

    public function test_second_call_is_idempotent_and_does_not_renotify(): void
    {
        Mail::fake();
        AppSetting::updateValue('removal.notify_email', ['value_string' => 'inbox@example.com']);
        Settings::flushCache();

        $user = User::factory()->create(['phone' => '9800000013', 'is_active' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/me/data-removal')->assertOk();
        $this->postJson('/api/v1/me/data-removal')->assertOk();

        $this->assertSame(
            1,
            RemovalRequest::query()
                ->where('type', RemovalRequest::TYPE_DATA)
                ->where('matched_user_id', $user->id)
                ->whereIn('status', [RemovalRequest::STATUS_PENDING, RemovalRequest::STATUS_IN_PROGRESS])
                ->count(),
            'a second call while one is still open must not stack a duplicate'
        );

        Mail::assertQueuedCount(1);
    }

    public function test_notifies_the_admin_alert_address(): void
    {
        Mail::fake();
        AppSetting::updateValue('removal.notify_email', ['value_string' => 'inbox@example.com']);
        Settings::flushCache();

        $user = User::factory()->create(['phone' => '9800000014', 'is_active' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/me/data-removal')->assertOk();

        Mail::assertQueued(
            RemovalRequestReceivedMail::class,
            fn ($mail) => $mail->hasTo('inbox@example.com') && $mail->removalRequest->type === RemovalRequest::TYPE_DATA
        );
    }

    public function test_an_open_account_request_does_not_block_a_data_request(): void
    {
        // The two types are independent: an open account-removal request must not
        // be mistaken for an open data one by the dedupe.
        $user = User::factory()->create(['phone' => '9800000015', 'is_active' => true]);

        RemovalRequest::create([
            'type' => RemovalRequest::TYPE_ACCOUNT,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'reason' => 'existing account request',
            'status' => RemovalRequest::STATUS_PENDING,
            'matched_user_id' => $user->id,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/me/data-removal')->assertOk();

        $this->assertSame(1, RemovalRequest::query()->where('type', RemovalRequest::TYPE_DATA)->count());
        $this->assertSame(1, RemovalRequest::query()->where('type', RemovalRequest::TYPE_ACCOUNT)->count());
    }
}
