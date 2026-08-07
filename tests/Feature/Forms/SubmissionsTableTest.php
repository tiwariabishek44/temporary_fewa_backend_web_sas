<?php

namespace Tests\Feature\Forms;

use App\Livewire\Admin\Forms\SubmissionsTable;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Member;
use App\Models\Permission;
use App\Models\User;
use App\Support\Forms\FieldType;
use App\Support\Forms\FormSubmissionsQuery;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 12 — SubmissionsTable: columns derived from the form's fields, one row
 * per submission rendered via AnswerRenderer, member-link / phone / submitted
 * columns, phone/name search, and the form_generator.submissions.view gate.
 *
 * Mirrors FormsTableTest: an AdminUser on the `admin` guard with the matching
 * permission; mutating/mount gates asserted by direct instantiation.
 */
class SubmissionsTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function formWithFields(): Form
    {
        $form = Form::factory()->create(['title_en' => 'Volunteer Sign-up']);

        FormField::factory()->for($form)->create([
            'key' => 'full_name', 'type' => FieldType::TEXT, 'label_en' => 'Full Name', 'sort_order' => 10,
        ]);
        FormField::factory()->for($form)->create([
            'key' => 'interests', 'type' => FieldType::CHECKBOX, 'label_en' => 'Interests', 'sort_order' => 20,
            'options_json' => [
                ['value' => 'a', 'label_en' => 'Admin'],
                ['value' => 'b', 'label_en' => 'Outreach'],
            ],
        ]);

        return $form;
    }

    public function test_renders_a_column_header_per_field(): void
    {
        $admin = $this->adminWith(['form_generator.submissions.view']);
        $form = $this->formWithFields();

        $form->submissions()->create([
            'answers' => ['full_name' => 'Asha', 'interests' => ['a', 'b']],
            'respondent_phone' => '9800000000',
            'submitted_at' => now(),
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(SubmissionsTable::class, ['form' => $form])
            ->assertSee('Full Name')   // header from field label_en
            ->assertSee('Interests')   // header from field label_en
            ->assertSee('Asha')        // scalar answer
            ->assertSee('Admin, Outreach'); // checkbox joined labels
    }

    public function test_file_answer_renders_preview_trigger_and_shared_modal(): void
    {
        $admin = $this->adminWith(['form_generator.submissions.view']);

        $form = Form::factory()->create(['title_en' => 'Doc Upload']);
        FormField::factory()->for($form)->create([
            'key' => 'resume', 'type' => FieldType::FILE, 'label_en' => 'Resume', 'sort_order' => 10,
        ]);

        $file = File::query()->create([
            'disk' => 'private',
            'path' => 'form-uploads/abc.pdf',
            'original_name' => 'my-resume.pdf',
            'mime_type' => 'application/pdf',
            'scope' => 'private',
            'collection' => 'form-uploads',
        ]);

        $form->submissions()->create([
            'answers' => ['resume' => $file->id],
            'respondent_phone' => '9800000000',
            'submitted_at' => now(),
        ]);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(SubmissionsTable::class, ['form' => $form]);

        $html = $component->html();

        // The file answer is a preview TRIGGER (a button that opens the modal),
        // not a bare new-tab download anchor as before.
        $this->assertStringContainsString('data-preview-trigger', $html);
        $this->assertStringContainsString('my-resume.pdf', $html);
        $this->assertStringNotContainsString('target="_blank"', $html);

        // Exactly ONE shared modal ELEMENT is rendered for the whole table
        // (reused per row). Count the opening tag `<div data-preview-modal` so the
        // assertion isn't fooled by `data-preview-modal` appearing inside the
        // Alpine focus-fallback querySelector strings.
        $this->assertStringContainsString('data-preview-modal', $html);
        $this->assertSame(1, substr_count($html, '<div data-preview-modal'));

        // The trigger carries the metadata the modal needs (kind + signed urls).
        $this->assertStringContainsString('data-preview-kind="pdf"', $html);
        $this->assertStringContainsString('preview=1', $html);          // inline preview url
        $this->assertStringContainsString('data-download-url', $html);   // forced-download url
    }

    public function test_member_link_column_shows_name_or_dash(): void
    {
        $admin = $this->adminWith(['form_generator.submissions.view']);
        $form = $this->formWithFields();

        $user = User::factory()->create(['name' => 'Linked Person']);
        $member = Member::factory()->create(['user_id' => $user->id]);

        $form->submissions()->create([
            'answers' => ['full_name' => 'Asha'],
            'member_id' => $member->id,
            'respondent_phone' => '9811111111',
            'submitted_at' => now(),
        ]);
        $form->submissions()->create([
            'answers' => ['full_name' => 'Bimal'],
            'member_id' => null,
            'respondent_phone' => '9822222222',
            'submitted_at' => now(),
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(SubmissionsTable::class, ['form' => $form])
            ->assertSee('Linked Person') // linked member name
            ->assertSee('—');            // unlinked submission
    }

    public function test_search_filters_by_phone(): void
    {
        $admin = $this->adminWith(['form_generator.submissions.view']);
        $form = $this->formWithFields();

        $form->submissions()->create(['answers' => ['full_name' => 'Apple'], 'respondent_phone' => '9800000001', 'submitted_at' => now()]);
        $form->submissions()->create(['answers' => ['full_name' => 'Banana'], 'respondent_phone' => '9800000002', 'submitted_at' => now()]);

        Livewire::actingAs($admin, 'admin')
            ->test(SubmissionsTable::class, ['form' => $form])
            ->set('search', '0000001')
            ->assertSee('Apple')
            ->assertDontSee('Banana');
    }

    public function test_search_filters_by_respondent_name(): void
    {
        // respondent_name is a denormalized search key; drive the Livewire
        // component so the rendered/visible rows are filtered (the distinguishing
        // answer cell is what we assert on, tied 1:1 to each respondent_name).
        $admin = $this->adminWith(['form_generator.submissions.view']);
        $form = $this->formWithFields();

        $form->submissions()->create(['answers' => ['full_name' => 'AppleAnswer'], 'respondent_name' => 'Charlie', 'respondent_phone' => '98000', 'submitted_at' => now()]);
        $form->submissions()->create(['answers' => ['full_name' => 'BananaAnswer'], 'respondent_name' => 'Delta', 'respondent_phone' => '98111', 'submitted_at' => now()]);

        Livewire::actingAs($admin, 'admin')
            ->test(SubmissionsTable::class, ['form' => $form])
            ->set('search', 'Charlie')
            ->assertSee('AppleAnswer')
            ->assertDontSee('BananaAnswer');
    }

    public function test_only_shows_submissions_for_the_given_form(): void
    {
        $admin = $this->adminWith(['form_generator.submissions.view']);
        $form = $this->formWithFields();
        $other = Form::factory()->create();

        $form->submissions()->create(['answers' => ['full_name' => 'Mine'], 'submitted_at' => now()]);
        $other->submissions()->create(['answers' => ['full_name' => 'Theirs'], 'submitted_at' => now()]);

        Livewire::actingAs($admin, 'admin')
            ->test(SubmissionsTable::class, ['form' => $form])
            ->assertSee('Mine')
            ->assertDontSee('Theirs');
    }

    public function test_query_paginates_and_eager_loads_member(): void
    {
        $form = $this->formWithFields();
        $form->submissions()->create(['answers' => [], 'respondent_phone' => '98000', 'submitted_at' => now()]);

        $paginator = app(FormSubmissionsQuery::class)->paginate($form, '', 15);

        $this->assertSame(1, $paginator->total());
        $this->assertTrue($paginator->first()->relationLoaded('member'));
    }

    public function test_mount_requires_submissions_view_permission(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $form = Form::factory()->create();
        $component = new SubmissionsTable;

        try {
            $component->mount($form);
            $this->fail('Expected mount() to abort 403 without form_generator.submissions.view.');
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
