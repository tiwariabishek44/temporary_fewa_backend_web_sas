<?php

namespace Tests\Unit\Support\Modules;

use App\Support\Modules\Module;
use PHPUnit\Framework\TestCase;

class ModuleOnlyTenantsTest extends TestCase
{
    public function test_only_tenants_defaults_to_empty_array(): void
    {
        $m = Module::fromArray('x', ['name' => 'X']);
        $this->assertSame([], $m->onlyTenants);
    }

    public function test_only_tenants_parsed_from_manifest(): void
    {
        $m = Module::fromArray('x', ['name' => 'X', 'only_tenants' => ['ncda']]);
        $this->assertSame(['ncda'], $m->onlyTenants);
    }
}
