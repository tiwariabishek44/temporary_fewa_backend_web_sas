<?php

namespace App\Http\Controllers\Web\User;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Browser web-push token registration for the logged-in member portal user
 * (web guard / session cookie + CSRF). It writes to the SAME device_tokens
 * table the Flutter app uses via POST /api/v1/devices, with platform "web", so
 * the existing PushNotifier::tokensForUser() send path picks the token up with
 * zero extra wiring (FCM auth is never duplicated — the server still sends with
 * the tenant service account).
 *
 * A web route (not /api/v1) is used deliberately: the dashboard already carries
 * the session cookie + CSRF meta tag the rest of the portal JS uses (e.g. the
 * change-password form), so this avoids Sanctum SPA-cookie/CSRF friction and
 * needs no API-tester registration.
 */
class WebPushTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:500'],
            'subscribed' => ['nullable', 'boolean'],
        ]);

        $device = DeviceToken::query()->updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $request->user()->id,
                'platform' => 'web',
                'is_active' => $data['subscribed'] ?? true,
                'last_seen_at' => now(),
            ],
        );

        return response()->json([
            'success' => true,
            'device' => [
                'id' => $device->id,
                'platform' => $device->platform,
                'is_active' => (bool) $device->is_active,
            ],
        ], 201);
    }

    public function destroy(Request $request, string $token): JsonResponse
    {
        $deleted = DeviceToken::query()
            ->where('token', $token)
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['success' => $deleted > 0]);
    }
}
