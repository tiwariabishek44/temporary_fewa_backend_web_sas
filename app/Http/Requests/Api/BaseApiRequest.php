<?php

namespace App\Http\Requests\Api;

use App\Support\Api\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class BaseApiRequest extends FormRequest
{
    /**
     * Handle failed validation by returning API envelope error response.
     *
     * @return void
     *
     * @throws HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            ApiResponse::error(
                'VALIDATION_ERROR',
                __('Validation failed.'),
                $validator->errors()->toArray(),
                422
            )
        );
    }
}
