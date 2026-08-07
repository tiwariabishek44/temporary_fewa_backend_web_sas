<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\Permission;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression test for the Livewire-3 mount-binding pitfall:
 * `<livewire:foo-form />` without a model prop receives a fresh empty
 * Eloquent instance from the container (not null) for `?Type` parameters,
 * so any `if ($model) { ... }` edit-mode branch fires on the create route.
 *
 * If the branch issues a 404 (e.g. AppSliderForm) the page breaks outright;
 * if it pre-populates form fields it silently corrupts UX. Either way every
 * admin create blade should render without throwing.
 */
class AdminCreateViewsRenderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0:string, 1:string}>
     */
    public static function createViewProvider(): array
    {
        return [
            'app slider'      => ['admin.cms.app-slider.create',        'cms.app-slider.manage'],
            'event category'  => ['admin.cms.events.categories.create', 'cms.events.manage'],
            'media album'     => ['admin.media.albums.create',          'media.manage'],
            'membership type' => ['admin.membership.types.create',      'membership.types.manage'],
            'payment method'  => ['admin.payments.methods.create',      'payments.methods.manage'],
        ];
    }

    /**
     * @dataProvider createViewProvider
     */
    public function test_create_view_renders_without_throwing(string $view, string $permission): void
    {
        $admin = AdminUser::factory()->create();
        $perm = Permission::query()->firstOrCreate(
            ['name' => $permission],
            ['display_name' => ucfirst(str_replace('.', ' ', $permission)), 'group' => 'content'],
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        try {
            $rendered = view($view)->render();
            $this->assertNotEmpty($rendered);
        } catch (\Throwable $e) {
            $this->fail("View {$view} threw: ".get_class($e).': '.$e->getMessage()."\nFile: ".$e->getFile().':'.$e->getLine());
        }
    }
}
