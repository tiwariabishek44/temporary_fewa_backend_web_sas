<?php

namespace Tests\Feature\Forms;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ModuleRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'form_generator.view',
        'form_generator.create',
        'form_generator.update',
        'form_generator.delete',
        'form_generator.publish',
        'form_generator.submissions.view',
        'form_generator.submissions.export',
    ];

    public function test_form_generator_module_is_registered(): void
    {
        ModuleRegistry::flush();

        $module = ModuleRegistry::get('form_generator');

        $this->assertNotNull($module, 'form_generator module is missing from config/modules.php');
        $this->assertSame('Form Generator', $module->name);
        $this->assertSame('Engagement', $module->category);
        // Intentionally null so unbilled tenants are not 404'd by the plan gate
        // (see memory project_plan_gate_unbilled). planCapability is a public readonly
        // property on App\Support\Modules\Module, not a method.
        $this->assertNull($module->planCapability);
        $this->assertFalse($module->defaultInstall);
        $this->assertContains('*', $module->defaultSectors);
    }

    public function test_module_declares_the_seven_permissions_and_admin_route_prefix(): void
    {
        // Permissions and routes are read straight from config; the Module value
        // object does not surface them as accessors.
        $config = config('modules.form_generator');

        $this->assertIsArray($config);
        $this->assertEqualsCanonicalizing(self::PERMISSIONS, $config['permissions']);
        $this->assertSame('admin/forms', $config['routes']['admin_prefix']);
        $this->assertArrayNotHasKey('api_prefix', $config['routes']);
    }

    public function test_seeder_registers_the_seven_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (self::PERMISSIONS as $name) {
            $this->assertNotNull(
                Permission::where('name', $name)->first(),
                "Expected permission {$name} to be seeded."
            );
        }

        $this->assertSame(
            'form_generator',
            Permission::where('name', 'form_generator.view')->value('group')
        );
    }

    public function test_superadmin_role_receives_form_generator_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superadmin = Role::where('name', 'superadmin')->firstOrFail();

        foreach (self::PERMISSIONS as $name) {
            $this->assertTrue(
                $superadmin->permissions()->where('name', $name)->exists(),
                "superadmin should hold {$name}"
            );
        }
    }
}
