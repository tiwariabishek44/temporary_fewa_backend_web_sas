<?php

use App\Models\AdBanner;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointRun;
use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\BoardMember;
use App\Models\BusinessListing;
use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\DeviceToken;
use App\Models\DocumentType;
use App\Models\Domain;
use App\Models\Download;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\EventRegistration;
use App\Models\File;
use App\Models\FoundingMember;
use App\Models\FrCampaign;
use App\Models\FrDonation;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Invoice;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipType;
use App\Models\News;
use App\Models\NewsCategory;
use App\Models\Notice;
use App\Models\Notification;
use App\Models\NotificationRecipient;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PressRelease;
use App\Models\PressReleaseCategory;
use App\Models\RegistrationField;
use App\Models\SuperadminUser;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\TenantTestCredential;
use App\Models\User;
use App\Models\VisionPage;
use App\Support\ApiTester\HeaderRedactor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

$domain = 'xyz.fewaoms.com';
$tenantDomain = 'xyz';
$baseUrl = "https://{$domain}";
$testedAt = now()->toIso8601String();
$reportPath = '/tmp/xyz-api-live-audit-2026-05-12.md';
$password = 'ApiTest#2026!';

config(['platform.api_tester.target_tenant_domain' => $domain]);
URL::forceRootUrl($baseUrl);
URL::forceScheme('https');

$actor = SuperadminUser::query()->first();
if (! $actor) {
    $actor = SuperadminUser::query()->create([
        'name' => 'API Audit Bot',
        'email' => 'api-audit-bot@fewaoms.com',
        'password' => Hash::make(Str::random(32)),
        'is_active' => true,
    ]);
}

$tenant = Tenant::query()
    ->whereHas('domains', fn ($q) => $q->whereIn('domain', [$domain, $tenantDomain]))
    ->orWhere('id', 'xyz')
    ->orWhere('slug', 'xyz')
    ->firstOrFail();

TenantModule::query()->updateOrCreate(
    ['tenant_id' => $tenant->id, 'module_key' => 'fund_raiser'],
    [
        'is_installed' => true,
        'is_locked_by_plan' => false,
        'installed_at' => now(),
        'uninstalled_at' => null,
        'install_metadata' => ['enabled_for' => '2026-05-12 xyz API audit'],
    ],
);

tenancy()->initialize($tenant);

$fixture = seedTenantFixture($password);
$registeredToken = rotateCredential($tenant, 'Staff', $fixture['registered_user'], $password, true);
$memberToken = rotateCredential($tenant, 'Member', $fixture['member_user'], $password, false);
$applicantToken = issueToken($fixture['applicant_user'], 'api-audit-applicant');
$applicationToken = issueToken($fixture['application_user'], 'api-audit-application');
$profileToken = issueToken($fixture['profile_user'], 'api-audit-profile');

tenancy()->end();

$endpoints = ApiEndpoint::query()
    ->where('is_orphaned', false)
    ->orderBy('uri')
    ->orderByRaw("FIELD(method, 'GET', 'POST', 'PATCH', 'PUT', 'DELETE')")
    ->get();

$rows = [];
$successes = 0;
$failures = 0;
$skipped = 0;
$publicCount = 0;
$registeredCount = 0;
$memberCount = 0;
$requestCount = 0;

echo "Testing {$endpoints->count()} endpoints on {$baseUrl}\n";

foreach ($endpoints as $index => $endpoint) {
    $authType = authTypeFor($endpoint);

    if ($endpoint->uri === 'api/v1/auth/google') {
        $skipped++;
        $rows[] = [
            'method' => $endpoint->method,
            'url' => "{$baseUrl}/{$endpoint->uri}",
            'passed' => false,
            'skipped' => true,
            'status' => 'SKIP',
            'auth_type' => $authType,
            'failed_reason' => '',
            'note' => 'Skipped per request: Google auth does not need live testing.',
        ];
        printf(
            "[%03d/%03d] %s %s => SKIP\n",
            $index + 1,
            $endpoints->count(),
            $endpoint->method,
            $endpoint->uri,
        );
        continue;
    }

    if ($authType === 'public') {
        $publicCount++;
    } elseif ($authType === 'registered') {
        $registeredCount++;
    } else {
        $memberCount++;
    }

    $requestCount++;
    maybePauseForThrottle($requestCount);

    tenancy()->initialize($tenant);
    try {
        prepareBeforeEndpoint($endpoint, $fixture);
    } finally {
        tenancy()->end();
    }

    $request = buildRequest($endpoint, $fixture);
    $token = tokenForEndpoint($endpoint, $authType, $registeredToken, $memberToken, $applicantToken, $applicationToken, $profileToken);

    $result = runEndpoint($endpoint, $baseUrl, $request, $authType, $token, $actor);
    $passed = $result['status'] >= 200 && $result['status'] < 300;

    if ($passed) {
        $successes++;
        updateEndpointDescription($endpoint, $domain, $testedAt, $result['body']);
    } else {
        $failures++;
    }

    $rows[] = [
        'method' => $endpoint->method,
        'url' => $result['url'],
        'passed' => $passed,
        'skipped' => false,
        'status' => $result['status'],
        'auth_type' => $authType,
        'failed_reason' => $passed ? '' : failureReason($result),
        'note' => noteFor($endpoint, $passed, $result),
    ];

        printf(
            "[%03d/%03d] %s %s => %s %s\n",
        $index + 1,
        $endpoints->count(),
        $endpoint->method,
        $endpoint->uri,
        $result['status'] ?: 'ERR',
        $passed ? 'PASS' : 'FAIL'
    );
}

writeReport($reportPath, $domain, $testedAt, $rows, $successes, $failures, $skipped);

echo "Done. Passed={$successes} Failed={$failures} Skipped={$skipped} Report={$reportPath}\n";

function seedTenantFixture(string $password): array
{
    $now = now();
    $provinceId = DB::table('provinces')->value('id');
    $districtId = DB::table('districts')->value('id');
    $localLevelId = DB::table('local_levels')->value('id');

    $imageBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=', true);
    $pdfBytes = "%PDF-1.1\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    Storage::disk('public')->put('api-test/xyz-pixel.png', $imageBytes);
    Storage::disk('private')->put('api-test/xyz-document.pdf', $pdfBytes);
    Storage::disk('private')->put('api-test/xyz-receipt.pdf', $pdfBytes);
    Storage::disk('private')->put('api-test/xyz-invoice.pdf', $pdfBytes);
    makePrivateAuditFilesReadable();
    writeCentralPrivateFile('api-test/xyz-document.pdf', $pdfBytes);
    writeCentralPrivateFile('api-test/xyz-receipt.pdf', $pdfBytes);
    writeCentralPrivateFile('api-test/xyz-invoice.pdf', $pdfBytes);

    $image = File::query()->updateOrCreate(
        ['disk' => 'public', 'path' => 'api-test/xyz-pixel.png'],
        [
            'original_name' => 'xyz-pixel.png',
            'mime_type' => 'image/png',
            'size' => strlen((string) $imageBytes),
            'scope' => 'public',
            'collection' => 'api-test',
        ],
    );
    $documentFile = File::query()->updateOrCreate(
        ['disk' => 'private', 'path' => 'api-test/xyz-document.pdf'],
        [
            'original_name' => 'xyz-document.pdf',
            'mime_type' => 'application/pdf',
            'size' => strlen($pdfBytes),
            'scope' => 'private',
            'collection' => 'api-test',
        ],
    );
    $receiptFile = File::query()->updateOrCreate(
        ['disk' => 'private', 'path' => 'api-test/xyz-receipt.pdf'],
        [
            'original_name' => 'xyz-receipt.pdf',
            'mime_type' => 'application/pdf',
            'size' => strlen($pdfBytes),
            'scope' => 'private',
            'collection' => 'api-test',
        ],
    );
    $invoiceFile = File::query()->updateOrCreate(
        ['disk' => 'private', 'path' => 'api-test/xyz-invoice.pdf'],
        [
            'original_name' => 'xyz-invoice.pdf',
            'mime_type' => 'application/pdf',
            'size' => strlen($pdfBytes),
            'scope' => 'private',
            'collection' => 'api-test',
        ],
    );

    $type = MembershipType::query()->updateOrCreate(
        ['code_numeric' => 9001],
        [
            'code_numeric' => 9001,
            'name_en' => 'API Test Membership',
            'name_ne' => 'API Test Membership',
            'default_renewal_charge' => 100,
            'period_months' => 12,
            'order_index' => 1,
            'description_en' => 'API test membership type.',
            'description_ne' => 'API test membership type.',
            'is_active' => true,
            'is_lifetime' => false,
            'payment_mode' => 'paid',
            'auto_approve' => true,
            'auto_renew_free' => false,
        ],
    );
    foreach ([
        'user_name' => 'Full name',
        'user_address' => 'Address',
    ] as $code => $label) {
        RegistrationField::query()->updateOrCreate(
            ['code' => $code],
            [
                'field_type' => RegistrationField::TYPE_TEXT,
                'label_en' => $label,
                'label_ne' => $label,
                'placeholder_en' => $label,
                'placeholder_ne' => $label,
                'help_text_en' => 'Seeded for xyz API testing.',
                'help_text_ne' => 'Seeded for xyz API testing.',
                'options' => [],
                'validation_rules' => [],
                'order_index' => $code === 'user_name' ? 1 : 2,
                'for_membership_type_ids' => [$type->id],
                'is_active' => true,
            ],
        );
    }

    $registered = User::query()->updateOrCreate(
        ['email' => 'api-registered-xyz@fewaoms.com'],
        [
            'name' => 'XYZ API Registered User',
            'password' => $password,
            'preferred_locale' => 'en',
            'phone' => '9800001001',
            'phone_verified_at' => $now,
            'is_admin' => false,
            'is_member' => false,
            'is_active' => true,
            'registered_at' => $now,
            'profile_completed_at' => $now,
        ],
    );

    $applicant = User::query()->updateOrCreate(
        ['email' => 'api-applicant-xyz@fewaoms.com'],
        [
            'name' => 'XYZ API Applicant User',
            'password' => $password,
            'preferred_locale' => 'en',
            'phone' => '9800001002',
            'phone_verified_at' => $now,
            'is_admin' => false,
            'is_member' => false,
            'is_active' => true,
            'registered_at' => $now,
            'profile_completed_at' => $now,
        ],
    );

    $applicationUser = User::query()->updateOrCreate(
        ['email' => 'api-application-xyz@fewaoms.com'],
        [
            'name' => 'XYZ API Application User',
            'password' => $password,
            'preferred_locale' => 'en',
            'phone' => '9800001005',
            'phone_verified_at' => $now,
            'is_admin' => false,
            'is_member' => false,
            'is_active' => true,
            'registered_at' => $now,
            'profile_completed_at' => null,
        ],
    );

    $profileUser = User::query()->updateOrCreate(
        ['email' => 'api-profile-xyz@fewaoms.com'],
        [
            'name' => 'XYZ API Profile User',
            'password' => $password,
            'preferred_locale' => 'en',
            'phone' => '9800001006',
            'phone_verified_at' => $now,
            'is_admin' => false,
            'is_member' => false,
            'is_active' => true,
            'registered_at' => $now,
            'profile_completed_at' => null,
        ],
    );

    $memberUser = User::query()->updateOrCreate(
        ['email' => 'api-member-xyz@fewaoms.com'],
        [
            'name' => 'XYZ API Member User',
            'password' => $password,
            'preferred_locale' => 'en',
            'phone' => '9800001003',
            'phone_verified_at' => $now,
            'is_admin' => false,
            'is_member' => true,
            'is_active' => true,
            'registered_at' => $now,
            'profile_completed_at' => $now,
        ],
    );

    $otherUser = User::query()->updateOrCreate(
        ['email' => 'api-chat-peer-xyz@fewaoms.com'],
        [
            'name' => 'XYZ API Chat Peer',
            'password' => $password,
            'preferred_locale' => 'en',
            'phone' => '9800001004',
            'phone_verified_at' => $now,
            'is_admin' => false,
            'is_member' => true,
            'is_active' => true,
            'registered_at' => $now,
            'profile_completed_at' => $now,
        ],
    );

    $member = Member::query()->updateOrCreate(
        ['user_id' => $memberUser->id],
        [
            'membership_type_id' => $type->id,
            'is_lifetime' => false,
            'member_code' => 'XYZ001',
            'is_active' => true,
            'account_source' => Member::ACCOUNT_SOURCE_ADMIN_MANUAL,
            'documents_pending' => false,
            'province_id' => $provinceId,
            'district_id' => $districtId,
            'local_level_id' => $localLevelId,
        ],
    );

    $membership = Membership::query()->updateOrCreate(
        ['member_id' => $member->id, 'membership_type_id' => $type->id, 'status' => 'active'],
        [
            'term_start' => now()->subMonths(11)->toDateString(),
            'term_end' => now()->addMonth()->toDateString(),
            'is_lifetime' => false,
            'approved_at' => $now,
            'term_generation_source' => 'api_audit',
        ],
    );

    $approvedRequest = MembershipRequest::query()->updateOrCreate(
        ['user_id' => $memberUser->id, 'membership_type_id' => $type->id, 'status' => 'approved'],
        [
            'name' => $memberUser->name,
            'user_name' => $memberUser->name,
            'email' => $memberUser->email,
            'phone' => $memberUser->phone,
            'user_address' => 'API Test Address',
            'province_id' => $provinceId,
            'district_id' => $districtId,
            'local_level_id' => $localLevelId,
            'custom_field_values' => [],
            'payment_status' => 'paid',
            'submitted_via' => 'admin_manual',
            'submitted_at' => $now,
            'reviewed_at' => $now,
            'status_changed_at' => $now,
        ],
    );

    $draftRequest = MembershipRequest::query()->updateOrCreate(
        ['user_id' => $applicant->id, 'membership_type_id' => $type->id, 'status' => 'draft'],
        [
            'name' => $applicant->name,
            'user_name' => $applicant->name,
            'email' => $applicant->email,
            'phone' => $applicant->phone,
            'user_address' => 'API Test Address',
            'province_id' => $provinceId,
            'district_id' => $districtId,
            'local_level_id' => $localLevelId,
            'custom_field_values' => [],
            'payment_status' => 'not_required',
            'submitted_via' => 'self_service',
            'status_changed_at' => $now,
        ],
    );

    $registeredRequest = MembershipRequest::query()->updateOrCreate(
        ['user_id' => $registered->id, 'membership_type_id' => $type->id, 'status' => 'draft'],
        [
            'name' => $registered->name,
            'user_name' => $registered->name,
            'email' => $registered->email,
            'phone' => $registered->phone,
            'user_address' => 'API Test Address',
            'province_id' => $provinceId,
            'district_id' => $districtId,
            'local_level_id' => $localLevelId,
            'custom_field_values' => [],
            'payment_status' => 'not_required',
            'submitted_via' => 'self_service',
            'status_changed_at' => $now,
        ],
    );

    $documentType = DocumentType::query()->updateOrCreate(
        ['code' => 'api_test_doc'],
        [
            'name_en' => 'API Test Document',
            'name_ne' => 'API Test Document',
            'description_en' => 'API test document.',
            'description_ne' => 'API test document.',
            'is_required' => true,
            'allowed_mime' => ['application/pdf'],
            'max_size_kb' => 5120,
            'order_index' => 1,
            'for_membership_type_ids' => [$type->id],
            'is_active' => true,
        ],
    );

    $memberDocument = MemberDocument::query()->updateOrCreate(
        ['membership_id' => $membership->id, 'document_type_id' => $documentType->id],
        [
            'file_id' => $documentFile->id,
            'status' => 'approved',
            'uploaded_by' => $memberUser->id,
            'reviewed_at' => $now,
        ],
    );
    foreach ([$draftRequest, $registeredRequest] as $requestDocumentOwner) {
        MembershipRequestDocument::query()->updateOrCreate(
            [
                'membership_request_id' => $requestDocumentOwner->id,
                'document_type_id' => $documentType->id,
            ],
            [
                'filepath' => 'api-test/xyz-document.pdf',
                'original_name' => 'xyz-document.pdf',
                'mime_type' => 'application/pdf',
                'filesize' => strlen($pdfBytes),
                'status' => 'pending',
                'review_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
            ],
        );
    }

    $newsCategory = NewsCategory::query()->updateOrCreate(
        ['slug' => 'api-test-news'],
        ['name_en' => 'API Test News', 'name_ne' => 'API Test News', 'order_index' => 1, 'is_active' => true],
    );
    $news = News::query()->updateOrCreate(
        ['slug' => 'api-test-news-item'],
        [
            'title_en' => 'API Test News Item',
            'title_ne' => 'API Test News Item',
            'summary_en' => 'Seeded for xyz API testing.',
            'summary_ne' => 'Seeded for xyz API testing.',
            'body_en' => 'This news item is seeded for live API response testing.',
            'body_ne' => 'This news item is seeded for live API response testing.',
            'hero_media_id' => $image->id,
            'publish_status' => 'published',
            'is_featured' => true,
            'published_at' => now()->subDay(),
        ],
    );
    $news->categories()->syncWithoutDetaching([$newsCategory->id]);

    $notice = Notice::query()->updateOrCreate(
        ['title_en' => 'API Test Notice'],
        [
            'title_ne' => 'API Test Notice',
            'body_en' => 'Seeded for xyz API testing.',
            'body_ne' => 'Seeded for xyz API testing.',
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addMonth(),
            'publish_status' => 'published',
            'channel_mask' => 1,
            'published_at' => now()->subDay(),
            'priority' => 'normal',
            'delivery_environment' => 'production',
        ],
    );

    $eventCategory = EventCategory::query()->updateOrCreate(
        ['slug' => 'api-test-events'],
        ['name_en' => 'API Test Events', 'name_ne' => 'API Test Events', 'order_index' => 1, 'is_active' => true],
    );
    $event = Event::query()->updateOrCreate(
        ['slug' => 'api-test-event'],
        [
            'title_en' => 'API Test Event',
            'title_ne' => 'API Test Event',
            'summary_en' => 'Seeded for xyz API testing.',
            'summary_ne' => 'Seeded for xyz API testing.',
            'body_en' => 'This event is seeded for live API response testing.',
            'body_ne' => 'This event is seeded for live API response testing.',
            'venue_en' => 'Fewa API Hall',
            'venue_ne' => 'Fewa API Hall',
            'starts_at' => now()->addMonth(),
            'ends_at' => now()->addMonth()->addHours(2),
            'registration_opens_at' => now()->subDay(),
            'registration_closes_at' => now()->addWeeks(2),
            'capacity' => 100,
            'is_members_only' => false,
            'is_featured' => true,
            'hero_media_id' => $image->id,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ],
    );
    $event->categories()->syncWithoutDetaching([$eventCategory->id]);

    $pressCategory = PressReleaseCategory::query()->updateOrCreate(
        ['slug' => 'api-test-press'],
        ['name_en' => 'API Test Press', 'name_ne' => 'API Test Press', 'order_index' => 1, 'is_active' => true],
    );
    $press = PressRelease::query()->updateOrCreate(
        ['slug' => 'api-test-press-release'],
        [
            'title_en' => 'API Test Press Release',
            'title_ne' => 'API Test Press Release',
            'summary_en' => 'Seeded for xyz API testing.',
            'summary_ne' => 'Seeded for xyz API testing.',
            'body_en' => 'This press release is seeded for live API response testing.',
            'body_ne' => 'This press release is seeded for live API response testing.',
            'hero_media_id' => $image->id,
            'source_organization_en' => 'Fewa OMS',
            'source_organization_ne' => 'Fewa OMS',
            'contact_name' => 'API Test',
            'contact_email' => 'api-test@fewaoms.com',
            'contact_phone' => '9800001000',
            'official_document_id' => $documentFile->id,
            'publish_status' => 'published',
            'is_featured' => true,
            'published_at' => now()->subDay(),
        ],
    );
    $press->categories()->syncWithoutDetaching([$pressCategory->id]);

    $download = Download::query()->updateOrCreate(
        ['title_en' => 'API Test Download'],
        [
            'title_ne' => 'API Test Download',
            'description_en' => 'Seeded for xyz API testing.',
            'description_ne' => 'Seeded for xyz API testing.',
            'file_id' => $documentFile->id,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
            'download_count' => 0,
            'sort_order' => 1,
        ],
    );

    $album = MediaAlbum::query()->updateOrCreate(
        ['title_en' => 'API Test Album'],
        [
            'title_ne' => 'API Test Album',
            'description_en' => 'Seeded for xyz API testing.',
            'description_ne' => 'Seeded for xyz API testing.',
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
            'is_featured' => true,
            'order_index' => 1,
            'cover_file_id' => $image->id,
        ],
    );
    MediaItem::query()->updateOrCreate(
        ['media_album_id' => $album->id, 'file_id' => $image->id],
        [
            'title_en' => 'API Test Image',
            'title_ne' => 'API Test Image',
            'caption_en' => 'Seeded for xyz API testing.',
            'caption_ne' => 'Seeded for xyz API testing.',
            'order_index' => 1,
            'is_active' => true,
        ],
    );

    BoardMember::query()->updateOrCreate(
        ['full_name_en' => 'API Test Board Member'],
        [
            'full_name_ne' => 'API Test Board Member',
            'role_title_en' => 'Board Member',
            'role_title_ne' => 'Board Member',
            'photo_path' => 'storage/api-test/xyz-pixel.png',
            'bio_en' => 'Seeded for xyz API testing.',
            'bio_ne' => 'Seeded for xyz API testing.',
            'order_index' => 1,
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ],
    );
    FoundingMember::query()->updateOrCreate(
        ['full_name_en' => 'API Test Founding Member'],
        [
            'full_name_ne' => 'API Test Founding Member',
            'photo_path' => 'storage/api-test/xyz-pixel.png',
            'bio_en' => 'Seeded for xyz API testing.',
            'bio_ne' => 'Seeded for xyz API testing.',
            'order_index' => 1,
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ],
    );
    VisionPage::query()->updateOrCreate(
        ['slug' => 'vision'],
        [
            'title_en' => 'Vision',
            'title_ne' => 'Vision',
            'body_en' => 'Seeded vision page for xyz API testing.',
            'body_ne' => 'Seeded vision page for xyz API testing.',
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ],
    );

    $slot = BannerSlot::query()->updateOrCreate(
        ['code' => 'mobile_home'],
        ['name_en' => 'Mobile Home', 'name_ne' => 'Mobile Home', 'max_items' => 5, 'is_active' => true],
    );
    $banner = Banner::query()->updateOrCreate(
        ['title_en' => 'API Test Banner'],
        [
            'title_ne' => 'API Test Banner',
            'alt_text_en' => 'API Test Banner',
            'alt_text_ne' => 'API Test Banner',
            'image_file_id' => $image->id,
            'click_url' => 'https://fewaoms.com',
            'publish_status' => 'published',
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addMonth(),
            'published_at' => now()->subDay(),
        ],
    );
    BannerSlotAssignment::query()->updateOrCreate(
        ['banner_id' => $banner->id, 'banner_slot_id' => $slot->id],
        ['weight' => 1, 'order_index' => 1, 'is_active' => true],
    );

    $adBanner = AdBanner::query()->updateOrCreate(
        ['title' => 'API Test Ad Banner'],
        [
            'image_file_id' => $image->id,
            'redirect_url' => 'https://fewaoms.com',
            'show_from' => now()->subDay(),
            'show_until' => now()->addMonth(),
            'is_active' => true,
            'target_pages' => ['home', 'members', 'news', 'notice', 'events'],
            'show_as_overlay' => true,
            'show_on_web' => true,
            'show_on_mobile' => true,
        ],
    );

    $business = BusinessListing::query()->updateOrCreate(
        ['user_id' => $memberUser->id],
        [
            'business_name' => 'XYZ API Test Business',
            'slug' => 'xyz-api-test-business',
            'phone_primary' => '9800001999',
            'province_id' => $provinceId,
            'district_id' => $districtId,
            'local_level_id' => $localLevelId,
            'status' => BusinessListing::STATUS_ACTIVE,
            'submitted_at' => $now,
            'approved_at' => $now,
        ],
    );
    $registeredBusiness = BusinessListing::query()->updateOrCreate(
        ['user_id' => $registered->id],
        [
            'business_name' => 'XYZ API Registered Business',
            'slug' => 'xyz-api-registered-business',
            'phone_primary' => '9800001005',
            'province_id' => $provinceId,
            'district_id' => $districtId,
            'local_level_id' => $localLevelId,
            'status' => BusinessListing::STATUS_ACTIVE,
            'submitted_at' => $now,
            'approved_at' => $now,
        ],
    );

    $paymentMethod = PaymentMethod::query()->where('is_active', true)->first()
        ?: PaymentMethod::query()->create([
            'code' => 'manual_slip',
            'driver' => 'manual_slip',
            'name_en' => 'Manual Slip',
            'name_ne' => 'Manual Slip',
            'instructions_en' => 'Upload a payment slip.',
            'instructions_ne' => 'Upload a payment slip.',
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

    $invoice = Invoice::query()->updateOrCreate(
        ['reference_no' => 'XYZ-API-INV-001'],
        [
            'membership_request_id' => $approvedRequest->id,
            'member_id' => $member->id,
            'membership_term_id' => $membership->id,
            'invoice_type' => 'initial',
            'payment_method_id' => $paymentMethod->id,
            'amount_npr' => 100,
            'status' => Invoice::STATUS_ISSUED,
            'issued_at' => $now,
            'due_at' => now()->addDays(7),
            'notes' => 'Seeded for xyz API testing.',
            'pdf_file_id' => $invoiceFile->id,
        ],
    );

    $payment = Payment::query()->updateOrCreate(
        ['txn_ref' => 'XYZ-API-PAY-001'],
        [
            'invoice_id' => $invoice->id,
            'payment_method_id' => $paymentMethod->id,
            'method' => Payment::METHOD_MANUAL_SLIP,
            'source' => Payment::SOURCE_MANUAL_SLIP,
            'amount_npr' => 100,
            'status' => Payment::STATUS_SUCCEEDED,
            'review_channel' => 'manual',
            'slip_file_id' => $documentFile->id,
            'receipt_file_id' => $receiptFile->id,
            'slip_original_name' => 'xyz-document.pdf',
            'slip_mime' => 'application/pdf',
            'slip_size' => $documentFile->size,
            'submitted_by' => $memberUser->id,
            'submitted_at' => $now,
            'reviewed_at' => $now,
        ],
    );

    $ticket = SupportTicket::query()->updateOrCreate(
        ['reference' => 'XYZ-API-TICKET-001'],
        [
            'user_id' => $registered->id,
            'member_id' => null,
            'subject' => 'API Test Support Ticket',
            'category' => SupportTicket::CATEGORY_GENERAL,
            'status' => 'open',
        ],
    );
    SupportTicketMessage::query()->updateOrCreate(
        ['ticket_id' => $ticket->id, 'sender_type' => 'user', 'sender_user_id' => $registered->id, 'body' => 'Seeded support message.'],
        ['attachment_file_id' => null],
    );

    $chat = Chat::query()->updateOrCreate(
        ['type' => Chat::TYPE_GROUP, 'name' => 'XYZ API Test Chat'],
        [
            'description' => 'Seeded for xyz API testing.',
            'visibility' => 'private',
            'origin' => 'api_audit',
            'write_mode' => 'all',
            'created_by_type' => 'user',
            'created_by_user_id' => $registered->id,
            'is_active' => true,
            'is_discoverable' => false,
            'is_all_members' => false,
            'last_message_at' => $now,
        ],
    );
    foreach ([$registered, $otherUser] as $participantUser) {
        ChatParticipant::query()->updateOrCreate(
            ['chat_id' => $chat->id, 'participant_type' => 'user', 'user_id' => $participantUser->id],
            ['role' => 'member', 'joined_at' => $now, 'left_at' => null],
        );
    }
    $chatMessage = ChatMessage::query()->updateOrCreate(
        ['chat_id' => $chat->id, 'sender_type' => 'user', 'sender_user_id' => $registered->id, 'body' => 'Seeded chat message.'],
        ['created_at' => $now, 'updated_at' => $now],
    );

    $notification = Notification::query()->updateOrCreate(
        ['user_id' => $registered->id, 'topic' => 'api_test', 'type' => 'api_test'],
        [
            'title_en' => 'API Test Notification',
            'title_ne' => 'API Test Notification',
            'body_en' => 'Seeded for xyz API testing.',
            'body_ne' => 'Seeded for xyz API testing.',
            'link' => '/dashboard',
            'channel_mask' => 1,
            'sent_at' => $now,
        ],
    );
    NotificationRecipient::query()->updateOrCreate(
        ['notification_id' => $notification->id, 'user_id' => $registered->id],
        [
            'status' => NotificationRecipient::STATUS_SENT,
            'delivered_at' => $now,
        ],
    );

    $campaign = FrCampaign::query()->updateOrCreate(
        ['slug' => 'api-test-campaign'],
        [
            'title_en' => 'API Test Campaign',
            'title_ne' => 'API Test Campaign',
            'summary_en' => 'Seeded for xyz API testing.',
            'summary_ne' => 'Seeded for xyz API testing.',
            'body_en' => 'This campaign is seeded for live API response testing.',
            'body_ne' => 'This campaign is seeded for live API response testing.',
            'goal_amount_npr' => 10000,
            'min_donation_npr' => 10,
            'max_donation_npr' => 100000,
            'hero_media_id' => $image->id,
            'status' => FrCampaign::STATUS_ACTIVE,
            'published_at' => now()->subDay(),
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'allow_guest_donations' => true,
            'show_donor_names' => true,
            'show_progress_bar' => true,
            'is_featured' => true,
        ],
    );
    $campaign->paymentMethods()->syncWithoutDetaching([$paymentMethod->id]);
    $donation = FrDonation::query()->updateOrCreate(
        ['reference_no' => 'XYZ-API-DON-001'],
        [
            'fr_campaign_id' => $campaign->id,
            'user_id' => $memberUser->id,
            'donor_name' => $memberUser->name,
            'donor_email' => $memberUser->email,
            'donor_phone' => $memberUser->phone,
            'amount_npr' => 100,
            'message' => 'Seeded donation.',
            'is_anonymous' => false,
            'status' => FrDonation::STATUS_CONFIRMED,
        ],
    );
    $registeredDonation = FrDonation::query()->updateOrCreate(
        ['reference_no' => 'XYZ-API-DON-REG-001'],
        [
            'fr_campaign_id' => $campaign->id,
            'user_id' => $registered->id,
            'donor_name' => $registered->name,
            'donor_email' => $registered->email,
            'donor_phone' => $registered->phone,
            'amount_npr' => 125,
            'message' => 'Seeded registered donation.',
            'is_anonymous' => false,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
        ],
    );
    $guestDonation = FrDonation::query()->updateOrCreate(
        ['reference_no' => 'XYZ-API-DON-GUEST-001'],
        [
            'fr_campaign_id' => $campaign->id,
            'user_id' => null,
            'donor_name' => 'Guest Donor',
            'donor_email' => 'guest-donor@fewaoms.com',
            'donor_phone' => '9800001777',
            'amount_npr' => 150,
            'message' => 'Seeded guest donation.',
            'is_anonymous' => false,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
        ],
    );

    $certificate = null;
    if (Schema::hasTable('certificate_templates')) {
        $certificateTemplate = CertificateTemplate::query()->updateOrCreate(
            ['slug' => 'api-test-certificate'],
            [
                'name' => 'API Test Certificate',
                'is_default' => false,
                'width' => 1123,
                'height' => 794,
                'header_config' => [],
                'title_config' => [],
                'body_config' => [],
                'footer_config' => [],
                'options_json' => [],
            ],
        );
        $certificate = CertificateIssue::query()->updateOrCreate(
            ['serial' => 'XYZ-API-CERT-001'],
            [
                'template_id' => $certificateTemplate->id,
                'member_id' => $member->id,
                'membership_id' => $membership->id,
                'issued_at' => $now,
                'payload_json' => ['name' => $memberUser->name],
                'status' => CertificateIssue::STATUS_GENERATED,
                'visible_to_member' => true,
                'file_id' => $documentFile->id,
            ],
        );
    }

    $idCard = null;
    if (Schema::hasTable('id_card_templates')) {
        $idCardTemplate = IdCardTemplate::query()->updateOrCreate(
            ['slug' => 'api-test-id-card'],
            [
                'name' => 'API Test ID Card',
                'preset_key' => 'api_test',
                'is_default' => false,
                'width' => 1012,
                'height' => 638,
                'has_back' => true,
                'primary_color' => '#0F172A',
                'secondary_color' => '#64748B',
                'accent_color' => '#2563EB',
                'back_config' => [],
                'options_json' => [],
            ],
        );
        $idCard = IdCardIssue::query()->updateOrCreate(
            ['serial' => 'XYZ-API-ID-001'],
            [
                'template_id' => $idCardTemplate->id,
                'recipient_type' => 'member',
                'recipient_id' => $member->id,
                'membership_id' => $membership->id,
                'issued_at' => $now,
                'valid_from' => now()->toDateString(),
                'valid_until' => now()->addYear()->toDateString(),
                'payload_json' => ['name' => $memberUser->name],
                'status' => IdCardIssue::STATUS_GENERATED,
                'file_id' => $documentFile->id,
                'back_file_id' => $documentFile->id,
                'visible_to_member' => true,
            ],
        );
    }

    return [
        'registered_user' => $registered,
        'applicant_user' => $applicant,
        'application_user' => $applicationUser,
        'profile_user' => $profileUser,
        'member_user' => $memberUser,
        'other_user' => $otherUser,
        'member' => $member,
        'membership' => $membership,
        'membership_type' => $type,
        'membership_request' => $draftRequest,
        'registered_membership_request' => $registeredRequest,
        'approved_request' => $approvedRequest,
        'document_type' => $documentType,
        'document_file' => $documentFile,
        'member_document' => $memberDocument,
        'news_category' => $newsCategory,
        'news' => $news,
        'notice' => $notice,
        'event_category' => $eventCategory,
        'event' => $event,
        'press_category' => $pressCategory,
        'press' => $press,
        'download' => $download,
        'album' => $album,
        'banner_slot' => $slot,
        'banner' => $banner,
        'ad_banner' => $adBanner,
        'business' => $business,
        'registered_business' => $registeredBusiness,
        'payment_method' => $paymentMethod,
        'invoice' => $invoice,
        'payment' => $payment,
        'ticket' => $ticket,
        'chat' => $chat,
        'chat_message' => $chatMessage,
        'notification' => $notification,
        'campaign' => $campaign,
        'donation' => $donation,
        'registered_donation' => $registeredDonation,
        'guest_donation' => $guestDonation,
        'certificate' => $certificate,
        'id_card' => $idCard,
        'upload_path' => storage_path('app/private/api-test/xyz-document.pdf'),
        'document_payload' => 'data:application/pdf;base64,'.base64_encode($pdfBytes),
        'province_id' => $provinceId,
        'district_id' => $districtId,
        'local_level_id' => $localLevelId,
    ];
}

function rotateCredential(Tenant $tenant, string $label, User $user, string $password, bool $isDefault): string
{
    $user->tokens()->where('name', 'api-audit-'.strtolower($label))->delete();
    $token = $user->createToken('api-audit-'.strtolower($label))->plainTextToken;

    TenantTestCredential::query()->updateOrCreate(
        ['tenant_id' => $tenant->id, 'label' => $label],
        [
            'username' => $user->email,
            'token_encrypted' => $token,
            'last_rotated_at' => now(),
            'is_default' => $isDefault,
        ],
    );

    return $token;
}

function writeCentralPrivateFile(string $path, string $contents): void
{
    $absolute = base_path('storage/app/private/'.$path);
    $directory = dirname($absolute);

    if (! is_dir($directory)) {
        mkdir($directory, 0775, true);
    }

    file_put_contents($absolute, $contents);
    @chmod($absolute, 0664);
}

function makePrivateAuditFilesReadable(): void
{
    $directory = Storage::disk('private')->path('api-test');

    if (is_dir($directory)) {
        @chmod($directory, 0755);
    }

    foreach (['xyz-document.pdf', 'xyz-receipt.pdf', 'xyz-invoice.pdf'] as $filename) {
        $absolute = $directory.'/'.$filename;

        if (is_file($absolute)) {
            @chmod($absolute, 0644);
        }
    }
}

function issueToken(User $user, string $name): string
{
    $user->tokens()->where('name', $name)->delete();

    return $user->createToken($name)->plainTextToken;
}

function authTypeFor(ApiEndpoint $endpoint): string
{
    $middleware = $endpoint->middleware ?? [];
    if (in_array('ensure.member', $middleware, true)) {
        return 'member';
    }
    if ((bool) $endpoint->auth_required) {
        return 'registered';
    }
    return 'public';
}

function tokenForEndpoint(
    ApiEndpoint $endpoint,
    string $authType,
    string $registeredToken,
    string $memberToken,
    string $applicantToken,
    string $applicationToken,
    string $profileToken,
): ?string {
    if ($authType === 'public') {
        return null;
    }

    if ($authType === 'member') {
        return $memberToken;
    }

    return match ($endpoint->uri) {
        'api/v1/members/requests',
        'api/v1/members/requests/documents' => $applicantToken,
        'api/v1/membership/requests' => $endpoint->method === 'POST' ? $applicationToken : $registeredToken,
        'api/v1/membership/application' => $applicationToken,
        'api/v1/events/{event}/register' => $applicationToken,
        'api/v1/me/business-listing' => $endpoint->method === 'POST' ? $applicationToken : $registeredToken,
        'api/v1/profile/complete',
        'api/v1/profile/completion-schema' => $profileToken,
        default => $registeredToken,
    };
}

function maybePauseForThrottle(int $count): void
{
    if ($count > 1 && ($count % 45) === 0) {
        echo "Throttle pause after {$count} live requests...\n";
        sleep(65);
    }
}

function prepareBeforeEndpoint(ApiEndpoint $endpoint, array $fixture): void
{
    if ($endpoint->uri === 'api/v1/auth/otp/send'
        || $endpoint->uri === 'api/v1/auth/phone/send-otp') {
        RateLimiter::clear('otp:send:login:'.Str::lower($fixture['registered_user']->email));
    }
    if ($endpoint->uri === 'api/v1/auth/otp/verify') {
        seedOtp($fixture['registered_user']->email, 'login', '123456');
    }
    if ($endpoint->uri === 'api/v1/auth/password/reset') {
        seedOtp($fixture['registered_user']->email, 'forgot_password', '123456');
    }
    if ($endpoint->uri === 'api/v1/auth/phone/verify-otp') {
        seedOtp($fixture['registered_user']->email, 'login', '123456');
    }
    if ($endpoint->uri === 'api/v1/devices/{token}') {
        DeviceToken::query()->updateOrCreate(
            ['token' => 'xyz-api-device-token'],
            [
                'user_id' => $fixture['registered_user']->id,
                'platform' => 'android',
                'is_active' => true,
                'last_seen_at' => now(),
            ],
        );
    }
    if ($endpoint->uri === 'api/v1/events/{event}/cancel-registration') {
        EventRegistration::query()->updateOrCreate(
            ['event_id' => $fixture['event']->id, 'user_id' => $fixture['registered_user']->id],
            [
                'status' => 'registered',
                'registered_at' => now(),
                'cancelled_at' => null,
                'notes' => 'Seeded for cancel API audit.',
            ],
        );
    }
    if ($endpoint->uri === 'api/v1/me/business-listing') {
        $fixture['registered_business']->forceFill([
            'status' => BusinessListing::STATUS_ACTIVE,
            'approved_at' => now(),
        ])->save();
    }
    if (str_starts_with($endpoint->uri, 'api/v1/membership/requests/{membershipRequest}')) {
        $fixture['registered_membership_request']->forceFill([
            'status' => 'draft',
            'submitted_at' => null,
            'status_changed_at' => now(),
            'needs_more_info_reason' => null,
        ])->save();
    }
    if (str_starts_with($endpoint->uri, 'api/v1/fundraiser/donations/{frDonation}/slip')) {
        $fixture['registered_donation']->forceFill(['status' => FrDonation::STATUS_PENDING_PAYMENT])->save();
        $fixture['guest_donation']->forceFill(['status' => FrDonation::STATUS_PENDING_PAYMENT])->save();
    }
}

function seedOtp(string $email, string $purpose, string $code): void
{
    Cache::put('otp:code:'.$purpose.':'.Str::lower($email), [
        'hash' => Hash::make($code),
        'expires_at' => now()->addMinutes(5),
    ], 300);
}

function buildRequest(ApiEndpoint $endpoint, array $fixture): array
{
    $uri = $endpoint->uri;
    $query = [];
    $body = null;
    $multipart = null;
    $pathParams = [];

    foreach (($endpoint->path_params ?? []) as $param) {
        $name = $param['name'] ?? null;
        if ($name) {
            $pathParams[$name] = pathParamValue($uri, $name, $fixture);
        }
    }

    if (str_starts_with($uri, 'api/v1/ad-banners')) {
        $query['page'] = 'home';
        $query['device_id'] = 'xyz-api-device';
    }
    if ($uri === 'api/v1/banners') {
        $query['slot'] = $fixture['banner_slot']->code;
    }
    if ($uri === 'api/v1/membership/application/schema') {
        $query['membership_type_id'] = $fixture['membership_type']->id;
    }
    if ($uri === 'api/v1/membership/documents/requirements'
        || $uri === 'api/v1/profile/completion-schema') {
        $query['membership_type_id'] = $fixture['membership_type']->id;
    }
    if ($uri === 'api/v1/locations/districts') {
        $query['province_id'] = $fixture['province_id'];
    }
    if ($uri === 'api/v1/locations/local-levels') {
        $query['district_id'] = $fixture['district_id'];
    }

    if (in_array($endpoint->method, ['POST', 'PATCH', 'PUT', 'DELETE'], true)) {
        $body = bodyFor($uri, $fixture);
    }

    if ($uri === 'api/v1/files') {
        $multipart = [
            'file' => [
                'path' => $fixture['upload_path'],
                'name' => 'xyz-document.pdf',
            ],
            'fields' => [
                'scope' => 'private',
                'collection' => 'api-test',
            ],
        ];
        $body = null;
    }
    if ($uri === 'api/v1/members/requests/documents') {
        $multipart = [
            'file' => [
                'path' => $fixture['upload_path'],
                'name' => 'xyz-document.pdf',
            ],
            'fields' => [
                'document_type_code' => $fixture['document_type']->code,
            ],
        ];
        $body = null;
    }

    if ($uri === 'api/v1/invoices/{invoice}/pdf') {
        $signed = signedRouteParts('api.v1.invoices.pdf', [
            'invoice' => $fixture['invoice']->id,
            'uid' => $fixture['member_user']->id,
        ]);
        $query = array_merge($query, $signed['query']);
    }
    if ($uri === 'api/v1/payments/{payment}/receipt/download') {
        $signed = signedRouteParts('api.v1.payments.receipt.download', [
            'payment' => $fixture['payment']->id,
            'uid' => $fixture['member_user']->id,
        ]);
        $query = array_merge($query, $signed['query']);
    }

    return compact('query', 'body', 'multipart', 'pathParams');
}

function signedRouteParts(string $name, array $params): array
{
    $url = URL::temporarySignedRoute($name, now()->addMinutes(15), $params);
    $parts = parse_url($url);
    parse_str($parts['query'] ?? '', $query);

    return ['query' => $query];
}

function pathParamValue(string $uri, string $name, array $fixture): string|int
{
    if ($uri === 'api/v1/ad-banners/{id}/click'
        || $uri === 'api/v1/ad-banners/{id}/dismiss'
        || $uri === 'api/v1/ad-banners/{id}/impression') {
        return $fixture['ad_banner']->id;
    }
    if ($uri === 'api/v1/banners/{id}/click') {
        return $fixture['banner']->id;
    }

    return match ($name) {
        'newsCategory' => $fixture['news_category']->slug,
        'news' => $fixture['news']->slug,
        'notice' => $fixture['notice']->id,
        'member' => $fixture['member']->member_code ?: $fixture['member']->id,
        'membershipType' => $fixture['membership_type']->id,
        'pricingPlan' => $fixture['membership_type']->id,
        'eventCategory' => $fixture['event_category']->slug,
        'event' => $fixture['event']->id,
        'pressReleaseCategory' => $fixture['press_category']->slug,
        'pressRelease' => $fixture['press']->slug,
        'download' => $fixture['download']->id,
        'mediaAlbum' => $fixture['album']->id,
        'tag' => 'api-test',
        'businessListing' => $fixture['business']->id,
        'frCampaign' => $fixture['campaign']->id,
        'frDonation' => str_contains($uri, '/status') || str_contains($uri, '/slip/guest')
            ? $fixture['guest_donation']->reference_no
            : $fixture['registered_donation']->id,
        'certificateIssue' => $fixture['certificate']?->id ?? 1,
        'idCardIssue' => $fixture['id_card']?->id ?? 1,
        'invoice' => $fixture['invoice']->id,
        'payment' => $fixture['payment']->id,
        'ticket' => $fixture['ticket']->id,
        'chat' => $fixture['chat']->id,
        'notification' => $fixture['notification']->id,
        'token' => 'xyz-api-device-token',
        'document' => $fixture['member_document']->id,
        'membershipRequest' => $fixture['registered_membership_request']->id,
        'slug' => $uri === 'api/v1/orgs/{slug}' ? 'xyz' : 'vision',
        default => 1,
    };
}

function bodyFor(string $uri, array $fixture): ?array
{
    $registered = $fixture['registered_user'];
    $application = $fixture['application_user'];
    $profile = $fixture['profile_user'];
    $member = $fixture['member_user'];

    return match ($uri) {
        'api/v1/auth/login' => [
            'email' => $registered->email,
            'password' => 'ApiTest#2026!',
            'device_name' => 'xyz-api-audit',
        ],
        'api/v1/auth/register' => [
            'name' => 'XYZ API Dry Run '.Str::random(6),
            'email' => 'api-dry-run-'.Str::lower(Str::random(8)).'@fewaoms.com',
            'password' => 'ApiTest#2026!',
        ],
        'api/v1/auth/logout' => [],
        'api/v1/auth/otp/send' => [
            'email' => $registered->email,
            'purpose' => 'login',
        ],
        'api/v1/auth/otp/verify' => [
            'email' => $registered->email,
            'code' => '123456',
            'device_name' => 'xyz-api-audit',
        ],
        'api/v1/auth/password/reset' => [
            'email' => $registered->email,
            'code' => '123456',
            'password' => 'ApiTest#2026!',
            'password_confirmation' => 'ApiTest#2026!',
        ],
        'api/v1/auth/phone/send-otp' => [
            'email' => $registered->email,
            'purpose' => 'login',
        ],
        'api/v1/auth/phone/verify-otp' => [
            'email' => $registered->email,
            'code' => '123456',
            'device_name' => 'xyz-api-audit',
        ],
        'api/v1/site/contact/messages' => [
            'name' => 'XYZ API Tester',
            'email' => 'api-test@fewaoms.com',
            'message' => 'Dry-run contact message from API audit.',
        ],
        'api/v1/profile/complete' => [
            'name' => $profile->name,
            'phone' => $profile->phone,
            'membership_type_id' => $fixture['membership_type']->id,
            'accept_terms' => true,
            'fields' => [
                'user_name' => $profile->name,
                'user_address' => 'API Test Address',
            ],
            'documents' => [
                [
                    'code' => $fixture['document_type']->code,
                    'filename' => 'xyz-document.pdf',
                    'content' => $fixture['document_payload'],
                ],
            ],
        ],
        'api/v1/membership/application' => [
            'membership_type_id' => $fixture['membership_type']->id,
            'phone' => $application->phone,
            'accept_terms' => true,
            'fields' => [
                'user_name' => $application->name,
                'user_address' => 'API Test Address',
            ],
            'documents' => [
                [
                    'code' => $fixture['document_type']->code,
                    'filename' => 'xyz-document.pdf',
                    'content' => $fixture['document_payload'],
                ],
            ],
            'province_id' => $fixture['province_id'],
            'district_id' => $fixture['district_id'],
            'local_level_id' => $fixture['local_level_id'],
        ],
        'api/v1/membership/requests' => [
            'membership_type_id' => $fixture['membership_type']->id,
            'name' => $application->name,
            'phone' => $application->phone,
            'user_address' => 'API Test Address',
            'province_id' => $fixture['province_id'],
            'district_id' => $fixture['district_id'],
            'local_level_id' => $fixture['local_level_id'],
        ],
        'api/v1/membership/requests/{membershipRequest}' => [
            'name' => 'XYZ API Applicant Updated',
            'phone' => '9800001002',
        ],
        'api/v1/membership/requests/{membershipRequest}/submit' => [],
        'api/v1/members/requests/documents' => [
            'document_type_code' => $fixture['document_type']->code,
            'file_id' => $fixture['document_file']->id,
            'membership_request_id' => $fixture['membership_request']->id,
        ],
        'api/v1/me/preferences/locale' => ['locale' => 'en'],
        'api/v1/events/{event}/register' => [],
        'api/v1/events/{event}/cancel-registration' => [],
        'api/v1/me/profile' => ['name' => $registered->name, 'preferred_locale' => 'en'],
        'api/v1/me/password' => [
            'current_password' => 'ApiTest#2026!',
            'new_password' => 'ApiTest#2026!',
            'new_password_confirmation' => 'ApiTest#2026!',
        ],
        'api/v1/me/business-listing' => [
            'business_name' => 'XYZ API Dry Run Business',
            'phone_primary' => '9800001005',
            'province_id' => $fixture['province_id'],
            'district_id' => $fixture['district_id'],
            'local_level_id' => $fixture['local_level_id'],
        ],
        'api/v1/support/tickets' => [
            'subject' => 'API Dry Run Support Ticket',
            'message' => 'Dry-run support ticket message.',
            'category' => SupportTicket::CATEGORY_GENERAL,
        ],
        'api/v1/support/tickets/{ticket}/messages' => ['message' => 'Dry-run support reply.'],
        'api/v1/chats' => [
            'type' => Chat::TYPE_DM,
            'recipient_type' => 'user',
            'recipient_id' => $fixture['other_user']->id,
        ],
        'api/v1/chats/{chat}/messages' => ['body' => 'Dry-run chat message.'],
        'api/v1/chats/{chat}/read' => [],
        'api/v1/notifications/preferences' => [
            'preferences' => [
                ['channel' => 'in_app', 'topic' => 'general', 'enabled' => true],
            ],
        ],
        'api/v1/notifications/mark-all-read' => [],
        'api/v1/notifications/{notification}/read' => [],
        'api/v1/notifications/{notification}' => [],
        'api/v1/devices' => [
            'token' => 'xyz-api-device-token',
            'platform' => 'android',
            'subscribed' => true,
        ],
        'api/v1/devices/{token}' => [],
        'api/v1/notices/{notice}/read' => [],
        'api/v1/membership/documents' => [
            'document_type_code' => $fixture['document_type']->code,
            'file_id' => $fixture['document_file']->id,
            'membership_id' => $fixture['membership']->id,
        ],
        'api/v1/membership/renew' => [],
        'api/v1/payments' => [
            'invoice_id' => $fixture['invoice']->id,
            'payment_method_code' => $fixture['payment_method']->code,
            'slip_file_id' => $fixture['document_file']->id,
        ],
        'api/v1/payments/esewa/initiate' => ['invoice_id' => $fixture['invoice']->id],
        'api/v1/certificates/{certificateIssue}/signature' => ['signature_file_id' => $fixture['document_file']->id],
        'api/v1/fundraiser/campaigns/{frCampaign}/donate' => [
            'amount_npr' => 100,
            'message' => 'Dry-run member donation.',
            'is_anonymous' => false,
        ],
        'api/v1/fundraiser/campaigns/{frCampaign}/donate/guest' => [
            'amount_npr' => 100,
            'donor_name' => 'Guest Donor',
            'donor_email' => 'guest-donor@fewaoms.com',
            'donor_phone' => '9800001777',
            'message' => 'Dry-run guest donation.',
            'is_anonymous' => false,
        ],
        'api/v1/fundraiser/donations/{frDonation}/slip' => ['slip_file_id' => $fixture['document_file']->id],
        'api/v1/fundraiser/donations/{frDonation}/slip/guest' => [
            'slip_file_id' => $fixture['document_file']->id,
            'donor_email' => 'guest-donor@fewaoms.com',
        ],
        default => [],
    };
}

function runEndpoint(ApiEndpoint $endpoint, string $baseUrl, array $request, string $authType, ?string $token, SuperadminUser $actor): array
{
    $uri = substitutePathParams($endpoint->uri, $request['pathParams']);
    $url = "{$baseUrl}/{$uri}";
    if ($request['query']) {
        $url .= '?'.http_build_query($request['query']);
    }

    $runId = (string) Str::uuid();
    $headers = [
        'Accept' => 'application/json',
        'X-Tester-Run-Id' => $runId,
        'X-Tester-Signature' => hash_hmac('sha256', $runId, (string) config('app.key')),
    ];

    $dryRun = in_array($endpoint->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    if ($dryRun) {
        $headers['X-Tester-Dry-Run'] = '1';
    }
    if ($token) {
        $headers['Authorization'] = 'Bearer '.$token;
    }

    $start = microtime(true);
    $status = 0;
    $respHeaders = [];
    $respBody = '';
    $error = null;

    try {
        $response = curlRequest($endpoint->method, $url, $headers, $request['body'], $request['multipart']);
        $status = $response['status'];
        $respHeaders = $response['headers'];
        $respBody = $response['body'];
    } catch (Throwable $e) {
        $error = mb_substr($e->getMessage(), 0, 1024);
    }

    $durationMs = (int) round((microtime(true) - $start) * 1000);

    ApiEndpointRun::query()->create([
        'api_endpoint_id' => $endpoint->id,
        'ran_by_admin_user_id' => $actor->id,
        'run_as' => match ($authType) {
            'public' => 'anonymous',
            'member' => 'member',
            default => 'staff',
        },
        'request_method' => $endpoint->method,
        'request_uri' => $url,
        'request_headers' => HeaderRedactor::redact($headers),
        'request_body' => $request['multipart']
            ? json_encode(['multipart' => array_merge(array_keys($request['multipart']['fields']), ['file'])])
            : ($request['body'] !== null ? json_encode($request['body']) : null),
        'dry_run' => $dryRun,
        'response_status' => $status,
        'response_headers' => $respHeaders,
        'response_body' => $respBody,
        'response_size_bytes' => strlen((string) $respBody),
        'duration_ms' => $durationMs,
        'error_message' => $error,
    ]);

    return compact('url', 'status', 'respHeaders') + [
        'headers' => $respHeaders,
        'body' => $respBody,
        'error' => $error,
        'duration_ms' => $durationMs,
    ];
}

function substitutePathParams(string $uri, array $params): string
{
    foreach ($params as $name => $value) {
        $uri = str_replace('{'.$name.'}', rawurlencode((string) $value), $uri);
        $uri = str_replace('{'.$name.'?}', rawurlencode((string) $value), $uri);
    }

    return $uri;
}

function curlRequest(string $method, string $url, array $headers, ?array $body, ?array $multipart): array
{
    $tmpBase = tempnam(sys_get_temp_dir(), 'api-audit-');
    $headerFile = $tmpBase.'.headers';
    $bodyFile = $tmpBase.'.body';
    $requestFile = $tmpBase.'.request';

    $args = [
        'curl',
        '-sS',
        '-k',
        '-X',
        $method,
        '-D',
        $headerFile,
        '-o',
        $bodyFile,
        '-w',
        '%{http_code}',
    ];

    foreach ($headers as $key => $value) {
        $args[] = '-H';
        $args[] = "{$key}: {$value}";
    }

    if ($multipart) {
        foreach ($multipart['fields'] as $key => $value) {
            $args[] = '-F';
            $args[] = "{$key}={$value}";
        }
        $args[] = '-F';
        $args[] = 'file=@'.$multipart['file']['path'].';filename='.$multipart['file']['name'];
    } elseif ($body !== null) {
        file_put_contents($requestFile, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $args[] = '-H';
        $args[] = 'Content-Type: application/json';
        $args[] = '--data-binary';
        $args[] = '@'.$requestFile;
    }

    $args[] = $url;

    $process = new Process($args);
    $process->setTimeout(45);
    $process->run();

    $status = (int) trim($process->getOutput());
    $rawHeaders = is_file($headerFile) ? (string) file_get_contents($headerFile) : '';
    $respBody = is_file($bodyFile) ? (string) file_get_contents($bodyFile) : '';

    @unlink($headerFile);
    @unlink($bodyFile);
    @unlink($requestFile);
    @unlink($tmpBase);

    if (! $process->isSuccessful() && $status === 0) {
        throw new RuntimeException(trim($process->getErrorOutput()) ?: 'curl request failed');
    }

    return [
        'status' => $status,
        'headers' => parseCurlHeaders($rawHeaders),
        'body' => $respBody,
    ];
}

function parseCurlHeaders(string $rawHeaders): array
{
    $blocks = preg_split("/\r?\n\r?\n/", trim($rawHeaders)) ?: [];
    $last = trim((string) end($blocks));
    $headers = [];

    foreach (preg_split("/\r?\n/", $last) ?: [] as $line) {
        if (! str_contains($line, ':')) {
            continue;
        }
        [$name, $value] = explode(':', $line, 2);
        $headers[trim($name)] = trim($value);
    }

    return $headers;
}

function updateEndpointDescription(ApiEndpoint $endpoint, string $domain, string $testedAt, string $body): void
{
    $decoded = json_decode($body, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $sample = [
            'status' => 'success',
            'body_type' => 'non_json',
            'body_preview' => mb_substr($body, 0, 500),
        ];
    } else {
        $sample = samplePayload($decoded);
    }

    $json = json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $description = trim((string) $endpoint->description);
    $description = preg_replace('/^<!-- auto-seeded -->\s*/', '', $description) ?? $description;
    $block = "<!-- xyz-live-example:start -->\n"
        ."## Example success response\n\n"
        ."Tested against `https://{$domain}` at `{$testedAt}`. Long arrays are shortened to the first two items for readability.\n\n"
        ."```json\n{$json}\n```\n"
        ."<!-- xyz-live-example:end -->";

    $description = preg_replace(
        '/<!-- xyz-live-example:start -->.*<!-- xyz-live-example:end -->/s',
        $block,
        $description,
        count: $replaced,
    );

    if ($replaced === 0) {
        $description = trim($description)."\n\n".$block;
    }

    $endpoint->forceFill(['description' => trim($description)])->save();
}

function samplePayload(mixed $value, int $depth = 0): mixed
{
    if ($depth > 5) {
        return is_array($value) ? '[nested]' : $value;
    }

    if (is_array($value)) {
        if (array_is_list($value)) {
            return array_map(fn ($item) => samplePayload($item, $depth + 1), array_slice($value, 0, 2));
        }

        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = samplePayload($item, $depth + 1);
        }
        return $out;
    }

    if (is_string($value) && mb_strlen($value) > 400) {
        return mb_substr($value, 0, 400).'...';
    }

    return $value;
}

function failureReason(array $result): string
{
    if ($result['error']) {
        return $result['error'];
    }

    $decoded = json_decode((string) $result['body'], true);
    if (is_array($decoded)) {
        return data_get($decoded, 'error.message')
            ?: data_get($decoded, 'message')
            ?: ('HTTP '.$result['status']);
    }

    return 'HTTP '.$result['status'].' '.mb_substr((string) $result['body'], 0, 160);
}

function noteFor(ApiEndpoint $endpoint, bool $passed, array $result): string
{
    if ($passed && in_array($endpoint->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return 'Passed with signed dry-run header; DB writes rolled back where the app middleware supports it.';
    }

    if ($passed) {
        return 'Example response added to superadmin API docs description.';
    }

    if ($result['status'] === 429) {
        return 'Rate limited during live test; rerun after throttle window.';
    }

    if (str_contains($endpoint->uri, 'esewa')) {
        return 'Gateway callback/initiation may require live gateway configuration.';
    }

    if (str_contains($endpoint->uri, 'download') || str_contains($endpoint->uri, 'pdf')) {
        return 'Download endpoint may stream a file rather than JSON.';
    }

    return '';
}

function writeReport(string $path, string $domain, string $testedAt, array $rows, int $successes, int $failures, int $skipped): void
{
    $lines = [
        '# xyz.fewaoms.com Live API Audit',
        '',
        '- Domain: `https://'.$domain.'`',
        '- Tested at: `'.$testedAt.'`',
        '- Passed: `'.$successes.'`',
        '- Failed: `'.$failures.'`',
        '- Skipped: `'.$skipped.'`',
        '- Notes: mutating endpoints were sent with the signed API tester dry-run header where possible; successful response examples were written to the superadmin API docs description field.',
        '',
        '| Method | URL | Pass/Failed | Auth Type | Failed Reason | Note |',
        '|---|---|---|---|---|---|',
    ];

    foreach ($rows as $row) {
        $state = $row['skipped'] ?? false
            ? 'Skipped'
            : ($row['passed'] ? 'Passed (`'.$row['status'].'`)' : 'Failed (`'.$row['status'].'`)');

        $lines[] = '| `'.$row['method'].'` | `'.$row['url'].'` | '.$state.' | '
            .$row['auth_type'].' | '.tableCell($row['failed_reason']).' | '.tableCell($row['note']).' |';
    }

    file_put_contents($path, implode("\n", $lines)."\n");
}

function tableCell(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    return str_replace(["\n", '|'], [' ', '\\|'], $value);
}
