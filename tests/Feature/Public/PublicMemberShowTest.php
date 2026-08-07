<?php

namespace Tests\Feature\Public;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PublicMemberShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant web routes are wrapped in tenancy middleware that 404s when
        // the request host is a central domain (localhost in tests). The
        // codebase convention for tenant-route feature tests is to disable
        // those guards — see Tests\Feature\Admin\AdminCreateRoutesTest.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    private function publicMember(array $userAttrs = []): Member
    {
        $type = MembershipType::factory()->create(['is_active' => true, 'code_numeric' => '77']);
        $user = User::factory()->create(array_merge(['is_active' => true], $userAttrs));

        return Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => true,
            'member_code' => 'OMS260001',
        ]);
    }

    public function test_public_member_page_renders(): void
    {
        $member = $this->publicMember(['name' => 'Asha Sharma']);

        $this->get(route('public.members.show', $member->id))
            ->assertOk()
            ->assertSee('Asha Sharma', false)
            ->assertSee('OMS260001', false);
    }

    public function test_member_page_hides_pii(): void
    {
        $member = $this->publicMember([
            'name' => 'Asha Sharma',
            'email' => 'asha.secret@example.com',
            'phone' => '9800000001',
        ]);

        $this->get(route('public.members.show', $member->id))
            ->assertOk()
            ->assertDontSee('asha.secret@example.com', false)
            ->assertDontSee('9800000001', false);
    }

    public function test_inactive_member_returns_404(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        $user = User::factory()->create(['is_active' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => false,
        ]);

        $this->get(route('public.members.show', $member->id))->assertNotFound();
    }

    public function test_members_list_links_to_member_page(): void
    {
        $member = $this->publicMember(['name' => 'Asha Sharma']);

        $this->get(route('public.members'))
            ->assertOk()
            ->assertSee(route('public.members.show', $member->id), false);
    }

    public function test_member_page_has_breadcrumb_and_seo(): void
    {
        $member = $this->publicMember(['name' => 'Asha Sharma']);

        $response = $this->get(route('public.members.show', $member->id));

        $response->assertOk()
            ->assertSee(__('members.public.breadcrumb_members'), false);

        $this->assertMatchesRegularExpression(
            '/<meta name="description" content="[^"]*Asha Sharma[^"]*"/',
            $response->getContent(),
        );
    }

    public function test_member_page_emits_person_json_ld(): void
    {
        $member = $this->publicMember(['name' => 'Asha Sharma']);

        $this->get(route('public.members.show', $member->id))
            ->assertOk()
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"Person"', false);
    }
}
