<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateLocaleRequest;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PreferencesController extends Controller
{
    public function updateLocale(UpdateLocaleRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->preferred_locale = $request->string('locale');
        $user->save();

        return ApiResponse::success([
            'preferred_locale' => $user->preferred_locale,
        ]);
    }
}
