<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Company;
use App\Services\Medicines\CompanyService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CompanyServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_generates_unique_slug(): void
    {
        $svc = app(CompanyService::class);

        $a = $svc->create(['name' => 'Cipla Ltd', 'country' => 'IN', 'is_active' => true]);
        $b = $svc->create(['name' => 'Cipla Ltd', 'country' => 'IN', 'is_active' => true]);

        $this->assertNotSame($a->slug, $b->slug);
        $this->assertStringStartsWith('cipla-ltd', $a->slug);
    }

    public function test_update_rewrites_slug_when_name_changes(): void
    {
        $svc = app(CompanyService::class);
        $c = $svc->create(['name' => 'Alpha', 'country' => 'NP', 'is_active' => true]);

        $svc->update($c, ['name' => 'Beta']);

        $this->assertSame('beta', $c->fresh()->slug);
    }

    public function test_delete_soft_deletes(): void
    {
        $svc = app(CompanyService::class);
        $c = $svc->create(['name' => 'Gamma', 'country' => null, 'is_active' => true]);

        $svc->delete($c);

        $this->assertSoftDeleted($c);
    }
}
