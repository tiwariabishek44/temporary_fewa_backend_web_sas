<?php

namespace Tests\Feature\Services;

use App\Livewire\Admin\Services\ServiceForm;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Service;
use App\Models\ServiceFieldDefinition;
use App\Services\Services\ServiceService;
use App\Support\Calendar\NepaliCalendar;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ServiceFormCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // ─── ServiceService::save() tests ─────────────────────────────────────────

    public function test_bs_structured_input_stores_ad_canonical_and_bs_sibling(): void
    {
        ServiceFieldDefinition::create([
            'key'               => 'event_date',
            'label_en'          => 'Event Date',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
            'sort_order'        => 10,
        ]);

        $svc = (new ServiceService())->save([
            'custom_fields' => [
                'event_date' => [
                    'calendar' => 'bs',
                    'date'     => '',
                    'bs'       => ['y' => 2081, 'm' => 1, 'd' => 1],
                ],
            ],
        ]);

        $cf = $svc->fresh()->custom_fields;

        // Compute expected AD date from BS 2081-01-01
        $cal = app(NepaliCalendar::class);
        $expectedAd = $cal->toAd(2081, 1, 1)->format('Y-m-d');

        $this->assertSame($expectedAd, $cf['event_date']);
        $this->assertSame(['y' => 2081, 'm' => 1, 'd' => 1], $cf['event_date__bs']);
    }

    public function test_ad_structured_input_stores_ad_scalar_no_sibling(): void
    {
        ServiceFieldDefinition::create([
            'key'               => 'event_date',
            'label_en'          => 'Event Date',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
            'sort_order'        => 10,
        ]);

        $svc = (new ServiceService())->save([
            'custom_fields' => [
                'event_date' => [
                    'calendar' => 'ad',
                    'date'     => '2024-10-05',
                    'bs'       => ['y' => '', 'm' => '', 'd' => ''],
                ],
            ],
        ]);

        $cf = $svc->fresh()->custom_fields;

        $this->assertSame('2024-10-05', $cf['event_date']);
        $this->assertArrayNotHasKey('event_date__bs', $cf);
    }

    public function test_disallowed_calendar_throws_validation_exception(): void
    {
        ServiceFieldDefinition::create([
            'key'               => 'event_date',
            'label_en'          => 'Event Date',
            'type'              => 'date',
            'allowed_calendars' => ['ad'],   // only AD allowed
            'required'          => false,
            'sort_order'        => 10,
        ]);

        $this->expectException(ValidationException::class);

        (new ServiceService())->save([
            'custom_fields' => [
                'event_date' => [
                    'calendar' => 'bs',      // BS not in allowed list
                    'date'     => '',
                    'bs'       => ['y' => 2081, 'm' => 1, 'd' => 1],
                ],
            ],
        ]);
    }

    public function test_required_date_empty_throws_validation_exception(): void
    {
        ServiceFieldDefinition::create([
            'key'               => 'event_date',
            'label_en'          => 'Event Date',
            'type'              => 'date',
            'allowed_calendars' => ['ad'],
            'required'          => true,
            'sort_order'        => 10,
        ]);

        $this->expectException(ValidationException::class);

        (new ServiceService())->save([
            'custom_fields' => [
                'event_date' => [
                    'calendar' => 'ad',
                    'date'     => '',
                    'bs'       => ['y' => '', 'm' => '', 'd' => ''],
                ],
            ],
        ]);
    }

    public function test_non_date_custom_fields_still_coerce_and_store_correctly(): void
    {
        ServiceFieldDefinition::create([
            'key'       => 'title_en',
            'label_en'  => 'Title',
            'type'      => 'text',
            'required'  => true,
            'sort_order' => 10,
        ]);
        ServiceFieldDefinition::create([
            'key'       => 'fees',
            'label_en'  => 'Fees',
            'type'      => 'number',
            'required'  => false,
            'sort_order' => 20,
        ]);

        $svc = (new ServiceService())->save([
            'custom_fields' => [
                'title_en' => '  Passport  ',
                'fees'     => '750',
            ],
        ]);

        $cf = $svc->fresh()->custom_fields;

        $this->assertSame('Passport', $cf['title_en']);
        $this->assertSame(750.0, $cf['fees']);
    }

    // ─── Mount round-trip via Livewire ────────────────────────────────────────

    public function test_edit_mount_builds_structured_buffer_for_bs_stored_date(): void
    {
        $this->actingAsAdminWithPermission('services.manage');

        ServiceFieldDefinition::create([
            'key'               => 'event_date',
            'label_en'          => 'Event Date',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
            'sort_order'        => 10,
        ]);

        // Manually store a service with a BS date in canonical form (as handler would save)
        $cal = app(NepaliCalendar::class);
        $adDate = $cal->toAd(2081, 2, 15)->format('Y-m-d');

        $service = Service::create([
            'custom_fields' => [
                'event_date'      => $adDate,
                'event_date__bs'  => ['y' => 2081, 'm' => 2, 'd' => 15],
            ],
            'is_active' => true,
        ]);

        Livewire::test(ServiceForm::class, ['serviceId' => $service->id])
            ->assertSet('custom_fields.event_date.calendar', 'bs')
            ->assertSet('custom_fields.event_date.date', $adDate)
            ->assertSet('custom_fields.event_date.bs', ['y' => 2081, 'm' => 2, 'd' => 15]);
    }

    public function test_edit_mount_builds_structured_buffer_for_ad_stored_date(): void
    {
        $this->actingAsAdminWithPermission('services.manage');

        ServiceFieldDefinition::create([
            'key'               => 'event_date',
            'label_en'          => 'Event Date',
            'type'              => 'date',
            'allowed_calendars' => ['ad'],
            'required'          => false,
            'sort_order'        => 10,
        ]);

        $service = Service::create([
            'custom_fields' => ['event_date' => '2024-10-05'],
            'is_active' => true,
        ]);

        Livewire::test(ServiceForm::class, ['serviceId' => $service->id])
            ->assertSet('custom_fields.event_date.calendar', 'ad')
            ->assertSet('custom_fields.event_date.date', '2024-10-05')
            ->assertSet('custom_fields.event_date.bs', ['y' => '', 'm' => '', 'd' => '']);
    }

    public function test_edit_mount_ad_stored_date_stays_ad_even_when_tenant_default_is_bs(): void
    {
        $this->actingAsAdminWithPermission('services.manage');

        // Set tenant default calendar to BS
        \App\Support\Forms\DateFieldCalendarConfig::save('bs', 'toggle');

        ServiceFieldDefinition::create([
            'key'               => 'event_date',
            'label_en'          => 'Event Date',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
            'sort_order'        => 10,
        ]);

        // Service stored with AD-only value (no __bs sibling)
        $service = Service::create([
            'custom_fields' => ['event_date' => '2024-10-05'],
            'is_active' => true,
        ]);

        // Even though tenant default is BS, the edit buffer must reflect the stored AD calendar
        Livewire::test(ServiceForm::class, ['serviceId' => $service->id])
            ->assertSet('custom_fields.event_date.calendar', 'ad')
            ->assertSet('custom_fields.event_date.date', '2024-10-05');
    }

    public function test_bs_date_round_trip_save_after_mount(): void
    {
        $this->actingAsAdminWithPermission('services.manage');

        ServiceFieldDefinition::create([
            'key'               => 'event_date',
            'label_en'          => 'Event Date',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
            'sort_order'        => 10,
        ]);

        $cal = app(NepaliCalendar::class);
        $adDate = $cal->toAd(2081, 3, 10)->format('Y-m-d');

        $service = Service::create([
            'custom_fields' => [
                'event_date'     => $adDate,
                'event_date__bs' => ['y' => 2081, 'm' => 3, 'd' => 10],
            ],
            'is_active' => true,
        ]);

        // Load and re-save: the buffer should re-canonicalize to the same values
        Livewire::test(ServiceForm::class, ['serviceId' => $service->id])
            ->call('save')
            ->assertHasNoErrors();

        $cf = $service->fresh()->custom_fields;
        $this->assertSame($adDate, $cf['event_date']);
        $this->assertSame(['y' => 2081, 'm' => 3, 'd' => 10], $cf['event_date__bs']);
    }

    // ─── Helper ───────────────────────────────────────────────────────────────

    private function actingAsAdminWithPermission(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            [
                'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                'group'        => 'services',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
