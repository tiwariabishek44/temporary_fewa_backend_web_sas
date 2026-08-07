<?php

namespace App\Livewire\Admin\Membership;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminUser;
use App\Models\MembershipImportBatch;
use App\Services\Membership\Import\ImportDocumentUploadService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class ImportBatchDocuments extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;
    use WithPagination;

    public MembershipImportBatch $batch;

    /**
     * Keyed by "{memberId}.{documentTypeId}" => TemporaryUploadedFile
     *
     * @var array<string, mixed>
     */
    public array $memberDocuments = [];

    public function mount(MembershipImportBatch $batch): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        $this->batch = $batch;
    }

    public function uploadForMember(int $memberId, ImportDocumentUploadService $service): void
    {
        /** @var AdminUser|null $admin */
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof AdminUser, 403);

        $member = $this->batch->members()->findOrFail($memberId);

        $documents = [];
        foreach ($this->memberDocuments as $key => $file) {
            if (! str_starts_with($key, $memberId.'.')) {
                continue;
            }

            $documentTypeId = (int) str_replace($memberId.'.', '', $key);

            if ($file) {
                $documents[$documentTypeId] = $file;
            }
        }

        if (empty($documents)) {
            $this->toastWarning(__('No files selected for this member.'));

            return;
        }

        $service->uploadDocumentsForMember($member, $documents, $admin);

        // Clear uploaded files for this member
        foreach (array_keys($this->memberDocuments) as $key) {
            if (str_starts_with($key, $memberId.'.')) {
                unset($this->memberDocuments[$key]);
            }
        }

        $this->toast(__('Documents uploaded successfully for :name.', ['name' => $member->user->name]), 'success');
    }

    public function render(ImportDocumentUploadService $service): View
    {
        $members = $this->batch->members()
            ->with(['user', 'membershipType', 'latestMembershipRequest.documents'])
            ->paginate(20);

        $requirementsByType = [];
        foreach ($members as $member) {
            if ($member->membership_type_id && ! isset($requirementsByType[$member->membership_type_id])) {
                $requirementsByType[$member->membership_type_id] = $service->requiredDocumentsForMember($member);
            }
        }

        return view('livewire.admin.membership.import-batch-documents', [
            'members' => $members,
            'requirementsByType' => $requirementsByType,
        ])->layout('layouts.dashboard', [
            'title' => __('Upload Documents — Batch #:id', ['id' => $this->batch->id]),
        ]);
    }
}
