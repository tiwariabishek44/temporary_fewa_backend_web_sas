<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chat-use gate for the zero-tolerance EULA (AC-UGC-4 — Apple Guideline 1.2
 * UGC requirement). Blocks the chat surface with HTTP 403 + error code
 * CHAT_EULA_NOT_ACCEPTED whenever the authenticated user has not accepted the
 * CURRENT EULA version (never accepted, or accepted a now-superseded version).
 *
 * Applied to the chat USE routes (list/show/create/messages/read) but NOT to
 * the EULA state + accept endpoints — the app reads/writes those to clear the
 * gate, so gating them would deadlock the prompt flow.
 */
class EnsureChatEulaAccepted
{
    public const ERROR_CODE = 'CHAT_EULA_NOT_ACCEPTED';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->hasAcceptedChatEula()) {
            return $next($request);
        }

        return ApiResponse::error(
            self::ERROR_CODE,
            __('chat.messages.eula_required'),
            [],
            403,
            [
                'current_version' => (int) config('chat.eula.current_version', 1),
                'accepted_version' => $user?->chat_eula_version !== null
                    ? (int) $user->chat_eula_version
                    : null,
                'eula_url' => config('chat.eula.url'),
            ]
        );
    }
}
