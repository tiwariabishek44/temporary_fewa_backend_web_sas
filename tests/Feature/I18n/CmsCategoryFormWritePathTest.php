<?php

namespace Tests\Feature\I18n;

use App\Livewire\Admin\Cms\EventCategoryForm;
use App\Livewire\Admin\Cms\NewsCategoryForm;
use App\Livewire\Admin\Cms\PressReleaseCategoryForm;
use App\Models\AdminUser;
use App\Models\EventCategory;
use App\Models\NewsCategory;
use App\Models\PressReleaseCategory;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Direct Livewire coverage of the three CMS *CategoryForm write paths converted
 * to the hybrid JSON storage (Batch C). Livewire::test() instantiates the
 * component directly, bypassing the `module:cms_pages` route gate that blocks
 * the HTTP-level AdminNewsAndNoticesTest under the isolated test DB.
 */
class CmsCategoryFormWritePathTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function actingSuperAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->roles()->attach(Role::query()->where('name', 'superadmin')->firstOrFail());
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    public function test_news_category_form_writes_json_base(): void
    {
        $this->actingSuperAdmin();

        Livewire::test(NewsCategoryForm::class)
            ->set('form.name_en', 'Policy')
            ->set('form.name_ne', 'नीति')
            ->call('save');

        $category = NewsCategory::query()->firstOrFail();
        $this->assertSame(['en' => 'Policy', 'ne' => 'नीति'], $category->translations('name'));
        $this->assertSame('Policy', $category->fresh()->name_en);
        $this->assertSame('नीति', $category->fresh()->name_ne);
        $this->assertNotEmpty($category->slug);
    }

    public function test_news_category_form_edit_preserves_ko_when_inactive(): void
    {
        $this->actingSuperAdmin();

        $category = NewsCategory::factory()->create([
            'name' => ['en' => 'Old', 'ne' => 'पुरानो', 'ko' => '서울'],
        ]);

        // KO language inactive (default registry) → editing must not wipe KO.
        Livewire::test(NewsCategoryForm::class, ['newsCategory' => $category])
            ->set('form.name_en', 'New EN')
            ->call('save');

        $fresh = $category->fresh();
        $this->assertSame('New EN', $fresh->name_en);
        $this->assertSame('서울', $fresh->name_ko);
    }

    public function test_event_category_form_writes_json_base(): void
    {
        $this->actingSuperAdmin();

        Livewire::test(EventCategoryForm::class)
            ->set('form.name_en', 'Conference')
            ->set('form.name_ne', 'सम्मेलन')
            ->set('form.is_active', true)
            ->call('save');

        $category = EventCategory::query()->firstOrFail();
        $this->assertSame(['en' => 'Conference', 'ne' => 'सम्मेलन'], $category->translations('name'));
        $this->assertSame('Conference', $category->fresh()->name_en);
        $this->assertNotEmpty($category->slug);
        $this->assertNotNull($category->order_index);
    }

    public function test_press_release_category_form_writes_json_base(): void
    {
        $this->actingSuperAdmin();

        Livewire::test(PressReleaseCategoryForm::class)
            ->set('form.name_en', 'Partnership')
            ->set('form.name_ne', 'साझेदारी')
            ->call('save');

        $category = PressReleaseCategory::query()->firstOrFail();
        $this->assertSame(['en' => 'Partnership', 'ne' => 'साझेदारी'], $category->translations('name'));
        $this->assertSame('Partnership', $category->fresh()->name_en);
        $this->assertNotEmpty($category->slug);
    }
}
