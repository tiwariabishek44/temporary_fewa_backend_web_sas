<?php

namespace App\Services\Adr;

use App\Models\AdrReport;
use App\Models\AdrReportAttachment;
use App\Models\Member;
use App\Support\Adr\TrackingId;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class AdrReportService
{
    public function __construct(private TrackingId $trackingIds = new TrackingId()) {}

    /**
     * Submit a new ADR report for a member.
     *
     * @param  Member  $member  the reporting pharmacy
     * @param  array  $data     validated form fields
     * @param  UploadedFile[]  $attachments
     */
    public function submit(Member $member, array $data, array $attachments): AdrReport
    {
        return DB::transaction(function () use ($member, $data, $attachments) {
            $dda = $member->pharmacyDdaInfo;

            $report = AdrReport::create(array_merge($data, [
                'tracking_id' => $this->trackingIds->next(),
                'member_id' => $member->id,
                'status' => 'submitted',
                'submitted_at' => now(),
                'pharmacy_name_snapshot' => $member->user?->name ?? '',
                'dda_license_snapshot' => $dda?->dda_license_no,
            ]));

            foreach ($attachments as $file) {
                $stored = $file->store(
                    config('adr.storage_path_prefix').'/'.$report->id,
                    config('adr.storage_disk')
                );

                AdrReportAttachment::create([
                    'adr_report_id' => $report->id,
                    'disk' => config('adr.storage_disk'),
                    'path' => $stored,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
            }

            return $report->fresh(['attachments']);
        });
    }
}
