<?php

namespace App\Http\Requests\Api\V1\Chat;

use App\Http\Requests\Api\BaseApiRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a "report this message" request (AC-UGC-2 — Apple Guideline 1.2).
 *
 * `reason` is a free-text string (bounded) so the app can collect a short note;
 * an optional constrained `category` lets the client send a structured bucket
 * (spam / abuse / harassment / other) without forcing it — matching how the
 * other chat requests stay flexible.
 */
class StoreMessageReportRequest extends BaseApiRequest
{
    public const CATEGORIES = ['spam', 'abuse', 'harassment', 'other'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'category' => ['nullable', 'string', Rule::in(self::CATEGORIES)],
        ];
    }
}
