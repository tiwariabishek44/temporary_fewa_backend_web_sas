<?php

namespace Tests\Unit\Services\Tenancy;

use App\Models\Tenant;
use App\Services\Tenancy\TenantSetupStatus;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSetupStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
        $this->wipeTenantStorage();
    }

    protected function tearDown(): void
    {
        $this->wipeTenantStorage();
        parent::tearDown();
    }

    private function wipeTenantStorage(): void
    {
        $base = storage_path('app');
        if (! is_dir($base)) return;
        foreach (glob($base . '/tenant*', GLOB_ONLYDIR) ?: [] as $dir) {
            $rii = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($rii as $f) {
                $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($dir);
        }
    }

    public function test_checklist_reports_all_false_for_fresh_tenant(): void
    {
        $t = Tenant::create([
            'id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
            'name' => 'Fresh', 'slug' => 'fresh',
            'admin_email' => 'a@f.test', 'admin_name' => 'F Admin',
        ]);
        // Empty admin_email scenario isn't testable since it's NOT NULL — instead,
        // create with admin_email then assert specific items.
        // For the "all false" assertion, we want admin_user FALSE — that requires
        // admin_email to be empty. Workaround: clear it post-create.
        $t->admin_email = '';
        $t->save();
        $t = $t->fresh();

        $checklist = app(TenantSetupStatus::class)->checklist($t);
        $this->assertSame([
            'admin_user' => false, 'fcm_secret' => false, 'branding_logo' => false, 'brand_colors' => false,
        ], $checklist);
        $this->assertFalse(app(TenantSetupStatus::class)->isComplete($t));
    }

    public function test_checklist_all_true_when_everything_configured(): void
    {
        $t = Tenant::create([
            'id' => 'dddddddd-dddd-dddd-dddd-dddddddddddd',
            'name' => 'Full', 'slug' => 'full',
            'admin_email' => 'admin@example.test',
            'admin_name' => 'F Admin',
            'branding' => ['primary_color' => '#FF0000'],
        ]);
        $t->setInternal('db_name', 'lak_101')->save();
        $t = $t->fresh();
        $t->setSecret('fcm.service_account_json', '{"x":1}');

        tenancy()->initialize($t);
        try {
            Storage::disk('public')->put(TenantPaths::brandingLogo(), 'PNG');
        } finally {
            tenancy()->end();
        }

        $svc = app(TenantSetupStatus::class);
        $checklist = $svc->checklist($t->fresh());
        $this->assertSame([
            'admin_user' => true, 'fcm_secret' => true, 'branding_logo' => true, 'brand_colors' => true,
        ], $checklist);
        $this->assertTrue($svc->isComplete($t->fresh()));
    }
}
