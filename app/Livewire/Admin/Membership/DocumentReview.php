<?php

namespace App\Livewire\Admin\Membership;

use App\Events\DocumentReviewed;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MembershipRequestDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class DocumentReview extends Component
{
    use InteractsWithToasts;

    public MembershipRequestDocument $document;

    public string $status;

    public ?string $reviewNotes = null;

    public function mount(MembershipRequestDocument $document): void
    {
        $this->document = $document->load('documentType');
        $this->status = $document->status;
        $this->reviewNotes = $document->review_notes;
    }

    public function save(): void
    {
        $previousStatus = $this->document->status;

        $validated = $this->validate([
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'reviewNotes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->document->update([
            'status' => $validated['status'],
            'review_notes' => $validated['reviewNotes'],
            'verified_by' => auth('admin')->id(),
            'verified_at' => now(),
        ]);

        $this->document->refresh();
        $this->status = $this->document->status;
        $this->reviewNotes = $this->document->review_notes;

        DocumentReviewed::dispatch(
            $this->document,
            $previousStatus,
            $this->document->status
        );

        $this->toastSuccess(__('membership.documents.updated'));
    }

    public function render(): View
    {
        return view('livewire.admin.membership.document-review');
    }
}
