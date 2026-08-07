<?php

namespace App\Http\Requests\Api\V1\Voting;

use Illuminate\Foundation\Http\FormRequest;

class CastVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string,mixed>
     */
    public function rules(): array
    {
        return [
            'option_ids' => ['required', 'array', 'min:1'],
            'option_ids.*' => ['integer'],
        ];
    }
}
