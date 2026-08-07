<?php

namespace App\Jobs\Chat;

use App\Models\ChatMessage;
use App\Services\Chat\ChatPushNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotifyChatMessageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public int $chatMessageId) {}

    public function handle(ChatPushNotifier $pushNotifier): void
    {
        /** @var ChatMessage|null $message */
        $message = ChatMessage::query()->with(['chat', 'productListing.primaryImage'])->find($this->chatMessageId);

        if (! $message || ! $message->chat || ! $message->chat->is_active) {
            return;
        }

        // AC-UGC-6: if a moderator removed the message before this (queued) push
        // ran, suppress delivery — the removed content must never reach a
        // recipient's notification tray.
        if ($message->isRemoved()) {
            return;
        }

        try {
            $pushNotifier->dispatch($message->chat, $message);
        } catch (Throwable $e) {
            Log::warning('Chat push dispatch failed', [
                'chat_id' => $message->chat_id,
                'message_id' => $message->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
