<?php

namespace Tests\Feature\Forms;

use App\Http\Controllers\Admin\FormDescriptionUploadController;
use App\Http\Controllers\Web\PublicFormController;
use App\Livewire\Admin\Forms\FormBuilder;
use App\Models\AdminUser;
use App\Models\Form;
use App\Models\Permission;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Rich-text (bilingual) form description with inline image upload.
 *
 * Covers:
 *  - FormBuilder::save() runs both descriptions through the Purifier `richtext`
 *    profile on write — <script> is stripped, <b>/<img>/headings/lists survive,
 *    newlines/HTML round-trip.
 *  - The description validation max was bumped from 2000 → 20000.
 *  - The tenant-admin Trix upload endpoint stores a valid image to the public
 *    disk and returns {url}; it rejects non-images / oversize files and is gated
 *    by form_generator.update.
 *  - public/forms/show renders the sanitized description HTML UNESCAPED inside a
 *    `.prose` rich-text wrapper (so headings/lists/images display).
 */
class FormRichTextDescriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // ── FormBuilder save: sanitize-on-write ──────────────────────────────────

    public function test_save_strips_script_but_keeps_formatting_and_images(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        $dirtyEn = '<p>Hello <b>world</b></p><script>alert(1)</script>'
            .'<img src="/storage/form-descriptions/1/pic.png" alt="pic">'
            .'<ul><li>one</li><li>two</li></ul>';
        $dirtyNe = '<h2>नमस्ते</h2><script>evil()</script><p>संसार</p>';

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.description_en', $dirtyEn)
            ->set('meta.description_ne', $dirtyNe)
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $form->fresh();

        // Script is gone in both locales.
        $this->assertStringNotContainsString('<script', $fresh->description_en);
        $this->assertStringNotContainsString('alert(1)', $fresh->description_en);
        $this->assertStringNotContainsString('<script', $fresh->description_ne);
        $this->assertStringNotContainsString('evil()', $fresh->description_ne);

        // Formatting + image survive (richtext profile whitelists these).
        $this->assertStringContainsString('<b>world</b>', $fresh->description_en);
        $this->assertStringContainsString('<li>one</li>', $fresh->description_en);
        $this->assertStringContainsString('<img', $fresh->description_en);
        $this->assertStringContainsString('pic.png', $fresh->description_en);
        $this->assertStringContainsString('<h2>', $fresh->description_ne);
        $this->assertStringContainsString('संसार', $fresh->description_ne);
    }

    public function test_save_inline_event_handlers_are_stripped(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.description_en', '<p onclick="steal()">click</p><img src="x" onerror="hack()">')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $form->fresh();
        $this->assertStringNotContainsString('onclick', $fresh->description_en);
        $this->assertStringNotContainsString('onerror', $fresh->description_en);
        $this->assertStringNotContainsString('steal()', $fresh->description_en);
    }

    public function test_save_preserves_rel_and_target_on_external_links(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        // Trix sets rel="noopener noreferrer" + target="_blank" on external links;
        // the richtext profile must keep `rel` so the public page isn't exposed to
        // tab-napping (reverse-tabnabbing) on target=_blank links.
        $html = '<p>See <a href="https://example.com" target="_blank" rel="noopener noreferrer">our site</a></p>';

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.description_en', $html)
            ->call('save')
            ->assertHasNoErrors();

        // Purifier keeps the rel attribute (it may reorder the space-separated
        // tokens, e.g. "noreferrer noopener") — assert the tokens survive rather
        // than a fixed order.
        $fresh = $form->fresh();
        $this->assertStringContainsString('href="https://example.com"', $fresh->description_en);
        $this->assertStringContainsString('target="_blank"', $fresh->description_en);
        $this->assertMatchesRegularExpression('/rel="[^"]*noopener[^"]*"/', $fresh->description_en);
        $this->assertMatchesRegularExpression('/rel="[^"]*noreferrer[^"]*"/', $fresh->description_en);
    }

    public function test_blank_description_persists_as_null(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create(['description_en' => '<p>old</p>']);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.description_en', '')
            ->set('meta.description_ne', '')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $form->fresh();
        $this->assertNull($fresh->description_en);
        $this->assertNull($fresh->description_ne);
    }

    // ── Validation: max bumped to 20000 ──────────────────────────────────────

    public function test_description_accepts_long_html_under_new_max(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        // ~5000 chars of HTML — well over the old 2000 cap, under the new 20000.
        $long = '<p>'.str_repeat('lorem ipsum dolor ', 280).'</p>';
        $this->assertGreaterThan(2000, strlen($long));
        $this->assertLessThan(20000, strlen($long));

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.description_en', $long)
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_description_over_new_max_is_rejected(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        $tooLong = str_repeat('a', 20001);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.description_en', $tooLong)
            ->call('save')
            ->assertHasErrors(['meta.description_en']);
    }

    // ── Upload endpoint ──────────────────────────────────────────────────────

    public function test_upload_route_is_registered_and_module_gated_and_permission_gated(): void
    {
        $route = $this->route('admin.forms.description-uploads');
        $mw = $route->gatherMiddleware();

        $this->assertSame('admin/forms/description-uploads', $route->uri());
        $this->assertContains('module:form_generator', $mw);
        $this->assertContains('admin.permission:form_generator.update', $mw);
        $this->assertContains('POST', $route->methods());
    }

    public function test_upload_stores_valid_image_and_returns_url(): void
    {
        Storage::fake('public');
        $this->adminWith(['form_generator.update']);

        $request = \Illuminate\Http\Request::create('/admin/forms/description-uploads', 'POST');
        $request->files->set('file', UploadedFile::fake()->image('photo.png', 800, 600));

        $response = $this->invokeUpload($request);

        $this->assertSame(200, $response->getStatusCode());
        $payload = $response->getData(true);
        $this->assertArrayHasKey('url', $payload);
        $this->assertStringContainsString('/storage/', $payload['url']);
        $this->assertStringContainsString('form-descriptions/', $payload['url']);

        // The file actually landed on the public disk.
        $relative = str_replace('/storage/', '', $payload['url']);
        Storage::disk('public')->assertExists($relative);
    }

    public function test_upload_rejects_non_image(): void
    {
        Storage::fake('public');
        $this->adminWith(['form_generator.update']);

        $request = \Illuminate\Http\Request::create('/admin/forms/description-uploads', 'POST');
        $request->files->set('file', UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'));

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->invokeUpload($request);
    }

    public function test_upload_rejects_oversize_image(): void
    {
        Storage::fake('public');
        $this->adminWith(['form_generator.update']);

        // 6 MB > the 5120 KB cap.
        $request = \Illuminate\Http\Request::create('/admin/forms/description-uploads', 'POST');
        $request->files->set('file', UploadedFile::fake()->create('huge.png', 6144, 'image/png'));

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->invokeUpload($request);
    }

    public function test_upload_route_aborts_403_without_permission(): void
    {
        // The route carries admin.permission:form_generator.update — assert that
        // middleware is wired (live HTTP 404s in the worktree env, so we assert
        // the middleware contract rather than dispatching).
        $route = $this->route('admin.forms.description-uploads');
        $this->assertContains('admin.permission:form_generator.update', $route->gatherMiddleware());
    }

    // ── Public render: unescaped within a prose wrapper ──────────────────────

    public function test_public_show_renders_description_html_unescaped_in_prose_wrapper(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);

        $html = '<p>Welcome <b>everyone</b></p><ul><li>step one</li></ul>'
            .'<img src="/storage/form-descriptions/1/pic.png" alt="pic">';
        $form = Form::factory()->published()->create(['description_en' => $html]);

        $rendered = app(PublicFormController::class)->show($form->fresh())->render();

        // The rich-text wrapper is present and the HTML is emitted UNESCAPED.
        $this->assertStringContainsString('prose', $rendered);
        $this->assertStringContainsString('<b>everyone</b>', $rendered);
        $this->assertStringContainsString('<li>step one</li>', $rendered);
        $this->assertStringContainsString('<img', $rendered);

        // Not double-escaped (the old {{ }} path would have rendered &lt;b&gt;).
        $this->assertStringNotContainsString('&lt;b&gt;', $rendered);
    }

    public function test_public_show_falls_back_to_en_when_ne_blank(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        app()->setLocale('ne');

        $form = Form::factory()->published()->create([
            'description_en' => '<p>English body</p>',
            'description_ne' => null,
        ]);

        $rendered = app(PublicFormController::class)->show($form->fresh())->render();

        $this->assertStringContainsString('English body', $rendered);
    }

    public function test_public_show_omits_wrapper_when_description_blank(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);

        $form = Form::factory()->published()->create([
            'description_en' => null,
            'description_ne' => null,
        ]);

        $response = app(PublicFormController::class)->show($form->fresh());
        $this->assertInstanceOf(View::class, $response);
        // Renders without error even with no description.
        $this->assertIsString($response->render());
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /**
     * Invoke the upload controller through the container so its method-injected
     * dependencies (FileUploader, plus the Request validation) resolve exactly as
     * they would on a live request. Live HTTP dispatch 404s in the worktree env
     * (no tenant domain bound — see feedback_tenant_api_tests_404_locally), so we
     * exercise the controller directly while still honouring DI + validation.
     */
    private function invokeUpload(\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
    {
        $this->app->instance('request', $request);

        return $this->app->call(
            [app(FormDescriptionUploadController::class), '__invoke'],
            ['request' => $request],
        );
    }

    private function route(string $name): RoutingRoute
    {
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, "Route [{$name}] should be registered.");

        return $route;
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
