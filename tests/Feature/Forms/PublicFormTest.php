<?php

namespace Tests\Feature\Forms;

use App\Http\Controllers\Web\PublicFormController;
use App\Http\Requests\Web\PublicFormSubmitRequest;
use App\Models\File;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Support\Forms\FieldType;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 10 — public form page + submit.
 *
 * Live HTTP dispatch of these tenant-web public routes 404s in the worktree
 * test environment (no tenant domain bound — see memory
 * feedback_tenant_api_tests_404_locally; the same reason AdminRoutesTest asserts
 * the route collection rather than dispatching). So routing/gating is asserted
 * against the registered route collection, and the controller + request logic is
 * exercised directly. The persistence + member-link + cap path is covered by
 * FormSubmissionServiceTest; here we assert the controller's gating decisions,
 * honeypot/timing drop, and the request's rule wiring.
 */
class PublicFormTest extends TestCase
{
    use RefreshDatabase;

    private function route(string $name): RoutingRoute
    {
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, "Route [{$name}] should be registered.");

        return $route;
    }

    // ── Routing / gating contract ─────────────────────────────────────────

    public function test_public_show_route_is_registered_and_module_gated(): void
    {
        $route = $this->route('public.forms.show');
        $mw = $route->gatherMiddleware();

        $this->assertSame('forms/{form}', $route->uri());
        $this->assertContains('module:form_generator', $mw);
    }

    public function test_public_submit_route_is_throttled_and_module_gated(): void
    {
        $route = $this->route('public.forms.submit');
        $mw = $route->gatherMiddleware();

        $this->assertSame('forms/{form}', $route->uri());
        $this->assertContains('module:form_generator', $mw);
        $this->assertContains('throttle:10,1', $mw);
    }

    public function test_location_cascade_routes_precede_the_slug_route(): void
    {
        // Both cascade routes must resolve as literal paths, not be captured by
        // the {form:slug} binding.
        $this->assertSame('forms/locations/districts', $this->route('public.forms.locations.districts')->uri());
        $this->assertSame('forms/locations/local-levels', $this->route('public.forms.locations.local-levels')->uri());
    }

    // ── show() gating ─────────────────────────────────────────────────────

    public function test_show_renders_a_published_accepting_form(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'name', 'type' => FieldType::TEXT]);

        $response = app(PublicFormController::class)->show($form->fresh());

        $this->assertInstanceOf(View::class, $response);
        $this->assertSame('public.forms.show', $response->name());
        $this->assertTrue($response->getData()['form']->is($form));
    }

    public function test_show_404s_for_a_draft_form(): void
    {
        $form = Form::factory()->create(['status' => 'draft']);

        try {
            app(PublicFormController::class)->show($form);
            $this->fail('Expected a 404 for a draft form.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_show_view_renders_a_field_of_every_type_without_error(): void
    {
        $form = Form::factory()->published()->create();
        $i = 0;
        foreach (FieldType::ALL as $type) {
            $overrides = ['key' => $type.'_'.$i++, 'type' => $type, 'sort_order' => $i * 10];
            if (in_array($type, FieldType::CHOICE, true)) {
                $overrides['options_json'] = [
                    ['value' => 'a', 'label_en' => 'A', 'label_ne' => 'क'],
                    ['value' => 'b', 'label_en' => 'B', 'label_ne' => 'ख'],
                ];
            }
            if ($type === FieldType::FILE) {
                $overrides['settings_json'] = ['accept' => ['pdf'], 'max_kb' => 1024, 'multiple' => false];
            }
            if ($type === FieldType::LOCATION) {
                $overrides['settings_json'] = ['deepest_level' => 'local_level'];
            }
            FormField::factory()->for($form)->create($overrides);
        }

        // The web middleware (ShareErrorsFromSession) always shares $errors on a
        // real request; share an empty bag here since we render the view directly.
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);

        // Rendering exercises every partial (incl. the honeypot + location
        // cascade markup) and would throw on any Blade error.
        $html = app(PublicFormController::class)->show($form->fresh())->render();

        $this->assertStringContainsString('name="form_ts"', $html);
        $this->assertStringContainsString('name="website"', $html);   // honeypot
        $this->assertStringContainsString('data-forms-location', $html);
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
    }

    public function test_show_view_renders_the_image_field_partial(): void
    {
        // The public form does @include('public.forms.partials.field-'.$type), so
        // the new image type REQUIRES the field-image partial to exist or the view
        // throws. Assert it renders a single-file image input under answers[<key>].
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'photo', 'type' => FieldType::IMAGE,
            'settings_json' => ['aspect_ratio' => '1:1'],
        ]);

        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $html = app(PublicFormController::class)->show($form->fresh())->render();

        $this->assertStringContainsString('name="answers[photo]"', $html);
        $this->assertStringContainsString('type="file"', $html);
        $this->assertStringContainsString('accept="image/*"', $html);
    }

    public function test_valid_image_submit_persists_a_row_with_a_file_id(): void
    {
        Storage::fake('private');

        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'photo', 'type' => FieldType::IMAGE, 'is_required' => true,
            'settings_json' => ['aspect_ratio' => '4:3'],
        ]);

        $upload = UploadedFile::fake()->image('me.jpg', 900, 900);
        $request = $this->submitRequest(
            $form,
            ['website' => '', 'form_ts' => (string) (now()->timestamp - 30)],
            ['answers' => ['photo' => $upload]],
        );

        $response = app(PublicFormController::class)->submit($request, $form->fresh());

        $this->assertSame(1, $form->submissions()->count());
        $fileId = $form->submissions()->first()->answers['photo'];
        $this->assertIsInt($fileId);
        $this->assertSame('form-uploads', File::findOrFail($fileId)->collection);
        $this->assertTrue($response->isRedirect());
    }

    public function test_oversized_image_is_rejected_at_validation_and_stores_nothing(): void
    {
        // Decompression-bomb defense: an over-dimension image must be rejected by
        // request validation BEFORE the crop decoder ever runs — so no File is
        // stored and no submission row is created.
        Storage::fake('private');

        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'photo', 'type' => FieldType::IMAGE, 'is_required' => true,
            'settings_json' => ['aspect_ratio' => '1:1'],
        ]);

        // 6001px wide is 1px past the cap; 6001×10 is tiny to allocate.
        $upload = UploadedFile::fake()->image('bomb.jpg', 6001, 10);

        try {
            $this->submitRequest(
                $form,
                ['website' => '', 'form_ts' => (string) (now()->timestamp - 30)],
                ['answers' => ['photo' => $upload]],
            );
            $this->fail('Expected an oversized image to fail request validation.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('answers.photo', $e->errors());
        }

        $this->assertSame(0, $form->submissions()->count());
        $this->assertEmpty(Storage::disk('private')->allFiles(), 'No file may be stored for a rejected upload.');
    }

    public function test_show_renders_closed_view_when_over_cap(): void
    {
        $form = Form::factory()->published()->create(['max_submissions' => 1]);
        FormSubmission::factory()->for($form)->create();

        $response = app(PublicFormController::class)->show($form->fresh());

        $this->assertInstanceOf(View::class, $response);
        $this->assertSame('public.forms.closed', $response->name());
    }

    public function test_show_renders_closed_view_before_open_window(): void
    {
        $form = Form::factory()->published()->create(['opens_at' => now()->addDay()]);

        $response = app(PublicFormController::class)->show($form->fresh());

        $this->assertSame('public.forms.closed', $response->name());
    }

    // ── submit() honeypot / timing drop ───────────────────────────────────

    public function test_honeypot_filled_drops_silently_without_persisting(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'name', 'type' => FieldType::TEXT]);

        $request = $this->submitRequest($form, [
            'website' => 'http://spam.example',   // honeypot
            'form_ts' => (string) (now()->timestamp - 30),
            'answers' => ['name' => 'Bot'],
        ]);

        $response = app(PublicFormController::class)->submit($request, $form->fresh());

        $this->assertSame(0, $form->submissions()->count());
        // Still redirects to the success page so a bot can't tell it was dropped.
        $this->assertTrue($response->isRedirect());
    }

    public function test_too_fast_submit_drops_silently(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'name', 'type' => FieldType::TEXT]);

        $request = $this->submitRequest($form, [
            'website' => '',
            'form_ts' => (string) now()->timestamp,   // submitted instantly
            'answers' => ['name' => 'Speedy'],
        ]);

        $response = app(PublicFormController::class)->submit($request, $form->fresh());

        $this->assertSame(0, $form->submissions()->count());
        $this->assertTrue($response->isRedirect());
    }

    public function test_missing_form_ts_is_treated_as_a_bot_and_dropped(): void
    {
        // A scripted POST that simply omits the hidden timestamp must not bypass
        // the trap — absent/non-numeric form_ts is treated as instant (bot).
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'name', 'type' => FieldType::TEXT]);

        $request = $this->submitRequest($form, [
            'website' => '',
            // no form_ts at all
            'answers' => ['name' => 'NoTs'],
        ]);

        $response = app(PublicFormController::class)->submit($request, $form->fresh());

        $this->assertSame(0, $form->submissions()->count());
        $this->assertTrue($response->isRedirect());
    }

    public function test_valid_human_submit_persists_a_row(): void
    {
        // The happy path through the FormRequest (validated()) + service.
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'name', 'type' => FieldType::TEXT, 'is_required' => true]);

        $request = $this->submitRequest($form, [
            'website' => '',
            'form_ts' => (string) (now()->timestamp - 30),
            'answers' => ['name' => 'Real Person'],
        ]);

        $response = app(PublicFormController::class)->submit($request, $form->fresh());

        $this->assertSame(1, $form->submissions()->count());
        $this->assertSame('Real Person', $form->submissions()->first()->answers['name']);
        $this->assertTrue($response->isRedirect());
        $this->assertTrue(session()->has('form_success'));
    }

    public function test_submit_404s_for_a_draft_form(): void
    {
        $form = Form::factory()->create(['status' => 'draft']);

        try {
            app(PublicFormController::class)->submit($this->submitRequest($form, []), $form);
            $this->fail('Expected a 404 for a draft form.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_submit_on_a_closed_form_redirects_to_closed_view_not_404(): void
    {
        // A published-but-over-cap form POSTed must mirror the GET closed page
        // (redirect to show), not 404.
        $form = Form::factory()->published()->create(['max_submissions' => 1]);
        FormField::factory()->for($form)->create(['key' => 'name', 'type' => FieldType::TEXT]);
        FormSubmission::factory()->for($form)->create();

        $request = $this->submitRequest($form, [
            'website' => '',
            'form_ts' => (string) (now()->timestamp - 30),
            'answers' => ['name' => 'Late'],
        ]);

        $response = app(PublicFormController::class)->submit($request, $form->fresh());

        $this->assertTrue($response->isRedirect(route('public.forms.show', ['form' => $form->slug])));
        // No new row beyond the one that filled the cap.
        $this->assertSame(1, $form->submissions()->count());
    }

    // ── PublicFormSubmitRequest rule wiring ───────────────────────────────

    public function test_request_pulls_rules_from_the_builder_and_includes_honeypot(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'email', 'type' => FieldType::EMAIL, 'is_required' => true]);

        $request = $this->bindRequest(
            PublicFormSubmitRequest::create('/forms/'.$form->slug, 'POST', [
                'website' => '', 'form_ts' => (string) (now()->timestamp - 30),
            ]),
            $form,
        );

        $rules = $request->rules();

        $this->assertArrayHasKey('answers.email', $rules);
        $this->assertContains('required', $rules['answers.email']);
        $this->assertContains('email', $rules['answers.email']);
        // Honeypot + timestamp trap fields are accepted (nullable) so validation
        // never fails on them — the request's isBot() decides the drop.
        $this->assertArrayHasKey('website', $rules);
        $this->assertContains('nullable', $rules['website']);
        $this->assertArrayHasKey('form_ts', $rules);
    }

    public function test_request_skips_field_rules_when_bot_detected(): void
    {
        // A detected bot's field rules are dropped so its junk never errors.
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'email', 'type' => FieldType::EMAIL, 'is_required' => true]);

        $request = $this->bindRequest(
            PublicFormSubmitRequest::create('/forms/'.$form->slug, 'POST', [
                'website' => 'spam', 'form_ts' => (string) (now()->timestamp - 30),
            ]),
            $form,
        );

        $rules = $request->rules();

        $this->assertArrayNotHasKey('answers.email', $rules);
        $this->assertArrayHasKey('website', $rules);
        $this->assertTrue($request->isBot());
    }

    // ── helpers ───────────────────────────────────────────────────────────

    /**
     * Build a fully-resolved PublicFormSubmitRequest: bind the {form} route
     * parameter and run validation so validated() / isBot() behave as in a real
     * request. Mirrors how the framework resolves a FormRequest before the
     * controller body runs.
     */
    private function submitRequest(Form $form, array $payload, array $files = []): PublicFormSubmitRequest
    {
        $request = PublicFormSubmitRequest::create('/forms/'.$form->slug, 'POST', $payload, [], $files, [
            'REMOTE_ADDR' => '198.51.100.7',
        ]);

        $this->bindRequest($request, $form);

        // Resolve validation exactly as the HTTP kernel would (throws on failure,
        // populates validated()). A draft form short-circuits in the controller
        // before validated() is read, so resolving here is harmless for it.
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        return $request;
    }

    /**
     * Bind the {form} route model to the request so boundForm()/route('form')
     * resolve, returning the same request for chaining.
     */
    private function bindRequest(PublicFormSubmitRequest $request, Form $form): PublicFormSubmitRequest
    {
        $route = new RoutingRoute(['POST'], 'forms/{form}', []);
        $route->bind($request);
        $route->setParameter('form', $form->fresh()->load('fields'));
        $request->setRouteResolver(fn () => $route);
        $request->setContainer(app());

        return $request;
    }
}
