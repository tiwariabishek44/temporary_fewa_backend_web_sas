<?php

namespace App\Livewire\Admin\Mailbox;

use App\Jobs\Mailbox\SyncImapInboxJob;
use App\Models\MailMessage;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class MailboxInbox extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $direction;

    public string $currentFolder = 'INBOX';

    public string $search = '';

    public array $folders = [];

    public function mount(string $direction = 'received'): void
    {
        $this->direction = $direction;

        if ($direction === 'received') {
            $this->loadFolders();
            $this->triggerSync();
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function selectFolder(string $folder): void
    {
        $this->currentFolder = $folder;
        $this->resetPage();
    }

    public function refresh(): void
    {
        $this->triggerSync();
    }

    public function deleteMessage(int $messageId): void
    {
        MailMessage::query()
            ->where('id', $messageId)
            ->where('admin_user_id', auth('admin')->id())
            ->delete();
    }

    public function render(): View
    {
        $query = MailMessage::query()
            ->where('admin_user_id', auth('admin')->id())
            ->where('direction', $this->direction);

        if ($this->direction === 'received') {
            $query->where('imap_folder', $this->currentFolder);
        }

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('subject', 'like', "%{$this->search}%")
                    ->orWhere('from_email', 'like', "%{$this->search}%")
                    ->orWhere('from_name', 'like', "%{$this->search}%");
            });
        }

        $messages = $query->orderByDesc('created_at')->paginate(20);

        return view('livewire.admin.mailbox.mailbox-inbox', [
            'messages' => $messages,
        ]);
    }

    private function loadFolders(): void
    {
        $admin = auth('admin')->user();
        $account = $admin->mailAccount;

        if (! $account || ! $account->is_verified) {
            return;
        }

        try {
            $imapService = app(\App\Services\Mailbox\ImapService::class);
            $this->folders = $imapService->getFolders($account)->all();
        } catch (\Throwable) {
            $this->folders = [['name' => 'INBOX', 'full_name' => 'INBOX', 'children' => 0]];
        }
    }

    private function triggerSync(): void
    {
        $admin = auth('admin')->user();
        $account = $admin->mailAccount;

        if (! $account || ! $account->is_verified) {
            return;
        }

        // Throttle sync to once per 5 minutes
        if ($account->last_synced_at && $account->last_synced_at->diffInMinutes(now()) < 5) {
            return;
        }

        SyncImapInboxJob::dispatch($account->id, $this->currentFolder);
    }
}
