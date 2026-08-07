<?php

namespace App\Http\Requests\Api\V1\Chat;

use App\Http\Requests\Api\BaseApiRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * Validates a "block this user" request (AC-UGC-3). The target must be an
 * existing user and must not be the caller (self-block → 422).
 */
class StoreUserBlockRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ((int) $this->input('user_id') === (int) optional($this->user())->id) {
                $validator->errors()->add('user_id', __('chat.messages.cannot_block_self'));
            }
        });
    }
}
