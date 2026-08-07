<?php

namespace App\Livewire\Admin\Mailbox;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MailContact;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class MailboxContacts extends Component
{
    use InteractsWithToasts, WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public ?int $editingContactId = null;

    public string $contactName = '';

    public string $contactEmail = '';

    public bool $showAddForm = false;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'mailbox.contacts.manage'), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openAdd(): void
    {
        $this->resetForm();
        $this->showAddForm = true;
    }

    public function edit(int $contactId): void
    {
        $contact = MailContact::where('admin_user_id', auth('admin')->id())
            ->findOrFail($contactId);

        $this->editingContactId = $contact->id;
        $this->contactName = $contact->name ?? '';
        $this->contactEmail = $contact->email;
        $this->showAddForm = true;
    }

    public function save(): void
    {
        $this->validate([
            'contactEmail' => ['required', 'email', 'max:255'],
            'contactName' => ['nullable', 'string', 'max:255'],
        ]);

        $adminId = auth('admin')->id();

        if ($this->editingContactId) {
            $contact = MailContact::where('admin_user_id', $adminId)
                ->findOrFail($this->editingContactId);

            $contact->update([
                'name' => $this->contactName ?: null,
                'email' => $this->contactEmail,
                'source' => 'manual',
            ]);

            $this->toastSuccess(__('mailbox.contacts.updated'));
        } else {
            // Check for duplicate
            $exists = MailContact::where('admin_user_id', $adminId)
                ->where('email', $this->contactEmail)
                ->exists();

            if ($exists) {
                $this->addError('contactEmail', __('mailbox.contacts.duplicate'));

                return;
            }

            MailContact::create([
                'admin_user_id' => $adminId,
                'name' => $this->contactName ?: null,
                'email' => $this->contactEmail,
                'source' => 'manual',
            ]);

            $this->toastSuccess(__('mailbox.contacts.created'));
        }

        $this->resetForm();
    }

    public function delete(int $contactId): void
    {
        MailContact::where('admin_user_id', auth('admin')->id())
            ->where('id', $contactId)
            ->delete();

        $this->toastSuccess(__('mailbox.contacts.deleted'));
    }

    public function render(): View
    {
        $contacts = MailContact::query()
            ->where('admin_user_id', auth('admin')->id())
            ->when($this->search, function ($q) {
                $q->where(function ($q) {
                    $q->where('name', 'like', "%{$this->search}%")
                        ->orWhere('email', 'like', "%{$this->search}%");
                });
            })
            ->orderBy('name')
            ->paginate(20);

        return view('livewire.admin.mailbox.mailbox-contacts', [
            'contacts' => $contacts,
        ]);
    }

    private function resetForm(): void
    {
        $this->editingContactId = null;
        $this->contactName = '';
        $this->contactEmail = '';
        $this->showAddForm = false;
    }
}
