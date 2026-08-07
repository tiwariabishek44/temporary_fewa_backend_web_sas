<?php

namespace App\Http\Requests\Api\V1\Me;

use App\Actions\Account\DeactivatePublicDataAction;
use App\Http\Requests\Api\BaseApiRequest;

/**
 * In-app DATA removal request (Google Play data-deletion compliance).
 *
 * Deliberately NO password re-confirmation, unlike its sibling
 * {@see DeleteAccountRequest}. That gate exists because account removal ends in
 * the DESTRUCTIVE, irreversible AnonymizeUserAction, so a stolen bearer token
 * must not be enough to nuke an account. Data removal has no such ceiling: it
 * files an admin-gated request and runs only the explicitly REVERSIBLE
 * {@see DeactivatePublicDataAction} (unlist listings, hide
 * the directory row) — the account, login, tokens and membership are untouched,
 * and an admin can flip the flags back. Worst case for a stolen token is a
 * reversible de-listing, which does not justify putting a password prompt in
 * front of a Play-Store-mandated compliance entry point (and would lock out
 * google-only accounts that have no usable password).
 */
class DataRemovalRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Free-text, optional. `reason` is a TEXT column; 1000 chars is a
            // sane ceiling for a mobile text field and keeps the admin inbox
            // readable.
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
