<?php

namespace App\Livewire\User\Documents;

use App\Models\File;
use App\Models\MemberDocument;
use App\Services\Documents\RequirementService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Manager extends Component
{
    use WithFileUploads;

    public array $requirements = [];

    public array $uploads = [];

    /**
     * Derived server-side in mount() from the acting user's own membership.
     * #[Locked] so the browser cannot swap in another member's membership_id —
     * submitDocument() writes MemberDocument rows keyed on this value, so an
     * unlocked prop was a cross-user document-overwrite IDOR. submitDocument()
     * ALSO re-verifies ownership as a backstop.
     */
    #[Locked]
    public ?int $membershipId = null;

    #[Locked]
    public ?int $membershipTypeId = null;

    public function mount(RequirementService $requirements): void
    {
        $user = Auth::user();

        if (! $user?->member) {
            $this->requirements = [];

            return;
        }

        $member = $user->member()
            ->with(['memberships.memberDocuments.documentType', 'latestMembershipRequest.membershipType'])
            ->first();

        $membership = $member?->currentMembershipTerm ?: $member?->memberships()->latest('term_start')->first();

        $this->membershipId = $membership?->id;
        $this->membershipTypeId = $membership?->membership_type_id ?? $member?->membership_type_id ?? $member?->latestMembershipRequest?->membership_type_id;

        if (! $this->membershipTypeId) {
            $this->requirements = [];

            return;
        }

        $requirementsList = $requirements->requirementsForMembershipType($this->membershipTypeId);
        $documents = $membership
            ? $membership->memberDocuments()->with(['documentType', 'file'])->get()
            : MemberDocument::query()->whereRaw('1 = 0')->get(); // empty collection

        $this->requirements = $requirementsList->map(function (array $requirement) use ($documents) {
            /** @var MemberDocument|null $document */
            $document = $documents->firstWhere('document_type_id', $requirement['document_type_id']);

            return [
                'document_type_id' => $requirement['document_type_id'],
                'code' => $requirement['code'],
                'name_en' => $requirement['name_en'],
                'name_ne' => $requirement['name_ne'],
                'requirement' => $requirement['requirement'],
                'status' => $document?->status ?? 'pending',
                'remarks_en' => $document?->remarks_en,
                'remarks_ne' => $document?->remarks_ne,
                'uploaded_at' => optional($document?->created_at)->format('Y-m-d H:i'),
                'file_id' => $document?->file_id,
                'file_name' => $document?->file?->original_name,
            ];
        })->values()->all();
    }

    public function updatedUploads($value, $key): void
    {
        $index = (int) $key;

        $this->validate([
            "uploads.$index" => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);
    }

    public function submitDocument(int $documentTypeId): void
    {
        if (! $this->membershipId) {
            $this->dispatch('notify', type: 'error', message: __('Membership record not found.'));

            return;
        }

        // Ownership backstop (defense in depth behind #[Locked] on $membershipId):
        // the MemberDocument row is keyed on membership_id, so prove the
        // membership belongs to the acting user before any write. Without this a
        // crafted membership_id would let a member overwrite another member's
        // document rows.
        $member = Auth::user()?->member;
        abort_unless(
            $member && $member->memberships()->whereKey($this->membershipId)->exists(),
            403
        );

        $index = collect($this->requirements)
            ->search(fn ($item) => $item['document_type_id'] === $documentTypeId);

        if ($index === false) {
            return;
        }

        $upload = $this->uploads[$index] ?? null;

        if (! $upload) {
            $this->dispatch('notify', type: 'warning', message: __('Please choose a file before uploading.'));

            return;
        }

        $this->validate([
            "uploads.$index" => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $file = $this->storeUpload($upload);

        /** @var MemberDocument $document */
        $document = MemberDocument::query()->updateOrCreate(
            [
                'membership_id' => $this->membershipId,
                'document_type_id' => $documentTypeId,
            ],
            [
                'file_id' => $file->id,
                'status' => 'pending',
                'remarks_en' => null,
                'remarks_ne' => null,
                'uploaded_by' => Auth::id(),
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]
        );

        $this->requirements[$index]['status'] = $document->status;
        $this->requirements[$index]['file_id'] = $document->file_id;
        $this->requirements[$index]['file_name'] = $file->original_name;
        $this->requirements[$index]['uploaded_at'] = optional($document->created_at)->format('Y-m-d H:i');
        $this->requirements[$index]['remarks_en'] = null;
        $this->requirements[$index]['remarks_ne'] = null;
        $this->uploads[$index] = null;

        $this->dispatch('notify', type: 'success', message: __('Document uploaded successfully.'));
    }

    public function render()
    {
        return view('livewire.user.documents.manager', [
            'requirements' => $this->requirements,
        ]);
    }

    private function storeUpload($upload): File
    {
        $disk = 'private';
        $path = $upload->store('member/documents', $disk);

        return File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $upload->getMimeType(),
            'size' => $upload->getSize(),
            'scope' => 'private',
            'collection' => 'member_document',
        ]);
    }
}
