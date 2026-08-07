<?php

namespace App\Livewire\Admin\Fundraiser;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\FrCampaign;
use App\Services\Fundraiser\FundraiserCampaignService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class CampaignTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public ?string $status = null;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'fundraiser.campaigns.manage'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function deleteCampaign(int $campaignId, FundraiserCampaignService $service): void
    {
        $campaign = FrCampaign::findOrFail($campaignId);
        $service->delete($campaign);
        $this->toastSuccess(__('Campaign deleted.'));
    }

    public function publish(int $campaignId, FundraiserCampaignService $service): void
    {
        $campaign = FrCampaign::findOrFail($campaignId);
        $service->publish($campaign);
        $this->toastSuccess(__('Campaign published.'));
    }

    public function activate(int $campaignId, FundraiserCampaignService $service): void
    {
        $campaign = FrCampaign::findOrFail($campaignId);
        $service->activate($campaign);
        $this->toastSuccess(__('Campaign activated.'));
    }

    public function complete(int $campaignId, FundraiserCampaignService $service): void
    {
        $campaign = FrCampaign::findOrFail($campaignId);
        $service->complete($campaign);
        $this->toastSuccess(__('Campaign marked as completed.'));
    }

    public function close(int $campaignId, FundraiserCampaignService $service): void
    {
        $campaign = FrCampaign::findOrFail($campaignId);
        $service->close($campaign);
        $this->toastSuccess(__('Campaign closed.'));
    }

    public function render(): View
    {
        $campaigns = FrCampaign::query()
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('title_en', 'like', '%'.$this->search.'%')
                        ->orWhere('title_ne', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->status, fn ($query) => $query->where('status', $this->status))
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('livewire.admin.fundraiser.campaign-table', [
            'campaigns' => $campaigns,
            'statuses' => [
                FrCampaign::STATUS_DRAFT => __('Draft'),
                FrCampaign::STATUS_PUBLISHED => __('Published'),
                FrCampaign::STATUS_ACTIVE => __('Active'),
                FrCampaign::STATUS_COMPLETED => __('Completed'),
                FrCampaign::STATUS_CLOSED => __('Closed'),
            ],
        ]);
    }
}
