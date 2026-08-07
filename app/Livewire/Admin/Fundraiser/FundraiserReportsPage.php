<?php

namespace App\Livewire\Admin\Fundraiser;

use App\Models\FrCampaign;
use App\Services\Fundraiser\FundraiserReportService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class FundraiserReportsPage extends Component
{
    #[Url(except: 'overview')]
    public string $tab = 'overview';

    public ?int $selectedCampaignId = null;

    public function mount(?string $tab = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'fundraiser.reports.view'), 403);

        if ($tab && in_array($tab, ['overview', 'campaign', 'export'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['overview', 'campaign', 'export'], true)) {
            $this->tab = $tab;
        }
    }

    public function exportCampaign(FundraiserReportService $reportService): void
    {
        if (! $this->selectedCampaignId) {
            return;
        }

        $campaign = FrCampaign::findOrFail($this->selectedCampaignId);
        $reportService->exportDonations($campaign);

        $this->dispatch('toast', type: 'success', message: __('Export started. Check the exports folder.'));
    }

    public function render(): View
    {
        $reportService = app(FundraiserReportService::class);

        $overallSummary = $reportService->overallSummary();
        $campaigns = FrCampaign::orderByDesc('created_at')->get(['id', 'title_en', 'status']);

        $campaignSummary = null;
        if ($this->selectedCampaignId) {
            $campaign = FrCampaign::find($this->selectedCampaignId);
            if ($campaign) {
                $campaignSummary = $reportService->campaignSummary($campaign);
            }
        }

        return view('livewire.admin.fundraiser.fundraiser-reports-page', [
            'overallSummary' => $overallSummary,
            'campaigns' => $campaigns,
            'campaignSummary' => $campaignSummary,
        ])->layout('layouts.dashboard', [
            'title' => __('Fundraiser Reports'),
        ]);
    }
}
