<?php

namespace Tests\Feature\Forms;

use App\Livewire\Admin\Forms\FormsTable;
use App\Models\AdminUser;
use App\Models\Form;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 5 — FormsTable: list / search / create / publish-toggle / delete / copy-link.
 *
 * Mirrors the BusinessDirectory FieldsConfig + Recall IndexPage test setup:
 * an AdminUser on the `admin` guard with the matching form_generator.* perms.
 */
class FormsTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_lists_forms_with_submission_count(): void
    {
        $admin = $this->adminWith(['form_generator.view']);

        $form = Form::factory()->create(['title_en' => 'Volunteer Sign-up']);
        $form->submissions()->create(['answers' => ['a' => 'b'], 'submitted_at' => now()]);

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->assertSee('Volunteer Sign-up')
            ->assertSee('1'); // submission count column
    }

    public function test_search_filters_by_title(): void
    {
        $admin = $this->adminWith(['form_generator.view']);

        Form::factory()->create(['title_en' => 'Apple Survey']);
        Form::factory()->create(['title_en' => 'Banana Poll']);

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->set('search', 'Apple')
            ->assertSee('Apple Survey')
            ->assertDontSee('Banana Poll');
    }

    public function test_create_form_redirects_to_builder(): void
    {
        $admin = $this->adminWith(['form_generator.view', 'form_generator.create']);

        $this->assertSame(0, Form::count());

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('createForm')
            ->assertRedirect();

        // A draft shell row is created and we redirect into its builder.
        $this->assertSame(1, Form::count());
        $this->assertSame('draft', Form::first()->status);
    }

    public function test_toggle_publish_flips_draft_and_published(): void
    {
        $admin = $this->adminWith(['form_generator.view', 'form_generator.publish']);
        $form = Form::factory()->create(['status' => 'draft']);

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('togglePublish', $form->id);

        $this->assertSame('published', $form->fresh()->status);

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('togglePublish', $form->id);

        $this->assertSame('closed', $form->fresh()->status);
    }

    public function test_delete_soft_deletes_a_form(): void
    {
        $admin = $this->adminWith(['form_generator.view', 'form_generator.delete']);
        $form = Form::factory()->create();

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('delete', $form->id);

        $this->assertSoftDeleted('forms', ['id' => $form->id]);
    }

    public function test_create_requires_create_permission(): void
    {
        // Admin holds view (to mount) but not create. Mutating methods are
        // exercised by direct instantiation (matching FieldsConfigTest): a
        // Livewire::test()->call() converts the abort(403) into a 4xx response
        // rather than re-throwing the HttpException we want to assert on.
        $this->adminWith(['form_generator.view']);

        $component = new FormsTable;

        try {
            $component->createForm();
            $this->fail('Expected createForm() to abort 403 without form_generator.create.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame(0, Form::count());
    }

    public function test_publish_requires_publish_permission(): void
    {
        $this->adminWith(['form_generator.view']);
        $form = Form::factory()->create(['status' => 'draft']);

        $component = new FormsTable;

        try {
            $component->togglePublish($form->id);
            $this->fail('Expected togglePublish() to abort 403 without form_generator.publish.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame('draft', $form->fresh()->status);
    }

    public function test_delete_requires_delete_permission(): void
    {
        $this->adminWith(['form_generator.view']);
        $form = Form::factory()->create();

        $component = new FormsTable;

        try {
            $component->delete($form->id);
            $this->fail('Expected delete() to abort 403 without form_generator.delete.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseHas('forms', ['id' => $form->id, 'deleted_at' => null]);
    }

    public function test_mount_requires_view_permission(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new FormsTable;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort 403 for an admin without form_generator.view.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)),
                    'group' => 'form_generator',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
