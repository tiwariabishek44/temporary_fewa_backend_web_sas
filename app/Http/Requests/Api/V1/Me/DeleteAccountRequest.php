<?php

namespace App\Http\Requests\Api\V1\Me;

use App\Http\Requests\Api\BaseApiRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * AC-ACC-1 — re-confirmation gate for in-app account deletion.
 *
 * Requires the caller to send their CURRENT password in the body and validates
 * it against the stored hash, so a stolen bearer token alone cannot nuke an
 * account — the attacker would also need the password.
 *
 * Google-authenticated users have no usable password; for them we accept the
 * confirmation when `password` is omitted only if they truly have no password
 * set (google_id present and password is an unusable hash). Everyone else must
 * supply a matching password.
 */
class DeleteAccountRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'password' => ['nullable', 'string'],
        ];
    }

    protected function passedValidation(): void
    {
        $user = $this->user();
        $password = (string) $this->input('password', '');

        // Account with a usable password MUST re-confirm with the correct one.
        if (Hash::check($password, (string) $user->password)) {
            return;
        }

        // Google-only account that TRULY has no usable password (cannot
        // re-confirm via password): allow deletion without one. An account that
        // HAS a password must always supply it, even if google_id is also set —
        // otherwise an empty password would bypass the re-confirmation gate.
        if ($user->google_id !== null && $password === '' && blank($user->password)) {
            return;
        }

        throw ValidationException::withMessages([
            'password' => [__('The provided password does not match our records.')],
        ]);
    }
}
