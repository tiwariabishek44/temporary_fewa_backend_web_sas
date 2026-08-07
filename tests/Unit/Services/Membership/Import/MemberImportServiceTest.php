<?php

namespace Tests\Unit\Services\Membership\Import;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\DocumentType;
use App\Models\Member;
use App\Models\MembershipImportBatch;
use App\Models\MembershipImportRow;
use App\Models\MembershipType;
use App\Services\Membership\Import\MemberImportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberImportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_process_import_batch_creates_members(): void
    {
        Storage::fake('local');
        Storage::fake('private');

        AppSetting::query()->updateOrCreate(
            ['key' => 'org.established_year'],
            ['value_int' => now()->year, 'value_string' => null, 'value_bool' => null],
        );

        $admin = AdminUser::factory()->create();

        $documentType = DocumentType::factory()->create([
            'allowed_mime' => ['application/pdf'],
        ]);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
            'period_months' => 12,
        ]);

        DocumentType::query()->each(fn ($d) => $d->update([
            'for_membership_type_ids' => array_unique([...($d->for_membership_type_ids ?? []), $membershipType->id]),
        ]));

        $termStart = now()->format('Y-m-d');

        // The sheet still carries a legacy/hand-added `term_end` column with a
        // deliberately implausible value (+5 years) — proving it's ignored,
        // not merely "happens to match" what the resolver would compute.
        $bogusTermEndFromCsv = now()->addYears(5)->format('Y-m-d');

        $csv = implode("\n", [
            'name,email,phone,membership_type_code,term_status,term_start,term_end',
            "Himalayan Spirits,himalayan@example.com,+977-1-5551111,11,active,{$termStart},{$bogusTermEndFromCsv}",
        ]);

        $path = 'imports/members/test.csv';
        Storage::disk('local')->put($path, $csv);

        $batch = MembershipImportBatch::query()->create([
            'admin_user_id' => $admin->id,
            'source_filename' => 'test.csv',
            'stored_disk' => 'local',
            'stored_path' => $path,
            'status' => 'pending',
        ]);

        $service = app(MemberImportService::class);

        $service->process($batch);

        $batch->refresh();

        $this->assertSame('completed', $batch->status);
        $this->assertSame(1, $batch->success_count);
        $this->assertSame(0, $batch->failure_count);
        $this->assertCount(1, $batch->rows);

        $member = Member::query()->with(['user', 'latestMembershipRequest'])->first();

        $this->assertNotNull($member);
        $this->assertSame('admin_import', $member->account_source);
        $this->assertSame($admin->id, $member->created_by_admin_id);
        $this->assertSame('admin_import', $member->latestMembershipRequest?->submitted_via);

        // term_end is resolver-derived from term_start (rolling default policy:
        // +period_months, minus a day) — NOT the CSV's term_end column, which
        // must never reach AdminOnboardService.
        $membership = $member->currentMembershipTerm;
        $this->assertNotNull($membership);

        $expectedTermEnd = Carbon::parse($termStart)->addMonths(12)->subDay()->toDateString();
        $this->assertSame($expectedTermEnd, $membership->term_end->toDateString());
        $this->assertNotSame($bogusTermEndFromCsv, $membership->term_end->toDateString());
        $this->assertNotNull($membership->grace_expires_at);

        // The row's stored payload doesn't even carry the CSV's term_end value
        // forward — normaliseRow() drops it before it reaches onboard().
        /** @var MembershipImportRow $row */
        $row = $batch->rows->first();
        $this->assertArrayNotHasKey('term_end', $row->payload);
    }
}
