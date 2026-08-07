<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_can_be_created_and_soft_deleted(): void
    {
        $c = Company::query()->create([
            'name'      => 'Cipla Ltd',
            'slug'      => 'cipla-ltd',
            'country'   => 'IN',
            'is_active' => true,
        ]);

        $this->assertSame('Cipla Ltd', $c->fresh()->name);
        $this->assertTrue($c->fresh()->is_active);

        $c->delete();

        $this->assertSoftDeleted($c);
    }

    public function test_slug_is_unique(): void
    {
        Company::query()->create(['name' => 'A', 'slug' => 'dup', 'country' => 'NP']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        Company::query()->create(['name' => 'B', 'slug' => 'dup', 'country' => 'NP']);
    }
}
