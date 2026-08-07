<?php

namespace Tests\Feature\Admin\Forms;

use App\Livewire\Admin\Forms\FormBuilder;
use App\Models\AdminUser;
use App\Models\Form;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * FormBuilder: the public /forms/{slug} slug is kept in sync with the title.
 *
 * Root fix — the slug was only ever assigned at creation, so a quick-created
 * "Untitled form" kept its `untitled-form-N` slug after the admin gave it a real
 * title. It is now RE-derived from the English title on edit whenever the title
 * changes, with a self-excluding uniqueness check — mirroring
 * FundraiserCampaignService::update(). These tests drive the real FormBuilder
 * Livewire component in edit mode (never seed the slug), covering: rename,
 * the no-change guard, self-exclusion, collision suffixing, and the redirect.
 */
class FormSlugFromTitleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_renaming_the_title_re_derives_the_slug(): void
    {
        $this->adminWith(['form_generator.update']);
        // The quick-create placeholder the bug report describes.
        $form = Form::factory()->create(['title_en' => 'Untitled form', 'slug' => 'untitled-form-3']);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->assertSet('meta.title_en', 'Untitled form')
            ->set('meta.title_en', 'Volunteer Sign-up')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('volunteer-sign-up', $form->fresh()->slug);
    }

    public function test_saving_without_changing_the_title_leaves_the_slug_untouched(): void
    {
        $this->adminWith(['form_generator.update']);
        // A hand-picked slug that does NOT match Str::slug(title): if the guard
        // is wrong and re-slugs on every save, this would flip to 'stable-title'.
        $form = Form::factory()->create([
            'title_en' => 'Stable Title',
            'slug' => 'custom-existing-slug',
            'max_submissions' => null,
        ]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.max_submissions', 42) // change something OTHER than the title
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $form->fresh();
        // The save ran (proving we exercised the update path)…
        $this->assertSame(42, $fresh->max_submissions);
        // …but the slug is untouched because the title never changed.
        $this->assertSame('custom-existing-slug', $fresh->slug);
    }

    public function test_self_exclusion_keeps_the_current_slug_instead_of_bumping_to_2(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create(['title_en' => 'My Form', 'slug' => 'my-form']);

        // The title STRING changes (so the re-derive fires) but slugifies back to
        // the form's own current slug. Without self-exclusion the uniqueness check
        // would find this same form and bump the slug to 'my-form-2'.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.title_en', 'My   Form!!!')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('my-form', $form->fresh()->slug);
    }

    public function test_collision_with_another_form_suffixes_the_slug(): void
    {
        $this->adminWith(['form_generator.update']);
        // Another form already owns the target slug.
        Form::factory()->create(['title_en' => 'Taken', 'slug' => 'taken']);
        $form = Form::factory()->create(['title_en' => 'Original', 'slug' => 'original']);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.title_en', 'Taken')
            ->call('save')
            ->assertHasNoErrors();

        // The other form keeps 'taken'; this one gets the next free suffix.
        $this->assertSame('taken-2', $form->fresh()->slug);
        $this->assertDatabaseHas('forms', ['slug' => 'taken']);
        $this->assertDatabaseHas('forms', ['slug' => 'taken-2']);
    }

    public function test_the_post_save_redirect_targets_the_new_slug(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create(['title_en' => 'Old', 'slug' => 'old']);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.title_en', 'Renamed Form')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.forms.edit', ['form' => 'renamed-form']));

        $this->assertSame('renamed-form', $form->fresh()->slug);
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
