<?php

namespace Tests\Feature\You;

use App\Livewire\User\Profile\MemberHero as HeroEditor;
use App\Models\Domain;
use App\Models\File;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * REGRESSION GUARD — an uploaded profile photo must actually appear on /you.
 *
 * The reported symptom ("uploaded profile picture is not seen at the You page")
 * was NEVER a /you-vs-/dashboard/profile difference: both mount the same
 * <x-public.member-hero>, and for a MEMBER both have always rendered the photo.
 * The break was on the NON-MEMBER path — a signed-in user whose membership is
 * still under review — and it had two halves, either of which alone is enough to
 * leave the avatar blank:
 *
 *   1. WRITE. App\Livewire\User\Profile\Form::save() wrapped the whole photo
 *      block in `if ($member)`, so a user with no member row had their upload
 *      SILENTLY DISCARDED — no files row, no column set — while still being told
 *      "Profile updated successfully." The banner, handled a few lines earlier,
 *      is written to the User row unconditionally: banner saved, photo did not.
 *
 *   2. READ. Even once stored on the user, the photo 403'd.
 *      PrivateFileDownloadController's `profile/photos/` branch (the WEB upload
 *      prefix) resolved the owner ONLY via Member::where('profile_photo_file_id'),
 *      so a non-member's own file authorized as nobody. The `uploads/` branch (the
 *      MOBILE upload prefix) has had a User fallback since 2026_05_27 — which is
 *      why the same photo worked from the app and not from the website.
 *
 * These must be HTTP tests: Livewire::test() renders only the component fragment
 * and never runs route middleware, so it can never prove the shell painted an
 * <img>, nor that the bytes behind that <img> are actually served.
 */
class YouProfilePhotoTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    private string $host = 'you-photo-test.example';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);

        $this->tenant = $this->createTestTenant('youphoto');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => $this->host,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    /**
     * A private profile-photo File on the WEB upload prefix, with real bytes on
     * the faked disk so the download controller's exists() check passes.
     */
    private function photoFile(User $user): File
    {
        $path = 'profile/photos/'.Str::uuid().'.jpg';
        Storage::disk('private')->put($path, 'FAKE-JPEG-BYTES');

        return File::factory()->create([
            'disk' => 'private',
            'path' => $path,
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $user->id,
        ]);
    }

    /** An approved member whose photo hangs off members.profile_photo_file_id. */
    private function memberWithPhoto(): array
    {
        return $this->tenant->run(function (): array {
            $user = User::factory()->create(['is_member' => true]);
            $file = $this->photoFile($user);

            Member::factory()->create([
                'user_id' => $user->id,
                'is_active' => true,
                'profile_photo_file_id' => $file->id,
                'profile_photo_path' => null,
            ]);

            return [$user->fresh(), $file];
        });
    }

    /** An applicant — no member row — whose photo hangs off users.profile_photo_file_id. */
    private function nonMemberWithPhoto(): array
    {
        return $this->tenant->run(function (): array {
            $user = User::factory()->create(['is_member' => false]);
            $file = $this->photoFile($user);
            $user->forceFill(['profile_photo_file_id' => $file->id])->save();

            return [$user->fresh(), $file];
        });
    }

    // ---------------------------------------------------------------- READ ---

    public function test_you_page_renders_an_approved_members_uploaded_photo(): void
    {
        Storage::fake('private');
        [$user, $file] = $this->memberWithPhoto();

        $html = $this->actingAs($user, 'web')
            ->get("http://{$this->host}/you")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            e($file->path),
            $html,
            'The /you hero did not render the member\'s uploaded photo.'
        );
    }

    /**
     * THE REPORTED BUG. An applicant whose membership is still under review has
     * their avatar on the User row. Before the fix the hero DID emit the <img>
     * (MemberHero already falls back to the User columns) — but the signed URL
     * behind it 403'd, so every member in this state saw a blank circle.
     */
    public function test_you_page_renders_a_non_members_uploaded_photo_and_serves_its_bytes(): void
    {
        Storage::fake('private');
        [$user, $file] = $this->nonMemberWithPhoto();

        $html = $this->actingAs($user, 'web')
            ->get("http://{$this->host}/you")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            e($file->path),
            $html,
            'The /you hero did not render the uploaded photo of a user without a member row.'
        );

        // The <img> is worthless if its src 403s. Fetch the real signed URL.
        $signedUrl = $this->tenant->run(fn () => User::find($user->id)->profilePhotoUrl());

        $this->actingAs($user, 'web')
            ->get($signedUrl)
            ->assertOk();
    }

    /** The signed URL for an approved member must keep serving bytes too. */
    public function test_member_signed_photo_url_serves_bytes(): void
    {
        Storage::fake('private');
        [$user] = $this->memberWithPhoto();

        $signedUrl = $this->tenant->run(fn () => User::find($user->id)->member->profilePhotoUrl());

        $this->actingAs($user, 'web')
            ->get($signedUrl)
            ->assertOk();
    }

    /**
     * NEGATIVE CONTROL — the fix must not widen the gate. A DIFFERENT signed-in
     * member may not read someone else's profile photo.
     */
    public function test_another_member_cannot_read_someone_elses_photo(): void
    {
        Storage::fake('private');
        [$owner] = $this->memberWithPhoto();
        [$intruder] = $this->memberWithPhoto();

        $signedUrl = $this->tenant->run(fn () => User::find($owner->id)->member->profilePhotoUrl());

        $this->actingAs($intruder, 'web')
            ->get($signedUrl)
            ->assertForbidden();
    }

    /**
     * LEGACY ROWS — photos uploaded before owner_user_id existed have a null owner.
     *
     * The mechanism changed for security: ownership no longer resolves through the
     * attacker-writable members/users claim columns (that was a confirmed IDOR —
     * see PrivateFileDownloadTest's photo squat tests). It resolves ONLY from
     * files.owner_user_id, which the deploy backfill (2026_07_14_100000) stamps
     * onto every single-claimant legacy photo BEFORE this code serves traffic. So
     * a legacy sole-claimant photo keeps working — via the backfilled owner, not a
     * live claim. This test runs the backfill and asserts the owner still reads it.
     */
    public function test_legacy_sole_claimant_photo_resolves_via_the_backfilled_owner(): void
    {
        Storage::fake('private');

        [$user, $file] = $this->tenant->run(function (): array {
            $user = User::factory()->create(['is_member' => true]);
            $file = $this->photoFile($user);
            $file->forceFill(['owner_user_id' => null])->save(); // pre-backfill row

            Member::factory()->create([
                'user_id' => $user->id,
                'is_active' => true,
                'profile_photo_file_id' => $file->id,
                'profile_photo_path' => null,
            ]);

            return [$user->fresh(), $file];
        });

        // Before the backfill, the null-owner photo fails closed (no claim fallback).
        $signedUrl = $this->tenant->run(fn () => User::find($user->id)->member->profilePhotoUrl());
        $this->actingAs($user, 'web')->get($signedUrl)->assertForbidden();

        // The deploy backfill stamps the sole claimant as the genuine owner...
        $this->tenant->run(function (): void {
            $migration = require database_path(
                'migrations/tenant/2026_07_14_100000_backfill_owner_user_id_on_profile_photo_files.php'
            );
            $migration->up();
        });

        // ...and now the rightful owner reads their own photo again.
        $this->assertSame($user->id, (int) $file->fresh()->owner_user_id);
        $freshUrl = $this->tenant->run(fn () => User::find($user->id)->member->profilePhotoUrl());
        $this->actingAs($user, 'web')->get($freshUrl)->assertOk();
    }

    public function test_you_page_shows_initials_placeholder_when_no_photo(): void
    {
        $user = $this->tenant->run(function (): User {
            $user = User::factory()->create(['is_member' => true, 'name' => 'Nabin Shrestha']);
            Member::factory()->create([
                'user_id' => $user->id,
                'is_active' => true,
                'profile_photo_file_id' => null,
                'profile_photo_path' => null,
            ]);

            return $user->fresh();
        });

        $this->actingAs($user, 'web')
            ->get("http://{$this->host}/you")
            ->assertOk()
            ->assertSee('NS')                   // initials fallback
            ->assertDontSee('profile/photos/'); // and no broken <img>
    }

    // --------------------------------------------------------------- WRITE ---
    //
    // The avatar/banner writer is App\Livewire\User\Profile\MemberHero — the hero at
    // the TOP of /you. Each image is its own Livewire property and persists in its own
    // updated<Property> hook, so neither needs a form submit and neither can clobber
    // the other. (It used to be Profile\Form::save(), where both sat at the BOTTOM
    // behind one shared "Save changes".)

    /**
     * The write half of the reported bug. An applicant uploading a photo must
     * actually get a file and a column — this silently no-op'd before, while still
     * reporting success.
     */
    public function test_hero_persists_a_photo_for_a_user_with_no_member_row(): void
    {
        Storage::fake('private');

        $user = $this->tenant->run(fn () => User::factory()->create(['is_member' => false]));

        $this->tenant->run(function () use ($user): void {
            Livewire::actingAs($user)
                ->test(HeroEditor::class, ['editable' => true])
                ->set('avatarUpload', UploadedFile::fake()->image('me.jpg', 400, 400))
                ->assertHasNoErrors();

            $fresh = User::find($user->id);

            $this->assertNotNull(
                $fresh->profile_photo_file_id,
                'The hero dropped the upload for a user with no member row.'
            );

            $file = File::find($fresh->profile_photo_file_id);
            $this->assertSame('profile_photo', $file->collection);
            $this->assertSame('private', $file->scope);
            $this->assertSame(
                $user->id,
                (int) $file->owner_user_id,
                'The uploaded photo must be stamped with its owner, or files.private will 403 it.'
            );
        });
    }

    /** The member path must keep writing to the MEMBER row, not the user row. */
    public function test_hero_persists_a_photo_onto_the_member_row(): void
    {
        Storage::fake('private');

        $user = $this->tenant->run(function (): User {
            $user = User::factory()->create(['is_member' => true]);
            Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

            return $user->fresh();
        });

        $this->tenant->run(function () use ($user): void {
            Livewire::actingAs($user)
                ->test(HeroEditor::class, ['editable' => true])
                ->set('avatarUpload', UploadedFile::fake()->image('me.jpg', 400, 400))
                ->assertHasNoErrors();

            $member = Member::where('user_id', $user->id)->first();

            $this->assertNotNull($member->profile_photo_file_id);
            $this->assertNull(
                User::find($user->id)->profile_photo_file_id,
                'A member\'s photo belongs on the member row — the ID card and directory read it there.'
            );
        });
    }

    /**
     * TASK C, the whole point of moving the two images out of the form: each is
     * independently editable. Setting the banner must NOT require, touch or clear
     * the avatar, and vice versa. Under the old single-submit form, saving either
     * one re-wrote both.
     */
    public function test_avatar_and_banner_are_updated_independently(): void
    {
        Storage::fake('private');

        $user = $this->tenant->run(function (): User {
            $user = User::factory()->create(['is_member' => true]);
            Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

            return $user->fresh();
        });

        $this->tenant->run(function () use ($user): void {
            // 1. Avatar alone. The banner must still be unset.
            Livewire::actingAs($user)
                ->test(HeroEditor::class, ['editable' => true])
                ->set('avatarUpload', UploadedFile::fake()->image('me.jpg', 400, 400))
                ->assertHasNoErrors();

            $avatarId = Member::where('user_id', $user->id)->value('profile_photo_file_id');

            $this->assertNotNull($avatarId, 'The avatar did not save on its own.');
            $this->assertNull(
                User::find($user->id)->profile_banner_file_id,
                'Saving the avatar must not invent a banner.'
            );

            // 2. Banner alone, in a SEPARATE component instance (i.e. a fresh page
            //    load that never touched the avatar). The avatar must survive
            //    byte-for-byte — this is the clobber the old shared submit caused.
            Livewire::actingAs($user)
                ->test(HeroEditor::class, ['editable' => true])
                ->set('bannerUpload', UploadedFile::fake()->image('cover.jpg', 1600, 900))
                ->assertHasNoErrors();

            $bannerId = User::find($user->id)->profile_banner_file_id;

            $this->assertNotNull($bannerId, 'The banner did not save on its own.');
            $this->assertSame(
                $avatarId,
                Member::where('user_id', $user->id)->value('profile_photo_file_id'),
                'Saving the banner clobbered the avatar — the two are supposed to be independent.'
            );

            // 3. And removing ONE leaves the other alone.
            Livewire::actingAs($user)
                ->test(HeroEditor::class, ['editable' => true])
                ->call('removeBanner')
                ->assertHasNoErrors();

            $this->assertNull(User::find($user->id)->profile_banner_file_id);
            $this->assertSame(
                $avatarId,
                Member::where('user_id', $user->id)->value('profile_photo_file_id'),
                'Removing the banner clobbered the avatar.'
            );
        });
    }

    /** Both images are stamped with their owner — that is what authorizes the download. */
    public function test_banner_upload_is_stamped_with_its_owner(): void
    {
        Storage::fake('private');

        $user = $this->tenant->run(fn () => User::factory()->create(['is_member' => false]));

        $this->tenant->run(function () use ($user): void {
            Livewire::actingAs($user)
                ->test(HeroEditor::class, ['editable' => true])
                ->set('bannerUpload', UploadedFile::fake()->image('cover.jpg', 1600, 900))
                ->assertHasNoErrors();

            $file = File::find(User::find($user->id)->profile_banner_file_id);

            $this->assertSame('profile_banner', $file->collection);
            $this->assertSame($user->id, (int) $file->owner_user_id);
        });
    }

    /**
     * `editable` is a public Livewire property, so a crafted request can flip it.
     * The write actions must refuse to run on a hero that never opted into editing.
     */
    public function test_hero_refuses_to_write_when_not_in_editable_mode(): void
    {
        Storage::fake('private');

        $user = $this->tenant->run(fn () => User::factory()->create(['is_member' => false]));

        $this->tenant->run(function () use ($user): void {
            // In editable mode this exact set() persists a photo (proven by
            // test_hero_persists_a_photo_*), so the hook DOES fire on set. In the
            // read-only default mount, guardEditable() aborts. Whether Livewire
            // bubbles that abort as an HttpException or swallows it into a 403
            // response, the security property is identical and it is what we pin:
            // NO write reaches the DB. Catch HttpException so the test proves the
            // outcome regardless of how the abort surfaces.
            //
            // File count is a DELTA, not an absolute: RefreshTwoDatabases does not
            // roll the tenant connection back between tests, so files from earlier
            // cases in this class are still present. What matters is that THIS set
            // added none.
            $filesBefore = File::count();

            try {
                Livewire::actingAs($user)
                    ->test(HeroEditor::class) // read-only mount — the public default
                    ->set('avatarUpload', UploadedFile::fake()->image('me.jpg', 400, 400));
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $this->assertNull(
                User::find($user->id)->profile_photo_file_id,
                'A non-editable hero wrote a photo — guardEditable did not hold.'
            );
            $this->assertSame(
                $filesBefore,
                File::count(),
                'A non-editable hero stored a file.'
            );
        });
    }
}
