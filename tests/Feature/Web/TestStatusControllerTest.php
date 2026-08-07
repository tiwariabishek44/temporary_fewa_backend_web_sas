<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\TestStatusController;
use App\Models\SuperadminUser;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * /test-status discloses environment / framework / server versions and must be
 * gated to authenticated superadmins. The gate lives inside the controller
 * (the route file is owned by another batch), so we exercise the controller
 * directly.
 */
class TestStatusControllerTest extends TestCase
{
    public function test_returns_404_for_non_superadmin(): void
    {
        $this->expectException(NotFoundHttpException::class);

        (new TestStatusController)();
    }

    public function test_returns_status_payload_for_superadmin(): void
    {
        $superadmin = new SuperadminUser(['name' => 'Root', 'email' => 'root@example.test']);
        $superadmin->id = 1;

        $this->actingAs($superadmin, 'superadmin');

        $response = (new TestStatusController)();

        $this->assertSame(200, $response->getStatusCode());

        $data = $response->getData(true);
        $this->assertSame('success', $data['status']);
        $this->assertSame('FewaOMS', $data['application']);
        $this->assertArrayHasKey('laravel_version', $data);
        $this->assertArrayHasKey('php_version', $data);
    }
}
