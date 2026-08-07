<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilityFieldsPage;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\Permission;
use App\Support\Forms\FieldType;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityFieldsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_creating_a_field_generates_snake_case_key_scoped_to_network(): void
    {
        $network = $this->networkAsManager();

        Livewire::test(AvailabilityFieldsPage::class, ['network' => $network])
            ->set('form.label_en', 'Batch Number')
            ->set('form.type', 'text')
            ->call('save')
            ->assertHasNoErrors();

        $field = AvailabilityNetworkField::firstWhere('label_en', 'Batch Number');
        $this->assertNotNull($field);
        $this->assertSame('batch_number', $field->key);
        $this->assertSame($network->id, $field->network_id);
    }

    public function test_field_type_catalog_excludes_image(): void
    {
        // The Availability builder has no image uploader/crop pipeline, so the
        // `image` type (which lives in FieldType::ALL for the Forms module) must
        // NOT leak into Availability's type list — while every other type stays.
        $this->assertNotContains(FieldType::IMAGE, AvailabilityNetworkField::TYPES);

        foreach ([FieldType::TEXT, FieldType::TEXTAREA, FieldType::NUMBER, FieldType::EMAIL,
            FieldType::PHONE, FieldType::URL, FieldType::DATE, FieldType::SELECT,
            FieldType::RADIO, FieldType::CHECKBOX, FieldType::FILE, FieldType::LOCATION] as $type) {
            $this->assertContains($type, AvailabilityNetworkField::TYPES, "Availability must still offer '$type'.");
        }
    }

    public function test_saving_an_image_type_field_is_rejected(): void
    {
        $network = $this->networkAsManager();

        Livewire::test(AvailabilityFieldsPage::class, ['network' => $network])
            ->set('form.label_en', 'Sneaky Image')
            ->set('form.type', FieldType::IMAGE)
            ->call('save')
            ->assertHasErrors(['form.type']);

        $this->assertNull(AvailabilityNetworkField::firstWhere('label_en', 'Sneaky Image'));
    }

    public function test_same_key_allowed_in_different_networks(): void
    {
        $network = $this->networkAsManager();
        $other = AvailabilityNetwork::factory()->create();
        AvailabilityNetworkField::factory()->create(['network_id' => $other->id, 'key' => 'batch_number', 'label_en' => 'Batch Number']);

        Livewire::test(AvailabilityFieldsPage::class, ['network' => $network])
            ->set('form.label_en', 'Batch Number')
            ->set('form.type', 'text')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, AvailabilityNetworkField::where('network_id', $network->id)->where('key', 'batch_number')->count());
    }

    public function test_duplicate_key_within_same_network_is_rejected(): void
    {
        $network = $this->networkAsManager();
        AvailabilityNetworkField::factory()->create(['network_id' => $network->id, 'key' => 'batch_number', 'label_en' => 'Batch Number']);

        Livewire::test(AvailabilityFieldsPage::class, ['network' => $network])
            ->set('form.label_en', 'Batch Number')
            ->set('form.type', 'text')
            ->call('save')
            ->assertHasErrors('form.label_en');
    }

    public function test_cannot_edit_a_field_belonging_to_another_network(): void
    {
        $network = $this->networkAsManager();
        $other = AvailabilityNetwork::factory()->create();
        $foreignField = AvailabilityNetworkField::factory()->create(['network_id' => $other->id]);

        // edit()/delete() scope their lookup with where('network_id', $this->networkId)
        // ->findOrFail($id), so a foreign-network id raises ModelNotFoundException.
        // Livewire::test() replaces the exception handler for the duration of the
        // simulated request with one that only re-renders HttpException/
        // AuthorizationException via the real handler and rethrows everything else
        // raw (see Illuminate\Foundation\Testing\Concerns\InteractsWithExceptionHandling)
        // — so ModelNotFoundException is NOT converted into a 404 response here the
        // way it would be in production. expectException() is the idiom already used
        // elsewhere in this codebase for asserting findOrFail-driven not-found
        // behavior (e.g. tests/Unit/Membership/ApplicantInvoicePaymentServiceTest.php,
        // tests/Feature/Medicines/DraftExclusionTest.php).
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::test(AvailabilityFieldsPage::class, ['network' => $network])
            ->call('edit', $foreignField->id);
    }

    public function test_cannot_delete_a_field_belonging_to_another_network(): void
    {
        $network = $this->networkAsManager();
        $other = AvailabilityNetwork::factory()->create();
        $foreignField = AvailabilityNetworkField::factory()->create(['network_id' => $other->id]);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        try {
            Livewire::test(AvailabilityFieldsPage::class, ['network' => $network])
                ->call('delete', $foreignField->id);
        } finally {
            $this->assertDatabaseHas('availability_network_fields', ['id' => $foreignField->id]);
        }
    }

    private function networkAsManager(): AvailabilityNetwork
    {
        $admin = AdminUser::factory()->create();
        $p = Permission::query()->firstOrCreate(['name' => 'availability.manage'], ['display_name' => 'Manage', 'group' => 'availability']);
        $admin->permissions()->syncWithoutDetaching([$p->id]);
        session()->start();
        $this->actingAs($admin, 'admin');

        return AvailabilityNetwork::factory()->create();
    }
}
