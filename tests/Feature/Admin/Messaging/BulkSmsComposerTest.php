<?php

namespace Tests\Feature\Admin\Messaging;

use App\Http\Middleware\InitializeTenancyByNestedHost;
use App\Jobs\Messaging\SendSmsBatchJob;
use App\Livewire\Admin\Messaging\BulkSmsComposer;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\SmsBatch;
use App\Models\SmsBatchRecipient;
use App\Models\User;
use App\Support\Settings\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BulkSmsComposerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Admin routes live in routes/tenant-web.php, gated by tenancy-by-host
        // middleware. The test harness resolves no tenant host (localhost is a
        // central domain), so exercising these routes over HTTP requires
        // bypassing the host guards — same convention as SubOrgAdminUiTest.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByNestedHost::class,
        ]);
    }

    public function test_bulk_sms_page_requires_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);

        session()->start();
        $this->actingAs($admin, 'admin');

        $this->get('/admin/messaging/sms')->assertForbidden();
    }

    public function test_can_queue_sms_batch_for_selected_members(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = $this->actingAsAdminWithPermissions(['messaging.sms.manage']);

        $this->enableSmsFeature();
        config([
            'notifications.sms.enabled' => true,
            'sms.fewatech.base_url' => 'https://fewatech.com.np/teams/api/sms',
            'sms.fewatech.token' => 'tsk_live_test',
            'sms.fewatech.retry_sleep' => 0,
        ]);

        $type = MembershipType::factory()->create();

        $user = User::factory()->create(['phone' => '9812345678']);
        $member = Member::factory()
            ->for($user)
            ->for($type)
            ->create();

        Membership::factory()
            ->for($member)
            ->for($type)
            ->state(['status' => 'active'])
            ->create();

        Queue::fake();

        Livewire::actingAs($admin, 'admin')
            ->test(BulkSmsComposer::class)
            ->set('selectedUserIds', [$user->id])
            ->set('message', 'Namaste {{name}}, welcome!')
            ->call('queueBatch')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('sms_batches', 1);
        $this->assertDatabaseCount('sms_batch_recipients', 1);

        $batch = SmsBatch::first();
        $recipient = SmsBatchRecipient::first();

        $this->assertEquals(SmsBatch::STATUS_QUEUED, $batch->status);
        $this->assertEquals('9812345678', $recipient->phone);
        $this->assertSame('Namaste '.$user->name.', welcome!', $recipient->message_body);

        Queue::assertPushed(SendSmsBatchJob::class, function (SendSmsBatchJob $job) use ($batch) {
            $reflection = new \ReflectionClass($job);
            $property = $reflection->getProperty('smsBatchId');
            $property->setAccessible(true);

            return $property->getValue($job) === $batch->id;
        });
    }

    public function test_send_sms_batch_job_marks_recipients(): void
    {
        $this->enableSmsFeature();
        config([
            'notifications.sms.enabled' => true,
            'sms.fewatech.base_url' => 'https://fewatech.com.np/teams/api/sms',
            'sms.fewatech.token' => 'tsk_live_test',
            'sms.fewatech.retry_sleep' => 0,
        ]);

        $batch = SmsBatch::factory()->create([
            'status' => SmsBatch::STATUS_QUEUED,
            'queued_at' => now(),
        ]);

        $userSuccess = User::factory()->create(['phone' => '9800000001']);
        $userFail = User::factory()->create(['phone' => '9800000002']);

        SmsBatchRecipient::factory()->create([
            'sms_batch_id' => $batch->id,
            'user_id' => $userSuccess->id,
            'phone' => '9800000001',
            'name_snapshot' => $userSuccess->name,
            'message_body' => 'Namaste '.$userSuccess->name,
            'status' => SmsBatchRecipient::STATUS_PENDING,
        ]);

        SmsBatchRecipient::factory()->create([
            'sms_batch_id' => $batch->id,
            'user_id' => $userFail->id,
            'phone' => '9800000002',
            'name_snapshot' => $userFail->name,
            'message_body' => 'Namaste '.$userFail->name,
            'status' => SmsBatchRecipient::STATUS_PENDING,
        ]);

        Http::fakeSequence()
            ->push(['status' => 'success'], 200)
            ->push(['message' => 'error'], 400);

        SendSmsBatchJob::dispatchSync($batch->id);

        $batch->refresh();
        $success = $batch->recipients()->where('phone', '9800000001')->first();
        $failure = $batch->recipients()->where('phone', '9800000002')->first();

        $this->assertEquals(SmsBatchRecipient::STATUS_SENT, $success->status);
        $this->assertEquals(SmsBatchRecipient::STATUS_FAILED, $failure->status);
        $this->assertEquals(SmsBatch::STATUS_FAILED, $batch->status);
        $this->assertEquals(2, $batch->total_recipients);
        $this->assertEquals(1, $batch->sent_count);
        $this->assertEquals(1, $batch->failed_count);
    }

    public function test_terminal_error_bulk_fails_remaining_recipients_and_stops(): void
    {
        $this->enableSmsFeature();
        config([
            'notifications.sms.enabled' => true,
            'sms.fewatech.base_url' => 'https://fewatech.com.np/teams/api/sms',
            'sms.fewatech.token' => 'tsk_live_test',
            'sms.fewatech.retry_sleep' => 0,
        ]);

        $batch = SmsBatch::factory()->create([
            'status' => SmsBatch::STATUS_QUEUED,
            'queued_at' => now(),
        ]);

        // Three pending recipients; the provider wallet is empty (402).
        foreach (['9800000001', '9800000002', '9800000003'] as $phone) {
            $user = User::factory()->create(['phone' => $phone]);
            SmsBatchRecipient::factory()->create([
                'sms_batch_id' => $batch->id,
                'user_id' => $user->id,
                'phone' => $phone,
                'name_snapshot' => $user->name,
                'message_body' => 'Namaste',
                'status' => SmsBatchRecipient::STATUS_PENDING,
            ]);
        }

        Http::fake([
            'https://fewatech.com.np/teams/api/sms/send' => Http::response(
                ['error' => ['code' => 'insufficient_funds', 'message' => 'Wallet too low']],
                402
            ),
        ]);

        SendSmsBatchJob::dispatchSync($batch->id);

        $batch->refresh();

        // Every recipient is FAILED: the first via the caught 402, the remaining
        // two via the bulk update after the loop breaks.
        $this->assertSame(3, $batch->recipients()->where('status', SmsBatchRecipient::STATUS_FAILED)->count());
        $this->assertSame(3, $batch->failed_count);
        $this->assertSame(0, $batch->sent_count);
        $this->assertEquals(SmsBatch::STATUS_FAILED, $batch->status);

        // The provider was hit exactly once — the terminal error broke the loop
        // instead of hammering the API per recipient.
        Http::assertSentCount(1);

        // The terminal error message propagated to every recipient row.
        $this->assertSame(
            3,
            $batch->recipients()->where('error_message', 'Wallet too low')->count()
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'messaging',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function enableSmsFeature(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'features.enable_sms'],
            ['value_bool' => true],
        );

        Settings::flushCache();
    }
}
