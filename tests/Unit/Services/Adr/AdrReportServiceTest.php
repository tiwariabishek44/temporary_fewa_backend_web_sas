<?php

namespace Tests\Unit\Services\Adr;

use App\Models\AdrReport;
use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use App\Services\Adr\AdrReportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdrReportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_submit_creates_report_with_tracking_id_and_snapshot(): void
    {
        Storage::fake('private');

        $user = User::factory()->create(['name' => 'Sundar Pharmacy Pvt. Ltd.', 'is_member' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'is_active' => true,
        ]);
        PharmacyDdaInfo::factory()->create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-LP-2023-0456',
        ]);

        $payload = [
            'patient_initials' => 'ABC',
            'patient_age' => 35,
            'patient_gender' => 'male',
            'drug_name' => 'Paracetamol',
            'reaction_description' => 'Skin rash',
            'seriousness' => 'non_serious',
        ];

        $report = (new AdrReportService())->submit($member, $payload, []);

        $this->assertInstanceOf(AdrReport::class, $report);
        $this->assertMatchesRegularExpression('/^ADR-\d{4}-\d{6}$/', $report->tracking_id);
        $this->assertSame('submitted', $report->status);
        $this->assertSame('Sundar Pharmacy Pvt. Ltd.', $report->pharmacy_name_snapshot);
        $this->assertSame('DDA-LP-2023-0456', $report->dda_license_snapshot);
    }

    public function test_submit_persists_attachments_to_private_disk(): void
    {
        Storage::fake('private');

        $member = Member::factory()->create(['is_active' => true]);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id]);

        $file = UploadedFile::fake()->image('rash.jpg');

        $report = (new AdrReportService())->submit($member, [
            'patient_initials' => 'ABC',
            'patient_age' => 35,
            'patient_gender' => 'male',
            'drug_name' => 'Paracetamol',
            'reaction_description' => 'Rash',
            'seriousness' => 'non_serious',
        ], [$file]);

        $this->assertCount(1, $report->attachments);
        $att = $report->attachments->first();
        Storage::disk('private')->assertExists($att->path);
        $this->assertSame('rash.jpg', $att->original_name);
    }
}
