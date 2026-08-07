<?php

namespace Tests\Feature\Web;

use App\Models\BoardMember;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicMembersPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_members_page_renders_localized_content(): void
    {
        $board = BoardMember::factory()->create([
            'full_name_en' => 'Kiran Rana',
            'full_name_ne' => 'किरण राणा',
            'role_title_en' => 'Chairperson',
            'role_title_ne' => 'अध्यक्ष',
            'publish_status' => 'published',
            'published_at' => now(),
            'order_index' => 1,
        ]);

        $type = MembershipType::factory()->create([
            'name_en' => 'Retail',
            'name_ne' => 'खुद्रा',
            'order_index' => 1,
        ]);

        Member::factory()
            ->for($type)
            ->for(User::factory()->state([
                'name' => 'Shanti Stores',
                'is_member' => true,
            ]))
            ->create();

        Cache::flush();

        $this->withCookie('fewaoms_locale', 'ne')
            ->get('/members')
            ->assertOk()
            ->assertSee('किरण राणा', false)
            ->assertSee('अध्यक्ष', false)
            ->assertSee('खुद्रा', false)
            ->assertSee('नाम', false);
    }
}
