<?php

namespace App\Observers;

use App\Jobs\Chat\NotifyChatMessageJob;
use App\Models\ChatMessage;

class ChatMessageObserver
{
    public function created(ChatMessage $message): void
    {
        dispatch(new NotifyChatMessageJob($message->id));
    }
}
