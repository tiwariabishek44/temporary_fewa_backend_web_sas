<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AdrReport;
use App\Models\AppSetting;
use App\Models\Member;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ListReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    public function test_lists_only_callers_own_reports(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $mine = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $other = Member::factory()->create(['is_active' => true]);

        AdrReport::factory()->count(2)->create(['member_id' => $mine->id]);
        AdrReport::factory()->count(3)->create(['member_id' => $other->id]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/reports')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_status_filter_works(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        AdrReport::factory()->create(['member_id' => $member->id, 'status' => 'submitted']);
        AdrReport::factory()->reviewed()->create(['member_id' => $member->id]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/reports?status=reviewed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'reviewed');
    }

    public function test_cursor_pagination_returns_meta(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        AdrReport::factory()->count(5)->create(['member_id' => $member->id]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/reports?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['meta' => ['next_cursor', 'prev_cursor', 'per_page']]);
    }
}
