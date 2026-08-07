<?php

namespace Tests\Feature\Admin\Messaging;

use App\Http\Middleware\InitializeTenancyByNestedHost;
use App\Livewire\Admin\Messaging\SmsTopupRequest;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Permission;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SmsTopupRequestTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://fewatech.com.np/teams/api/sms';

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

        config([
            'sms.fewatech.base_url' => self::BASE,
            'sms.fewatech.token' => 'tsk_live_test',
            'sms.fewatech.retry_sleep' => 0,
        ]);
    }

    public function test_page_requires_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        session()->start();
        $this->actingAs($admin, 'admin');

        $this->get('/admin/messaging/sms/top-up')->assertForbidden();
    }

    public function test_admin_can_submit_topup_request_with_slip(): void
    {
        Storage::fake('private');

        Http::fake([
            self::BASE.'/balance' => Http::response(['balance_points' => 40, 'low_balance_threshold' => 100], 200),
            self::BASE.'/topups' => Http::response(['data' => [['id' => 1, 'npr_amount' => 150, 'requested_points' => 100, 'status' => 'pending']]], 200),
        ]);

        $admin = $this->actingAsAdminWithPermissions(['messaging.sms.manage']);

        $slip = UploadedFile::fake()->create('receipt.png', 20, 'image/png');

        Livewire::actingAs($admin, 'admin')
            ->test(SmsTopupRequest::class)
            ->set('nprAmount', '150')
            ->set('requestedPoints', '100')
            ->set('paymentMethod', 'bank')
            ->set('paymentReference', 'TXN-001')
            ->set('slip', $slip)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertDispatched('notify', fn (string $event, array $params) => ($params['type'] ?? null) === 'success');

        // A File audit row was persisted to the private disk.
        $this->assertSame(1, File::query()->where('collection', 'sms_topup_slip')->count());

        // A multipart POST reached the provider /topups endpoint.
        Http::assertSent(function ($request) {
            if ($request->url() !== self::BASE.'/topups' || $request->method() !== 'POST') {
                return false;
            }

            $fields = collect($request->data())->keyBy('name');

            return $request->isMultipart()
                && $request->hasHeader('Idempotency-Key')
                && $fields->has('npr_amount')
                && $fields->has('requested_points')
                && $fields->has('slip');
        });
    }

    public function test_submit_validation_requires_fields(): void
    {
        Http::fake([
            self::BASE.'/balance' => Http::response(['balance_points' => 40], 200),
            self::BASE.'/topups' => Http::response(['data' => []], 200),
        ]);

        $admin = $this->actingAsAdminWithPermissions(['messaging.sms.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(SmsTopupRequest::class)
            ->call('submit')
            ->assertHasErrors(['nprAmount', 'requestedPoints', 'paymentReference', 'slip']);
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
}
