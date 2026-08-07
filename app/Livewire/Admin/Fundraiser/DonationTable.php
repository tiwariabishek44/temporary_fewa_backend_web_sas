<?php

namespace App\Livewire\Admin\Fundraiser;

use App\Models\FrCampaign;
use App\Models\FrDonation;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class DonationTable extends Component
{
    use WithPagination;

    public string $search = '';

    public ?string $status = null;

    public ?int $campaignId = null;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'fundraiser.donations.view'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'campaignId'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $donations = FrDonation::query()
            ->with(['campaign', 'tier', 'user'])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('reference_no', 'like', '%'.$this->search.'%')
                        ->orWhere('donor_name', 'like', '%'.$this->search.'%')
                        ->orWhere('donor_email', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->status, fn ($query) => $query->where('status', $this->status))
            ->when($this->campaignId, fn ($query) => $query->where('fr_campaign_id', $this->campaignId))
            ->orderByDesc('created_at')
            ->paginate(15);

        $campaigns = FrCampaign::orderByDesc('created_at')->get(['id', 'title_en']);

        return view('livewire.admin.fundraiser.donation-table', [
            'donations' => $donations,
            'campaigns' => $campaigns,
            'statuses' => [
                FrDonation::STATUS_PENDING_PAYMENT => __('Pending Payment'),
                FrDonation::STATUS_PENDING_REVIEW => __('Pending Review'),
                FrDonation::STATUS_CONFIRMED => __('Confirmed'),
                FrDonation::STATUS_FAILED => __('Failed'),
                FrDonation::STATUS_REFUNDED => __('Refunded'),
            ],
        ]);
    }
}
