<?php

namespace Tests\Feature\Livewire\Superadmin;

use App\Livewire\Superadmin\Tenants\SetupChecklist;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SetupChecklistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    public function test_renders_checklist_with_items(): void
    {
        $t = Tenant::create([
            'id' => '15151515-1515-1515-1515-151515151515',
            'name' => 'C', 'slug' => 'c',
            'admin_email' => 'a@c.test', 'admin_name' => 'C Admin',
        ]);
        $t->setInternal('db_name', 'lak_101')->save();

        Livewire::test(SetupChecklist::class, ['tenant' => $t->fresh()])
            ->assertSee('admin_user')
            ->assertSee('fcm_secret')
            ->assertSee('branding_logo')
            ->assertSee('brand_colors');
    }
}
