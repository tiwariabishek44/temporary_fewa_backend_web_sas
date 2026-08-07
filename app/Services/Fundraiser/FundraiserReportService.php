<?php

namespace App\Services\Fundraiser;

use App\Models\FrCampaign;
use App\Models\FrDonation;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class FundraiserReportService
{
    public function campaignSummary(FrCampaign $campaign): array
    {
        $stats = $campaign->donations()
            ->selectRaw('
                COUNT(*) as total_donations,
                SUM(CASE WHEN status = ? THEN amount_npr ELSE 0 END) as confirmed_amount,
                SUM(CASE WHEN status IN (?, ?) THEN amount_npr ELSE 0 END) as pending_amount,
                COUNT(CASE WHEN status = ? THEN 1 END) as confirmed_count,
                COUNT(DISTINCT CASE WHEN status = ? THEN COALESCE(user_id, donor_email) END) as unique_donors
            ', [
                FrDonation::STATUS_CONFIRMED,
                FrDonation::STATUS_PENDING_PAYMENT,
                FrDonation::STATUS_PENDING_REVIEW,
                FrDonation::STATUS_CONFIRMED,
                FrDonation::STATUS_CONFIRMED,
            ])
            ->first();

        $avgDonation = $stats->confirmed_count > 0
            ? round((float) $stats->confirmed_amount / $stats->confirmed_count, 2)
            : 0;

        return [
            'total_donations' => (int) $stats->total_donations,
            'confirmed_amount' => (float) $stats->confirmed_amount,
            'pending_amount' => (float) $stats->pending_amount,
            'confirmed_count' => (int) $stats->confirmed_count,
            'unique_donors' => (int) $stats->unique_donors,
            'avg_donation' => $avgDonation,
            'goal_amount_npr' => $campaign->goal_amount_npr ? (float) $campaign->goal_amount_npr : null,
            'progress_percent' => $campaign->progressPercent(),
        ];
    }

    public function overallSummary(?Carbon $from = null, ?Carbon $to = null): array
    {
        $donationQuery = FrDonation::where('status', FrDonation::STATUS_CONFIRMED);
        $campaignQuery = FrCampaign::query();

        if ($from) {
            $donationQuery->where('created_at', '>=', $from);
            $campaignQuery->where('created_at', '>=', $from);
        }
        if ($to) {
            $donationQuery->where('created_at', '<=', $to);
            $campaignQuery->where('created_at', '<=', $to);
        }

        return [
            'total_raised' => (float) $donationQuery->sum('amount_npr'),
            'total_donors' => $donationQuery->count(),
            'active_campaigns' => (clone $campaignQuery)->where('status', FrCampaign::STATUS_ACTIVE)->count(),
            'completed_campaigns' => (clone $campaignQuery)->where('status', FrCampaign::STATUS_COMPLETED)->count(),
            'total_campaigns' => $campaignQuery->count(),
        ];
    }

    public function donationsByDate(FrCampaign $campaign, Carbon $from, Carbon $to): Collection
    {
        return $campaign->donations()
            ->where('status', FrDonation::STATUS_CONFIRMED)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('DATE(created_at) as date, SUM(amount_npr) as total, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();
    }

    public function topDonors(FrCampaign $campaign, int $limit = 10): Collection
    {
        return $campaign->donations()
            ->where('status', FrDonation::STATUS_CONFIRMED)
            ->where('is_anonymous', false)
            ->select('donor_name', 'donor_email', 'user_id')
            ->selectRaw('SUM(amount_npr) as total_amount, COUNT(*) as donation_count')
            ->groupBy('donor_name', 'donor_email', 'user_id')
            ->orderByDesc('total_amount')
            ->limit($limit)
            ->get();
    }

    public function exportDonations(FrCampaign $campaign): string
    {
        // NOTE: this is NOT the Livewire-download-OOM class — the caller
        // (FundraiserReportsPage::exportCampaign) returns void and only writes the
        // file to the private `exports/` folder, so nothing is base64-buffered by
        // Livewire. It DID, however, ->get() every donation AND concatenate the
        // whole CSV into one in-memory string before writing — a genuine OOM risk
        // on a large campaign. It now streams: a cursor() holds one donation at a
        // time and rows are written incrementally to a temp file, which is stored
        // via a stream. Output is byte-identical to the previous implementation.
        $tempFile = tempnam(sys_get_temp_dir(), 'fr-export-');
        $handle = fopen($tempFile, 'w');

        // try/finally so a throw mid-cursor (or mid-store) still closes the write
        // handle and unlinks the temp file instead of leaking it into the temp dir.
        try {
            fwrite($handle, "Reference,Donor,Email,Phone,Amount (NPR),Tier,Status,Anonymous,Date\n");

            $campaign->donations()
                ->with('tier', 'user')
                ->orderByDesc('created_at')
                ->cursor()
                ->each(function (FrDonation $donation) use ($handle): void {
                    fwrite($handle, implode(',', [
                        $donation->reference_no,
                        '"'.str_replace('"', '""', $donation->displayDonorName()).'"',
                        $donation->donor_email ?? '',
                        $donation->donor_phone ?? '',
                        $donation->amount_npr,
                        '"'.str_replace('"', '""', $donation->tier?->label_en ?? 'Custom').'"',
                        $donation->status,
                        $donation->is_anonymous ? 'Yes' : 'No',
                        $donation->created_at->format('Y-m-d H:i'),
                    ])."\n");
                });

            fclose($handle);
            $handle = null;

            $path = 'exports/fundraiser/campaign-'.$campaign->id.'-'.now()->format('Ymd-His').'.csv';

            $stream = fopen($tempFile, 'r');

            try {
                Storage::disk('private')->put($path, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            return $path;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            @unlink($tempFile);
        }
    }
}
