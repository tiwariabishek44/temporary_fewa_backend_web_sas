<?php

namespace Tests\Feature\Public;

use App\Models\BoardMember;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MobileNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function seedDirectoryData(): void
    {
        $type = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
            'name_ne' => 'नियमित',
        ]);

        $user = User::factory()->create([
            'name' => 'John Member',
            'is_member' => true,
        ]);

        Member::factory()
            ->for($user)
            ->for($type)
            ->create([
                'is_active' => true,
            ]);

        BoardMember::factory()->create([
            'full_name_en' => 'Jane Board',
            'full_name_ne' => 'जेन बोर्ड',
            'role_title_en' => 'Chairperson',
            'role_title_ne' => 'अध्यक्ष',
            'publish_status' => 'published',
            'published_at' => now(),
            'is_active' => true,
        ]);
    }

    public function test_members_page_contains_mobile_nav_markup(): void
    {
        $this->seedDirectoryData();

        $response = $this->get(route('public.members'));

        $response->assertOk();
        $response->assertSee('mobile-bottom-nav', false);
        $response->assertSee('mobile-bottom-nav__item', false);
        $response->assertSee('mobile-bottom-nav__spacer', false);
    }

    public function test_members_page_renders_nepali_translations_in_nav_and_table(): void
    {
        $this->seedDirectoryData();

        $response = $this->withCookie('fewaoms_locale', 'ne')->get(route('public.members'));

        $response->assertOk();
        $response->assertSeeText('सञ्चालक समिति र सदस्य सूची');
        $response->assertSeeText('सदस्यता प्रकार अनुसार');
        $response->assertSeeText('गृह');
        $response->assertSeeText('समाचार');
        $response->assertSeeText('नाम');
    }
}
