<?php

namespace App\Livewire\Admin\Mailbox;

use App\Models\MailMessage;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MailboxMessageView extends Component
{
    public MailMessage $message;

    public function mount(MailMessage $mailMessage): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'mailbox.access'), 403);

        // Ensure admin can only view their own messages
        abort_unless($mailMessage->admin_user_id === $admin->id, 404);

        $this->message = $mailMessage->load(['attachments', 'trackingEvents']);

        // Mark received message as read
        if ($mailMessage->direction === 'received' && $mailMessage->opened_at === null) {
            $mailMessage->update(['opened_at' => now()]);
        }
    }

    public function downloadAttachment(int $attachmentId): StreamedResponse
    {
        $attachment = $this->message->attachments()->findOrFail($attachmentId);

        abort_unless(Storage::disk('private')->exists($attachment->storage_path), 404);

        return Storage::disk('private')->download(
            $attachment->storage_path,
            $attachment->filename,
            ['Content-Type' => $attachment->mime_type]
        );
    }

    public function render(): View
    {
        $openCount = $this->message->trackingEvents()->where('event_type', 'open')->count();
        $clickCount = $this->message->trackingEvents()->where('event_type', 'click')->count();

        return view('livewire.admin.mailbox.mailbox-message-view', [
            'openCount' => $openCount,
            'clickCount' => $clickCount,
        ])->layout('layouts.dashboard', ['title' => $this->message->subject ?? __('mailbox.message.no_subject')]);
    }
}
