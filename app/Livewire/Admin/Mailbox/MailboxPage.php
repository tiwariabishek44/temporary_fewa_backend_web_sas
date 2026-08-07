<?php

namespace App\Livewire\Admin\Mailbox;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class MailboxPage extends Component
{
    private const ALLOWED_TABS = ['inbox', 'sent', 'drafts', 'contacts', 'settings'];

    #[Url(except: 'inbox')]
    public string $tab = 'inbox';

    public bool $hasMailAccount = false;

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'mailbox.access'), 403);

        $this->hasMailAccount = $admin->mailAccount()->exists();

        // Force settings tab if no mail account configured yet
        if (! $this->hasMailAccount && $tab !== 'settings') {
            $this->tab = 'settings';

            return;
        }

        if ($tab && in_array($tab, self::ALLOWED_TABS, true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, self::ALLOWED_TABS, true)) {
            if (! $this->hasMailAccount && $tab !== 'settings') {
                return;
            }
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.mailbox.mailbox-page')
            ->layout('layouts.dashboard', ['title' => __('mailbox.page_title')]);
    }
}
