<?php

namespace App\Livewire\Admin\Mailbox;

use App\Models\MailMessage;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class MiniMailPanel extends Component
{
    public bool $panelOpen = false;

    public function togglePanel(): void
    {
        $this->panelOpen = ! $this->panelOpen;
    }

    public function closePanel(): void
    {
        $this->panelOpen = false;
    }

    public function render(): View
    {
        $adminId = auth('admin')->id();

        $unreadCount = MailMessage::query()
            ->where('admin_user_id', $adminId)
            ->where('direction', 'received')
            ->whereNull('opened_at')
            ->count();

        $unreadMails = MailMessage::query()
            ->where('admin_user_id', $adminId)
            ->where('direction', 'received')
            ->whereNull('opened_at')
            ->orderByDesc('received_at')
            ->limit(10)
            ->get();

        return view('livewire.admin.mailbox.mini-mail-panel', [
            'unreadCount' => $unreadCount,
            'unreadMails' => $unreadMails,
        ]);
    }
}
