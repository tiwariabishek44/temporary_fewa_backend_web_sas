<?php

namespace Tests\Feature\Admin\Forms;

use App\Http\Controllers\Admin\FormDescriptionUploadController;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Security + behaviour coverage for the tenant-admin Trix image-upload endpoint
 * (admin.forms.description-uploads) used by the rich-text form-description
 * editors.
 *
 * Auth/permission are enforced by route middleware (auth:admin +
 * admin.permission:form_generator.update + module:form_generator). Live
 * tenant-web HTTP dispatch 404s in-suite (no tenant domain bound — see
 * feedback_tenant_api_tests_404_locally), so the gating CONTRACT is asserted
 * against the registered route's middleware stack, and the controller's
 * validation + public-disk storage behaviour is exercised directly through the
 * container (DI + validation resolve exactly as on a live request).
 */
class FormDescriptionUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // ── (a) + (b) gating contract: unauth blocked, no-permission 403 ──────────

    public function test_route_blocks_unauthenticated_and_requires_update_permission(): void
    {
        $route = $this->route('admin.forms.description-uploads');
        $mw = $route->gatherMiddleware();

        $this->assertSame('admin/forms/description-uploads', $route->uri());
        $this->assertContains('POST', $route->methods());

        // Unauthenticated requests never reach the controller — the admin guard
        // rejects them before dispatch.
        $this->assertContains('auth:admin', $mw);

        // An authenticated admin WITHOUT form_generator.update is stopped by the
        // permission middleware (same ability that guards saving form meta), so a
        // read-only admin cannot upload images.
        $this->assertContains('admin.permission:form_generator.update', $mw);

        // Module gate: tenants without the form_generator module 404 entirely.
        $this->assertContains('module:form_generator', $mw);
    }

    // ── (c) non-image / wrong-mime rejection ──────────────────────────────────

    public function test_svg_upload_is_rejected_by_the_mime_rule(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->adminWith(['form_generator.update']);

        // SVG is an XSS vector (it can carry <script>) and is NOT in the
        // jpg,jpeg,png,webp allow-list — the mimes rule must reject it.
        $request = $this->uploadRequest(
            UploadedFile::fake()->create('vector.svg', 12, 'image/svg+xml'),
        );

        $this->expectException(ValidationException::class);
        $this->invokeUpload($request);
    }

    public function test_png_named_non_image_bytes_are_rejected(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->adminWith(['form_generator.update']);

        // A text/plain payload masquerading as a .png — the `image` rule inspects
        // real content (getimagesize) and rejects it, not just the extension.
        $request = $this->uploadRequest(
            UploadedFile::fake()->create('fake.png', 12, 'text/plain'),
        );

        $this->expectException(ValidationException::class);
        $this->invokeUpload($request);
    }

    public function test_oversize_image_is_rejected(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->adminWith(['form_generator.update']);

        // 6 MB > the 5120 KB cap.
        $request = $this->uploadRequest(
            UploadedFile::fake()->create('huge.png', 6144, 'image/png'),
        );

        $this->expectException(ValidationException::class);
        $this->invokeUpload($request);
    }

    // ── (d) valid image stored on public disk + {url} returned ────────────────

    public function test_valid_image_is_stored_on_public_disk_and_returns_url(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->adminWith(['form_generator.update']);

        $request = $this->uploadRequest(
            UploadedFile::fake()->image('photo.png', 800, 600),
        );

        $response = $this->invokeUpload($request);

        $this->assertSame(200, $response->getStatusCode());

        $payload = $response->getData(true);
        $this->assertArrayHasKey('url', $payload);
        $this->assertStringStartsWith('/storage/form-descriptions/', $payload['url']);

        // The file actually landed on the public disk under the returned path.
        $relative = str_replace('/storage/', '', $payload['url']);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($relative);
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    private function uploadRequest(UploadedFile $file): Request
    {
        $request = Request::create('/admin/forms/description-uploads', 'POST');
        $request->files->set('file', $file);

        return $request;
    }

    private function invokeUpload(Request $request): JsonResponse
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
