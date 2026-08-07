<?php

namespace Tests\Feature\Forms;

use App\Models\File;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\MemberType;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Membership\FormMembershipRouter;
use App\Services\Membership\MembershipOnboardingService;
use App\Support\Forms\FieldType;
use App\Support\Membership\MemberRosterQuery;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Generalized "this form feeds membership" flow + its hardening (SHIP-WITH-FIXES
 * security review): anonymous public input NEVER binds to/mutates a pre-existing
 * account (F1), a file target is only honored from a genuine file upload (F2),
 * routing outcomes are recorded (F3), and duplicates are deduped (F4).
 */
class FormFeedsMembershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // ── trigger (event-driven) ────────────────────────────────────────────

    public function test_flagged_form_submission_auto_creates_membership_request(): void
    {
        [$form, $memberType, $membershipType] = $this->seedFlaggedForm();

        $submission = FormSubmission::create([
            'form_id' => $form->id,
            'answers' => [
                'full_name' => 'Gita Sharma',
                'email' => 'gita@example.com',
                'contact' => '9841000001',
            ],
            'submitted_at' => now(),
        ]);

        $request = MembershipRequest::query()
            ->where('source_form_submission_id', $submission->id)
            ->first();

        $this->assertNotNull($request, 'The observer should have auto-created a membership request.');
        $this->assertSame('pending_review', $request->status);
        $this->assertSame($membershipType->id, $request->membership_type_id);
        $this->assertSame('gita@example.com', $request->email);
        $this->assertSame('self_service', $request->submitted_via);
        $this->assertSame(FormMembershipRouter::STATUS_ROUTED, $submission->fresh()->routing_status);

        $user = User::find($request->user_id);
        $this->assertNotNull($user, 'A backing user account is created.');
        // Fresh applicant: the (unowned) email is usable on the fresh account.
        $this->assertSame('gita@example.com', $user->email);
        $this->assertTrue((bool) $user->is_active);
    }

    public function test_unflagged_form_submission_creates_no_request(): void
    {
        $form = Form::factory()->published()->create(['settings' => null]);
        FormField::create(['form_id' => $form->id, 'key' => 'email', 'type' => FieldType::EMAIL, 'label_en' => 'Email', 'sort_order' => 0]);

        FormSubmission::create([
            'form_id' => $form->id,
            'answers' => ['email' => 'nobody@example.com'],
            'submitted_at' => now(),
        ]);

        $this->assertSame(0, MembershipRequest::count());
        $this->assertSame(0, User::where('email', 'nobody@example.com')->count());
    }

    // ── F1: anonymous intake must never bind to / mutate a pre-existing user ──

    public function test_submission_with_existing_members_email_does_not_bind_or_mutate_that_account(): void
    {
        Storage::fake('private');
        [$form, $memberType, $membershipType] = $this->seedFlaggedForm();

        // A pre-existing member account with a photo already set.
        $victimPhoto = File::factory()->create([
            'disk' => 'private', 'scope' => 'private', 'collection' => 'profile_photo',
            'path' => 'uploads/profile_photo/victim-'.Str::uuid().'.jpg', 'owner_user_id' => null,
        ]);
        $victim = User::factory()->create([
            'email' => 'victim@example.com',
            'phone' => '9800000000',
        ]);
        $victim->forceFill(['profile_photo_file_id' => $victimPhoto->id, 'is_member' => true])->save();

        // An attacker submits the public form with the victim's email + phone + a photo.
        $srcPhoto = $this->formUpload('PHOTO');
        $submission = FormSubmission::create([
            'form_id' => $form->id,
            'answers' => [
                'full_name' => 'Attacker', 'email' => 'victim@example.com',
                'contact' => '9800000000', 'photo' => $srcPhoto->id,
            ],
            'submitted_at' => now(),
        ]);

        $request = MembershipRequest::where('source_form_submission_id', $submission->id)->firstOrFail();

        // Request is bound to a NEW, separate applicant — never the victim.
        $this->assertNotSame($victim->id, $request->user_id);
        $this->assertSame(0, MembershipRequest::where('user_id', $victim->id)->count());

        // Victim account is completely untouched.
        $victim->refresh();
        $this->assertSame($victimPhoto->id, $victim->profile_photo_file_id, 'Victim photo must not change.');
        $this->assertTrue((bool) $victim->is_member);

        // Fresh applicant does NOT steal the victim's email/phone (both taken) —
        // they are left null on the user and preserved on the request instead.
        $fresh = User::find($request->user_id);
        $this->assertNull($fresh->email);
        $this->assertNull($fresh->phone);
        $this->assertSame('victim@example.com', $request->email);
        $this->assertSame('9800000000', $request->phone);
    }

    // ── F2: file target must come from a genuine form upload only ─────────

    public function test_text_field_mapped_to_photo_does_not_copy_arbitrary_file(): void
    {
        Storage::fake('private');
        [$membershipType, $memberType] = $this->seedTypes();

        // A victim's private photo the attacker knows the id of.
        $victimPhoto = File::factory()->create([
            'disk' => 'private', 'scope' => 'private', 'collection' => 'profile_photo',
            'path' => 'uploads/profile_photo/victim-'.Str::uuid().'.jpg', 'owner_user_id' => null,
        ]);
        Storage::disk('private')->put($victimPhoto->path, 'VICTIM-PHOTO');

        // A form whose TEXT field is (maliciously) mapped to profile_photo.
        $form = Form::factory()->published()->create([
            'title_en' => 'Sneaky',
            'settings' => [
                'feeds_membership' => true, 'member_type_id' => $memberType->id,
                'field_map' => ['email' => 'email', 'sneaky' => FormMembershipRouter::TARGET_PROFILE_PHOTO],
            ],
        ]);
        FormField::create(['form_id' => $form->id, 'key' => 'email', 'type' => FieldType::EMAIL, 'label_en' => 'Email', 'sort_order' => 0]);
        FormField::create(['form_id' => $form->id, 'key' => 'sneaky', 'type' => FieldType::TEXT, 'label_en' => 'Sneaky', 'sort_order' => 1]);

        $submission = FormSubmission::withoutEvents(fn () => FormSubmission::create([
            'form_id' => $form->id,
            'answers' => ['email' => 'a@example.com', 'sneaky' => (string) $victimPhoto->id],
            'submitted_at' => now(),
        ]));

        $request = app(FormMembershipRouter::class)->route($submission);
        $this->assertNotNull($request);

        // The victim file was NOT copied; no photo on the fresh user; no re-file.
        $this->assertNull(User::find($request->user_id)->profile_photo_file_id);
        $this->assertSame(0, File::where('collection', 'profile_photo')->where('id', '!=', $victimPhoto->id)->count());
    }

    public function test_refiler_refuses_source_file_that_is_not_a_form_upload(): void
    {
        Storage::fake('private');
        [$form, $memberType, $membershipType] = $this->seedFlaggedForm();

        // A file/image field, but the referenced file is a victim's profile photo
        // (collection != form-uploads) — the re-filer must refuse it.
        $victimPhoto = File::factory()->create([
            'disk' => 'private', 'scope' => 'private', 'collection' => 'profile_photo',
            'path' => 'uploads/profile_photo/victim-'.Str::uuid().'.jpg', 'owner_user_id' => null,
        ]);
        Storage::disk('private')->put($victimPhoto->path, 'VICTIM-PHOTO');

        $submission = FormSubmission::withoutEvents(fn () => FormSubmission::create([
            'form_id' => $form->id,
            'answers' => ['email' => 'b@example.com', 'photo' => $victimPhoto->id],
            'submitted_at' => now(),
        ]));

        $request = app(FormMembershipRouter::class)->route($submission);

        $this->assertNull(User::find($request->user_id)->profile_photo_file_id, 'A non-form-upload source must not be re-filed.');
    }

    // ── field-map incl. photo/slip re-file + owner stamp ──────────────────

    public function test_field_map_routes_answers_including_private_photo_and_slip(): void
    {
        Storage::fake('private');
        [$form, $memberType, $membershipType] = $this->seedFlaggedForm();

        $srcPhoto = $this->formUpload('PHOTO-BYTES', 'jpg');
        $srcSlip = $this->formUpload('SLIP-BYTES', 'png');

        $submission = FormSubmission::withoutEvents(fn () => FormSubmission::create([
            'form_id' => $form->id,
            'answers' => [
                'full_name' => 'Hari Thapa', 'email' => 'Hari@Example.com', 'contact' => '9841000002',
                'dob' => '1992-05-01', 'photo' => $srcPhoto->id, 'slip' => $srcSlip->id,
            ],
            'submitted_at' => now(),
        ]));

        $request = app(FormMembershipRouter::class)->route($submission);
        $this->assertNotNull($request);

        $user = User::find($request->user_id);
        $this->assertSame('Hari Thapa', $user->name);
        $this->assertSame('9841000002', $user->phone);
        // Email is stored LOWERCASED (LoginIdentifierResolver looks up Str::lower).
        $this->assertSame('hari@example.com', $user->email);
        $this->assertSame('hari@example.com', $request->email);
        $this->assertSame($membershipType->id, $request->membership_type_id);
        $this->assertSame('1992-05-01', $request->custom_field_values['date_of_birth'] ?? null);

        // Photo re-filed private, owner-stamped to the applicant, stamped on user.
        $this->assertNotNull($user->profile_photo_file_id);
        $newPhoto = File::find($user->profile_photo_file_id);
        $this->assertNotSame($srcPhoto->id, $newPhoto->id);
        $this->assertSame('profile_photo', $newPhoto->collection);
        $this->assertStringStartsWith('uploads/profile_photo/', $newPhoto->path);
        $this->assertSame($user->id, (int) $newPhoto->owner_user_id);
        $this->assertSame('PHOTO-BYTES', Storage::disk('private')->get($newPhoto->path));

        // Slip re-filed private referenced by the request.
        $newSlip = File::find($request->payment_slip_file_id);
        $this->assertNotNull($newSlip);
        $this->assertSame('payment_slip', $newSlip->collection);
        $this->assertSame($user->id, (int) $newSlip->owner_user_id);
        $this->assertSame('SLIP-BYTES', Storage::disk('private')->get($newSlip->path));
    }

    public function test_routing_is_idempotent_on_source_submission(): void
    {
        [$form] = $this->seedFlaggedForm();

        $submission = FormSubmission::withoutEvents(fn () => FormSubmission::create([
            'form_id' => $form->id,
            'answers' => ['full_name' => 'Once', 'email' => 'once@example.com', 'contact' => '9841000003'],
            'submitted_at' => now(),
        ]));

        $first = app(FormMembershipRouter::class)->route($submission);
        $second = app(FormMembershipRouter::class)->route($submission);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, MembershipRequest::where('source_form_submission_id', $submission->id)->count());
    }

    // ── F4: dedupe open requests for the same identity + type ─────────────

    public function test_dedupe_skips_second_open_request_for_same_identity(): void
    {
        [$form] = $this->seedFlaggedForm();

        $one = FormSubmission::create([
            'form_id' => $form->id,
            'answers' => ['full_name' => 'Dup A', 'email' => 'dup@example.com', 'contact' => '9841000010'],
            'submitted_at' => now(),
        ]);
        $two = FormSubmission::create([
            'form_id' => $form->id,
            'answers' => ['full_name' => 'Dup B', 'email' => 'dup@example.com', 'contact' => '9841000011'],
            'submitted_at' => now(),
        ]);

        $this->assertSame(1, MembershipRequest::where('email', 'dup@example.com')->count());
        $this->assertSame(FormMembershipRouter::STATUS_ROUTED, $one->fresh()->routing_status);
        $this->assertSame(FormMembershipRouter::STATUS_DEDUPED, $two->fresh()->routing_status);
    }

    // ── F3: no-identity is recorded, not silently dropped ─────────────────

    public function test_submission_without_identity_is_marked_skipped(): void
    {
        [$form] = $this->seedFlaggedForm();

        $submission = FormSubmission::create([
            'form_id' => $form->id,
            'answers' => ['full_name' => 'No Contact'],
            'submitted_at' => now(),
        ]);

        $this->assertSame(0, MembershipRequest::count());
        $this->assertSame(FormMembershipRouter::STATUS_SKIPPED_NO_IDENTITY, $submission->fresh()->routing_status);
    }

    // ── approval → member surfaces under the chosen MemberType ────────────

    public function test_approval_onboards_member_under_chosen_member_type_with_photo(): void
    {
        Storage::fake('private');
        [$form, $memberType, $membershipType] = $this->seedFlaggedForm();

        $srcPhoto = $this->formUpload('PHOTO-BYTES');

        $submission = FormSubmission::create([
            'form_id' => $form->id,
            'answers' => [
                'full_name' => 'Sita Rai', 'email' => 'sita@example.com',
                'contact' => '9841000004', 'photo' => $srcPhoto->id,
            ],
            'submitted_at' => now(),
        ]);

        $request = MembershipRequest::where('source_form_submission_id', $submission->id)->firstOrFail();
        $user = $request->user;

        $request->forceFill(['status' => 'approved', 'payment_status' => 'paid'])->save();
        $membership = app(MembershipOnboardingService::class)->handle($request->fresh(), null);
        $this->assertNotNull($membership);

        $member = Member::where('user_id', $user->id)->firstOrFail();
        $this->assertSame($membershipType->id, $member->membership_type_id);
        $this->assertSame($memberType->membership_type_id, $member->membership_type_id);

        $rosterIds = MemberRosterQuery::build(['membership_type' => $memberType->membership_type_id])
            ->pluck('members.id')->all();
        $this->assertContains($member->id, $rosterIds);

        $this->assertNotNull($member->profile_photo_file_id, 'The applicant photo should copy onto the member.');
        $this->assertSame($member->profile_photo_file_id, $user->fresh()->profile_photo_file_id);
        $this->assertTrue((bool) $user->fresh()->is_member);
    }

    // ── helpers ───────────────────────────────────────────────────────────

    private function formUpload(string $bytes, string $ext = 'jpg'): File
    {
        $file = File::factory()->create([
            'disk' => 'private', 'scope' => 'private', 'collection' => 'form-uploads',
            'path' => 'form-uploads/'.Str::uuid().'.'.$ext,
        ]);
        Storage::disk('private')->put($file->path, $bytes);

        return $file;
    }

    /**
     * @return array{0: MembershipType, 1: MemberType}
     */
    private function seedTypes(): array
    {
        $membershipType = MembershipType::factory()->create(['name_en' => 'Gold', 'payment_mode' => 'paid']);

        $memberType = MemberType::create([
            'slug' => 'gold-'.Str::lower(Str::random(6)),
            'name_en' => 'Gold Members',
            'mode' => MemberType::MODE_REGISTRATION,
            'membership_type_id' => $membershipType->id,
            'is_active' => true, 'public_visible' => true, 'registration_open' => true, 'order_index' => 1,
        ]);

        return [$membershipType, $memberType];
    }

    /**
     * A flagged form pointed at a registration-mode MemberType, WITH the
     * admin-provisioned maps_to=profile_photo registration field the router reads.
     *
     * @return array{0: Form, 1: MemberType, 2: MembershipType}
     */
    private function seedFlaggedForm(): array
    {
        [$membershipType, $memberType] = $this->seedTypes();

        // Provisioned admin-time (here, directly) — the router only READS it.
        RegistrationField::create([
            'code' => 'profile_photo', 'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Photo', 'options' => ['maps_to' => 'profile_photo'],
            'is_active' => true, 'order_index' => 10,
            'for_membership_type_ids' => [$membershipType->id],
        ]);

        $form = Form::factory()->published()->create([
            'title_en' => 'Join Us',
            'settings' => [
                'feeds_membership' => true,
                'member_type_id' => $memberType->id,
                'field_map' => [
                    'full_name' => FormMembershipRouter::TARGET_FULL_NAME,
                    'email' => FormMembershipRouter::TARGET_EMAIL,
                    'contact' => FormMembershipRouter::TARGET_PHONE,
                    'dob' => 'date_of_birth',
                    'photo' => FormMembershipRouter::TARGET_PROFILE_PHOTO,
                    'slip' => FormMembershipRouter::TARGET_PAYMENT_SLIP,
                ],
            ],
        ]);

        $defs = [
            ['full_name', FieldType::TEXT],
            ['email', FieldType::EMAIL],
            ['contact', FieldType::PHONE],
            ['dob', FieldType::DATE],
            ['photo', FieldType::IMAGE],
            ['slip', FieldType::FILE],
        ];
        $sort = 0;
        foreach ($defs as $d) {
            FormField::create([
                'form_id' => $form->id, 'key' => $d[0], 'type' => $d[1],
                'label_en' => Str::headline($d[0]), 'sort_order' => $sort++,
            ]);
        }

        return [$form->fresh(), $memberType, $membershipType];
    }
}
