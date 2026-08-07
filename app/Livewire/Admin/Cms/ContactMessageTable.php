<?php

namespace App\Livewire\Admin\Cms;

use App\Models\ContactMessage;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class ContactMessageTable extends Component
{
    use WithPagination;

    public string $search = '';

    protected $queryString = ['search' => ['except' => '']];

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.contact.messages.view'), 403);

        $messages = ContactMessage::query()
            ->when($this->search, function ($query, string $term): void {
                $query->where(function ($sub) use ($term): void {
                    $sub->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('message', 'like', "%{$term}%");
                });
            })
            ->orderByDesc('submitted_at')
            ->paginate(15);

        return view('livewire.admin.cms.contact-message-table', [
            'messages' => $messages,
        ])->layout('layouts.dashboard', [
            'title' => __('cms.contact_messages.title'),
        ]);
    }
}
