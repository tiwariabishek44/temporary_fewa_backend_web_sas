<?php

namespace App\Http\Requests\Api\V1\Chat;

use App\Http\Requests\Api\BaseApiRequest;
use App\Models\ProductListing;
use App\Services\Chat\ChatSettingsHelper;
use Illuminate\Validation\Rule;

class StoreChatMessageRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxLength = ChatSettingsHelper::messageMaxLength();
        $userId = $this->user()?->getAuthIdentifier();

        return [
            'body' => ['required', 'string', "max:{$maxLength}"],
            // File-id ownership-gap (IDOR) defense: an attachment must be a file
            // the AUTHENTICATED sender uploaded (files.owner_user_id, stamped at
            // POST /api/v1/files) AND of the chat-attachment collection. A bare
            // `exists:files,id` let any participant reference ANY tenant file id —
            // another user's chat upload, or their payment slip / member document
            // — so the sender could echo a foreign private file id onto a message.
            // Scoping the `exists` to owner + collection rejects both the
            // cross-user and the cross-collection reference as a clean 422 before
            // the message is ever created. `owner_user_id` is a strict match, so a
            // null-owner (legacy/unstamped) file is rejected too — every current
            // chat upload carries the uploader's id, so legitimate sends pass.
            'attachment_file_id' => [
                'nullable', 'integer',
                Rule::exists('files', 'id')
                    ->where('owner_user_id', $userId)
                    ->where('collection', 'chat_attachment'),
            ],
            'reply_to_message_id' => ['nullable', 'integer', 'exists:chat_messages,id'],
            'product_listing_id' => ['nullable', 'integer', Rule::exists('product_listings', 'id')->where(fn ($q) => $q->where('status', ProductListing::STATUS_ACTIVE))],
        ];
    }
}
