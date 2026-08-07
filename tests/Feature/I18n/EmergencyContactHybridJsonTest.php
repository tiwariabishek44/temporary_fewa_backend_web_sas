<?php

namespace Tests\Feature\I18n;

use App\Livewire\Admin\EmergencyContacts\Index;
use App\Models\AdminUser;
use App\Models\EmergencyContact;
use App\Models\Permission;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `emergency_contacts` (base: title). BOTH
 * `title_en` and `title_ne` are NOT NULL — preserved on the generated columns.
 * Has an admin Livewire form (App\Livewire\Admin\EmergencyContacts\Index) whose
 * write path now persists the canonical `title` JSON, KO gated by the registry.
 */
class EmergencyContactHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $contact = EmergencyContact::create([
            'title' => ['en' => 'Police', 'ne' => 'प्रहरी', 'ko' => '경찰'],
            'phone' => '100',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('emergency_contacts', [
            'id' => $contact->id,
            'title_en' => 'Police',
            'title_ne' => 'प्रहरी',
            'title_ko' => '경찰',
        ]);

        $fresh = $contact->fresh();
        $this->assertSame('Police', $fresh->title_en);
        $this->assertSame('प्रहरी', $fresh->title_ne);
        $this->assertSame('경찰', $fresh->title_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $contact = EmergencyContact::create([
            'title_en' => 'Ambulance',
            'title_ne' => 'एम्बुलेन्स',
            'phone' => '102',
        ]);

        $this->assertSame(['en' => 'Ambulance', 'ne' => 'एम्बुलेन्स'], $contact->translations('title'));

        $fresh = $contact->fresh();
        $this->assertSame('Ambulance', $fresh->title_en);
        $this->assertSame('एम्बुलेन्स', $fresh->title_ne);
        // The model's localizedTitle shim keeps working over the generated cols.
        $this->assertSame('एम्बुलेन्स', $fresh->localizedTitle('ne'));
        $this->assertSame('Ambulance', $fresh->localizedTitle('en'));
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $contact = EmergencyContact::create([
            'title' => ['en' => 'Fire', 'ne' => 'दमकल'],
            'phone' => '101',
        ]);

        App::setLocale('ne');
        $this->assertSame('दमकल', $contact->localized('title'));
        App::setLocale('en');
        $this->assertSame('Fire', $contact->localized('title'));
        $this->assertSame('दमकल', $contact->localized('title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $contact = EmergencyContact::create([
            'title' => ['en' => 'Hospital', 'ne' => 'अस्पताल'],
            'phone' => '103',
        ]);

        $this->assertNull($contact->fresh()->title_ko);
        $contact->setTranslations('title', ['ko' => '병원'])->save();

        $this->assertSame('병원', $contact->fresh()->title_ko);
        $this->assertSame('Hospital', $contact->fresh()->title_en);
        $this->assertSame('अस्पताल', $contact->fresh()->title_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'emergency_contacts'
               AND EXTRA LIKE '%GENERATED%'"
        ))->keyBy('COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko'] as $col) {
            $this->assertTrue($generated->has($col), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]->EXTRA);
        }

        // Original NOT NULL constraints preserved on both en and ne.
        $this->assertSame('NO', $generated['title_en']->IS_NULLABLE);
        $this->assertSame('NO', $generated['title_ne']->IS_NULLABLE);
        $this->assertSame('YES', $generated['title_ko']->IS_NULLABLE);
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $contact = EmergencyContact::create([
            'title' => ['en' => 'Serialize me', 'ne' => 'ने'],
            'phone' => '104',
        ]);

        $array = $contact->fresh()->toArray();
        $this->assertArrayNotHasKey('title', $array);
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        EmergencyContact::create(['title' => ['ne' => 'शीर्षक मात्र'], 'phone' => '105']);
    }

    public function test_admin_form_creates_contact_via_json_base(): void
    {
        $this->actingAsAdminWithPermissions(['emergency_contacts.create']);

        Livewire::test(Index::class)
            ->call('startCreate')
            ->set('title_en', 'Traffic Police')
            ->set('title_ne', 'ट्राफिक प्रहरी')
            ->set('phone', '103')
            ->call('save')
            ->assertHasNoErrors();

        $contact = EmergencyContact::query()->firstWhere('phone', '103');
        $this->assertNotNull($contact);
        $this->assertSame(['en' => 'Traffic Police', 'ne' => 'ट्राफिक प्रहरी'], $contact->translations('title'));
        $this->assertDatabaseHas('emergency_contacts', [
            'id' => $contact->id,
            'title_en' => 'Traffic Police',
            'title_ne' => 'ट्राफिक प्रहरी',
        ]);
    }

    public function test_admin_form_ko_input_gated_off_by_default(): void
    {
        $this->actingAsAdminWithPermissions(['emergency_contacts.create']);

        // With dynamic_i18n OFF (default test env), 'ko' is not a supported
        // locale, so the KO input is not rendered/validated.
        Livewire::test(Index::class)
            ->assertSet('koActive', false)
            ->call('startCreate')
            ->assertDontSee('Title (Korean)');
    }

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'emergency_contacts',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
