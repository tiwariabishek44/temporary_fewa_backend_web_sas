<?php

namespace App\Http\Requests\Api\V1\Chat;

use App\Http\Requests\Api\BaseApiRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * Validates a "report this user" request (AC-UGC-2 — Apple Guideline 1.2). The
 * target must be an existing user and must not be the caller (self-report →
 * 422). `chat_id` is optional context for the moderation queue.
 *
 * `reason` / `category` follow {@see StoreMessageReportRequest} — a bounded
 * free-text reason plus an optional constrained category.
 */
class StoreUserReportRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'reason' => ['required', 'string', 'max:500'],
            'category' => ['nullable', 'string', Rule::in(StoreMessageReportRequest::CATEGORIES)],
            'chat_id' => ['nullable', 'integer', Rule::exists('chats', 'id')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ((int) $this->input('user_id') === (int) optional($this->user())->id) {
                $validator->errors()->add('user_id', __('chat.messages.cannot_report_self'));
            }
        });
    }
}
