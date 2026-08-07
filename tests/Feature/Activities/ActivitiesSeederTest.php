<?php

namespace Tests\Feature\Activities;

use App\Models\Activity;
use Database\Seeders\ActivitiesSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ActivitiesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_examples_once_and_is_idempotent(): void
    {
        (new ActivitiesSeeder)->run();
        $first = Activity::count();
        $this->assertGreaterThan(0, $first);
        $this->assertTrue(Activity::where('is_example', true)->exists());

        (new ActivitiesSeeder)->run(); // re-run
        $this->assertSame($first, Activity::count()); // no duplicates
    }
}
