<?php

namespace App\Http\Requests\Api\V1\Me;

use App\Http\Requests\Api\BaseApiRequest;
use App\Models\File;
use App\Support\Settings\Settings;
use Closure;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $locales = Settings::supportedLocales();

        return [
            'name' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:50'],
            'preferred_locale' => ['nullable', Rule::in($locales)],
            'push_notifications_chat_enabled' => ['sometimes', 'boolean'],
            'profile_photo_file_id' => ['nullable', 'integer', 'exists:files,id', $this->notOwnedByAnotherUser()],
            'remove_profile_photo' => ['sometimes', 'boolean'],
            'profile_banner_file_id' => ['nullable', 'integer', 'exists:files,id', $this->notOwnedByAnotherUser()],
            'remove_profile_banner' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Reject a submitted file id that is authoritatively owned by a DIFFERENT
     * user. Defense-in-depth against the file-id claim vector: without this, a
     * caller can point their own profile_photo/banner file id at any private
     * file (the `exists:files,id` rule alone doesn't check ownership).
     *
     * Deliberately NULL-SAFE: a file whose `owner_user_id` is null (legacy /
     * unstamped rows from older app builds) passes, so this never rejects a
     * legitimate legacy id — and it doesn't need to, because the download path
     * fails closed on null-owner banners anyway. It only blocks pointing at a
     * file that provably belongs to someone else. Every file a caller uploads
     * via POST /api/v1/files is stamped to them, so legitimate current flows
     * always pass.
     */
    private function notOwnedByAnotherUser(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $ownerId = File::query()->whereKey($value)->value('owner_user_id');

            if ($ownerId !== null && (int) $ownerId !== (int) $this->user()?->getAuthIdentifier()) {
                $fail(__('The selected file does not belong to you.'));
            }
        };
    }
}
