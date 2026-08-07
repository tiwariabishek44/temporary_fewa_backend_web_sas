<?php

namespace Tests\Feature\Seeders;

use App\Models\BoardMember;
use App\Models\Member;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_development_data_in_testing(): void
    {
        $this->seed();

        $this->assertDatabaseHas('membership_types', ['code_numeric' => '11']);

        $boardMember = BoardMember::query()->first();
        $this->assertNotNull($boardMember);
        $this->assertSame('placeholders/samle-profile-picture.jpeg', $boardMember->photo_path);

        $member = Member::query()->with('latestMembershipRequest')->first();
        $this->assertNotNull($member);
        $this->assertNotNull($member->account_source);
        $this->assertNotNull($member->latestMembershipRequest);

        $this->assertDatabaseHas('media_albums', ['title_en' => 'Annual General Meeting 2081']);
    }
}
