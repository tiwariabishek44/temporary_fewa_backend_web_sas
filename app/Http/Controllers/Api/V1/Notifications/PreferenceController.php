<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Notifications\UpdateNotificationPreferencesRequest;
use App\Services\Notifications\PreferenceService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PreferenceController extends Controller
{
    public function __construct(private readonly PreferenceService $preferences) {}

    public function index(Request $request): JsonResponse
    {
        $preferences = $this->preferences->list($request->user());

        return ApiResponse::success([
            'preferences' => $preferences,
        ]);
    }

    public function update(UpdateNotificationPreferencesRequest $request): JsonResponse
    {
        $payload = $request->validated()['preferences'];

        $preferences = $this->preferences->update($request->user(), $payload);

        return ApiResponse::success([
            'preferences' => $preferences,
        ]);
    }
}
