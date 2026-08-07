<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Zero-tolerance chat EULA state + acceptance (AC-UGC-4 — Apple Guideline 1.2
 * UGC requirement).
 *
 * The app reads {@see show()} to decide whether to prompt the user, and POSTs
 * {@see accept()} to record acceptance. Both endpoints sit INSIDE the chat
 * module group but are deliberately NOT behind EnsureChatEulaAccepted — gating
 * them would make the acceptance prompt impossible to clear.
 */
class EulaController extends Controller
{
    /**
     * Return the calling user's EULA state so the app can decide whether to
     * prompt before opening chat.
     */
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->state($user));
    }

    /**
     * Record the user's acceptance of the current EULA version, then return the
     * refreshed state (must_accept is now false). An optional `version` body
     * field is accepted but never lets the user record below the current
     * version — acceptance is always anchored to current_version so a replayed
     * old version cannot leave the gate satisfied with a stale value.
     */
    public function accept(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $current = $this->currentVersion();
        $requested = (int) $request->input('version', $current);
        $version = max($requested, $current);

        $user->forceFill([
            'chat_eula_version' => $version,
            'chat_eula_accepted_at' => now(),
        ])->save();

        return ApiResponse::success($this->state($user->fresh()));
    }

    /**
     * @return array{current_version:int, accepted_version:?int, accepted_at:?string, must_accept:bool, url:?string}
     */
    private function state(User $user): array
    {
        $accepted = $user->chat_eula_version !== null ? (int) $user->chat_eula_version : null;

        return [
            'current_version' => $this->currentVersion(),
            'accepted_version' => $accepted,
            'accepted_at' => optional($user->chat_eula_accepted_at)->toIso8601String(),
            'must_accept' => ! $user->hasAcceptedChatEula(),
            'url' => config('chat.eula.url'),
        ];
    }

    private function currentVersion(): int
    {
        return (int) config('chat.eula.current_version', 1);
    }
}
