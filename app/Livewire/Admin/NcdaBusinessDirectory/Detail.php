<?php

namespace App\Livewire\Admin\NcdaBusinessDirectory;

use App\Models\NcdaBusinessListing;
use App\Services\NcdaBusinessDirectory\ListingService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Admin business-listing detail page with the status-aware moderation
 * action bar. Approve/reject are surfaced when the listing is `pending`;
 * unlist is surfaced when it is `active`; relist is surfaced when it is
 * `unlisted`. State transitions delegate to the `ListingService` so the
 * audit log and notifications stay consistent with member-driven flows.
 *
 * Authorization for moderation actions uses
 * `ncda_business_directory.moderate`. Page-level read access is gated by
 * `ncda_business_directory.view` via the route middleware (the mount()
 * guard is a defense-in-depth fallback).
 */
class Detail extends Component
{
    public NcdaBusinessListing $listing;

    public string $rejectReason = '';

    public string $unlistReason = '';

    public function mount(NcdaBusinessListing $listing): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.view')) {
            abort(403);
        }

        // Route-model binding resolves {listing} to the model already; eager-
        // load the relations the blade needs in one shot. The previous
        // signature `mount(int $listing)` 500'd under Livewire's typed-public-
        // property implicit binding (the resolved model was passed in).
        $this->listing = $listing->load([
            'fieldValues.definition',
            'user:id,name,email',
            'province:id,name_en,name_ne',
            'district:id,province_id,name_en,name_ne',
            'localLevel:id,district_id,name_en,name_ne',
            'category:id,name_en,name_ne',
            'unlistedBy:id,name',
            'approvedBy:id,name',
            'rejectedBy:id,name',
        ]);
    }

    public function approve(ListingService $service): void
    {
        $this->authorizeModerate();

        /** @var \App\Models\AdminUser $admin */
        $admin = auth('admin')->user();
        $service->approve($this->listing, $admin);

        $this->listing = $this->listing->fresh();
        session()->flash('ok', __('ncda_business_directory.admin.approved_ok'));
    }

    public function reject(ListingService $service): void
    {
        $this->authorizeModerate();

        $this->validate([
            'rejectReason' => ['required', 'string', 'max:500'],
        ]);

        /** @var \App\Models\AdminUser $admin */
        $admin = auth('admin')->user();
        $service->reject($this->listing, $admin, $this->rejectReason);

        $this->listing = $this->listing->fresh();
        $this->rejectReason = '';
        session()->flash('ok', __('ncda_business_directory.admin.rejected_ok'));
    }

    public function unlist(ListingService $service): void
    {
        $this->authorizeModerate();

        $this->validate([
            'unlistReason' => ['required', 'string', 'max:500'],
        ]);

        /** @var \App\Models\AdminUser $admin */
        $admin = auth('admin')->user();
        $service->unlist($this->listing, $admin, $this->unlistReason);

        $this->listing = $this->listing->fresh();
        $this->unlistReason = '';
        session()->flash('ok', __('ncda_business_directory.admin.unlisted_ok'));
    }

    public function relist(ListingService $service): void
    {
        $this->authorizeModerate();

        /** @var \App\Models\AdminUser $admin */
        $admin = auth('admin')->user();
        $service->relist($this->listing, $admin);

        $this->listing = $this->listing->fresh();
        session()->flash('ok', __('ncda_business_directory.admin.relisted_ok'));
    }

    public function render(): View
    {
        return view('livewire.admin.ncda-business-directory.detail')->layout('layouts.dashboard');
    }

    /**
     * Centralizes the moderation permission check for all action methods.
     * Throws 403 (HttpException) when the current admin lacks the
     * `ncda_business_directory.moderate` permission.
     */
    private function authorizeModerate(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.moderate')) {
            abort(403);
        }
    }
}
