<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\CompanyClaim;
use App\Models\Medicine;
use App\Services\Medicines\CompanyClaimService;
use App\Services\Medicines\Exceptions\BusinessAlreadyRepresentsCompanyException;
use App\Services\Medicines\Exceptions\CompanyAlreadyClaimedException;
use App\Services\Medicines\MedicineSubmissionService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin → Brands → Submissions (§8): the moderation queue.
 *
 * Two queues on one screen, because they are what an admin sits down to clear in
 * one sitting: pending member BRANDS, and pending COMPANY identity claims. They
 * stay two lists over two tables (§6.3) — not one merged "submissions" list —
 * because approving them means two different things, and each already has its own
 * service, its own audit subject and its own events.
 *
 * Every transition delegates to MedicineSubmissionService / CompanyClaimService,
 * which own the audit row and the event dispatch. Nothing here updates a status
 * column directly: a status written outside those services is a transition with
 * no audit trail and no notification, which is how a moderation queue quietly
 * stops being one.
 */
class SubmissionsQueue extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public const QUEUE_BRANDS = 'brands';

    public const QUEUE_COMPANY_CLAIMS = 'company_claims';

    #[Url(as: 'queue', except: self::QUEUE_BRANDS)]
    public string $queue = self::QUEUE_BRANDS;

    /** The row a reject reason is being typed for, and the reason itself. */
    public ?int $rejectingId = null;

    public string $rejectReason = '';

    /**
     * INDEPENDENT GATE — does not rely on the caller.
     *
     * MedicinesPage's clamp and the route middleware both keep unpermitted admins
     * away today, but neither runs when this component is mounted from a NEW
     * surface (another page, a modal, a dashboard widget). A past incident left
     * six components relying on exactly that assumption. This one refuses on its
     * own, and `medicines.moderate` — not `medicines.manage` — is the gate:
     * moderation is a distinct permission from catalog CRUD (see
     * MedicinePermissionsSeeder), and widening it here would hand every catalog
     * editor the approve button.
     */
    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.moderate'),
            403
        );
    }

    public function setQueue(string $queue): void
    {
        if (! in_array($queue, [self::QUEUE_BRANDS, self::QUEUE_COMPANY_CLAIMS], true)) {
            return;
        }

        $this->queue = $queue;
        $this->cancelReject();
        $this->resetPage();
    }

    /**
     * `$queue` is a PUBLIC Livewire property, so the browser can set it directly
     * ($wire.set) without ever calling setQueue(). Clamp it back on any such write
     * — otherwise render() would switch on an arbitrary client-supplied string.
     */
    public function updatedQueue(): void
    {
        if (! in_array($this->queue, [self::QUEUE_BRANDS, self::QUEUE_COMPANY_CLAIMS], true)) {
            $this->queue = self::QUEUE_BRANDS;
        }

        $this->resetPage();
    }

    public function startReject(int $id): void
    {
        $this->rejectingId = $id;
        $this->rejectReason = '';
    }

    public function cancelReject(): void
    {
        $this->rejectingId = null;
        $this->rejectReason = '';
    }

    public function approveBrand(int $id, MedicineSubmissionService $submissions): void
    {
        $this->assertMayModerate();

        // Scoped to PENDING, not a bare find(). A stale tab whose "Approve" button
        // is still on screen after another admin already actioned the row must not
        // be able to re-approve it — which would write a second audit row and fire
        // a second "your brand was approved" notification.
        $medicine = Medicine::query()->whereKey($id)->where('status', Medicine::STATUS_PENDING)->first();

        if ($medicine === null) {
            return;
        }

        $submissions->approve($medicine, auth('admin')->user());

        $this->toastSuccess(__('medicines.submissions.brand_approved'));
    }

    public function rejectBrand(int $id, MedicineSubmissionService $submissions): void
    {
        $this->assertMayModerate();

        $this->validate(
            ['rejectReason' => ['required', 'string', 'min:3', 'max:500']],
            [],
            ['rejectReason' => __('medicines.submissions.reject_reason')],
        );

        $medicine = Medicine::query()->whereKey($id)->where('status', Medicine::STATUS_PENDING)->first();

        if ($medicine === null) {
            $this->cancelReject();

            return;
        }

        $submissions->reject($medicine, auth('admin')->user(), $this->rejectReason);

        $this->cancelReject();
        $this->toastSuccess(__('medicines.submissions.brand_rejected'));
    }

    public function approveClaim(int $id, CompanyClaimService $claims): void
    {
        $this->assertMayModerate();

        $claim = CompanyClaim::query()->whereKey($id)->where('status', CompanyClaim::STATUS_PENDING)->first();

        if ($claim === null) {
            return;
        }

        // Both conflicts are DOMAIN outcomes an admin must be able to read, not
        // faults: the identity link is one-to-one in both directions, and two
        // admins clearing the queue at once will hit them. Wave 1 shipped the
        // exceptions precisely so this screen renders a message instead of the
        // raw 1062 → 500 the moderator used to get.
        try {
            $claims->approve($claim, auth('admin')->user());
        } catch (CompanyAlreadyClaimedException) {
            $this->toastError(__('medicines.api.company_already_claimed'));

            return;
        } catch (BusinessAlreadyRepresentsCompanyException) {
            $this->toastError(__('medicines.api.business_already_represents_company'));

            return;
        }

        $this->toastSuccess(__('medicines.submissions.claim_approved'));
    }

    public function rejectClaim(int $id, CompanyClaimService $claims): void
    {
        $this->assertMayModerate();

        $this->validate(
            ['rejectReason' => ['required', 'string', 'min:3', 'max:500']],
            [],
            ['rejectReason' => __('medicines.submissions.reject_reason')],
        );

        $claim = CompanyClaim::query()->whereKey($id)->where('status', CompanyClaim::STATUS_PENDING)->first();

        if ($claim === null) {
            $this->cancelReject();

            return;
        }

        $claims->reject($claim, auth('admin')->user(), $this->rejectReason);

        $this->cancelReject();
        $this->toastSuccess(__('medicines.submissions.claim_rejected'));
    }

    public function render(): View
    {
        // Re-checked on every render, not only at mount: a Livewire component is
        // long-lived, and a permission revoked mid-session must take effect on the
        // next roundtrip rather than at the next full page load.
        $this->assertMayModerate();

        return view('livewire.admin.medicines.submissions-queue', [
            'brands' => $this->queue === self::QUEUE_BRANDS
                ? Medicine::query()
                    ->where('status', Medicine::STATUS_PENDING)
                    ->where('source', Medicine::SOURCE_MEMBER)
                    ->with(['company:id,name', 'generic:id,name'])
                    ->orderBy('submitted_at')
                    ->paginate(20)
                : null,
            'claims' => $this->queue === self::QUEUE_COMPANY_CLAIMS
                ? CompanyClaim::query()
                    ->where('status', CompanyClaim::STATUS_PENDING)
                    ->with(['company:id,name'])
                    ->orderBy('submitted_at')
                    ->paginate(20)
                : null,
            'pendingBrandCount' => Medicine::query()
                ->where('status', Medicine::STATUS_PENDING)
                ->where('source', Medicine::SOURCE_MEMBER)
                ->count(),
            'pendingClaimCount' => CompanyClaim::query()
                ->where('status', CompanyClaim::STATUS_PENDING)
                ->count(),
        ]);
    }

    private function assertMayModerate(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.moderate'),
            403
        );
    }
}
