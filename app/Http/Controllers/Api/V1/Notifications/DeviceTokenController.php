<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notifications\StoreDeviceTokenRequest;
use App\Models\DeviceToken;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function store(StoreDeviceTokenRequest $request): JsonResponse
    {
        $data = $request->validated();

        $device = DeviceToken::query()->updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $request->user()->id,
                'platform' => $data['platform'],
                'is_active' => $data['subscribed'] ?? true,
                'last_seen_at' => now(),
            ]
        );

        return ApiResponse::success([
            'device' => [
                'id' => $device->id,
                'platform' => $device->platform,
                'is_active' => (bool) $device->is_active,
                'token' => $device->token,
            ],
        ], [], 201);
    }

    public function destroy(Request $request, string $token): JsonResponse
    {
        $user = $request->user();

        $deleted = DeviceToken::query()
            ->where('token', $token)
            ->where('user_id', $user->id)
            ->delete();

        if ($deleted === 0) {
            return ApiResponse::error('NOT_FOUND', __('Device token not found.'), [], 404);
        }

        return ApiResponse::success([
            'deleted' => true,
        ]);
    }
}
