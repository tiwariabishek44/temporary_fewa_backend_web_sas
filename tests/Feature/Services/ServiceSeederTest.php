<?php

namespace Tests\Feature\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use App\Services\Services\ServiceSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ServiceSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_defaults_samples_and_examples(): void
    {
        (new ServiceSeeder())->seed();

        $this->assertSame(9, ServiceFieldDefinition::count());
        $this->assertDatabaseHas('service_field_definitions', ['key' => 'title_en', 'required' => true, 'is_default' => true]);
        $this->assertDatabaseHas('service_field_definitions', ['key' => 'branches', 'type' => 'text']);
        $this->assertSame(3, ServiceCategory::count());
        $this->assertSame(3, Service::where('is_example', true)->count());
    }

    public function test_seed_is_first_install_guarded_and_does_not_resurrect_deletions(): void
    {
        (new ServiceSeeder())->seed();
        ServiceFieldDefinition::where('key', 'branches')->delete(); // tenant deletes a default
        Service::where('is_example', true)->delete();               // tenant deletes examples

        (new ServiceSeeder())->seed(); // re-run (e.g. module re-toggled)

        $this->assertSame(8, ServiceFieldDefinition::count());      // NOT resurrected
        $this->assertSame(0, Service::where('is_example', true)->count()); // NOT re-created
    }
}
