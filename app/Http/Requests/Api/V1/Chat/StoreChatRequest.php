<?php

namespace App\Http\Requests\Api\V1\Chat;

use App\Http\Requests\Api\BaseApiRequest;
use App\Models\Chat;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class StoreChatRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Groups are created by admins through the admin panel, not the
        // mobile/user API — the only chat type this endpoint supports is dm.
        return [
            'type' => ['required', Rule::in([Chat::TYPE_DM])],
            'recipient_type' => ['required', Rule::in(['user', 'admin'])],
            'recipient_id' => [
                'required',
                'integer',
                Rule::exists(
                    $this->input('recipient_type') === 'admin' ? 'admin_users' : 'users',
                    'id',
                ),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $isSelf = $this->input('recipient_type') === 'user'
                && (int) $this->input('recipient_id') === (int) optional($this->user())->id;

            if ($isSelf) {
                $validator->errors()->add('recipient_id', __('You cannot start a chat with yourself.'));
            }
        });
    }
}
