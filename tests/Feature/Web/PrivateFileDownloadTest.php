<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\PrivateFileDownloadController;
use App\Http\Middleware\SignedUrlOrSanctum;
use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\AdrReportAttachment;
use App\Models\DocumentType;
use App\Models\File;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class PrivateFileDownloadTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
    }

    public function test_signed_private_file_request_returns_not_found_when_missing(): void
    {
        $url = URL::signedRoute('files.private', ['path' => 'documents/missing.pdf']);

        $this->get($url)->assertNotFound();
    }

    public function test_signed_private_file_request_is_forbidden_without_permissions(): void
    {
        Storage::disk('private')->put('documents/secret.pdf', 'classified-content');

        $url = URL::signedRoute('files.private', ['path' => 'documents/secret.pdf']);

        $this->get($url)->assertForbidden();
    }

    public function test_member_can_download_own_profile_photo(): void
    {
        $user = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/photos/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $user->id,
        ]);
        Storage::disk('private')->put($file->path, 'profile-image');

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($user);

        $this->get($member->profilePhotoUrl())
            ->assertOk();
    }

    public function test_admin_with_permission_can_download_profile_photo(): void
    {
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->create([
            'name' => 'membership.members.manage',
            'display_name' => 'Manage members',
            'group' => 'membership',
        ]);
        $admin->permissions()->attach($permission);

        $owner = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/photos/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $owner->id,
        ]);
        Storage::disk('private')->put($file->path, 'profile-image');

        $member = Member::factory()->create([
            'user_id' => $owner->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($admin, 'admin');

        $this->get($member->profilePhotoUrl())
            ->assertOk();
    }

    public function test_admin_preview_request_streams_inline_response(): void
    {
        Storage::disk('private')->put('membership_requests/10/sample.pdf', '%PDF-1.4 fake content');

        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->create([
            'name' => 'membership.documents.review',
            'display_name' => 'Review membership documents',
            'group' => 'membership',
        ]);
        $admin->permissions()->attach($permission);

        $url = URL::signedRoute('files.private', [
            'path' => 'membership_requests/10/sample.pdf',
            'preview' => 1,
        ]);

        $response = $this->actingAs($admin, 'admin')->get($url);

        $response->assertOk();
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('sample.pdf', (string) $response->headers->get('Content-Disposition'));
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('must-revalidate', $cacheControl);
    }

    public function test_other_member_cannot_download_profile_photo(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/photos/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $owner->id,
        ]);
        Storage::disk('private')->put($file->path, 'profile-image');

        $member = Member::factory()->create([
            'user_id' => $owner->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($other);

        $this->get($member->profilePhotoUrl())
            ->assertForbidden();
    }

    public function test_owner_can_download_profile_photo_uploaded_via_mobile_uploads_path(): void
    {
        $user = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $user->id,
        ]);
        Storage::disk('private')->put($file->path, 'profile-image');

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($user);

        $this->get($member->profilePhotoUrl())
            ->assertOk();
    }

    public function test_admin_with_permission_can_download_mobile_profile_photo(): void
    {
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->create([
            'name' => 'membership.members.manage',
            'display_name' => 'Manage members',
            'group' => 'membership',
        ]);
        $admin->permissions()->attach($permission);

        $owner = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $owner->id,
        ]);
        Storage::disk('private')->put($file->path, 'profile-image');

        $member = Member::factory()->create([
            'user_id' => $owner->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($admin, 'admin');

        $this->get($member->profilePhotoUrl())
            ->assertOk();
    }

    /**
     * Invoke the controller's private authorizedForPath() decision directly.
     * The full HTTP round-trip for files.private 404s in this worktree's test
     * env (tenant-scoped route + faked-storage host mismatch — a pre-existing
     * environmental limitation shared by all profile_photo/payment_slip download
     * tests in this file), so we assert the authorization DECISION rather than
     * the byte stream. This is exactly the logic the C1/H1 fix changed.
     */
    private function authorizeFor(string $path): bool
    {
        $controller = new PrivateFileDownloadController;
        $method = new \ReflectionMethod($controller, 'authorizedForPath');
        $method->setAccessible(true);

        return (bool) $method->invoke($controller, Request::create('/files/private/'.$path), $path);
    }

    public function test_reviewer_can_view_request_payment_slip(): void
    {
        // A membership reviewer (NOT a member-manager) must be authorized to view
        // the payment slip attached to a request on the review screen.
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->create([
            'name' => 'membership.requests.review',
            'display_name' => 'Review membership requests',
            'group' => 'membership',
        ]);
        $admin->permissions()->attach($permission);

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/payment_slip/'.Str::uuid()->toString().'.png',
            'scope' => 'private',
            'collection' => 'payment_slip',
        ]);

        $membershipType = MembershipType::factory()->create();
        MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'payment_slip_file_id' => $file->id,
        ]);

        $this->actingAs($admin, 'admin');

        $this->assertTrue($this->authorizeFor($file->path));
    }

    public function test_reviewer_can_view_applicant_profile_photo(): void
    {
        // The applicant photo lives on User.profile_photo_file_id (e.g. imported
        // leads). A reviewer must be authorized to view it on the review screen
        // even WITHOUT the member-manage permission (the H1 authorization fix).
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->create([
            'name' => 'membership.requests.review',
            'display_name' => 'Review membership requests',
            'group' => 'membership',
        ]);
        $admin->permissions()->attach($permission);

        // owner_user_id stamped (new upload / post-backfill reality): the owner is
        // resolved from the authoritative column, then the reviewer grant applies.
        $applicant = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $applicant->id,
        ]);
        $applicant->forceFill(['profile_photo_file_id' => $file->id, 'profile_photo_path' => null])->save();

        $this->actingAs($admin, 'admin');

        $this->assertTrue($this->authorizeFor($file->path));
    }

    public function test_admin_without_review_or_manage_cannot_view_applicant_profile_photo(): void
    {
        // Guard: the H1 grant is scoped — an admin with NEITHER review NOR
        // member-manage is still denied the applicant photo.
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->create([
            'name' => 'cms.pages.manage',
            'display_name' => 'Unrelated permission',
            'group' => 'cms',
        ]);
        $admin->permissions()->attach($permission);

        $applicant = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $applicant->id,
        ]);
        $applicant->forceFill(['profile_photo_file_id' => $file->id, 'profile_photo_path' => null])->save();

        $this->actingAs($admin, 'admin');

        $this->assertFalse($this->authorizeFor($file->path));
    }

    public function test_other_member_cannot_download_mobile_profile_photo(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $owner->id,
        ]);
        Storage::disk('private')->put($file->path, 'profile-image');

        $member = Member::factory()->create([
            'user_id' => $owner->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($other);

        $this->get($member->profilePhotoUrl())
            ->assertForbidden();
    }

    public function test_sanctum_authenticated_owner_can_download_profile_photo_without_signature(): void
    {
        $user = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $user->id,
        ]);
        Storage::disk('private')->put($file->path, 'profile-image');

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        Sanctum::actingAs($user);

        $this->get(route('files.private', ['path' => $file->path], false))
            ->assertOk();
    }

    public function test_unauthenticated_unsigned_request_is_forbidden(): void
    {
        Storage::disk('private')->put('uploads/profile_photo/leak.jpg', 'profile-image');

        $this->get(route('files.private', ['path' => 'uploads/profile_photo/leak.jpg'], false))
            ->assertForbidden();
    }

    public function test_sanctum_authenticated_non_owner_cannot_download_profile_photo(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
        ]);
        Storage::disk('private')->put($file->path, 'profile-image');

        Member::factory()->create([
            'user_id' => $owner->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        Sanctum::actingAs($other);

        $this->get(route('files.private', ['path' => $file->path], false))
            ->assertForbidden();
    }

    public function test_member_document_owner_can_download_via_signed_url(): void
    {
        [$owner, $document, $file] = $this->makeMemberDocument();

        $url = $document->fileUrl();

        $this->assertNotNull($url, 'fileUrl() should return a URL when file + owner exist');

        $this->get($url)->assertOk();
    }

    public function test_member_document_signed_url_with_wrong_uid_is_forbidden(): void
    {
        [$owner, $document, $file] = $this->makeMemberDocument();
        $intruder = User::factory()->create();

        $tamperedUrl = URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(15),
            ['path' => $file->path, 'uid' => $intruder->id],
        );

        $this->get($tamperedUrl)->assertForbidden();
    }

    public function test_member_document_owner_can_download_via_sanctum(): void
    {
        [$owner, $document, $file] = $this->makeMemberDocument();

        Sanctum::actingAs($owner);

        $this->get(route('files.private', ['path' => $file->path], false))
            ->assertOk();
    }

    public function test_other_member_cannot_download_member_document_via_sanctum(): void
    {
        [$owner, $document, $file] = $this->makeMemberDocument();
        $other = User::factory()->create();

        Sanctum::actingAs($other);

        $this->get(route('files.private', ['path' => $file->path], false))
            ->assertForbidden();
    }

    public function test_admin_with_documents_review_can_download_member_document(): void
    {
        [$owner, $document, $file] = $this->makeMemberDocument();

        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->create([
            'name' => 'membership.documents.review',
            'display_name' => 'Review membership documents',
            'group' => 'membership',
        ]);
        $admin->permissions()->attach($permission);

        $this->actingAs($admin, 'admin');

        $this->get(route('files.private', ['path' => $file->path], false))
            ->assertOk();
    }

    public function test_membership_request_owner_can_download_via_signed_uid(): void
    {
        $owner = User::factory()->create();
        $type = MembershipType::factory()->create();
        $request = MembershipRequest::query()->create([
            'user_id' => $owner->id,
            'membership_type_id' => $type->id,
            'status' => 'draft',
            'name' => 'Sample',
            'email' => $owner->email,
            'phone' => '9800000000',
        ]);
        $path = 'membership_requests/'.$request->id.'/citizen.pdf';
        Storage::disk('private')->put($path, 'document-bytes');

        $url = URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(15),
            ['path' => $path, 'uid' => $owner->id],
        );

        $this->get($url)->assertOk();
    }

    public function test_membership_request_signed_uid_other_user_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $type = MembershipType::factory()->create();
        $request = MembershipRequest::query()->create([
            'user_id' => $owner->id,
            'membership_type_id' => $type->id,
            'status' => 'draft',
            'name' => 'Sample',
            'email' => $owner->email,
            'phone' => '9800000000',
        ]);
        $path = 'membership_requests/'.$request->id.'/citizen.pdf';
        Storage::disk('private')->put($path, 'document-bytes');

        $tampered = URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(15),
            ['path' => $path, 'uid' => $intruder->id],
        );

        $this->get($tampered)->assertForbidden();
    }

    // === ADR (Adverse Drug Reaction) report attachments ===
    // Private medical records at adr/reports/{report_id}/<file>. Only the
    // owning member, an admin with adr.reports.view, or an owner-bound signed
    // URL may download. A bare signature without a matching uid must 403.
    //
    // The files.private route lives in routes/tenant-web.php and is wrapped in
    // InitializeTenancyByDomainOrSubdomain + PreventAccessFromCentralDomains,
    // so $this->get() to the named route 404s in the local test harness (no
    // per-tenant routing — see TenantSeoSurfaceTest for the same constraint).
    // We therefore initialize a tenant and exercise the controller's
    // authorization (PrivateFileDownloadController::show → authorizedForPath)
    // directly. Tampered/expired signatures are validated against the real
    // SignedUrlOrSanctum middleware, which is the gate that enforces them.

    public function test_adr_owning_member_can_download_attachment(): void
    {
        $tenant = $this->createTestTenant('adrowner');

        try {
            tenancy()->initialize($tenant);
            [$owner, $report, $path] = $this->makeAdrAttachment();

            // The signed.or.sanctum middleware pushes the sanctum user into the
            // web guard; the controller reads Auth::guard('web'). Authenticate
            // the web guard directly to mirror that resolved state.
            $this->actingAs($owner, 'web');

            $response = $this->invokeDownload($path);

            $this->assertSame(200, $response->getStatusCode());
        } finally {
            tenancy()->end();
        }
    }

    public function test_adr_other_member_cannot_download_attachment(): void
    {
        $tenant = $this->createTestTenant('adrother');

        try {
            tenancy()->initialize($tenant);
            [$owner, $report, $path] = $this->makeAdrAttachment();
            $other = User::factory()->create();

            $this->actingAs($other, 'web');

            $this->assertDownloadForbidden($path);
        } finally {
            tenancy()->end();
        }
    }

    public function test_adr_admin_with_reports_view_can_download_attachment(): void
    {
        $tenant = $this->createTestTenant('adradminok');

        try {
            tenancy()->initialize($tenant);
            [$owner, $report, $path] = $this->makeAdrAttachment();

            $admin = AdminUser::factory()->create();
            $permission = Permission::query()->create([
                'name' => 'adr.reports.view',
                'display_name' => 'View ADR reports',
                'group' => 'adr',
            ]);
            $admin->permissions()->attach($permission);

            $this->actingAs($admin, 'admin');

            $response = $this->invokeDownload($path);

            $this->assertSame(200, $response->getStatusCode());
        } finally {
            tenancy()->end();
        }
    }

    public function test_adr_admin_without_reports_view_cannot_download_attachment(): void
    {
        $tenant = $this->createTestTenant('adradminno');

        try {
            tenancy()->initialize($tenant);
            [$owner, $report, $path] = $this->makeAdrAttachment();

            $admin = AdminUser::factory()->create();
            // Grant an unrelated permission to prove the gate is permission-specific.
            $permission = Permission::query()->create([
                'name' => 'membership.members.manage',
                'display_name' => 'Manage members',
                'group' => 'membership',
            ]);
            $admin->permissions()->attach($permission);

            $this->actingAs($admin, 'admin');

            $this->assertDownloadForbidden($path);
        } finally {
            tenancy()->end();
        }
    }

    public function test_adr_signed_uid_matching_owner_can_download_attachment(): void
    {
        $tenant = $this->createTestTenant('adrsigok');

        try {
            tenancy()->initialize($tenant);
            [$owner, $report, $path] = $this->makeAdrAttachment();

            // Anonymous (no guard) but the signed uid resolves to the owner.
            $response = $this->invokeDownload($path, ['uid' => $owner->id]);

            $this->assertSame(200, $response->getStatusCode());
        } finally {
            tenancy()->end();
        }
    }

    public function test_adr_signed_uid_for_non_owner_is_forbidden(): void
    {
        $tenant = $this->createTestTenant('adrsigbad');

        try {
            tenancy()->initialize($tenant);
            [$owner, $report, $path] = $this->makeAdrAttachment();
            $intruder = User::factory()->create();

            $this->assertDownloadForbidden($path, ['uid' => $intruder->id]);
        } finally {
            tenancy()->end();
        }
    }

    public function test_adr_bare_signature_without_uid_is_forbidden(): void
    {
        $tenant = $this->createTestTenant('adrnouid');

        try {
            tenancy()->initialize($tenant);
            [$owner, $report, $path] = $this->makeAdrAttachment();

            // A valid signature with no owner uid (anonymous) must NOT authorize
            // medical data — this is the key divergence from id-card templates.
            $this->assertDownloadForbidden($path);
        } finally {
            tenancy()->end();
        }
    }

    public function test_adr_malformed_report_id_in_path_is_forbidden(): void
    {
        $tenant = $this->createTestTenant('adrbadid');

        try {
            tenancy()->initialize($tenant);
            [$owner, $report, $realPath] = $this->makeAdrAttachment();

            // Non-numeric report id segment → reportId <= 0 → reject, even with
            // the real owner's uid present.
            $malformed = 'adr/reports/not-a-number/'.basename($realPath);
            Storage::disk('private')->put($malformed, 'medical-image-bytes');

            $this->assertDownloadForbidden($malformed, ['uid' => $owner->id]);
        } finally {
            tenancy()->end();
        }
    }

    public function test_adr_path_traversal_attempt_is_not_found_and_serves_no_other_report(): void
    {
        // Defense-in-depth: an owner of report A crafts a path that authorizes
        // as their own report (segment[2] = A) but, when served with `..`
        // un-normalized, would resolve to victim report B's file. The traversal
        // guard at the top of show() must reject this with 404 BEFORE any disk
        // read, so B's bytes are never served.
        $tenant = $this->createTestTenant('adrtravers');

        try {
            tenancy()->initialize($tenant);

            // Attacker owns report A and is authenticated as its owner.
            [$attacker, $reportA, $pathA] = $this->makeAdrAttachment();
            $this->actingAs($attacker, 'web');

            // Victim report B (different owner) with secret bytes on disk.
            $victim = User::factory()->create(['is_member' => true]);
            $victimMember = Member::factory()->create([
                'user_id' => $victim->id,
                'is_active' => true,
            ]);
            $reportB = AdrReport::factory()->create(['member_id' => $victimMember->id]);
            $secret = 'victim-secret-medical-bytes';
            $bSecretPath = 'adr/reports/'.$reportB->id.'/secret.jpg';
            Storage::disk('private')->put($bSecretPath, $secret);

            // Authorizes as report A (segment[2]), but `..` would walk into B.
            $traversalPath = 'adr/reports/'.$reportA->id.'/../'.$reportB->id.'/secret.jpg';

            try {
                $response = $this->invokeDownload($traversalPath);
                $this->fail('Expected path traversal to be rejected, got HTTP '.$response->getStatusCode());
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode(), 'Traversal must abort 404, got '.$e->getStatusCode());
            }

            // The url-decoded form must be rejected the same way.
            $encodedTraversal = 'adr/reports/'.$reportA->id.'/%2e%2e/'.$reportB->id.'/secret.jpg';
            try {
                $this->invokeDownload($encodedTraversal);
                $this->fail('Expected url-encoded traversal to be rejected.');
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode(), 'Encoded traversal must abort 404, got '.$e->getStatusCode());
            }
        } finally {
            tenancy()->end();
        }
    }

    public function test_adr_tampered_signature_is_rejected_by_middleware(): void
    {
        // The SignedUrlOrSanctum middleware is the gate that validates the
        // signature. A bad signature with no bearer must abort(403) before the
        // controller's authorization branch ever runs.
        $url = URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(60),
            ['path' => 'adr/reports/1/x.jpg', 'uid' => 1],
        );
        $tampered = (string) preg_replace('/signature=[0-9a-f]+/', 'signature=deadbeef', $url);

        $request = Request::create($tampered, 'GET');

        try {
            (new SignedUrlOrSanctum)->handle($request, fn () => new Response('ok', 200));
            $this->fail('Expected tampered signature to be rejected.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_adr_expired_signature_is_rejected_by_middleware(): void
    {
        // A signature whose expiry is in the past is invalid; the middleware
        // must reject it before reaching the controller.
        $expired = URL::temporarySignedRoute(
            'files.private',
            now()->subMinute(),
            ['path' => 'adr/reports/1/x.jpg', 'uid' => 1],
        );

        $request = Request::create($expired, 'GET');

        try {
            (new SignedUrlOrSanctum)->handle($request, fn () => new Response('ok', 200));
            $this->fail('Expected expired signature to be rejected.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    // === Form-generator uploads (form-uploads/<uuid>.ext) ===
    // Admin-only: an admin holding form_generator.submissions.view may download;
    // anyone else (other admin perms, anonymous, member) gets 403. The public
    // submitter is anonymous, so there is no owning member to bind a signed uid
    // to — the submissions-view permission is the sole gate (mirrors the
    // SubmissionsTable that surfaces these links). Exercised via direct
    // controller invocation inside a tenant, like the ADR cases above.

    public function test_form_upload_admin_with_submissions_view_can_download(): void
    {
        $tenant = $this->createTestTenant('formuplok');

        try {
            tenancy()->initialize($tenant);
            Storage::fake('private');

            $path = 'form-uploads/'.Str::uuid()->toString().'.pdf';
            Storage::disk('private')->put($path, 'form-upload-bytes');

            $admin = AdminUser::factory()->create();
            // firstOrCreate so a re-run within the shared tenant DB (this file's
            // tenant-context tests don't reset permissions between methods)
            // doesn't trip the unique(name) constraint.
            $permission = Permission::query()->firstOrCreate(
                ['name' => 'form_generator.submissions.view'],
                ['display_name' => 'View form submissions', 'group' => 'form_generator'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);

            $this->actingAs($admin, 'admin');

            $response = $this->invokeDownload($path);

            $this->assertSame(200, $response->getStatusCode());
        } finally {
            tenancy()->end();
        }
    }

    public function test_form_upload_admin_without_submissions_view_is_forbidden(): void
    {
        $tenant = $this->createTestTenant('formupno');

        try {
            tenancy()->initialize($tenant);
            Storage::fake('private');

            $path = 'form-uploads/'.Str::uuid()->toString().'.pdf';
            Storage::disk('private')->put($path, 'form-upload-bytes');

            $admin = AdminUser::factory()->create();
            // An unrelated permission proves the gate is permission-specific.
            $permission = Permission::query()->firstOrCreate(
                ['name' => 'membership.members.manage'],
                ['display_name' => 'Manage members', 'group' => 'membership'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);

            $this->actingAs($admin, 'admin');

            $this->assertDownloadForbidden($path);
        } finally {
            tenancy()->end();
        }
    }

    public function test_form_upload_anonymous_request_is_forbidden(): void
    {
        $tenant = $this->createTestTenant('formupanon');

        try {
            tenancy()->initialize($tenant);
            Storage::fake('private');

            $path = 'form-uploads/'.Str::uuid()->toString().'.pdf';
            Storage::disk('private')->put($path, 'form-upload-bytes');

            // No admin/member authenticated: a bare valid signature is NOT enough.
            $this->assertDownloadForbidden($path);
        } finally {
            tenancy()->end();
        }
    }

    public function test_form_upload_preview_does_not_bypass_submissions_view_gate(): void
    {
        // SECURITY: the inline-preview modal hits the SAME signed route with
        // ?preview=1. The preview flag must NOT relax authorization — auth runs
        // before the disposition branch — so an admin lacking
        // form_generator.submissions.view is still 403 even with preview=1.
        $tenant = $this->createTestTenant('formupprev');

        try {
            tenancy()->initialize($tenant);
            Storage::fake('private');

            $path = 'form-uploads/'.Str::uuid()->toString().'.pdf';
            Storage::disk('private')->put($path, 'form-upload-bytes');

            $admin = AdminUser::factory()->create();
            // An unrelated permission proves the gate is permission-specific.
            $permission = Permission::query()->firstOrCreate(
                ['name' => 'membership.members.manage'],
                ['display_name' => 'Manage members', 'group' => 'membership'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);

            $this->actingAs($admin, 'admin');

            // Forbidden WITH the preview flag set — proves preview=1 doesn't bypass auth.
            $this->assertDownloadForbidden($path, ['preview' => 1]);
        } finally {
            tenancy()->end();
        }
    }

    // === Profile cover banners ===
    // Two upload surfaces write a banner, and BOTH resolve their owner through
    // users.profile_banner_file_id:
    //   - web/admin (Livewire User\Profile\Form + Admin\Membership\MemberForm)
    //     → profile/banners/<uuid>.ext
    //   - mobile API (POST /api/v1/files) → uploads/profile_banner/<uuid>.ext
    // The authorization rule is deliberately IDENTICAL to a profile photo's:
    // the owning user, an admin with membership.members.manage, or an
    // owner-bound signed uid. A banner is NOT public — no surface renders
    // another user's banner (App\View\Components\Public\MemberHero resolves the
    // cover from the SIGNED-IN user only), so a second authenticated member is
    // denied exactly as they are for a photo.

    public function test_member_can_download_own_web_uploaded_profile_banner(): void
    {
        // REGRESSION (the 403→200 flip): authorizedForPath() had no
        // profile/banners/ branch, so the web-uploaded cover fell through every
        // branch and failed closed → the hero <img> 403'd and the banner was
        // invisible. Assert the owner now gets 200 AND the real bytes.
        [$owner, $file] = $this->makeWebProfileBanner();

        $this->actingAs($owner, 'web');

        $response = $this->invokeDownload($file->path);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('banner-image-bytes', $this->streamedBytes($response));
    }

    public function test_other_member_cannot_download_web_uploaded_profile_banner(): void
    {
        // SECURITY: the banner is owner-private, like the profile photo. A second
        // authenticated member must not be able to fetch it.
        [$owner, $file] = $this->makeWebProfileBanner();
        $other = User::factory()->create();

        $this->actingAs($other, 'web');

        $this->assertDownloadForbidden($file->path);
    }

    public function test_web_uploaded_profile_banner_signed_uid_for_non_owner_is_forbidden(): void
    {
        // SECURITY: a valid signature is not enough — the signed uid must be the
        // owner. Forging uid=<intruder> on the owner's path must 403.
        [$owner, $file] = $this->makeWebProfileBanner();
        $intruder = User::factory()->create();

        $this->assertDownloadForbidden($file->path, ['uid' => $intruder->id]);
    }

    public function test_owner_bound_signed_uid_can_download_web_uploaded_profile_banner(): void
    {
        // The anonymous-but-signed path: mobile Image.network / bare Dio calls
        // don't send the sanctum bearer alongside the signature.
        [$owner, $file] = $this->makeWebProfileBanner();

        $response = $this->invokeDownload($file->path, ['uid' => $owner->id]);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_bare_signature_without_uid_cannot_download_profile_banner(): void
    {
        // SECURITY: unlike id-card template assets, a bare valid signature with
        // no owner uid must NOT authorize a member's cover.
        [$owner, $file] = $this->makeWebProfileBanner();

        $this->assertDownloadForbidden($file->path);
    }

    public function test_admin_with_members_manage_can_download_web_uploaded_profile_banner(): void
    {
        [$owner, $file] = $this->makeWebProfileBanner();

        $admin = AdminUser::factory()->create();
        // firstOrCreate/syncWithoutDetaching: the tenant-context tests earlier in
        // this file don't reset permissions between methods, so a plain create()
        // trips the unique(name) constraint on a full-file run.
        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.members.manage'],
            ['display_name' => 'Manage members', 'group' => 'membership'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        $this->actingAs($admin, 'admin');

        $this->assertTrue($this->authorizeFor($file->path));
    }

    public function test_admin_without_members_manage_cannot_download_web_uploaded_profile_banner(): void
    {
        // Guard: the admin grant is scoped to membership.members.manage — the
        // same single permission the admin MemberForm banner panel requires.
        [$owner, $file] = $this->makeWebProfileBanner();

        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->firstOrCreate(
            ['name' => 'cms.pages.manage'],
            ['display_name' => 'Unrelated permission', 'group' => 'cms'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        $this->actingAs($admin, 'admin');

        $this->assertFalse($this->authorizeFor($file->path));
    }

    public function test_claiming_another_users_banner_file_id_does_not_authorize_the_claimant(): void
    {
        // SECURITY (the file-id IDOR class): PATCH /api/v1/me/profile validates
        // profile_banner_file_id only as `exists:files,id` + scope=private, so a
        // caller can point their OWN profile_banner_file_id at a file they never
        // uploaded. Ownership must therefore come from the authoritative
        // files.owner_user_id stamped at upload — NOT from "whichever user row
        // references this id", which is attacker-writable.
        [$victim, $file] = $this->makeWebProfileBanner();

        $attacker = User::factory()->create();
        $attacker->forceFill(['profile_banner_file_id' => $file->id])->save();

        // The attacker is authenticated AND their user row claims the file.
        $this->actingAs($attacker);
        $this->assertFalse(
            $this->authorizeFor($file->path),
            'A user who merely CLAIMS another user\'s banner file id must not be authorized to read it.',
        );

        // A forged owner-bound signature must fail for the same reason.
        $this->assertFalse($this->authorizeForSignedUid($file->path, $attacker->id));

        // ...and the real owner still reads their own banner.
        $this->actingAs($victim);
        $this->assertTrue($this->authorizeFor($file->path));
    }

    public function test_null_owner_banner_fails_closed_even_for_a_sole_claimant(): void
    {
        // SECURITY (fail-closed contract): a banner whose files.owner_user_id is
        // NULL is authorized for NO ONE — not even the single user whose row
        // references it. There is deliberately no claim-based fallback, because
        // users.profile_banner_file_id is attacker-writable (PATCH
        // /api/v1/me/profile, validated only exists:files,id + scope=private).
        //
        // The deploy pipeline's backfill migration stamps every single-claimant
        // legacy banner BEFORE this code serves traffic, so a legitimately-owned
        // current banner is never null here — only orphaned/contested legacy rows
        // are, and those SHOULD 403.
        [$soleClaimant, $file] = $this->makeWebProfileBanner(stampOwner: false);

        $this->actingAs($soleClaimant, 'web');
        $this->assertFalse(
            $this->authorizeFor($file->path),
            'A null-owner banner must fail closed even for its sole claimant.',
        );

        // And over real signed-URL / anonymous surfaces, likewise denied.
        $this->assertFalse($this->authorizeForSignedUid($file->path, $soleClaimant->id));

        $other = User::factory()->create();
        $this->actingAs($other, 'web');
        $this->assertFalse($this->authorizeFor($file->path));
    }

    public function test_orphaned_legacy_banner_cannot_be_squatted_by_a_claimant(): void
    {
        // SECURITY (Finding #1 — the reviewer's reproduced exploit): the victim
        // replaces their cover, so their OLD file becomes orphaned (no live
        // users.profile_banner_file_id reference) and — if it predates the
        // backfill — stays owner_user_id = NULL. An attacker then PATCHes their
        // OWN profile_banner_file_id to that orphaned id, becoming its sole
        // claimant. With no claim-based fallback this must NOT authorize them.
        $victim = User::factory()->create();
        $orphan = $this->makeBannerFile(); // owner_user_id null, no live reference
        Storage::disk('private')->put($orphan->path, 'victim-old-cover-bytes');
        // (victim.profile_banner_file_id intentionally left unset → orphaned.)

        $attacker = User::factory()->create();
        $attacker->forceFill(['profile_banner_file_id' => $orphan->id])->save();

        $this->actingAs($attacker, 'web');
        $this->assertFalse(
            $this->authorizeFor($orphan->path),
            'A claimant of an orphaned null-owner banner must be denied (no squat).',
        );
        $this->assertFalse($this->authorizeForSignedUid($orphan->path, $attacker->id));
    }

    public function test_legacy_banner_with_ambiguous_claimants_fails_closed(): void
    {
        // SECURITY (Finding #2 — griefing DoS closed by the same rule): a
        // 2-claimant contest on a null-owner file authorizes no one. With the
        // claim-based resolver gone there is no owner-vs-claimant guess to make
        // and no legitimate owner to grief — the row is simply null-owner → 403.
        [$victim, $file] = $this->makeWebProfileBanner(stampOwner: false);

        $attacker = User::factory()->create();
        $attacker->forceFill(['profile_banner_file_id' => $file->id])->save();

        $this->actingAs($attacker, 'web');
        $this->assertFalse($this->authorizeFor($file->path), 'Contested null-owner claim must not authorize the attacker.');

        $this->actingAs($victim, 'web');
        $this->assertFalse($this->authorizeFor($file->path), 'Contested null-owner claim fails closed for everyone.');
    }

    public function test_owner_can_download_profile_banner_uploaded_via_mobile_uploads_path(): void
    {
        [$owner, $file] = $this->makeMobileProfileBanner();

        $this->actingAs($owner, 'web');

        $response = $this->invokeDownload($file->path);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('banner-image-bytes', $this->streamedBytes($response));
    }

    public function test_other_member_cannot_download_mobile_uploaded_profile_banner(): void
    {
        // SECURITY: same rule on the uploads/ surface — a second authenticated
        // member is denied, and a claimant cannot squat the file id either. The
        // pre-existing uploads/ profile_banner branch resolved the owner with a
        // bare "which user row references this id" lookup, which a claimant can
        // satisfy; it now goes through the same authoritative resolver.
        [$owner, $file] = $this->makeMobileProfileBanner();

        $attacker = User::factory()->create();
        $attacker->forceFill(['profile_banner_file_id' => $file->id])->save();

        $this->actingAs($attacker, 'web');

        $this->assertDownloadForbidden($file->path);
        $this->assertFalse($this->authorizeFor($file->path));
    }

    public function test_backfill_migration_stamps_only_the_unambiguous_genuine_owner(): void
    {
        // The backfill is what gives EXISTING production banners an authoritative
        // owner (every one of them predates the owner_user_id stamp). Getting it
        // wrong would hand a cover to the wrong user, so pin its exact semantics.
        $soleOwner = User::factory()->create();
        $soleClaimed = $this->makeBannerFile();
        $soleOwner->forceFill(['profile_banner_file_id' => $soleClaimed->id])->save();

        // Two users claim one file → genuine owner is indeterminate → leave null.
        $victim = User::factory()->create();
        $claimant = User::factory()->create();
        $contested = $this->makeBannerFile();
        $victim->forceFill(['profile_banner_file_id' => $contested->id])->save();
        $claimant->forceFill(['profile_banner_file_id' => $contested->id])->save();

        // A non-banner collection must never be touched by a banner backfill.
        $photoUser = User::factory()->create();
        $photo = File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/photos/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => null,
        ]);
        $photoUser->forceFill(['profile_photo_file_id' => $photo->id])->save();

        // An ALREADY-stamped file must not be re-pointed by a later claimant.
        $stampedOwner = User::factory()->create();
        $stamped = $this->makeBannerFile($stampedOwner->id);
        $squatter = User::factory()->create();
        $squatter->forceFill(['profile_banner_file_id' => $stamped->id])->save();

        $migration = require database_path(
            'migrations/tenant/2026_07_14_090000_backfill_owner_user_id_on_profile_banner_files.php'
        );
        $migration->up();

        $this->assertSame(
            $soleOwner->id,
            (int) $soleClaimed->fresh()->owner_user_id,
            'The sole claimant is the genuine owner and must be stamped.',
        );
        $this->assertNull(
            $contested->fresh()->owner_user_id,
            'A contested file must stay null so it keeps failing closed — never guess an owner.',
        );
        $this->assertNull(
            $photo->fresh()->owner_user_id,
            'A profile_photo row must not be touched by the profile_banner backfill.',
        );
        $this->assertSame(
            $stampedOwner->id,
            (int) $stamped->fresh()->owner_user_id,
            'An already-stamped owner must not be overwritten by a squatter.',
        );

        // And the end-to-end consequence: the backfilled owner can now read it.
        $this->actingAs($soleOwner, 'web');
        $this->assertTrue($this->authorizeFor($soleClaimed->path));
    }

    // ---------------------------------------------------------------------
    // Profile-photo file-id IDOR — the SAME class as the banner one above,
    // closed the SAME way (owner_user_id only + backfill, no claim fallback).
    // Both referencing columns are attacker-writable via PATCH /api/v1/me/profile:
    //   - members.profile_photo_file_id (the web profile/photos/ branch)
    //   - users.profile_photo_file_id   (the mobile uploads/ branch)
    // These invoke the authorization DECISION directly (authorizeFor); the full
    // HTTP round-trip 404s in this harness (see authorizeFor()'s note).
    // ---------------------------------------------------------------------

    public function test_owner_can_download_own_web_profile_photo(): void
    {
        // Legitimate access must survive the fix: a member whose OWN photo is
        // owner-stamped (new upload, or post-backfill sole claimant) still reads it.
        [$owner, $file] = $this->makeWebProfilePhoto();

        $this->actingAs($owner, 'web');

        $response = $this->invokeDownload($file->path);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('photo-image-bytes', $this->streamedBytes($response));
    }

    public function test_claiming_another_users_photo_file_id_does_not_authorize_the_claimant(): void
    {
        // SECURITY (the confirmed IDOR): PATCH /api/v1/me/profile validates
        // profile_photo_file_id only as `exists:files,id` + scope=private, so a
        // caller can point their OWN members.profile_photo_file_id at a file they
        // never uploaded. Ownership must come from the authoritative
        // files.owner_user_id — NOT from "whichever member/user row references this
        // id", which is attacker-writable.
        [$victim, $file] = $this->makeWebProfilePhoto();

        // Attacker becomes a member claiming the victim's file id (the exploit's
        // Member::where(profile_photo_file_id)->value(user_id) vector).
        $attacker = User::factory()->create();
        Member::factory()->create([
            'user_id' => $attacker->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($attacker, 'web');
        $this->assertFalse(
            $this->authorizeFor($file->path),
            'A member who merely CLAIMS another user\'s photo file id must not be authorized to read it.',
        );

        // A forged owner-bound signature must fail for the same reason.
        $this->assertFalse($this->authorizeForSignedUid($file->path, $attacker->id));

        // ...and the real owner still reads their own photo.
        $this->actingAs($victim, 'web');
        $this->assertTrue($this->authorizeFor($file->path));
    }

    public function test_orphaned_legacy_photo_cannot_be_squatted_by_a_claimant(): void
    {
        // SECURITY (the reviewer's reproduced exploit): the victim replaces their
        // photo, so the OLD file is orphaned (no live reference) and — if it
        // predates the backfill — stays owner_user_id = NULL. An attacker then
        // PATCHes their OWN members.profile_photo_file_id to that orphaned id,
        // becoming its sole claimant. With no claim-based fallback this must NOT
        // authorize them.
        $victim = User::factory()->create();
        $orphan = $this->makeProfilePhotoFile(); // owner null, no live reference
        Storage::disk('private')->put($orphan->path, 'victim-old-photo-bytes');
        // (victim.profile_photo_file_id intentionally left unset → orphaned.)

        $attacker = User::factory()->create();
        Member::factory()->create([
            'user_id' => $attacker->id,
            'profile_photo_file_id' => $orphan->id,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($attacker, 'web');
        $this->assertFalse(
            $this->authorizeFor($orphan->path),
            'A claimant of an orphaned null-owner photo must be denied (no squat).',
        );
        $this->assertFalse($this->authorizeForSignedUid($orphan->path, $attacker->id));
    }

    public function test_legacy_photo_with_ambiguous_claimants_fails_closed(): void
    {
        // SECURITY: a contested null-owner file authorizes no one. With the
        // claim-based resolver gone there is no owner-vs-claimant guess to make —
        // the row is simply null-owner → 403 for everyone.
        [$victim, $file] = $this->makeWebProfilePhoto(stampOwner: false);

        $attacker = User::factory()->create();
        Member::factory()->create([
            'user_id' => $attacker->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($attacker, 'web');
        $this->assertFalse($this->authorizeFor($file->path), 'Contested null-owner claim must not authorize the attacker.');

        $this->actingAs($victim, 'web');
        $this->assertFalse($this->authorizeFor($file->path), 'Contested null-owner claim fails closed for everyone.');
    }

    public function test_null_owner_photo_fails_closed_even_for_a_sole_claimant(): void
    {
        // SECURITY (fail-closed contract): a photo whose files.owner_user_id is
        // NULL is authorized for NO ONE — not even the single member whose row
        // references it. The backfill stamps every single-claimant legacy photo
        // BEFORE this serves traffic, so a legitimately-owned current photo is
        // never null here — only orphaned/contested legacy rows are.
        [$soleClaimant, $file] = $this->makeWebProfilePhoto(stampOwner: false);

        $this->actingAs($soleClaimant, 'web');
        $this->assertFalse(
            $this->authorizeFor($file->path),
            'A null-owner photo must fail closed even for its sole claimant.',
        );
        $this->assertFalse($this->authorizeForSignedUid($file->path, $soleClaimant->id));
    }

    public function test_claiming_a_mobile_uploaded_photo_file_id_does_not_authorize_the_claimant(): void
    {
        // The uploads/ (mobile) branch resolved the owner from BOTH member- and
        // user-claim columns; both are attacker-writable. Same authoritative
        // resolver now guards it: a user who claims the file via
        // users.profile_photo_file_id is denied; the owner still reads it.
        [$owner, $file] = $this->makeMobileProfilePhoto();

        $attacker = User::factory()->create();
        $attacker->forceFill(['profile_photo_file_id' => $file->id])->save();

        $this->actingAs($attacker, 'web');
        $this->assertFalse(
            $this->authorizeFor($file->path),
            'A user who claims another user\'s mobile-uploaded photo file id must be denied.',
        );

        $this->actingAs($owner, 'web');
        $this->assertTrue($this->authorizeFor($file->path));
    }

    public function test_photo_backfill_migration_stamps_only_the_unambiguous_genuine_owner(): void
    {
        // The backfill gives EXISTING production photos an authoritative owner,
        // across BOTH referencing columns. Pin its exact semantics.

        // (a) Sole claimant via the MEMBER column → stamp members.user_id.
        $memberOwner = User::factory()->create();
        $memberPhoto = $this->makeProfilePhotoFile();
        Member::factory()->create([
            'user_id' => $memberOwner->id,
            'profile_photo_file_id' => $memberPhoto->id,
            'profile_photo_path' => null,
        ]);

        // (b) Sole claimant via the USER column (applicant / imported lead).
        $userOwner = User::factory()->create();
        $userPhoto = $this->makeProfilePhotoFile();
        $userOwner->forceFill(['profile_photo_file_id' => $userPhoto->id])->save();

        // (c) The SAME user claims a file via BOTH its member row AND its user row
        //     → one distinct owner → stamp (not treated as contested).
        $bothOwner = $bothOwnerUser = User::factory()->create();
        $bothPhoto = $this->makeProfilePhotoFile();
        $bothOwnerUser->forceFill(['profile_photo_file_id' => $bothPhoto->id])->save();
        Member::factory()->create([
            'user_id' => $bothOwnerUser->id,
            'profile_photo_file_id' => $bothPhoto->id,
            'profile_photo_path' => null,
        ]);

        // (d) TWO distinct users claim one file → indeterminate → leave null.
        $victim = User::factory()->create();
        $claimant = User::factory()->create();
        $contested = $this->makeProfilePhotoFile();
        $victim->forceFill(['profile_photo_file_id' => $contested->id])->save();
        Member::factory()->create([
            'user_id' => $claimant->id,
            'profile_photo_file_id' => $contested->id,
            'profile_photo_path' => null,
        ]);

        // (e) A non-photo collection must never be touched by a photo backfill.
        $bannerUser = User::factory()->create();
        $banner = $this->makeBannerFile();
        $bannerUser->forceFill(['profile_banner_file_id' => $banner->id])->save();

        // (f) An ALREADY-stamped photo must not be re-pointed by a later claimant.
        $stampedOwner = User::factory()->create();
        $stamped = $this->makeProfilePhotoFile($stampedOwner->id);
        $squatter = User::factory()->create();
        $squatter->forceFill(['profile_photo_file_id' => $stamped->id])->save();

        $migration = require database_path(
            'migrations/tenant/2026_07_14_100000_backfill_owner_user_id_on_profile_photo_files.php'
        );
        $migration->up();

        $this->assertSame($memberOwner->id, (int) $memberPhoto->fresh()->owner_user_id, 'Sole member-claimant is the owner.');
        $this->assertSame($userOwner->id, (int) $userPhoto->fresh()->owner_user_id, 'Sole user-claimant is the owner.');
        $this->assertSame($bothOwner->id, (int) $bothPhoto->fresh()->owner_user_id, 'One user claiming via both columns is a single owner.');
        $this->assertNull($contested->fresh()->owner_user_id, 'A contested photo must stay null — never guess an owner.');
        $this->assertNull($banner->fresh()->owner_user_id, 'A profile_banner row must not be touched by the profile_photo backfill.');
        $this->assertSame($stampedOwner->id, (int) $stamped->fresh()->owner_user_id, 'An already-stamped owner must not be overwritten by a squatter.');

        // End-to-end: the backfilled owner can now read it; the squatter cannot.
        $this->actingAs($memberOwner, 'web');
        $this->assertTrue($this->authorizeFor($memberPhoto->path));
        $this->actingAs($squatter, 'web');
        $this->assertFalse($this->authorizeFor($stamped->path));
    }

    private function makeProfilePhotoFile(?int $ownerUserId = null): File
    {
        return File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/photos/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $ownerUserId,
        ]);
    }

    /**
     * A web-uploaded profile photo: private disk, collection profile_photo, path
     * profile/photos/<uuid>.jpg, owned via members.profile_photo_file_id.
     *
     * @return array{0: User, 1: File}
     */
    private function makeWebProfilePhoto(bool $stampOwner = true): array
    {
        $owner = User::factory()->create();

        $file = $this->makeProfilePhotoFile($stampOwner ? $owner->id : null);
        Storage::disk('private')->put($file->path, 'photo-image-bytes');

        Member::factory()->create([
            'user_id' => $owner->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        return [$owner->fresh(), $file];
    }

    /**
     * A mobile-API-uploaded profile photo (uploads/profile_photo/), owned via
     * users.profile_photo_file_id.
     *
     * @return array{0: User, 1: File}
     */
    private function makeMobileProfilePhoto(bool $stampOwner = true): array
    {
        $owner = User::factory()->create();

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $stampOwner ? $owner->id : null,
        ]);
        Storage::disk('private')->put($file->path, 'photo-image-bytes');

        $owner->forceFill(['profile_photo_file_id' => $file->id, 'profile_photo_path' => null])->save();

        return [$owner->fresh(), $file];
    }

    private function makeBannerFile(?int $ownerUserId = null): File
    {
        return File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/banners/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_banner',
            'owner_user_id' => $ownerUserId,
        ]);
    }

    /**
     * A web/admin-uploaded cover banner: private disk, collection profile_banner,
     * path profile/banners/<uuid>.jpg, owned via users.profile_banner_file_id.
     *
     * @return array{0: User, 1: File}
     */
    private function makeWebProfileBanner(bool $stampOwner = true): array
    {
        $owner = User::factory()->create();

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/banners/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_banner',
            'owner_user_id' => $stampOwner ? $owner->id : null,
        ]);
        Storage::disk('private')->put($file->path, 'banner-image-bytes');

        $owner->forceFill([
            'profile_banner_file_id' => $file->id,
            'profile_banner_path' => null,
        ])->save();

        return [$owner->fresh(), $file];
    }

    /**
     * A mobile-API-uploaded cover banner (POST /api/v1/files → uploads/<collection>/).
     *
     * @return array{0: User, 1: File}
     */
    private function makeMobileProfileBanner(): array
    {
        $owner = User::factory()->create();

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_banner/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_banner',
            'owner_user_id' => $owner->id,
        ]);
        Storage::disk('private')->put($file->path, 'banner-image-bytes');

        $owner->forceFill([
            'profile_banner_file_id' => $file->id,
            'profile_banner_path' => null,
        ])->save();

        return [$owner->fresh(), $file];
    }

    /**
     * Drain a streamed download response into a string so a test can assert the
     * actual bytes served, not merely the status code.
     */
    private function streamedBytes(Response $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    /**
     * Authorization decision for an anonymous request carrying a signed `uid`.
     */
    private function authorizeForSignedUid(string $path, int $uid): bool
    {
        $controller = new PrivateFileDownloadController;
        $method = new \ReflectionMethod($controller, 'authorizedForPath');
        $method->setAccessible(true);

        return (bool) $method->invoke(
            $controller,
            Request::create('/files/private/'.$path, 'GET', ['uid' => $uid]),
            $path,
        );
    }

    /**
     * Invoke the private-file download controller directly (the tenant route
     * 404s in the local harness) and return the response.
     *
     * @param  array<string, mixed>  $query
     */
    private function invokeDownload(string $path, array $query = []): Response
    {
        $request = Request::create('/files/private/'.$path, 'GET', $query);

        return (new PrivateFileDownloadController)->show($request, $path);
    }

    /**
     * Assert that the controller aborts with 403 for the given path/query.
     *
     * @param  array<string, mixed>  $query
     */
    private function assertDownloadForbidden(string $path, array $query = []): void
    {
        try {
            $this->invokeDownload($path, $query);
            $this->fail('Expected download of ['.$path.'] to be forbidden.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode(), 'Expected 403, got '.$e->getStatusCode());
        }
    }

    /**
     * @return array{0: User, 1: AdrReport, 2: string}
     */
    private function makeAdrAttachment(): array
    {
        // Fake the private disk inside the initialized tenant context so the
        // controller's $disk->exists() check resolves to the same fake store.
        Storage::fake('private');

        $owner = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create([
            'user_id' => $owner->id,
            'is_active' => true,
        ]);
        $report = AdrReport::factory()->create(['member_id' => $member->id]);

        $path = 'adr/reports/'.$report->id.'/'.Str::uuid()->toString().'.jpg';
        AdrReportAttachment::factory()->create([
            'adr_report_id' => $report->id,
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'report.jpg',
            'mime_type' => 'image/jpeg',
        ]);
        Storage::disk('private')->put($path, 'medical-image-bytes');

        return [$owner, $report, $path];
    }

    /**
     * @return array{0: User, 1: MemberDocument, 2: File}
     */
    private function makeMemberDocument(): array
    {
        $owner = User::factory()->create(['is_member' => true]);
        $type = MembershipType::factory()->create();
        $member = Member::factory()->create([
            'user_id' => $owner->id,
            'membership_type_id' => $type->id,
        ]);
        $membership = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
        ]);

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/member_document/'.Str::uuid()->toString().'.pdf',
            'scope' => 'private',
            'collection' => 'member_document',
        ]);
        Storage::disk('private')->put($file->path, 'document-bytes');

        $documentType = DocumentType::factory()->create();
        $document = MemberDocument::query()->create([
            'membership_id' => $membership->id,
            'document_type_id' => $documentType->id,
            'file_id' => $file->id,
            'status' => 'pending',
            'uploaded_by' => $owner->id,
        ]);

        return [$owner, $document->fresh(['file', 'membership.member']), $file];
    }
}
