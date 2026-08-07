<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Services\Superadmin\ApiTester\RouteIntrospector;
use Illuminate\Routing\Route as RouteObject;
use Tests\TestCase;

class RouteIntrospectorTest extends TestCase
{
    public function test_extracts_method_uri_tag_and_path_params(): void
    {
        $route = new RouteObject(
            ['GET'],
            'api/v1/members/{member}',
            [\Tests\Feature\Superadmin\Apis\Stubs\FakeMembersController::class, 'show']
        );
        $route->name('tenant-api.members.show');
        $route->middleware(['api', 'auth:sanctum']);

        $row = (new RouteIntrospector())->describe($route);

        $this->assertSame('GET', $row['method']);
        $this->assertSame('api/v1/members/{member}', $row['uri']);
        $this->assertSame('Members', $row['tag']);
        $this->assertTrue($row['auth_required']);
        $this->assertSame([['name' => 'member', 'type' => 'string']], $row['path_params']);
        $this->assertSame('tenant-api.members.show', $row['route_name']);
        $this->assertContains('auth:sanctum', $row['middleware']);
    }

    public function test_introspects_form_request_rules(): void
    {
        $route = new RouteObject(
            ['POST'],
            'api/v1/members',
            [\Tests\Feature\Superadmin\Apis\Stubs\FakeMembersController::class, 'store']
        );
        $route->middleware(['api', 'auth:sanctum']);

        $row = (new RouteIntrospector())->describe($route);

        $this->assertIsArray($row['request_rules']);
        $this->assertArrayHasKey('name', $row['request_rules']);
        $this->assertContains('required', $row['request_rules']['name']);
    }
}
