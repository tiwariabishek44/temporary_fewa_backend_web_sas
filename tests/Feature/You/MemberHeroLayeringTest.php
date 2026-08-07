<?php

namespace Tests\Feature\You;

use App\Models\Domain;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * REGRESSION GUARD — the member hero's avatar must paint ABOVE the cover banner.
 *
 * The hero (components/public/member-hero.blade.php, shared by /dashboard/profile
 * and /you) deliberately pulls the circular avatar UP with a negative margin so it
 * straddles the bottom edge of the cover, Facebook-style. That overlap is the whole
 * design — and it is also the trap:
 *
 *   - the cover is `position: relative` (it anchors the absolutely-positioned
 *     "Edit cover & photo" pill), which makes it a POSITIONED element, and
 *   - the avatar was a plain STATIC flex item.
 *
 * Per the CSS painting order (CSS 2.1 Appendix E), positioned elements with
 * `z-index: auto` paint in step 8, while in-flow flex items paint as inline-blocks
 * in step 7. So the cover painted OVER the avatar's overlap band no matter what the
 * DOM order was, and members saw their profile picture sliced in half by the banner.
 * DOM order does not save you here; only positioning does.
 *
 * The fix gives the avatar wrapper `relative z-10`, lifting it to step 9 (positioned,
 * positive z-index). This test pins that: on BOTH hero hosts, and with AND without a
 * cover photo, the element that carries the negative margin must also carry a
 * position and a positive z-index. A z-index that only works when a banner happens to
 * exist would be half a fix — the default gradient is just as opaque.
 *
 * This has to be an HTTP test: Livewire::test() renders only the component fragment.
 */
class MemberHeroLayeringTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    private string $host = 'member-hero-test.example';

    /**
     * The page that mounts the hero. There used to be two (/dashboard/profile and
     * /you); the profile was folded INTO /you, so the hub is now the only host and
     * /dashboard/profile merely redirects here.
     */
    private const HERO_HOSTS = [
        'you hub' => '/you',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);

        $this->tenant = $this->createTestTenant('ncda');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => $this->host,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    /**
     * @param  string|null  $bannerPath  A public banner path, or null for the
     *                                   "no cover uploaded" gradient fallback.
     */
    private function member(?string $bannerPath = null): User
    {
        return $this->tenant->run(function () use ($bannerPath): User {
            $user = User::factory()->create([
                'is_member' => true,
                'profile_banner_path' => $bannerPath,
            ]);
            Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

            return $user->fresh();
        });
    }

    private function visit(string $path, User $user): TestResponse
    {
        return $this->actingAs($user, 'web')->get("http://{$this->host}{$path}");
    }

    /**
     * Pull the class list off the <div> that directly wraps the avatar circle.
     * The avatar <span> is identified by the ring it carries
     * ("rounded-full border-4 border-white"), which no other element on the page has.
     */
    private function avatarWrapperClasses(string $html, string $context): string
    {
        $matched = preg_match(
            '/<div class="([^"]*)"[^>]*>\s*<span class="[^"]*rounded-full border-4 border-white/s',
            $html,
            $m
        );

        $this->assertSame(
            1,
            $matched,
            "[{$context}] Could not find the avatar wrapper in the hero. The hero markup changed — "
            .'re-point this guard at the element that carries the avatar\'s negative margin.'
        );

        return $m[1];
    }

    /**
     * The wrapper that lifts the avatar over the cover must be POSITIONED with a
     * POSITIVE z-index — otherwise the (relative) cover paints on top of it.
     */
    private function assertAvatarPaintsAboveCover(string $classes, string $context): void
    {
        $this->assertStringContainsString(
            '-mt-12',
            $classes,
            "[{$context}] The avatar no longer overlaps the cover — this guard is about that overlap."
        );

        $this->assertStringContainsString(
            'relative',
            $classes,
            "[{$context}] The avatar wrapper is not positioned, so the `relative` cover paints OVER it "
            .'(CSS 2.1 Appendix E: positioned elements paint after in-flow content). '
            ."Got class=\"{$classes}\"."
        );

        $this->assertSame(
            1,
            preg_match('/\bz-(\d+)\b/', $classes, $z),
            "[{$context}] The avatar wrapper carries no z-index. `position: relative` alone still ties with "
            ."the cover and loses on DOM order. Got class=\"{$classes}\"."
        );

        $this->assertGreaterThan(
            0,
            (int) $z[1],
            "[{$context}] The avatar's z-index must be positive to paint above the cover. Got z-{$z[1]}."
        );
    }

    public function test_avatar_is_layered_above_the_cover_photo_on_both_hero_pages(): void
    {
        $user = $this->member('cover.jpg');

        foreach (self::HERO_HOSTS as $context => $path) {
            $html = $this->visit($path, $user)->assertOk()->getContent();

            // Sanity: this member really does render a cover PHOTO, so the assertion
            // below is about an opaque image sitting over the avatar.
            $this->assertStringContainsString(
                __('profile.hero.cover_alt'),
                $html,
                "[{$context}] Expected the cover photo to render for a member with a banner."
            );

            $this->assertAvatarPaintsAboveCover($this->avatarWrapperClasses($html, $context), $context);
        }
    }

    /**
     * The no-cover fallback is NOT a free pass: the default cover is a gradient that
     * is just as opaque as a photo, and it lives in the same `relative` box. A fix
     * that only holds when a banner exists would still hide half the avatar for every
     * member who never uploaded one.
     */
    public function test_avatar_is_layered_above_the_default_cover_when_no_banner_is_uploaded(): void
    {
        $user = $this->member(null);

        foreach (self::HERO_HOSTS as $context => $path) {
            $html = $this->visit($path, $user)->assertOk()->getContent();

            // Sanity: no cover photo — this is genuinely the gradient fallback.
            $this->assertStringNotContainsString(
                __('profile.hero.cover_alt'),
                $html,
                "[{$context}] Expected the gradient fallback, but a cover photo rendered."
            );

            $this->assertAvatarPaintsAboveCover($this->avatarWrapperClasses($html, $context), $context);
        }
    }

    /**
     * The "Edit cover & photo" pill is absolutely positioned INSIDE the cover. Raising
     * the avatar must not strand it: it still has to sit on top of the cover art.
     */
    /**
     * The cover's edit control is absolutely positioned INSIDE the cover. Raising
     * the avatar must not strand it: it still has to sit on top of the cover art.
     *
     * It used to be an <a> pill linking down to the old profile form. It is now the
     * cover's OWN <x-image-cropper> (data-hero-edit-cover), which saves the cover on
     * its own — but it occupies the same slot and the same layering question applies.
     */
    public function test_edit_cover_control_still_renders_inside_the_cover(): void
    {
        $user = $this->member('cover.jpg');

        $html = $this->visit('/you', $user)->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<div class="absolute[^"]*"[^>]*data-hero-edit-cover/',
            $html,
            'The cover editor is no longer absolutely positioned inside the cover.'
        );
        $this->assertStringContainsString(e(__('profile.hero.edit_cover')), $html);
    }
}
