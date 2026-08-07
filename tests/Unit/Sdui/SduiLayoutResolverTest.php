<?php

namespace Tests\Unit\Sdui;

use App\Models\Sector;
use App\Models\Tenant;
use App\Services\Sdui\SduiLayoutResolver;
use Tests\TestCase;

class SduiLayoutResolverTest extends TestCase
{
    public function test_precedence_platform_settings_over_sector(): void
    {
        $resolver = new SduiLayoutResolver;

        $explicit = new Tenant(['platform_settings' => ['sdui' => ['layout_key' => 'healthcare']]]);
        $this->assertSame('healthcare', $resolver->resolveKey($explicit));

        $sector = new Sector(['default_layout_key' => 'cooperative']);
        $bySector = new Tenant(['platform_settings' => []]);
        $bySector->setRelation('sector', $sector);
        $this->assertSame('cooperative', $resolver->resolveKey($bySector));
    }

    public function test_an_unassigned_tenant_resolves_to_null_not_a_phantom_layout(): void
    {
        // It used to return 'generic', which no seeder ever created. The caller
        // then looked up a layout that could not be found and returned
        // 404 sdui_layout_not_found — a dead app, not an empty screen.
        $resolver = new SduiLayoutResolver;

        $bare = new Tenant(['platform_settings' => []]);
        $bare->setRelation('sector', null);
        $this->assertNull($resolver->resolveKey($bare));

        $this->assertNull($resolver->resolveKey(null));
    }
}
