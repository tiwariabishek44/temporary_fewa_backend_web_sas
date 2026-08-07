<?php

namespace Tests\Unit\Actions;

use App\Actions\Account\AnonymizeUserAction;
use App\Models\BusinessListing;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\DocumentType;
use App\Models\File;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\RecallItem;
use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Models\RegistrationField;
use App\Models\SmsBatch;
use App\Models\User;
use App\Support\Forms\FieldType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-ACC-1 — In-app account deletion (Apple Guideline 5.1.1(v)).
 *
 * The enhanced AnonymizeUserAction is the single source of truth for the
 * "delete my account" policy = ANONYMIZE: revoke auth so login is impossible,
 * scrub ALL PII (user + membership_request snapshot + chat authorship), delete
 * uploaded ID/document/photo blobs, while RETAINING de-identified financial
 * records (invoices/payments) for legal/accounting.
 *
 * This is THE proof of the clause: every assertion below must fail if the
 * corresponding scrub/delete/revoke is removed from the action.
 */
class AnonymizeUserActionDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_account_deletion_scrubs_all_pii_revokes_auth_deletes_blobs_and_retains_financials(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $oldPassword = 'CorrectHorse123!';

        // ── A user with FULL PII ────────────────────────────────────────────
        $user = User::factory()->create([
            'name' => 'Sita Sharma',
            'email' => 'sita@example.com',
            'phone' => '9811111111',
            'phone_verified_at' => now(),
            'pan_number_en' => 'PAN123456',
            'pan_number_ne' => 'प्यान-१२३',
            'avatar_url' => 'https://x/y.jpg',
            'google_id' => 'g-xyz',
            'password' => Hash::make($oldPassword),
            'is_active' => true,
            'is_member' => true,
        ]);

        // Uploaded profile photo + banner blobs (user-level File rows).
        $photoBlob = $this->fakeFile('private', 'profile-photos/sita-photo.jpg');
        $bannerBlob = $this->fakeFile('private', 'profile-banners/sita-banner.jpg');
        $user->forceFill([
            'profile_photo_file_id' => $photoBlob->id,
            'profile_banner_file_id' => $bannerBlob->id,
        ])->save();

        // ── Member with its own uploaded photo blob ─────────────────────────
        $type = MembershipType::factory()->create(['is_active' => true, 'code_numeric' => '17']);
        $memberPhoto = $this->fakeFile('private', 'member-photos/sita-member.jpg');
        $member = Member::factory()
            ->for($type, 'membershipType')
            ->for($user, 'user')
            ->create([
                'is_active' => true,
                'is_public' => true,
                'profile_photo_file_id' => $memberPhoto->id,
                'profile_photo_path' => null,
            ]);

        // ── A membership_request PII snapshot for this user ─────────────────
        $request = MembershipRequest::factory()->for($user, 'user')->create([
            'membership_type_id' => $type->id,
            'name' => 'Sita Sharma',
            'phone' => '9811111111',
            'email' => 'sita@example.com',
            'pan_number_en' => 'PAN123456',
            'pan_number_ne' => 'प्यान-१२३',
            // The free-text address now lives in the registration custom fields
            // (the legacy membership_requests.user_address column was dropped),
            // so this is the PII surface the anonymizer must reach.
            'custom_field_values' => [
                'father_name' => 'Ram Sharma',
                'temporary_address' => 'Kathmandu, Ward 5',
            ],
        ]);

        // ── the normalized twin of custom_field_values ──────────────────────
        $addressField = RegistrationField::query()->create([
            'code' => 'temporary_address',
            'field_type' => 'text',
            'label_en' => 'Temporary Address',
            'label_ne' => 'अस्थायी ठेगाना',
            'is_active' => true,
            'order_index' => 10,
        ]);
        $addressValue = MembershipRequestFieldValue::query()->create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $addressField->id,
            'value' => 'Kathmandu, Ward 5',
        ]);

        // ── member_documents (ID document blobs) uploaded by the user ───────
        $membership = Membership::factory()->for($member)->create([
            'membership_type_id' => $type->id,
        ]);
        $docFile1 = $this->fakeFile('private', 'member-documents/sita-citizenship.jpg');
        $docFile2 = $this->fakeFile('private', 'member-documents/sita-pan.jpg');
        $docType1 = DocumentType::factory()->create();
        $docType2 = DocumentType::factory()->create();
        $doc1 = $this->memberDocument($membership->id, $docFile1->id, $user->id, $docType1->id);
        $doc2 = $this->memberDocument($membership->id, $docFile2->id, $user->id, $docType2->id);

        // ── A group chat with messages authored by this user + another ──────
        $other = User::factory()->create(['email' => 'other@example.com', 'phone' => '9899999999']);
        $chat = Chat::create([
            'type' => 'group',
            'name' => 'Members Group',
            'created_by_type' => 'user',
            'created_by_user_id' => $other->id,
            'is_active' => true,
        ]);
        $chatAttachment = $this->fakeFile('private', 'chat-attachments/sita-secret.jpg');
        $myMessage = ChatMessage::create([
            'chat_id' => $chat->id,
            'sender_type' => 'user',
            'sender_user_id' => $user->id,
            'body' => 'My phone is 9811111111, meet me at Kathmandu Ward 5',
            'attachment_file_id' => $chatAttachment->id,
        ]);
        $othersMessage = ChatMessage::create([
            'chat_id' => $chat->id,
            'sender_type' => 'user',
            'sender_user_id' => $other->id,
            'body' => 'Got it, see you there',
        ]);

        // ── A session row for this user ─────────────────────────────────────
        DB::table('sessions')->insert([
            'id' => 'sess-sita-1',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => 'x',
            'last_activity' => time(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'sess-other-1',
            'user_id' => $other->id,
            'ip_address' => '10.0.0.2',
            'user_agent' => 'PHPUnit',
            'payload' => 'y',
            'last_activity' => time(),
        ]);

        // ── A Sanctum token (so login-via-token is possible pre-deletion) ───
        $user->createToken('app');
        $this->assertSame(1, $user->tokens()->count());

        // ── Retained financials: an invoice + payment for this member ───────
        $invoice = Invoice::create([
            'member_id' => $member->id,
            'membership_request_id' => $request->id,
            'amount_npr' => 1500.00,
            'status' => Invoice::STATUS_PAID,
            'invoice_type' => 'initial',
            'reference_no' => 'INV-SITA-1',
        ]);
        $paymentMethod = PaymentMethod::create([
            'code' => 'manual',
            'driver' => 'manual_slip',
            'name_en' => 'Manual',
            'name_ne' => 'Manual',
            'is_active' => true,
        ]);
        $payment = Payment::create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $paymentMethod->id,
            'method' => Payment::METHOD_MANUAL_SLIP,
            'source' => Payment::SOURCE_MANUAL_SLIP,
            'amount_npr' => 1500.00,
            'status' => Payment::STATUS_SUCCEEDED,
            'submitted_by' => $user->id,
            'txn_ref' => 'TXN-SITA-1',
        ]);

        // ════════════════════════ RUN THE ACTION ═══════════════════════════
        (new AnonymizeUserAction)($user->fresh(), 'self_service_app');

        $user->refresh();

        // ── users PII scrubbed ──────────────────────────────────────────────
        $this->assertSame('Account User', $user->name);
        $this->assertSame("deleted+{$user->id}@removed.local", $user->email);
        $this->assertNull($user->phone);
        $this->assertNull($user->pan_number_en);
        $this->assertNull($user->pan_number_ne);
        $this->assertNull($user->avatar_url);
        $this->assertNull($user->profile_photo_file_id);
        $this->assertNull($user->profile_banner_file_id);
        $this->assertNull($user->google_id);
        $this->assertFalse((bool) $user->is_active);
        $this->assertTrue($user->trashed());

        // ── membership_requests PII scrubbed in place (row kept) ────────────
        // name/phone/email are NOT NULL columns → tombstoned; the original PII
        // must be gone. The nullable PII columns are nulled.
        $request->refresh();
        $this->assertNotNull(MembershipRequest::find($request->id), 'request row kept as de-identified audit trail');
        $this->assertSame('Account User', $request->name);
        $this->assertNotSame('9811111111', $request->phone);
        $this->assertNotSame('sita@example.com', $request->email);
        $this->assertStringContainsString('removed.local', (string) $request->email);
        $this->assertNull($request->pan_number_en);
        $this->assertNull($request->pan_number_ne);
        $this->assertNull($request->custom_field_values);

        // Both copies of the custom-field answers must be scrubbed. Wiping only
        // the JSON blob would leave every answer — including the address that
        // used to live in membership_requests.user_address — still readable in
        // the normalized table.
        $this->assertNull(
            MembershipRequestFieldValue::find($addressValue->id)?->value,
            'normalized membership_request_field_values must be scrubbed too, not just the JSON blob'
        );
        $this->assertSame(
            0,
            MembershipRequestFieldValue::query()->where('value', 'Kathmandu, Ward 5')->count(),
            'no field value may still hold the original address'
        );

        // ── Uploaded File rows deleted AND disk blobs gone ──────────────────
        foreach ([$photoBlob, $bannerBlob, $memberPhoto, $docFile1, $docFile2, $chatAttachment] as $f) {
            $this->assertNull(File::find($f->id), "File row {$f->path} should be deleted");
            Storage::disk('private')->assertMissing($f->path);
        }

        // member_documents rows removed.
        $this->assertNull(MemberDocument::find($doc1->id));
        $this->assertNull(MemberDocument::find($doc2->id));

        // ── chat: authored message redacted, authorship + attachment nulled ─
        $myMessage->refresh();
        $this->assertNull($myMessage->sender_user_id, 'authorship de-identified');
        $this->assertNull($myMessage->attachment_file_id, 'attachment de-identified');
        $this->assertNotSame(
            'My phone is 9811111111, meet me at Kathmandu Ward 5',
            $myMessage->body,
            'original message body must be redacted'
        );
        $this->assertStringNotContainsString('9811111111', (string) $myMessage->body);

        // OTHER user's message untouched.
        $othersMessage->refresh();
        $this->assertSame($other->id, $othersMessage->sender_user_id);
        $this->assertSame('Got it, see you there', $othersMessage->body);

        // ── sessions for the user deleted; others kept ──────────────────────
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count());

        // ── login impossible: all tokens revoked + old password no longer ───
        $this->assertSame(0, $user->tokens()->count(), 'all Sanctum tokens revoked');
        $this->assertFalse(
            Hash::check($oldPassword, $user->fresh()->password),
            'old password must no longer authenticate'
        );

        // ── financials RETAINED (rows still exist) ──────────────────────────
        $this->assertNotNull(Invoice::find($invoice->id), 'invoice retained for accounting');
        $this->assertNotNull(Payment::find($payment->id), 'payment retained for accounting');
        $this->assertSame('1500.00', (string) Payment::find($payment->id)->amount_npr);
    }

    /**
     * Coverage for the user-linked tables that survive the SOFT delete (no FK
     * cascade fires) and would otherwise keep identifying PII/blobs:
     * membership_request_documents, business_listings (+ field values + images),
     * professionals, recall_reports, fr_donations/fr_payments, support
     * tickets/messages, chat_message_reports, form_submissions, login_activities,
     * sms_batch_recipients, loans. Asserts the user's rows-or-blobs are scrubbed
     * and that an OTHER user's equivalent rows are untouched (no cross-user leak).
     */
    public function test_all_user_linked_tables_are_scrubbed_with_no_cross_user_leakage(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $user = User::factory()->create(['email' => 'victim@example.com', 'phone' => '9700000001']);
        $other = User::factory()->create(['email' => 'bystander@example.com', 'phone' => '9700000002']);

        // ── C1: membership_request_documents (raw private-disk blob, no files FK)
        $type = MembershipType::factory()->create(['is_active' => true]);
        $req = MembershipRequest::factory()->for($user, 'user')->create(['membership_type_id' => $type->id]);
        $otherReq = MembershipRequest::factory()->for($other, 'user')->create(['membership_type_id' => $type->id]);
        $docType = DocumentType::factory()->create();
        $mrdPath = 'membership-docs/victim-citizenship.jpg';
        Storage::disk('private')->put($mrdPath, 'id-blob');
        $mrdId = DB::table('membership_request_documents')->insertGetId([
            'membership_request_id' => $req->id, 'document_type_id' => $docType->id,
            'filepath' => $mrdPath, 'original_name' => 'citizenship.jpg', 'mime_type' => 'image/jpeg',
            'filesize' => 100, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherMrdPath = 'membership-docs/bystander.jpg';
        Storage::disk('private')->put($otherMrdPath, 'other-id-blob');
        $otherMrdId = DB::table('membership_request_documents')->insertGetId([
            'membership_request_id' => $otherReq->id, 'document_type_id' => $docType->id,
            'filepath' => $otherMrdPath, 'original_name' => 'b.jpg', 'mime_type' => 'image/jpeg',
            'filesize' => 100, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // ── C2: business_listings + field_values (EAV) + image blobs
        $listing = BusinessListing::factory()->for($user, 'user')->create([
            'business_name' => 'Victim Store', 'phone_primary' => '9700000001',
        ]);
        // Images live under business-directory/<listing_id>/ (ListingImageStore
        // convention); ListingService::delete() removes the whole directory.
        $bannerPath = 'business-directory/'.$listing->id.'/banner.jpg';
        $profilePath = 'business-directory/'.$listing->id.'/profile.jpg';
        $fieldImagePath = 'business-directory/'.$listing->id.'/field-1.jpg';
        DB::table('business_listings')->where('id', $listing->id)->update([
            'banner_path' => $bannerPath, 'profile_image_path' => $profilePath,
        ]);
        Storage::disk('public')->put($bannerPath, 'banner');
        Storage::disk('public')->put($profilePath, 'profile');
        Storage::disk('public')->put($fieldImagePath, 'field');
        $fvId = DB::table('business_listing_field_values')->insertGetId([
            'listing_id' => $listing->id, 'field_definition_id' => $this->fieldDefinitionId(),
            'value_text' => 'owner-secret@example.com', 'value_image_path' => $fieldImagePath,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherListing = BusinessListing::factory()->for($other, 'user')->create([
            'business_name' => 'Bystander Store', 'phone_primary' => '9700000002',
        ]);

        // ── C3: professionals (full PII + photo_path public blob + file rows)
        $proCat = ProfessionalCategory::factory()->create();
        $proPhotoFile = $this->fakeFile('public', 'uploads/professionals-photo/v.jpg');
        $proCoverFile = $this->fakeFile('public', 'uploads/professionals-cover/v.jpg');
        $proPhotoPath = 'professionals/legacy-v.jpg';
        Storage::disk('public')->put($proPhotoPath, 'pro-photo');
        $pro = Professional::factory()->for($user, 'user')->create([
            'professional_category_id' => $proCat->id, 'full_name' => 'Dr Victim',
            'email' => 'victim@example.com', 'phone' => '9700000001', 'license_number' => 'LIC-V-1',
            'photo_path' => $proPhotoPath, 'photo_file_id' => $proPhotoFile->id, 'cover_file_id' => $proCoverFile->id,
        ]);
        $otherPro = Professional::factory()->for($other, 'user')->create([
            'professional_category_id' => $proCat->id, 'full_name' => 'Dr Bystander',
            'email' => 'bystander@example.com', 'license_number' => 'LIC-B-1',
        ]);

        // ── H1: recall_reports (RESTRICT user_id; needs medicine/notice/item)
        $recall = RecallReport::factory()->for($user, 'user')->create([
            'medicine_id' => $this->recallParents()['medicine'],
            'recall_notice_id' => $this->recallParents()['notice'],
            'recall_item_id' => $this->recallParents()['item'],
            'pharmacy_name' => 'Victim Pharmacy', 'address' => 'Real Addr', 'contact_no' => '9700000001',
            'email' => 'victim@example.com', 'contact_person_name' => 'Victim Person', 'remarks' => 'secret',
            'ip_address' => '9.9.9.9',
        ]);
        $otherRecall = RecallReport::factory()->for($other, 'user')->create([
            'medicine_id' => $this->recallParents()['medicine'],
            'recall_notice_id' => $this->recallParents()['notice'],
            'recall_item_id' => $this->recallParents()['item'],
            'pharmacy_name' => 'Bystander Pharmacy', 'contact_no' => '9700000002', 'email' => 'bystander@example.com',
        ]);

        // ── H2: fr_donations + fr_payments (slip blobs)
        $campaignId = $this->frCampaignId();
        $donationId = DB::table('fr_donations')->insertGetId([
            'fr_campaign_id' => $campaignId, 'user_id' => $user->id, 'donor_name' => 'Victim Donor',
            'donor_email' => 'victim@example.com', 'donor_phone' => '9700000001', 'amount_npr' => 500,
            'message' => 'in memory of X', 'is_anonymous' => false, 'status' => 'confirmed',
            'reference_no' => 'FR-V-1', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $frSlipPath = 'fr-slips/victim-slip.jpg';
        Storage::disk('private')->put($frSlipPath, 'fr-slip');
        $frPayId = DB::table('fr_payments')->insertGetId([
            'fr_donation_id' => $donationId, 'method' => 'manual_slip', 'source' => 'manual_slip',
            'amount_npr' => 500, 'status' => 'succeeded', 'slip_path' => $frSlipPath,
            'submitted_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherDonationId = DB::table('fr_donations')->insertGetId([
            'fr_campaign_id' => $campaignId, 'user_id' => $other->id, 'donor_name' => 'Bystander Donor',
            'donor_email' => 'bystander@example.com', 'amount_npr' => 200, 'is_anonymous' => false,
            'status' => 'confirmed', 'reference_no' => 'FR-B-1', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // ── H3: support_tickets + messages (subject + body + attachment)
        $ticketId = DB::table('support_tickets')->insertGetId([
            'reference' => 'TK-V-1', 'user_id' => $user->id, 'subject' => 'My phone is 9700000001',
            'category' => 'general', 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $supAttach = $this->fakeFile('private', 'support/victim-attach.jpg');
        $stmId = DB::table('support_ticket_messages')->insertGetId([
            'ticket_id' => $ticketId, 'sender_type' => 'user', 'sender_user_id' => $user->id,
            'body' => 'Reach me at victim@example.com', 'attachment_file_id' => $supAttach->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherTicketId = DB::table('support_tickets')->insertGetId([
            'reference' => 'TK-B-1', 'user_id' => $other->id, 'subject' => 'Bystander subject',
            'category' => 'general', 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherStmId = DB::table('support_ticket_messages')->insertGetId([
            'ticket_id' => $otherTicketId, 'sender_type' => 'user', 'sender_user_id' => $other->id,
            'body' => 'Bystander body', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // ── H4: chat_message_reports (free-text reason + reporter/reported)
        $reportId = DB::table('chat_message_reports')->insertGetId([
            'reporter_user_id' => $user->id, 'reported_user_id' => $other->id,
            'reason' => 'they leaked my number 9700000001', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // A report BY someone else pinning the victim as reported_user_id.
        $reportAgainstId = DB::table('chat_message_reports')->insertGetId([
            'reporter_user_id' => $other->id, 'reported_user_id' => $user->id,
            'reason' => 'spam', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // ── H5: form_submissions (respondent PII + FILE answer blob)
        $form = Form::factory()->create();
        $fileField = FormField::factory()->for($form)->create([
            'type' => FieldType::FILE, 'key' => 'id_doc',
        ]);
        $member = Member::factory()->for($type, 'membershipType')->for($user, 'user')->create();
        $otherMember = Member::factory()->for($type, 'membershipType')->for($other, 'user')->create();
        $formFile = $this->fakeFile('private', 'form-uploads/victim-id.jpg');
        $submissionId = DB::table('form_submissions')->insertGetId([
            'form_id' => $form->id, 'member_id' => $member->id, 'respondent_name' => 'Victim Respondent',
            'respondent_phone' => '9700000001', 'answers' => json_encode(['id_doc' => $formFile->id]),
            'ip_address' => '8.8.8.8', 'user_agent' => 'VictimAgent', 'submitted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherSubmissionId = DB::table('form_submissions')->insertGetId([
            'form_id' => $form->id, 'member_id' => $otherMember->id, 'respondent_name' => 'Bystander Respondent',
            'respondent_phone' => '9700000002', 'answers' => json_encode(['id_doc' => null]),
            'ip_address' => '1.1.1.1', 'user_agent' => 'BystanderAgent', 'submitted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // ── M1: login_activities
        $laId = DB::table('login_activities')->insertGetId([
            'user_type' => 'member', 'user_id' => $user->id, 'ip_address' => '7.7.7.7',
            'user_agent' => 'VictimLogin', 'logged_in_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherLaId = DB::table('login_activities')->insertGetId([
            'user_type' => 'member', 'user_id' => $other->id, 'ip_address' => '6.6.6.6',
            'user_agent' => 'BystanderLogin', 'logged_in_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // ── M2: sms_batch_recipients
        $batchId = $this->smsBatchId();
        $srId = DB::table('sms_batch_recipients')->insertGetId([
            'sms_batch_id' => $batchId, 'user_id' => $user->id, 'phone' => '9700000001',
            'name_snapshot' => 'Victim Name', 'message_body' => 'hi', 'status' => 'queued',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherSrId = DB::table('sms_batch_recipients')->insertGetId([
            'sms_batch_id' => $batchId, 'user_id' => $other->id, 'phone' => '9700000002',
            'name_snapshot' => 'Bystander Name', 'message_body' => 'hi', 'status' => 'queued',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // ── M4: loans
        $loanId = DB::table('loans')->insertGetId([
            'loan_number' => 'LN-V-1', 'member_id' => $member->id, 'user_id' => $user->id,
            'principal_amount' => 1000, 'annual_interest_rate' => 10, 'duration_months' => 12,
            'installment_amount' => 90, 'total_interest_amount' => 80, 'total_payable_amount' => 1080,
            'total_paid_amount' => 0, 'outstanding_balance' => 1080, 'disbursement_date' => now()->toDateString(),
            'first_due_date' => now()->addMonth()->toDateString(), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // ════════════════════════ RUN THE ACTION ═══════════════════════════
        (new AnonymizeUserAction)($user->fresh(), 'self_service_app');

        // ── C1: membership_request_documents row + blob gone; other kept ────
        $this->assertSame(0, DB::table('membership_request_documents')->where('id', $mrdId)->count());
        Storage::disk('private')->assertMissing($mrdPath);
        $this->assertSame(1, DB::table('membership_request_documents')->where('id', $otherMrdId)->count());
        Storage::disk('private')->assertExists($otherMrdPath);

        // ── C2: business listing + field values + image blobs gone; other kept
        $this->assertSame(0, DB::table('business_listings')->where('id', $listing->id)->count());
        $this->assertSame(0, DB::table('business_listing_field_values')->where('id', $fvId)->count());
        Storage::disk('public')->assertMissing($bannerPath);
        Storage::disk('public')->assertMissing($profilePath);
        Storage::disk('public')->assertMissing($fieldImagePath);
        $this->assertSame(1, DB::table('business_listings')->where('id', $otherListing->id)->count());

        // ── C3: professional row gone (full PII) + blobs gone; other kept ───
        $this->assertNull(Professional::withTrashed()->find($pro->id), 'professional hard-deleted');
        Storage::disk('public')->assertMissing($proPhotoPath);
        Storage::disk('public')->assertMissing($proPhotoFile->path);
        Storage::disk('public')->assertMissing($proCoverFile->path);
        $this->assertNotNull(Professional::find($otherPro->id), 'other professional untouched');

        // ── H1: recall report PII scrubbed + unpinned; other untouched ──────
        $recall = DB::table('recall_reports')->where('id', $recall->id)->first();
        $this->assertSame('Account User', $recall->pharmacy_name);
        $this->assertNotSame('Real Addr', $recall->address);
        $this->assertNotSame('victim@example.com', $recall->email);
        $this->assertNull($recall->contact_person_name);
        $this->assertNull($recall->remarks);
        $this->assertNull($recall->ip_address);
        // user_id is NOT NULL + RESTRICT → stays pinned to the scrubbed user row.
        $otherRecallRow = DB::table('recall_reports')->where('id', $otherRecall->id)->first();
        $this->assertSame('Bystander Pharmacy', $otherRecallRow->pharmacy_name);
        $this->assertSame($other->id, (int) $otherRecallRow->user_id);

        // ── H2: donation PII nulled + unpinned (amount kept); slip blobs gone ─
        $don = DB::table('fr_donations')->where('id', $donationId)->first();
        $this->assertNull($don->donor_name);
        $this->assertNull($don->donor_email);
        $this->assertNull($don->donor_phone);
        $this->assertNull($don->message);
        $this->assertNull($don->user_id);
        $this->assertSame('500.00', (string) $don->amount_npr, 'donation amount retained');
        Storage::disk('private')->assertMissing($frSlipPath);
        $otherDon = DB::table('fr_donations')->where('id', $otherDonationId)->first();
        $this->assertSame('Bystander Donor', $otherDon->donor_name);

        // ── H3: support ticket + message redacted/unpinned; other untouched ─
        $ticket = DB::table('support_tickets')->where('id', $ticketId)->first();
        $this->assertSame('Account User', $ticket->subject, 'ticket subject PII tombstoned');
        // user_id is NOT NULL → stays pinned to the now-scrubbed user row.
        $stm = DB::table('support_ticket_messages')->where('id', $stmId)->first();
        $this->assertStringNotContainsString('victim@example.com', (string) $stm->body);
        $this->assertNull($stm->sender_user_id);
        $this->assertNull($stm->attachment_file_id);
        Storage::disk('private')->assertMissing($supAttach->path);
        $otherStm = DB::table('support_ticket_messages')->where('id', $otherStmId)->first();
        $this->assertSame('Bystander body', $otherStm->body);
        $this->assertSame($other->id, (int) $otherStm->sender_user_id);

        // ── H4: user's own report hard-deleted (reason is NOT NULL + reporter
        //    NOT NULL → can't be nulled in place); report against the user has
        //    reported_user_id unpinned but is otherwise kept.
        $this->assertSame(0, DB::table('chat_message_reports')->where('id', $reportId)->count(), 'authored report deleted');
        $reportAgainst = DB::table('chat_message_reports')->where('id', $reportAgainstId)->first();
        $this->assertNull($reportAgainst->reported_user_id, 'victim unpinned as reported party');
        $this->assertSame($other->id, (int) $reportAgainst->reporter_user_id, 'other reporter untouched');

        // ── H5: form submission PII nulled + FILE answer blob gone; other kept
        $sub = DB::table('form_submissions')->where('id', $submissionId)->first();
        $this->assertNull($sub->respondent_name);
        $this->assertNull($sub->respondent_phone);
        $this->assertNull($sub->ip_address);
        $this->assertNull($sub->user_agent);
        Storage::disk('private')->assertMissing($formFile->path);
        $this->assertNull(File::find($formFile->id), 'form-upload File row deleted');
        $otherSub = DB::table('form_submissions')->where('id', $otherSubmissionId)->first();
        $this->assertSame('Bystander Respondent', $otherSub->respondent_name);

        // ── M1: login activity scrubbed; other untouched ────────────────────
        $la = DB::table('login_activities')->where('id', $laId)->first();
        $this->assertNull($la->ip_address);
        $this->assertNull($la->user_agent);
        $otherLa = DB::table('login_activities')->where('id', $otherLaId)->first();
        $this->assertSame('6.6.6.6', $otherLa->ip_address);

        // ── M2: sms recipient scrubbed; other untouched ─────────────────────
        $sr = DB::table('sms_batch_recipients')->where('id', $srId)->first();
        $this->assertNotSame('9700000001', $sr->phone);
        $this->assertNull($sr->name_snapshot);
        $otherSr = DB::table('sms_batch_recipients')->where('id', $otherSrId)->first();
        $this->assertSame('9700000002', $otherSr->phone);

        // ── M4: loan unpinned (financial row kept) ──────────────────────────
        $loan = DB::table('loans')->where('id', $loanId)->first();
        $this->assertNull($loan->user_id);
        $this->assertNotNull($loan, 'loan row retained');
        $this->assertSame($member->id, (int) $loan->member_id);
    }

    private function fieldDefinitionId(): int
    {
        // label_en/label_ne are read-only STORED generated columns (P3 hybrid
        // i18n) — a raw insert must write the canonical `label` JSON base.
        return DB::table('business_listing_field_definitions')->insertGetId([
            'key' => 'owner_email_'.Str::random(5),
            'label' => json_encode(['en' => 'Owner Email', 'ne' => 'इमेल']),
            'type' => 'text', 'is_required' => false, 'is_public' => true, 'sort_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{medicine:int,notice:int,item:int} */
    private function recallParents(): array
    {
        if (isset($this->recallCache)) {
            return $this->recallCache;
        }
        $medicine = Medicine::factory()->create();
        $notice = RecallNotice::factory()->create();
        $item = RecallItem::factory()->create([
            'recall_notice_id' => $notice->id,
        ]);

        return $this->recallCache = ['medicine' => $medicine->id, 'notice' => $notice->id, 'item' => $item->id];
    }

    /** @var array{medicine:int,notice:int,item:int}|null */
    private ?array $recallCache = null;

    private function frCampaignId(): int
    {
        // Layer B (dynamic i18n): `title_en` is now a read-only STORED generated
        // column; raw query-builder inserts must write the canonical `title`
        // JSON base instead of the suffix column (see the fan-out recipe §4.1).
        return DB::table('fr_campaigns')->insertGetId([
            'title' => json_encode(['en' => 'Campaign']), 'slug' => 'campaign-'.Str::random(6),
            'status' => 'active', 'goal_amount_npr' => 100000, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function smsBatchId(): int
    {
        return SmsBatch::factory()->create()->id;
    }

    private function fakeFile(string $disk, string $path): File
    {
        Storage::disk($disk)->put($path, 'blob-bytes');

        return File::factory()->create([
            'disk' => $disk,
            'path' => $path,
            'scope' => $disk === 'private' ? 'private' : 'public',
        ]);
    }

    private function memberDocument(int $membershipId, int $fileId, int $uploadedBy, int $documentTypeId): MemberDocument
    {
        return MemberDocument::create([
            'membership_id' => $membershipId,
            'document_type_id' => $documentTypeId,
            'file_id' => $fileId,
            'status' => 'approved',
            'uploaded_by' => $uploadedBy,
        ]);
    }
}
