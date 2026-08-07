<?php

namespace Tests\Feature\Api\V1\Training;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingApiTest extends TestCase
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
            ['key' => 'modules.training'],
            ['value_bool' => true]
        );
    }

    public function test_categories_endpoint_lists_active_categories(): void
    {
        TrainingCategory::factory()->create(['name_en' => 'Active', 'is_active' => true]);
        TrainingCategory::factory()->create(['name_en' => 'Hidden', 'is_active' => false]);

        $this->getJson('/api/v1/training/categories')
            ->assertOk()
            ->assertJsonPath('data.items.0.name', 'Active')
            ->assertJsonCount(1, 'data.items');
    }

    public function test_anonymous_sees_only_public_trainings(): void
    {
        Training::factory()->public()->create(['title_en' => 'Public Talk']);
        Training::factory()->registered()->create(['title_en' => 'Registered Only']);
        Training::factory()->create(['title_en' => 'Member Only', 'access_tier' => Training::TIER_MEMBER]);

        $response = $this->getJson('/api/v1/training')->assertOk();

        $titles = collect($response->json('data.items'))->pluck('title_en')->all();
        $this->assertSame(['Public Talk'], $titles);
    }

    public function test_logged_in_non_member_sees_public_and_registered(): void
    {
        Training::factory()->public()->create(['title_en' => 'Pub']);
        Training::factory()->registered()->create(['title_en' => 'Reg']);
        Training::factory()->create(['title_en' => 'Mem', 'access_tier' => Training::TIER_MEMBER]);

        Sanctum::actingAs(User::factory()->create());

        $titles = collect($this->getJson('/api/v1/training')->json('data.items'))
            ->pluck('title_en')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['Pub', 'Reg'], $titles);
    }

    public function test_member_sees_all_published_tiers(): void
    {
        Training::factory()->public()->create(['title_en' => 'Pub']);
        Training::factory()->registered()->create(['title_en' => 'Reg']);
        Training::factory()->create(['title_en' => 'Mem', 'access_tier' => Training::TIER_MEMBER]);

        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user->fresh());

        $titles = collect($this->getJson('/api/v1/training')->json('data.items'))
            ->pluck('title_en')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['Mem', 'Pub', 'Reg'], $titles);
    }

    public function test_show_endpoint_returns_materials_in_order(): void
    {
        $training = Training::factory()->public()->create(['slug' => 'demo-101']);
        $training->materials()->create([
            'type' => 'link', 'label_en' => 'B', 'url' => 'https://b', 'order_index' => 2,
        ]);
        $training->materials()->create([
            'type' => 'link', 'label_en' => 'A', 'url' => 'https://a', 'order_index' => 1,
        ]);

        $response = $this->getJson('/api/v1/training/demo-101')->assertOk();

        $labels = collect($response->json('data.materials'))->pluck('label_en')->all();
        $this->assertSame(['A', 'B'], $labels);
    }

    public function test_show_blocks_unauthorized_tier(): void
    {
        Training::factory()->registered()->create(['slug' => 'reg-only']);

        $this->getJson('/api/v1/training/reg-only')->assertForbidden();
    }
}
