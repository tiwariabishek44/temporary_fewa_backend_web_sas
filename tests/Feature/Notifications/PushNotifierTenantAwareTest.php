<?php

namespace Tests\Feature\Notifications;

use App\Models\Notification;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Notifications\PushNotifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PushNotifierTenantAwareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    public function test_push_no_ops_when_tenant_has_no_fcm_secret(): void
    {
        $t = Tenant::create([
            'id' => '55555555-5555-5555-5555-555555555555',
            'name' => 'NoFcm', 'slug' => 'nofcm',
            'admin_email' => 'a@n.test', 'admin_name' => 'No Admin',
        ]);
        tenancy()->initialize($t);

        try {
            Log::spy();

            // The real send() signature: send(Notification $notification, User $user, Collection $tokens)
            // We use a partial mock to avoid constructing real Notification/User models,
            // since we expect early return before any model access.
            $notification = $this->createMock(Notification::class);
            $user = $this->createMock(User::class);
            $tokens = new Collection(['fake-token']);

            $notifier = app(PushNotifier::class);
            $result = $notifier->send($notification, $user, $tokens);

            // No-op returns an empty array (0 items sent).
            $this->assertIsArray($result);
            $this->assertCount(0, $result);
            Log::shouldHaveReceived('warning')->once();
        } finally {
            tenancy()->end();
        }
    }
}
