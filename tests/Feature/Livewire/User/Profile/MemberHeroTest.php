<?php

namespace Tests\Feature\Livewire\User\Profile;

use App\Livewire\User\Profile\MemberHero;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The Facebook-style "you-page" hero header (mobile-first member profile screen).
 * It must render, for the signed-in member:
 *   - the cover banner area + the overlapping circular avatar,
 *   - the member's name, member_code and membership-type label,
 *   - a VERIFIED badge ONLY when the user is a member AND the member row is
 *     active; otherwise a "pending / under review" chip.
 *
 * These cases all exercise the hero's DISPLAY mode (the default, `editable`
 * false) — identity, badges, localisation. The hero also owns the avatar/cover
 * uploads now that the profile lives on /you (they moved off
 * App\Livewire\User\Profile\Form, which no longer touches images at all); that
 * editable mode, and the fact that the two images save independently of each
 * other, is covered by Tests\Feature\You\YouProfilePhotoTest.
 */
class MemberHeroTest extends TestCase
{
    use RefreshDatabase;

    private function makeType(string $en = 'Lifetime', string $ne = 'आजीवन'): MembershipType
    {
        return MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => $en,
            'name_ne' => $ne,
            'is_active' => true,
        ]);
    }

    public function test_verified_member_hero_shows_name_code_type_and_verified_badge(): void
    {
        $user = User::factory()->create([
            'name' => 'Sita Sharma',
            'is_member' => true,
        ]);
        $type = $this->makeType('Lifetime', 'आजीवन');
        Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'member_code' => 'LAK000042',
            'is_active' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(MemberHero::class)
            ->assertOk()
            ->assertSee('Sita Sharma')
            ->assertSee('LAK000042')
            ->assertSee('Lifetime')
            // Verified badge (localized) present; the pending chip is absent.
            ->assertSee(__('profile.hero.verified'))
            ->assertDontSee(__('profile.hero.pending'));
    }

    public function test_non_member_user_shows_pending_chip_not_verified_badge(): void
    {
        // Registered user with no Member row at all.
        $user = User::factory()->create([
            'name' => 'Ram Bahadur',
            'is_member' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(MemberHero::class)
            ->assertOk()
            ->assertSee('Ram Bahadur')
            ->assertSee(__('profile.hero.pending'))
            ->assertDontSee(__('profile.hero.verified'));
    }

    public function test_inactive_member_is_not_verified(): void
    {
        // is_member flag set but the Member row is inactive — must NOT verify.
        $user = User::factory()->create([
            'name' => 'Hari Thapa',
            'is_member' => true,
        ]);
        $type = $this->makeType();
        Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'member_code' => 'LAK000099',
            'is_active' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(MemberHero::class)
            ->assertOk()
            ->assertSee(__('profile.hero.pending'))
            ->assertDontSee(__('profile.hero.verified'));
    }

    public function test_membership_type_label_localized_under_ne_locale(): void
    {
        app()->setLocale('ne');

        $user = User::factory()->create(['name' => 'Gita', 'is_member' => true]);
        $type = $this->makeType('Lifetime', 'आजीवन');
        Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'member_code' => 'LAK000001',
            'is_active' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(MemberHero::class)
            ->assertOk()
            ->assertSee('आजीवन')                 // Nepali type label
            ->assertSee(__('profile.hero.verified')); // verified, ne string
    }

    public function test_empty_no_member_state_renders_gracefully(): void
    {
        // Brand-new registered user: no member, no code, no type. The hero must
        // still render (name + pending chip) without throwing on null member.
        $user = User::factory()->create(['name' => 'New User', 'is_member' => false]);

        $this->actingAs($user);

        Livewire::test(MemberHero::class)
            ->assertOk()
            ->assertSee('New User')
            ->assertSee(__('profile.hero.pending'));
    }

    /**
     * The profile/index blade references the component by its Livewire tag alias
     * (`<livewire:user.profile.member-hero />`). Resolving by that alias proves
     * auto-discovery wires the tag the blade uses.
     */
    public function test_component_resolves_by_its_blade_tag_alias(): void
    {
        $user = User::factory()->create(['name' => 'Alias User', 'is_member' => false]);
        $this->actingAs($user);

        Livewire::test('user.profile.member-hero')
            ->assertOk()
            ->assertSee('Alias User');
    }
}
