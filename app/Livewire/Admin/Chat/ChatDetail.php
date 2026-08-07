<?php

namespace App\Livewire\Admin\Chat;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminUser;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Services\Chat\ChatModerationService;
use App\Services\Chat\ChatService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class ChatDetail extends Component
{
    use InteractsWithToasts;

    public Chat $chat;

    public string $reply = '';

    public function mount(Chat $chat): void
    {
        $this->chat = $chat->load([
            'messages' => fn ($q) => $q->with(['senderUser:id,name', 'senderAdmin:id,name'])->orderBy('created_at'),
            'activeParticipants.user:id,name',
            'activeParticipants.adminUser:id,name',
        ]);
    }

    public function sendReply(ChatService $chatService): void
    {
        $this->validate(['reply' => ['required', 'string']]);

        $admin = Auth::guard('admin')->user();

        $chatService->sendMessage(
            $this->chat,
            'admin',
            null,
            $admin->id,
            ['body' => $this->reply]
        );

        $this->chat->refresh()->load([
            'messages' => fn ($q) => $q->with(['senderUser:id,name', 'senderAdmin:id,name'])->orderBy('created_at'),
            'activeParticipants.user:id,name',
            'activeParticipants.adminUser:id,name',
        ]);

        $this->reply = '';

        $this->dispatch('notify', type: 'success', message: __('chat.messages.reply_sent'));
    }

    /**
     * AC-UGC-6: remove an objectionable message from the admin chat viewer. The
     * message is redacted (removed_at stamped) via ChatModerationService and the
     * moderating admin is recorded. Scoped to messages of THIS chat so a forged
     * id cannot remove a message in another thread. Requires `chats.manage`.
     */
    public function removeMessage(int $messageId, ChatModerationService $moderation): void
    {
        abort_unless(
            PermissionHelper::adminCan(Auth::guard('admin')->user(), 'chats.manage'),
            403
        );

        /** @var ChatMessage $message */
        $message = $this->chat->messages()->whereKey($messageId)->firstOrFail();

        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();

        $moderation->removeMessage($message, $admin);

        $this->chat->refresh()->load([
            'messages' => fn ($q) => $q->with(['senderUser:id,name', 'senderAdmin:id,name'])->orderBy('created_at'),
            'activeParticipants.user:id,name',
            'activeParticipants.adminUser:id,name',
        ]);

        $this->dispatch('notify', type: 'success', message: __('chat.actions.message_removed'));
    }

    public function render(): View
    {
        return view('livewire.admin.chat.chat-detail', [
            'chat' => $this->chat,
        ])->layout('layouts.dashboard', [
            'title' => $this->chat->name ?? __('chat.types.'.$this->chat->type).' #'.$this->chat->id,
        ]);
    }
}
