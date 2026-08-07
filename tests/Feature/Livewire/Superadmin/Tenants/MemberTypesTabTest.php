<?php

namespace Tests\Feature\Livewire\Superadmin\Tenants;

use App\Livewire\Superadmin\Tenants\MemberTypesTab;
use App\Livewire\Superadmin\Tenants\TenantDetail;
use App\Models\AppSetting;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\MemberType;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MemberTypes\MemberTypeService;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Wave 1A-A — superadmin Member Types tab. The harness points every test tenant
 * at the SAME physical tenant DB (lak_101 per phpunit.xml, migrated from
 * database/migrations/tenant/ by RefreshTwoDatabases), so the cross-DB
 * $tenant->run(...) round-trips against real member_types / membership_types
 * tables — no live tenant needed.
 */
class MemberTypesTabTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $admin = SuperadminUser::create([
            'name' => 'Sup',
            'email' => 'sup+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    /**
     * The test tenant DB (lak_101) is NOT in connectionsToTransact, so rows
     * written via $tenant->run(...) commit permanently and would leak into other
     * tenant-DB tests (e.g. MemberTypeSeederTest's count assertions). Wipe the
     * tables this class touches after each test — same pattern as
     * MirrorModuleStateToTenantTest. Children are deleted first / via FK cascade.
     */
    protected function tearDown(): void
    {
        $tenant = $this->createTestTenant('mt-teardown');
        $tenant->run(function (): void {
            // member_types / its entries are wholly owned by these tests.
            \App\Models\MemberTypeEntry::query()->delete();
            MemberType::query()->delete();

            // registration_fields these tests create use a recognizable code
            // prefix ('rf_test_') so the schema-seeded baseline survives. Children
            // (request field values) cascade via FK. registration_fields is a
            // tenant table NOT in connectionsToTransact, so it leaks otherwise.
            \App\Models\RegistrationField::where('code', 'like', 'rf_test_%')->delete();

            // document_types these tests create use a recognizable code prefix
            // ('dt_test_') so the schema-seeded baseline survives. Same leak
            // story as registration_fields (tenant table, not transacted).
            \App\Models\DocumentType::where('code', 'like', 'dt_test_%')->delete();

            // Only the rows the guard test creates (scoped, so migration-seeded
            // baseline membership types / users in the shared DB are untouched).
            Member::whereHas('user', fn ($q) => $q->where('email', 'like', 'jane+%@member.test'))->delete();
            User::where('email', 'like', 'jane+%@member.test')->delete();
            // Membership types these tests create: the guard fixtures ('General
            // Member') and every registration "create new" type, which use a
            // recognizable name prefix so the migration-seeded baseline survives.
            MembershipType::where('name_en', 'General Member')
                ->orWhere('name_en', 'like', 'MT-Test %')
                ->delete();

            // app_settings is a tenant table and NOT in connectionsToTransact, so
            // the membership.* keys this class flips would leak into other
            // tenant-DB tests. Restore the schema-seeded baseline (has_types=true,
            // default_type_id unset) rather than delete the rows, so classes that
            // rely on the provisioned baseline are undisturbed. Then drop the
            // cached mirror so the next read re-hydrates from the DB.
            AppSetting::updateValue('membership.has_types', ['value_bool' => true]);
            AppSetting::updateValue('membership.default_type_id', ['value_int' => null]);
            Settings::flushCache();
        });

        parent::tearDown();
    }

    /** Seed a member_types row inside the tenant DB. */
    private function seedType(Tenant $tenant, array $attrs = []): MemberType
    {
        return $tenant->run(fn () => MemberType::create(array_merge([
            'slug' => 'seed-'.uniqid(),
            'name_en' => 'Seed',
            'mode' => MemberType::MODE_CURATED,
            'order_index' => 10,
            'is_active' => true,
            'public_visible' => true,
        ], $attrs)));
    }

    public function test_tab_lists_existing_member_types(): void
    {
        $tenant = $this->createTestTenant('mt-list');

        $boardName = 'Board '.uniqid();
        $staffName = 'Staff '.uniqid();
        $this->seedType($tenant, ['slug' => 'board-'.uniqid(), 'name_en' => $boardName, 'order_index' => 10]);
        $this->seedType($tenant, ['slug' => 'staff-'.uniqid(), 'name_en' => $staffName, 'order_index' => 20]);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->assertSet('types', function (array $types) use ($boardName, $staffName) {
                $names = array_column($types, 'name_en');

                return in_array($boardName, $names, true) && in_array($staffName, $names, true);
            })
            ->assertSee($boardName)
            ->assertSee($staffName);
    }

    public function test_creating_a_curated_type_persists_a_row(): void
    {
        $tenant = $this->createTestTenant('mt-create');
        $name = 'Executive Committee '.uniqid();
        $slug = \Illuminate\Support\Str::slug($name);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', $name)
            ->set('mode', MemberType::MODE_CURATED)
            ->set('icon', 'star')
            ->set('color_token', 'brand-primary')
            ->call('saveType')
            ->assertHasNoErrors();

        $exists = $tenant->run(fn () => MemberType::where('slug', $slug)->exists());
        $this->assertTrue($exists, 'Curated member_types row was not persisted in the tenant DB.');
    }

    public function test_building_a_curated_type_with_field_schema_persists_exact_array(): void
    {
        $tenant = $this->createTestTenant('mt-schema');
        $name = 'Volunteers '.uniqid();
        $slug = \Illuminate\Support\Str::slug($name);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', $name)
            ->set('mode', MemberType::MODE_CURATED)
            ->set('fieldSchema', [
                [
                    'slug' => 'full_name',
                    'label_en' => 'Full Name',
                    'label_ne' => 'पूरा नाम',
                    'type' => 'text',
                    'required' => true,
                    'public_visible' => true,
                    'order' => 0,
                    'options' => null,
                ],
                [
                    'slug' => 'bio',
                    'label_en' => 'Biography',
                    'label_ne' => '',
                    'type' => 'richtext',
                    'required' => false,
                    'public_visible' => true,
                    'order' => 1,
                    'options' => null,
                ],
                [
                    'slug' => 'grade',
                    'label_en' => 'Grade',
                    'label_ne' => '',
                    'type' => 'select',
                    'required' => false,
                    'public_visible' => true,
                    'order' => 2,
                    'options' => [
                        ['value' => 'a', 'label_en' => 'Grade A', 'label_ne' => ''],
                        ['value' => 'b', 'label_en' => 'Grade B', 'label_ne' => ''],
                    ],
                ],
            ])
            ->call('saveType')
            ->assertHasNoErrors();

        $schema = $tenant->run(fn () => MemberType::where('slug', $slug)->first()?->field_schema);

        $this->assertIsArray($schema);
        $this->assertCount(3, $schema);
        $this->assertSame('full_name', $schema[0]['slug']);
        $this->assertSame('text', $schema[0]['type']);
        $this->assertTrue($schema[0]['required']);
        $this->assertNull($schema[0]['options']);
        $this->assertSame('richtext', $schema[1]['type']);
        $this->assertSame('select', $schema[2]['type']);
        $this->assertCount(2, $schema[2]['options']);
        $this->assertSame('a', $schema[2]['options'][0]['value']);
        $this->assertSame('Grade B', $schema[2]['options'][1]['label_en']);
        // Order is re-sequenced from array position.
        $this->assertSame([0, 1, 2], array_column($schema, 'order'));
    }

    public function test_add_field_and_remove_field_manipulate_the_working_array(): void
    {
        $tenant = $this->createTestTenant('mt-addremove');

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('startCreate')
            ->assertSet('fieldSchema', [])
            ->call('addField')
            ->call('addField')
            ->call('addField')
            ->assertCount('fieldSchema', 3)
            ->assertSet('fieldSchema.0.order', 0)
            ->assertSet('fieldSchema.2.order', 2)
            // Remove the middle field — the array must re-index 0,1.
            ->call('removeField', 1)
            ->assertCount('fieldSchema', 2)
            ->assertSet('fieldSchema.0.order', 0)
            ->assertSet('fieldSchema.1.order', 1);
    }

    public function test_add_and_remove_field_option_for_select(): void
    {
        $tenant = $this->createTestTenant('mt-options');

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('startCreate')
            ->call('addField')
            ->set('fieldSchema.0.type', 'select')
            ->call('addFieldOption', 0)
            ->call('addFieldOption', 0)
            ->assertCount('fieldSchema.0.options', 2)
            ->call('removeFieldOption', 0, 0)
            ->assertCount('fieldSchema.0.options', 1);
    }

    public function test_duplicate_slug_within_a_type_is_rejected(): void
    {
        $tenant = $this->createTestTenant('mt-dupslug');

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', 'Dup '.uniqid())
            ->set('mode', MemberType::MODE_CURATED)
            ->set('fieldSchema', [
                ['slug' => 'name', 'label_en' => 'Name 1', 'label_ne' => '', 'type' => 'text', 'required' => false, 'public_visible' => true, 'order' => 0, 'options' => null],
                ['slug' => 'name', 'label_en' => 'Name 2', 'label_ne' => '', 'type' => 'text', 'required' => false, 'public_visible' => true, 'order' => 1, 'options' => null],
            ])
            ->call('saveType')
            ->assertHasErrors();
    }

    public function test_select_field_with_no_options_is_rejected(): void
    {
        $tenant = $this->createTestTenant('mt-nooptions');

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', 'NoOpts '.uniqid())
            ->set('mode', MemberType::MODE_CURATED)
            ->set('fieldSchema', [
                ['slug' => 'grade', 'label_en' => 'Grade', 'label_ne' => '', 'type' => 'select', 'required' => false, 'public_visible' => true, 'order' => 0, 'options' => []],
            ])
            ->call('saveType')
            ->assertHasErrors();
    }

    public function test_switching_a_type_to_registration_nulls_field_schema(): void
    {
        $tenant = $this->createTestTenant('mt-tonull');

        // Seed a curated type that already carries a field_schema.
        $type = $this->seedType($tenant, [
            'slug' => 'curated-'.uniqid(),
            'name_en' => 'Curated With Schema',
            'mode' => MemberType::MODE_CURATED,
            'field_schema' => [
                ['slug' => 'name', 'label_en' => 'Name', 'label_ne' => '', 'type' => 'text', 'required' => false, 'public_visible' => true, 'order' => 0, 'options' => null],
            ],
        ]);

        // A membership type to link the registration mode to.
        $membershipTypeId = $tenant->run(fn () => MembershipType::create([
            'code_numeric' => (string) random_int(1000, 9999),
            'name_en' => 'General Member',
        ])->id);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $type->id)
            ->set('mode', MemberType::MODE_REGISTRATION)
            ->set('membershipTypeId', $membershipTypeId)
            ->call('saveType')
            ->assertHasNoErrors();

        $fresh = $tenant->run(fn () => MemberType::find($type->id));
        $this->assertSame(MemberType::MODE_REGISTRATION, $fresh->mode);
        $this->assertNull($fresh->field_schema);
    }

    public function test_editing_a_curated_type_loads_its_field_schema_into_the_working_copy(): void
    {
        $tenant = $this->createTestTenant('mt-loadschema');

        $type = $this->seedType($tenant, [
            'slug' => 'load-'.uniqid(),
            'name_en' => 'Has Schema',
            'mode' => MemberType::MODE_CURATED,
            'field_schema' => [
                ['slug' => 'name', 'label_en' => 'Name', 'label_ne' => '', 'type' => 'text', 'required' => true, 'public_visible' => true, 'order' => 0, 'options' => null],
            ],
        ]);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $type->id)
            ->assertCount('fieldSchema', 1)
            ->assertSet('fieldSchema.0.slug', 'name')
            ->assertSet('fieldSchema.0.required', true);
    }

    public function test_editing_updates_a_type(): void
    {
        $tenant = $this->createTestTenant('mt-edit');
        $slug = 'edit-'.uniqid();
        $type = $this->seedType($tenant, ['slug' => $slug, 'name_en' => 'Board']);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $type->id)
            ->assertSet('name_en', 'Board')
            ->set('name_en', 'Board of Directors')
            ->call('saveType')
            ->assertHasNoErrors();

        $fresh = $tenant->run(fn () => MemberType::find($type->id));
        $this->assertSame('Board of Directors', $fresh->name_en);
        // Slug stays stable on edit (only auto-derived on create).
        $this->assertSame($slug, $fresh->slug);
    }

    public function test_deleting_a_curated_type_removes_it(): void
    {
        $tenant = $this->createTestTenant('mt-delete');
        $type = $this->seedType($tenant, ['slug' => 'del-'.uniqid(), 'name_en' => 'Board']);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('deleteType', $type->id)
            ->assertHasNoErrors();

        $exists = $tenant->run(fn () => MemberType::where('id', $type->id)->exists());
        $this->assertFalse($exists, 'Curated type was not deleted from the tenant DB.');
    }

    public function test_service_blocks_deleting_a_registration_type_with_members(): void
    {
        $tenant = $this->createTestTenant('mt-guard');

        $tenant->run(function (): void {
            $membershipType = MembershipType::create([
                'code_numeric' => (string) random_int(1000, 9999),
                'name_en' => 'General Member',
            ]);

            $user = User::create([
                'name' => 'Jane Member',
                'email' => 'jane+'.uniqid().'@member.test',
                'password' => bcrypt('x'),
            ]);

            Member::create([
                'user_id' => $user->id,
                'membership_type_id' => $membershipType->id,
            ]);

            $regType = MemberType::create([
                'slug' => 'general',
                'name_en' => 'General',
                'mode' => MemberType::MODE_REGISTRATION,
                'membership_type_id' => $membershipType->id,
                'order_index' => 10,
            ]);

            $this->expectException(\RuntimeException::class);
            app(MemberTypeService::class)->delete($regType);
        });
    }

    public function test_slug_auto_generation_handles_collisions(): void
    {
        $tenant = $this->createTestTenant('mt-slug');

        // Unique name base so the assertion is order-independent: all test
        // tenants share one physical DB and tenant-DB writes from earlier tests
        // persist within the process, so a fixed "Board" base could already exist.
        $name = 'Board '.uniqid();
        $base = \Illuminate\Support\Str::slug($name);

        $component = Livewire::test(MemberTypesTab::class, ['tenant' => $tenant]);

        $component->set('name_en', $name)->set('mode', MemberType::MODE_CURATED)
            ->call('saveType')->assertHasNoErrors();

        // Second type with the SAME name — slug must not collide with the first.
        $component->call('resetForm')
            ->set('name_en', $name)->set('mode', MemberType::MODE_CURATED)
            ->call('saveType')->assertHasNoErrors();

        $slugs = $tenant->run(fn () => MemberType::where('name_en', $name)->orderBy('id')->pluck('slug')->all());

        $this->assertSame([$base, $base.'-2'], $slugs);
    }

    public function test_registration_create_new_backing_membership_type_persists_and_links(): void
    {
        $tenant = $this->createTestTenant('mt-reg-create');
        $name = 'Lifetime Member '.uniqid();
        $slug = \Illuminate\Support\Str::slug($name);
        $code = (string) random_int(10, 99);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', $name)
            ->set('mode', MemberType::MODE_REGISTRATION)
            ->set('membershipSource', 'create')
            ->set('mt_code_numeric', $code)
            ->set('mt_name_en', 'MT-Test Lifetime')
            ->set('mt_name_ne', 'आजीवन')
            ->set('mt_default_renewal_charge', 500)
            ->set('mt_period_months', 24)
            ->set('mt_payment_mode', 'paid')
            ->set('mt_auto_approve', true)
            ->set('mt_is_lifetime', false)
            ->call('saveType')
            ->assertHasNoErrors();

        [$memberType, $membershipType] = $tenant->run(function () use ($slug, $code) {
            $mt = MemberType::where('slug', $slug)->first();
            $type = MembershipType::where('code_numeric', $code)->first();

            return [$mt, $type];
        });

        $this->assertNotNull($membershipType, 'Backing MembershipType was not created.');
        $this->assertSame('MT-Test Lifetime', $membershipType->name_en);
        $this->assertSame($code, $membershipType->code_numeric);
        $this->assertSame(24, (int) $membershipType->period_months);
        $this->assertSame('paid', $membershipType->payment_mode);
        $this->assertTrue((bool) $membershipType->auto_approve);
        $this->assertSame('500.00', (string) $membershipType->default_renewal_charge);

        $this->assertNotNull($memberType, 'Registration member type was not created.');
        $this->assertSame($membershipType->id, $memberType->membership_type_id);
    }

    public function test_registration_create_new_flips_has_types_and_default_type_id(): void
    {
        $tenant = $this->createTestTenant('mt-reg-settings');
        $code = (string) random_int(10, 99);

        // Establish a known baseline: types-aware OFF, no default type. The
        // shared tenant DB is schema-seeded, so we reset explicitly rather than
        // assume a pristine state.
        $tenant->run(function (): void {
            AppSetting::updateValue('membership.has_types', ['value_bool' => false]);
            AppSetting::updateValue('membership.default_type_id', ['value_int' => null]);
            Settings::flushCache();
        });

        $before = $tenant->run(function (): array {
            Settings::flushCache();

            return [Settings::membershipHasTypes(), Settings::defaultMembershipTypeId()];
        });
        $this->assertFalse($before[0]);
        $this->assertNull($before[1]);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', 'Reg '.uniqid())
            ->set('mode', MemberType::MODE_REGISTRATION)
            ->set('membershipSource', 'create')
            ->set('mt_code_numeric', $code)
            ->set('mt_name_en', 'MT-Test Settings')
            ->call('saveType')
            ->assertHasNoErrors();

        [$hasTypes, $defaultId, $newId] = $tenant->run(function () use ($code) {
            Settings::flushCache();
            $membershipTypeId = MembershipType::where('code_numeric', $code)->value('id');

            return [
                Settings::membershipHasTypes(),
                Settings::defaultMembershipTypeId(),
                (int) $membershipTypeId,
            ];
        });

        $this->assertTrue($hasTypes, 'membership.has_types was not flipped on.');
        $this->assertSame($newId, $defaultId, 'membership.default_type_id was not set to the new type.');
    }

    public function test_registration_link_existing_does_not_create_a_new_membership_type(): void
    {
        $tenant = $this->createTestTenant('mt-reg-link');
        $name = 'Linked '.uniqid();
        $slug = \Illuminate\Support\Str::slug($name);

        $existingId = $tenant->run(fn () => MembershipType::create([
            'code_numeric' => (string) random_int(10, 99),
            'name_en' => 'MT-Test Existing',
        ])->id);

        $countBefore = $tenant->run(fn () => MembershipType::count());

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', $name)
            ->set('mode', MemberType::MODE_REGISTRATION)
            ->set('membershipSource', 'link')
            ->set('membershipTypeId', $existingId)
            ->call('saveType')
            ->assertHasNoErrors();

        [$memberType, $countAfter] = $tenant->run(fn () => [
            MemberType::where('slug', $slug)->first(),
            MembershipType::count(),
        ]);

        $this->assertSame($countBefore, $countAfter, 'Linking should not create a new membership type.');
        $this->assertSame($existingId, $memberType->membership_type_id);
    }

    public function test_registration_create_new_enforces_code_numeric_uniqueness(): void
    {
        $tenant = $this->createTestTenant('mt-reg-dupcode');
        $code = (string) random_int(10, 99);

        // First create-new with this code succeeds.
        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', 'First '.uniqid())
            ->set('mode', MemberType::MODE_REGISTRATION)
            ->set('membershipSource', 'create')
            ->set('mt_code_numeric', $code)
            ->set('mt_name_en', 'MT-Test Dup A')
            ->call('saveType')
            ->assertHasNoErrors();

        // Second create-new with the SAME code must fail validation.
        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', 'Second '.uniqid())
            ->set('mode', MemberType::MODE_REGISTRATION)
            ->set('membershipSource', 'create')
            ->set('mt_code_numeric', $code)
            ->set('mt_name_en', 'MT-Test Dup B')
            ->call('saveType')
            ->assertHasErrors('mt_code_numeric');
    }

    public function test_registration_save_does_not_overwrite_an_existing_default_type_id(): void
    {
        $tenant = $this->createTestTenant('mt-reg-default-keep');
        $code = (string) random_int(10, 99);

        // Pre-seed default_type_id to a sentinel value.
        $tenant->run(function (): void {
            AppSetting::updateValue('membership.has_types', ['value_bool' => true]);
            AppSetting::updateValue('membership.default_type_id', ['value_int' => 4242]);
            Settings::flushCache();
        });

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->set('name_en', 'Reg '.uniqid())
            ->set('mode', MemberType::MODE_REGISTRATION)
            ->set('membershipSource', 'create')
            ->set('mt_code_numeric', $code)
            ->set('mt_name_en', 'MT-Test Keep Default')
            ->call('saveType')
            ->assertHasNoErrors();

        $defaultId = $tenant->run(function () {
            Settings::flushCache();

            return Settings::defaultMembershipTypeId();
        });

        $this->assertSame(4242, $defaultId, 'An already-set default_type_id must not be overwritten.');
    }

    // ── 1A-C2a: registration-field management for saved registration types ──

    /** Seed a registration_fields row inside the tenant DB. */
    private function seedRegistrationField(Tenant $tenant, array $attrs = []): \App\Models\RegistrationField
    {
        return $tenant->run(fn () => \App\Models\RegistrationField::create(array_merge([
            'code' => 'rf_test_'.uniqid(),
            'field_type' => \App\Models\RegistrationField::TYPE_TEXT,
            'label_en' => 'Test Field',
            'order_index' => 10,
            'for_membership_type_ids' => [],
            'is_active' => true,
        ], $attrs)));
    }

    /** Create a saved registration-mode member type backed by a membership type. */
    private function seedRegistrationMemberType(Tenant $tenant): array
    {
        return $tenant->run(function () {
            $membershipType = MembershipType::create([
                'code_numeric' => (string) random_int(1000, 9999),
                'name_en' => 'General Member',
            ]);

            $memberType = MemberType::create([
                'slug' => 'reg-'.uniqid(),
                'name_en' => 'Registration Type',
                'mode' => MemberType::MODE_REGISTRATION,
                'membership_type_id' => $membershipType->id,
                'order_index' => 10,
                'is_active' => true,
                'public_visible' => true,
            ]);

            return [$memberType->id, $membershipType->id];
        });
    }

    public function test_toggling_a_field_on_assigns_this_membership_type_and_preserves_others(): void
    {
        $tenant = $this->createTestTenant('rf-toggle-on');
        [$memberTypeId, $membershipTypeId] = $this->seedRegistrationMemberType($tenant);

        // Field already assigned to ANOTHER membership type (7777) — must survive.
        $field = $this->seedRegistrationField($tenant, ['for_membership_type_ids' => [7777]]);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->assertSet('canManageRegistrationFields', true)
            ->call('toggleRegistrationField', $field->id)
            ->assertHasNoErrors();

        $ids = $tenant->run(fn () => \App\Models\RegistrationField::find($field->id)->for_membership_type_ids);
        $ids = array_map('intval', $ids);

        $this->assertContains($membershipTypeId, $ids, 'This membership type id was not added.');
        $this->assertContains(7777, $ids, "Other membership type's assignment was clobbered.");
    }

    public function test_toggling_a_field_off_unassigns_this_membership_type_and_preserves_others(): void
    {
        $tenant = $this->createTestTenant('rf-toggle-off');
        [$memberTypeId, $membershipTypeId] = $this->seedRegistrationMemberType($tenant);

        // Already assigned to THIS type and another (8888).
        $field = $this->seedRegistrationField($tenant, [
            'for_membership_type_ids' => [$membershipTypeId, 8888],
        ]);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->call('toggleRegistrationField', $field->id)
            ->assertHasNoErrors();

        $ids = $tenant->run(fn () => \App\Models\RegistrationField::find($field->id)->for_membership_type_ids);
        $ids = array_map('intval', $ids);

        $this->assertNotContains($membershipTypeId, $ids, 'This membership type id was not removed.');
        $this->assertContains(8888, $ids, "Other membership type's assignment was clobbered.");
    }

    public function test_creating_a_new_registration_field_persists_and_assigns_it_to_this_type(): void
    {
        $tenant = $this->createTestTenant('rf-create');
        [$memberTypeId, $membershipTypeId] = $this->seedRegistrationMemberType($tenant);

        $code = 'rf_test_'.strtolower(\Illuminate\Support\Str::random(8));

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newRegistrationField.code', $code)
            ->set('newRegistrationField.field_type', \App\Models\RegistrationField::TYPE_TEXT)
            ->set('newRegistrationField.label_en', 'Citizenship No')
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $assigned = $tenant->run(function () use ($code, $membershipTypeId) {
            $field = \App\Models\RegistrationField::where('code', $code)->first();
            if ($field === null) {
                return false;
            }

            $activeIds = app(\App\Services\Registration\RegistrationFieldService::class)
                ->activeFieldsForMembershipType($membershipTypeId)
                ->pluck('id')
                ->all();

            return in_array($field->id, $activeIds, true);
        });

        $this->assertTrue($assigned, 'New registration field was not persisted + assigned to this membership type.');
    }

    public function test_admin_can_create_a_file_registration_field(): void
    {
        $tenant = $this->createTestTenant('rf-create-file');
        [$memberTypeId, $membershipTypeId] = $this->seedRegistrationMemberType($tenant);

        $code = 'rf_test_'.strtolower(\Illuminate\Support\Str::random(8));

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newRegistrationField.code', $code)
            // Setting field_type fires updatedNewRegistrationFieldFieldType, which
            // seeds the file option defaults (accept/max_kb/multiple).
            ->set('newRegistrationField.field_type', \App\Models\RegistrationField::TYPE_FILE)
            ->set('newRegistrationField.label_en', 'Citizenship Scan')
            ->set('newRegistrationField.options.accept', ['image/jpeg', 'application/pdf'])
            ->set('newRegistrationField.options.max_kb', 4096)
            ->set('newRegistrationField.options.multiple', true)
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $field = $tenant->run(fn () => \App\Models\RegistrationField::where('code', $code)->first());

        $this->assertNotNull($field, 'File registration field was not persisted.');
        $this->assertSame('file', $field->field_type);
        $this->assertSame(['image/jpeg', 'application/pdf'], $field->options['accept']);
        $this->assertSame(4096, (int) $field->options['max_kb']);
        $this->assertTrue((bool) $field->options['multiple']);

        // Assigned to this type's backing membership type.
        $assigned = $tenant->run(function () use ($field, $membershipTypeId) {
            $activeIds = app(\App\Services\Registration\RegistrationFieldService::class)
                ->activeFieldsForMembershipType($membershipTypeId)
                ->pluck('id')
                ->all();

            return in_array($field->id, $activeIds, true);
        });

        $this->assertTrue($assigned, 'File registration field was not assigned to this membership type.');
    }

    public function test_creating_a_select_field_without_options_is_rejected(): void
    {
        $tenant = $this->createTestTenant('rf-create-bad');
        [$memberTypeId] = $this->seedRegistrationMemberType($tenant);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newRegistrationField.code', 'rf_test_'.strtolower(\Illuminate\Support\Str::random(8)))
            ->set('newRegistrationField.field_type', \App\Models\RegistrationField::TYPE_SELECT)
            ->set('newRegistrationField.label_en', 'Grade')
            ->set('newRegistrationField.options', [])
            ->call('createRegistrationField')
            ->assertHasErrors();
    }

    public function test_registration_field_section_is_hidden_for_curated_types(): void
    {
        $tenant = $this->createTestTenant('rf-curated');
        $type = $this->seedType($tenant, ['slug' => 'cur-'.uniqid(), 'name_en' => 'Curated']);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $type->id)
            ->assertSet('canManageRegistrationFields', false);
    }

    public function test_registration_field_section_is_inactive_for_unsaved_registration_types(): void
    {
        $tenant = $this->createTestTenant('rf-unsaved');
        $field = $this->seedRegistrationField($tenant);

        // Fresh form switched to registration mode but never saved — no
        // membership_type yet, so the section must be inert and the toggle a no-op.
        $component = Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('startCreate')
            ->set('mode', MemberType::MODE_REGISTRATION)
            ->assertSet('canManageRegistrationFields', false)
            ->call('toggleRegistrationField', $field->id)
            ->assertHasNoErrors();

        $ids = $tenant->run(fn () => \App\Models\RegistrationField::find($field->id)->for_membership_type_ids);
        $this->assertSame([], array_map('intval', $ids ?? []), 'Toggle must be a no-op without a saved membership type.');
    }

    // ── 1A-C2b: required-document management for saved registration types ──

    /** Seed a document_types row inside the tenant DB. */
    private function seedDocumentType(Tenant $tenant, array $attrs = []): \App\Models\DocumentType
    {
        return $tenant->run(fn () => \App\Models\DocumentType::create(array_merge([
            'code' => 'dt_test_'.uniqid(),
            'name_en' => 'Test Document',
            'allowed_mime' => ['image/jpeg', 'application/pdf'],
            'max_size_kb' => 2048,
            'order_index' => 10,
            'for_membership_type_ids' => [],
            'is_active' => true,
        ], $attrs)));
    }

    public function test_toggling_a_document_on_assigns_this_membership_type_and_preserves_others(): void
    {
        $tenant = $this->createTestTenant('dt-toggle-on');
        [$memberTypeId, $membershipTypeId] = $this->seedRegistrationMemberType($tenant);

        // Document already assigned to ANOTHER membership type (7777) — must survive.
        $doc = $this->seedDocumentType($tenant, ['for_membership_type_ids' => [7777]]);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->assertSet('canManageRequiredDocuments', true)
            ->call('toggleRequiredDocument', $doc->id)
            ->assertHasNoErrors();

        $ids = $tenant->run(fn () => \App\Models\DocumentType::find($doc->id)->for_membership_type_ids);
        $ids = array_map('intval', $ids);

        $this->assertContains($membershipTypeId, $ids, 'This membership type id was not added.');
        $this->assertContains(7777, $ids, "Other membership type's assignment was clobbered.");
    }

    public function test_toggling_a_document_off_unassigns_this_membership_type_and_preserves_others(): void
    {
        $tenant = $this->createTestTenant('dt-toggle-off');
        [$memberTypeId, $membershipTypeId] = $this->seedRegistrationMemberType($tenant);

        // Already assigned to THIS type and another (8888).
        $doc = $this->seedDocumentType($tenant, [
            'for_membership_type_ids' => [$membershipTypeId, 8888],
        ]);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->call('toggleRequiredDocument', $doc->id)
            ->assertHasNoErrors();

        $ids = $tenant->run(fn () => \App\Models\DocumentType::find($doc->id)->for_membership_type_ids);
        $ids = array_map('intval', $ids);

        $this->assertNotContains($membershipTypeId, $ids, 'This membership type id was not removed.');
        $this->assertContains(8888, $ids, "Other membership type's assignment was clobbered.");
    }

    public function test_creating_a_new_document_type_persists_and_assigns_it_to_this_type(): void
    {
        $tenant = $this->createTestTenant('dt-create');
        [$memberTypeId, $membershipTypeId] = $this->seedRegistrationMemberType($tenant);

        $code = 'dt_test_'.strtolower(\Illuminate\Support\Str::random(8));

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newDocument.code', $code)
            ->set('newDocument.name_en', 'Citizenship Copy')
            ->set('newDocument.allowed_mime', 'image/jpeg, image/png, application/pdf')
            ->set('newDocument.max_size_kb', 4096)
            ->call('createRequiredDocument')
            ->assertHasNoErrors();

        [$doc, $assigned] = $tenant->run(function () use ($code, $membershipTypeId) {
            $doc = \App\Models\DocumentType::where('code', $code)->first();
            if ($doc === null) {
                return [null, false];
            }

            $activeIds = app(\App\Services\Documents\RequirementService::class)
                ->activeRequirementsForMembershipType($membershipTypeId)
                ->pluck('document_type_id')
                ->all();

            return [$doc, in_array($doc->id, $activeIds, true)];
        });

        $this->assertNotNull($doc, 'New document type was not persisted.');
        $this->assertSame(['image/jpeg', 'image/png', 'application/pdf'], $doc->allowed_mime);
        $this->assertSame(4096, (int) $doc->max_size_kb);
        $this->assertTrue($assigned, 'New document type was not assigned to this membership type.');
    }

    public function test_creating_a_document_with_max_size_below_minimum_is_rejected(): void
    {
        $tenant = $this->createTestTenant('dt-create-small');
        [$memberTypeId] = $this->seedRegistrationMemberType($tenant);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newDocument.code', 'dt_test_'.strtolower(\Illuminate\Support\Str::random(8)))
            ->set('newDocument.name_en', 'Too Small')
            ->set('newDocument.max_size_kb', 100)
            ->call('createRequiredDocument')
            ->assertHasErrors();
    }

    public function test_creating_a_document_with_max_size_above_maximum_is_rejected(): void
    {
        $tenant = $this->createTestTenant('dt-create-big');
        [$memberTypeId] = $this->seedRegistrationMemberType($tenant);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newDocument.code', 'dt_test_'.strtolower(\Illuminate\Support\Str::random(8)))
            ->set('newDocument.name_en', 'Too Big')
            ->set('newDocument.max_size_kb', 99999)
            ->call('createRequiredDocument')
            ->assertHasErrors();
    }

    public function test_document_section_is_hidden_for_curated_types(): void
    {
        $tenant = $this->createTestTenant('dt-curated');
        $type = $this->seedType($tenant, ['slug' => 'cur-dt-'.uniqid(), 'name_en' => 'Curated']);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $type->id)
            ->assertSet('canManageRequiredDocuments', false);
    }

    public function test_document_section_is_inactive_for_unsaved_registration_types(): void
    {
        $tenant = $this->createTestTenant('dt-unsaved');
        $doc = $this->seedDocumentType($tenant);

        // Fresh form switched to registration mode but never saved — no
        // membership_type yet, so the section must be inert and the toggle a no-op.
        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('startCreate')
            ->set('mode', MemberType::MODE_REGISTRATION)
            ->assertSet('canManageRequiredDocuments', false)
            ->call('toggleRequiredDocument', $doc->id)
            ->assertHasNoErrors();

        $ids = $tenant->run(fn () => \App\Models\DocumentType::find($doc->id)->for_membership_type_ids);
        $this->assertSame([], array_map('intval', $ids ?? []), 'Toggle must be a no-op without a saved membership type.');
    }

    public function test_parent_detail_accepts_member_types_tab(): void
    {
        $tenant = $this->createTestTenant('mt-parent');

        // ?tab=member-types is whitelisted in TenantDetail::mount() and the parent
        // renders the child component without error.
        $this->get(route('superadmin.tenants.show', $tenant).'?tab=member-types');

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'member-types')
            ->assertSet('activeTab', 'member-types')
            ->assertHasNoErrors();
    }
}
