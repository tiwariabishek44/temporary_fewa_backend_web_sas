<?php

namespace App\Http\Requests\Api;

use App\Support\Settings\Settings;

class UpdateLocaleRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $supported = Settings::supportedLocales();

        return [
            'locale' => ['required', 'string', 'in:'.implode(',', $supported)],
        ];
    }
}
