<?php

namespace Tests\Feature\Admin\Certificates;

use App\Livewire\Admin\Certificates\CertificateDesignerForm;
use App\Models\AdminUser;
use App\Models\CertificateTemplate;
use App\Models\Permission;
use Database\Seeders\CertificateSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CertificateDesignerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_certificate_template_and_fields(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(CertificateSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $permission = Permission::query()->where('name', 'certificates.design')->firstOrFail();
        $admin->permissions()->attach($permission);

        $template = CertificateTemplate::query()->firstOrFail();

        $this->actingAs($admin, 'admin');

        $component = Livewire::test(CertificateDesignerForm::class, ['template' => $template]);

        $component->set('templateForm.name', 'Updated Membership Certificate')
            ->set('templateForm.title.text_ne', 'नयाँ सदस्यता प्रमाणपत्र')
            ->call('saveTemplate')
            ->assertHasNoErrors();

        $component->set('fieldForm.0.label_ne', 'सदस्यको नाम')
            ->call('saveFields')
            ->assertHasNoErrors();

        $component->set('newField.key', 'certificate_number')
            ->set('newField.label_ne', 'प्रमाणपत्र संख्या')
            ->call('addField')
            ->call('saveFields')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('certificate_templates', [
            'id' => $template->id,
            'name' => 'Updated Membership Certificate',
        ]);

        $this->assertDatabaseHas('certificate_template_fields', [
            'template_id' => $template->id,
            'key' => 'certificate-number',
        ]);
    }
}
